<?php
/**
 * Donor Registration & Medical Information Module
 * - Client + Server-side validation (required vs optional clearly distinguished)
 * - Duplicate email / phone prevention
 * - Medical history, medications, chronic diseases, questionnaire & FNS examination recording
 * - Transactional insert into users + donors
 * - Medical eligibility & FNS verification are NEVER auto-approved
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/algeria_locations.php';

$pdo = getDBConnection();
$lang = currentLang();
$activeNav = 'register';
$pageTitle = __('register_title');

$bloodGroups = $pdo->query('SELECT id, code, label_fr, label_ar FROM blood_groups ORDER BY sort_order ASC')->fetchAll();
$wilayas = getAlgerianWilayas();
$bouiraMunicipalities = getBouiraMunicipalities();
$contentMap = fetchSiteContentMap($pdo);
$fnsExplanation = cmsBody($contentMap, 'fns_protocol', $lang, __('fns_form_desc'));

$errors = [];
$form = [
    'full_name' => '',
    'date_of_birth' => '',
    'gender' => '',
    'phone' => '',
    'email' => '',
    'blood_group_id' => '',
    'wilaya_code' => '10',
    'municipality' => '',
    'address' => '',
    'has_donated_before' => '0',
    'previous_donation_date' => '',
    'is_available' => '1',
    'medications' => '',
    'chronic_diseases' => '',
    'medical_history' => '',
    'q_weight_50' => '1',
    'q_recent_surgery' => '0',
    'q_recent_infection' => '0',
    'q_pregnancy' => '0',
    'additional_medical_notes' => '',
    'fns_performed' => '0',
    'fns_exam_date' => '',
    'fns_hemoglobin' => '',
    'fns_wbc' => '',
    'fns_platelets' => '',
    'fns_results_summary' => '',
    'privacy_consent' => '0',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();

    $form['full_name'] = cleanStr($_POST['full_name'] ?? '', 150);
    $form['date_of_birth'] = cleanStr($_POST['date_of_birth'] ?? '', 20);
    $form['gender'] = cleanStr($_POST['gender'] ?? '', 10);
    $form['phone'] = normalizeAlgerianPhone(cleanStr($_POST['phone'] ?? '', 30));
    $form['email'] = cleanEmail($_POST['email'] ?? '');
    $form['blood_group_id'] = cleanStr($_POST['blood_group_id'] ?? '', 5);
    $form['wilaya_code'] = cleanStr($_POST['wilaya_code'] ?? '10', 4);
    $form['municipality'] = cleanStr($_POST['municipality'] ?? '', 120);
    $form['address'] = cleanStr($_POST['address'] ?? '', 255);
    $form['has_donated_before'] = isset($_POST['has_donated_before']) && $_POST['has_donated_before'] === '1' ? '1' : '0';
    $form['previous_donation_date'] = cleanStr($_POST['previous_donation_date'] ?? '', 20);
    $form['is_available'] = isset($_POST['is_available']) && $_POST['is_available'] === '0' ? '0' : '1';

    $form['medications'] = cleanStr($_POST['medications'] ?? '', 1000);
    $form['chronic_diseases'] = cleanStr($_POST['chronic_diseases'] ?? '', 1000);
    $form['medical_history'] = cleanStr($_POST['medical_history'] ?? '', 1500);
    $form['q_weight_50'] = isset($_POST['q_weight_50']) && $_POST['q_weight_50'] === '1' ? '1' : '0';
    $form['q_recent_surgery'] = isset($_POST['q_recent_surgery']) && $_POST['q_recent_surgery'] === '1' ? '1' : '0';
    $form['q_recent_infection'] = isset($_POST['q_recent_infection']) && $_POST['q_recent_infection'] === '1' ? '1' : '0';
    $form['q_pregnancy'] = isset($_POST['q_pregnancy']) && $_POST['q_pregnancy'] === '1' ? '1' : '0';
    $form['additional_medical_notes'] = cleanStr($_POST['additional_medical_notes'] ?? '', 1000);

    $form['fns_performed'] = isset($_POST['fns_performed']) && $_POST['fns_performed'] === '1' ? '1' : '0';
    $form['fns_exam_date'] = cleanStr($_POST['fns_exam_date'] ?? '', 20);
    $form['fns_hemoglobin'] = cleanStr($_POST['fns_hemoglobin'] ?? '', 10);
    $form['fns_wbc'] = cleanStr($_POST['fns_wbc'] ?? '', 12);
    $form['fns_platelets'] = cleanStr($_POST['fns_platelets'] ?? '', 12);
    $form['fns_results_summary'] = cleanStr($_POST['fns_results_summary'] ?? '', 1000);

    $form['privacy_consent'] = isset($_POST['privacy_consent']) && $_POST['privacy_consent'] === '1' ? '1' : '0';

    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

    if (
        $form['full_name'] === '' ||
        $form['date_of_birth'] === '' ||
        !in_array($form['gender'], ['male', 'female'], true) ||
        $form['phone'] === '' ||
        $form['email'] === '' ||
        !isset($wilayas[$form['wilaya_code']]) ||
        $form['municipality'] === '' ||
        $form['address'] === ''
    ) {
        $errors[] = __('err_required_fields');
    }

    if (!isValidEmail($form['email'])) {
        $errors[] = __('err_invalid_email');
    }

    if (!isValidAlgerianPhone($form['phone'])) {
        $errors[] = __('err_invalid_phone');
    }

    $age = calculateAge($form['date_of_birth']);
    if ($age === null) {
        $errors[] = __('err_invalid_dob');
    } elseif ($age < 18 || $age > 65) {
        $errors[] = __('err_age_range');
    }

    if ($form['previous_donation_date'] !== '' && (!isValidDateYmd($form['previous_donation_date']) || $form['previous_donation_date'] > date('Y-m-d'))) {
        $errors[] = $lang === 'ar' ? 'تاريخ التبرع السابق غير صالح.' : 'La date du dernier don est invalide.';
    }

    // Optional blood group: validate only if provided
    $bloodGroupId = null;
    if ($form['blood_group_id'] !== '') {
        $bgStmt = $pdo->prepare('SELECT id FROM blood_groups WHERE id = :id LIMIT 1');
        $bgStmt->execute([':id' => (int) $form['blood_group_id']]);
        $foundBg = $bgStmt->fetchColumn();
        if (!$foundBg) {
            $errors[] = __('err_required_fields');
        } else {
            $bloodGroupId = (int) $foundBg;
        }
    }

    // Optional FNS validations
    $fnsExamDate = null;
    if ($form['fns_exam_date'] !== '') {
        if (!isValidDateYmd($form['fns_exam_date']) || $form['fns_exam_date'] > date('Y-m-d')) {
            $errors[] = $lang === 'ar' ? 'تاريخ فحص FNS غير صالح.' : 'La date de l\'examen FNS est invalide.';
        } else {
            $fnsExamDate = $form['fns_exam_date'];
        }
    }

    $fnsHb = null;
    if ($form['fns_hemoglobin'] !== '') {
        $hb = str_replace(',', '.', $form['fns_hemoglobin']);
        if (!is_numeric($hb) || (float) $hb < 3 || (float) $hb > 25) {
            $errors[] = $lang === 'ar' ? 'قيمة الهيموغلوبين غير صالحة.' : 'Valeur d\'hémoglobine invalide.';
        } else {
            $fnsHb = number_format((float) $hb, 2, '.', '');
        }
    }

    $fnsWbc = null;
    if ($form['fns_wbc'] !== '') {
        $wbc = str_replace(',', '.', $form['fns_wbc']);
        if (!is_numeric($wbc) || (float) $wbc < 0 || (float) $wbc > 200000) {
            $errors[] = $lang === 'ar' ? 'قيمة الكريات البيضاء غير صالحة.' : 'Valeur des globules blancs invalide.';
        } else {
            $fnsWbc = number_format((float) $wbc, 2, '.', '');
        }
    }

    $fnsPlatelets = null;
    if ($form['fns_platelets'] !== '') {
        if (!ctype_digit($form['fns_platelets']) || (int) $form['fns_platelets'] > 2000000) {
            $errors[] = $lang === 'ar' ? 'قيمة الصفائح الدموية غير صالحة.' : 'Valeur des plaquettes invalide.';
        } else {
            $fnsPlatelets = (int) $form['fns_platelets'];
        }
    }

    if (strlen($password) < 8) {
        $errors[] = __('err_password_length');
    } elseif ($password !== $passwordConfirm) {
        $errors[] = __('err_password_mismatch');
    }

    if ($form['privacy_consent'] !== '1') {
        $errors[] = __('err_consent_required');
    }

    // Duplicate check (users email OR donors email/phone)
    if (empty($errors)) {
        $dupStmt = $pdo->prepare(
            'SELECT 1 FROM users WHERE email = :email
             UNION ALL
             SELECT 1 FROM donors WHERE email = :demail OR phone = :phone
             LIMIT 1'
        );
        $dupStmt->execute([
            ':email' => $form['email'],
            ':demail' => $form['email'],
            ':phone' => $form['phone'],
        ]);
        if ($dupStmt->fetchColumn()) {
            $errors[] = __('err_duplicate_donor');
        }
    }

    // Handle optional FNS file upload only after all field checks pass
    $fnsUpload = ['ok' => true, 'uploaded' => false];
    if (empty($errors) && isset($_FILES['fns_report'])) {
        $fnsUpload = handleFnsUpload($_FILES['fns_report'], $lang);
        if (!$fnsUpload['ok']) {
            $errors[] = $fnsUpload['error'];
        }
    }

    if (empty($errors)) {
        $storedFnsFile = $fnsUpload['uploaded'] ? $fnsUpload['stored_name'] : null;
        $origFnsName = $fnsUpload['uploaded'] ? $fnsUpload['original_name'] : null;

        $medicalQuestionnaire = json_encode([
            'weight_over_50kg' => $form['q_weight_50'] === '1',
            'recent_surgery_or_tattoo' => $form['q_recent_surgery'] === '1',
            'recent_infection_or_fever' => $form['q_recent_infection'] === '1',
            'pregnancy_or_recent_birth' => $form['q_pregnancy'] === '1',
            'notes' => $form['additional_medical_notes'],
        ], JSON_UNESCAPED_UNICODE);

        try {
            $pdo->beginTransaction();

            $passwordHash = password_hash($password, PASSWORD_BCRYPT);
            $uStmt = $pdo->prepare(
                'INSERT INTO users (email, password_hash, role, full_name, phone, preferred_lang, is_active)
                 VALUES (:email, :hash, :role, :name, :phone, :lang, 1)'
            );
            $uStmt->execute([
                ':email' => $form['email'],
                ':hash' => $passwordHash,
                ':role' => 'donor',
                ':name' => $form['full_name'],
                ':phone' => $form['phone'],
                ':lang' => $lang,
            ]);
            $newUserId = (int) $pdo->lastInsertId();

            $donorRef = generateUniqueReference($pdo, 'donors', 'donor_reference', 'BLD-BR');
            $wilayaLabel = preg_replace('/^\d+\s*-\s*/', '', $wilayas[$form['wilaya_code']]['fr']) ?? 'Bouira';

            $dStmt = $pdo->prepare(
                'INSERT INTO donors (
                    user_id, donor_reference, full_name, date_of_birth, gender, phone, email,
                    blood_group_id, wilaya_code, wilaya, municipality, address, has_donated_before,
                    previous_donation_date, medications, chronic_diseases, medical_history, additional_medical_info,
                    fns_performed, fns_exam_date, fns_hemoglobin, fns_wbc, fns_platelets,
                    fns_results_summary, fns_report_path, fns_report_original_name, fns_verification_status,
                    is_available, medical_eligibility_status, privacy_consent, privacy_consent_at, is_demo_data
                 ) VALUES (
                    :user_id, :ref, :name, :dob, :gender, :phone, :email,
                    :bg_id, :w_code, :wilaya, :muni, :addr, :has_donated,
                    :prev_date, :meds, :chronic, :history, :add_med,
                    :fns_perf, :fns_date, :fns_hb, :fns_wbc, :fns_plt,
                    :fns_sum, :fns_path, :fns_orig, :fns_status,
                    :avail, :elig, 1, NOW(), 0
                 )'
            );
            $dStmt->execute([
                ':user_id' => $newUserId,
                ':ref' => $donorRef,
                ':name' => $form['full_name'],
                ':dob' => $form['date_of_birth'],
                ':gender' => $form['gender'],
                ':phone' => $form['phone'],
                ':email' => $form['email'],
                ':bg_id' => $bloodGroupId,
                ':w_code' => $form['wilaya_code'],
                ':wilaya' => $wilayaLabel,
                ':muni' => $form['municipality'],
                ':addr' => $form['address'],
                ':has_donated' => (int) $form['has_donated_before'],
                ':prev_date' => $form['previous_donation_date'] !== '' ? $form['previous_donation_date'] : null,
                ':meds' => $form['medications'] !== '' ? $form['medications'] : null,
                ':chronic' => $form['chronic_diseases'] !== '' ? $form['chronic_diseases'] : null,
                ':history' => $form['medical_history'] !== '' ? $form['medical_history'] : null,
                ':add_med' => $medicalQuestionnaire,
                ':fns_perf' => (int) $form['fns_performed'],
                ':fns_date' => $fnsExamDate,
                ':fns_hb' => $fnsHb,
                ':fns_wbc' => $fnsWbc,
                ':fns_plt' => $fnsPlatelets,
                ':fns_sum' => $form['fns_results_summary'] !== '' ? $form['fns_results_summary'] : null,
                ':fns_path' => $storedFnsFile,
                ':fns_orig' => $origFnsName,
                ':fns_status' => 'pending',
                ':avail' => (int) $form['is_available'],
                ':elig' => 'pending_staff_assessment',
            ]);
            $newDonorId = (int) $pdo->lastInsertId();

            logActivity(
                $pdo,
                'DONOR_REGISTERED',
                'Nouveau donneur inscrit : ' . $donorRef . ' (aptitude médicale & FNS en attente de validation CTS).',
                'donors',
                $newDonorId,
                $newUserId,
                'donor'
            );

            $pdo->commit();

            loginUserSession([
                'id' => $newUserId,
                'role' => 'donor',
                'preferred_lang' => $lang,
            ]);

            setFlash('success', __('register_success', ['ref' => $donorRef]));
            redirectTo('dashboard/index.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($storedFnsFile !== null && file_exists(ROOT_PATH . '/uploads/fns/' . $storedFnsFile)) {
                @unlink(ROOT_PATH . '/uploads/fns/' . $storedFnsFile);
            }
            error_log('Donor registration error: ' . $e->getMessage());
            $errors[] = __('err_server');
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<main id="mainContent">
  <section class="page-banner">
    <div class="container">
      <h1><?= e(__('register_title')) ?></h1>
      <p><?= e(__('register_subtitle')) ?></p>
    </div>
  </section>

  <section class="container" style="max-width: 980px;">
    <div class="alert alert-warning" role="note">
      <span>⚕ <?= e(__('medical_disclaimer_box')) ?></span>
    </div>

    <?php if (!empty($errors)): ?>
      <div class="alert alert-error" role="alert">
        <div>
          <?php foreach ($errors as $err): ?>
            <div>• <?= e($err) ?></div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="card">
      <form id="donorRegisterForm" method="POST" action="<?= e(baseUrl('donors/register.php')) ?>" enctype="multipart/form-data" novalidate>
        <?= csrfField() ?>

        <h2 class="form-section-title" style="margin-top:0;">
          <?= $lang === 'ar' ? '1. المعلومات الشخصية والاتصال' : '1. Identité & Coordonnées' ?>
        </h2>
        <p class="form-section-desc">
          <?= $lang === 'ar'
            ? 'الحقول الموسومة بـ (*) إلزامية؛ الحقول الأخرى اختيارية.'
            : 'Les champs marqués (*) sont obligatoires ; les autres champs sont optionnels.' ?>
        </p>

        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="full_name"><?= e(__('field_full_name')) ?> <span class="req">*</span></label>
            <input class="form-control" type="text" id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" data-required required>
            <span class="field-error"></span>
          </div>

          <div class="form-group">
            <label class="form-label" for="date_of_birth"><?= e(__('field_dob')) ?> <span class="req">*</span></label>
            <input class="form-control" type="date" id="date_of_birth" name="date_of_birth" value="<?= e($form['date_of_birth']) ?>" data-required required>
            <span class="field-error"></span>
          </div>

          <div class="form-group">
            <label class="form-label" for="gender"><?= e(__('field_gender')) ?> <span class="req">*</span></label>
            <select class="form-select" id="gender" name="gender" data-required required>
              <option value=""><?= e(__('select_option')) ?></option>
              <option value="male" <?= $form['gender'] === 'male' ? 'selected' : '' ?>><?= e(__('gender_male')) ?></option>
              <option value="female" <?= $form['gender'] === 'female' ? 'selected' : '' ?>><?= e(__('gender_female')) ?></option>
            </select>
            <span class="field-error"></span>
          </div>

          <div class="form-group">
            <label class="form-label" for="blood_group_id">
              <?= e(__('field_blood_group_if_known')) ?> <span class="opt"><?= e(__('optional_tag')) ?></span>
            </label>
            <select class="form-select" id="blood_group_id" name="blood_group_id">
              <option value=""><?= e(__('blood_group_unknown')) ?></option>
              <?php foreach ($bloodGroups as $bg): ?>
                <option value="<?= (int) $bg['id'] ?>" <?= $form['blood_group_id'] === (string) $bg['id'] ? 'selected' : '' ?>>
                  <?= e($bg['code'] . ' — ' . ($lang === 'ar' ? $bg['label_ar'] : $bg['label_fr'])) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <span class="field-error"></span>
          </div>

          <div class="form-group">
            <label class="form-label" for="phone"><?= e(__('field_phone')) ?> <span class="req">*</span></label>
            <input class="form-control" type="tel" id="phone" name="phone" placeholder="0551234567" value="<?= e($form['phone']) ?>" data-required required>
            <span class="field-error"></span>
          </div>

          <div class="form-group">
            <label class="form-label" for="email"><?= e(__('field_email')) ?> <span class="req">*</span></label>
            <input class="form-control" type="email" id="email" name="email" value="<?= e($form['email']) ?>" data-required required>
            <span class="field-error"></span>
          </div>

          <div class="form-group">
            <label class="form-label" for="wilaya_code"><?= e(__('field_wilaya')) ?> <span class="req">*</span></label>
            <select class="form-select" id="wilaya_code" name="wilaya_code" data-required required>
              <?php foreach ($wilayas as $code => $labels): $codeStr = sprintf('%02d', (int) $code); ?>
                <option value="<?= e($codeStr) ?>" <?= $form['wilaya_code'] === $codeStr ? 'selected' : '' ?>>
                  <?= e($lang === 'ar' ? $labels['ar'] : $labels['fr']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <span class="field-error"></span>
          </div>

          <div class="form-group">
            <label class="form-label" for="municipality"><?= e(__('field_municipality')) ?> <span class="req">*</span></label>
            <input class="form-control" type="text" id="municipality" name="municipality" list="bouiraMunicipalitiesList" value="<?= e($form['municipality']) ?>" data-required required>
            <datalist id="bouiraMunicipalitiesList">
              <?php foreach ($bouiraMunicipalities as $m): ?>
                <option value="<?= e($lang === 'ar' ? $m['ar'] : $m['fr']) ?>"></option>
              <?php endforeach; ?>
            </datalist>
            <span class="field-error"></span>
          </div>

          <div class="form-group full-width">
            <label class="form-label" for="address"><?= e(__('field_address')) ?> <span class="req">*</span></label>
            <input class="form-control" type="text" id="address" name="address" value="<?= e($form['address']) ?>" data-required required>
            <span class="field-error"></span>
          </div>
        </div>

        <!-- 2. Medical History & Questionnaire -->
        <div class="form-section-box">
          <h2 class="form-section-title">2. <?= e(__('medical_section_title')) ?></h2>
          <p class="form-section-desc"><?= e(__('medical_section_desc')) ?></p>

          <div class="form-grid">
            <div class="form-group">
              <label class="form-label" for="has_donated_before"><?= e(__('field_has_donated_before')) ?> <span class="req">*</span></label>
              <select class="form-select" id="has_donated_before" name="has_donated_before">
                <option value="0" <?= $form['has_donated_before'] === '0' ? 'selected' : '' ?>><?= e(__('no_label')) ?></option>
                <option value="1" <?= $form['has_donated_before'] === '1' ? 'selected' : '' ?>><?= e(__('yes_label')) ?></option>
              </select>
            </div>

            <div class="form-group">
              <label class="form-label" for="previous_donation_date"><?= e(__('field_prev_donation')) ?> <span class="opt"><?= e(__('optional_tag')) ?></span></label>
              <input class="form-control" type="date" id="previous_donation_date" name="previous_donation_date" max="<?= date('Y-m-d') ?>" value="<?= e($form['previous_donation_date']) ?>">
              <span class="field-error"></span>
            </div>

            <div class="form-group full-width">
              <label class="form-label" for="medications"><?= e(__('field_medications')) ?></label>
              <textarea class="form-control" id="medications" name="medications" rows="2" placeholder="<?= e(__('field_medications_ph')) ?>"><?= e($form['medications']) ?></textarea>
            </div>

            <div class="form-group full-width">
              <label class="form-label" for="chronic_diseases"><?= e(__('field_chronic_diseases')) ?></label>
              <textarea class="form-control" id="chronic_diseases" name="chronic_diseases" rows="2" placeholder="<?= e(__('field_chronic_ph')) ?>"><?= e($form['chronic_diseases']) ?></textarea>
            </div>

            <div class="form-group full-width">
              <label class="form-label" for="medical_history"><?= e(__('field_medical_history')) ?></label>
              <textarea class="form-control" id="medical_history" name="medical_history" rows="2" placeholder="<?= e(__('field_medical_history_ph')) ?>"><?= e($form['medical_history']) ?></textarea>
            </div>

            <div class="form-group full-width" style="background:var(--hm-pink-soft);padding:1rem;border-radius:14px;border:1px solid var(--hm-border);gap:0.65rem;">
              <strong style="color:var(--hm-burgundy);font-size:0.9rem;">
                <?= $lang === 'ar' ? 'استبيان التقييم الأولي للطاقم الطبي:' : 'Questions complémentaires de l\'équipe médicale :' ?>
              </strong>
              <label class="checkbox-row">
                <input type="checkbox" name="q_weight_50" value="1" <?= $form['q_weight_50'] === '1' ? 'checked' : '' ?>>
                <span><?= e(__('q_weight_50')) ?></span>
              </label>
              <label class="checkbox-row">
                <input type="checkbox" name="q_recent_surgery" value="1" <?= $form['q_recent_surgery'] === '1' ? 'checked' : '' ?>>
                <span><?= e(__('q_recent_surgery')) ?></span>
              </label>
              <label class="checkbox-row">
                <input type="checkbox" name="q_recent_infection" value="1" <?= $form['q_recent_infection'] === '1' ? 'checked' : '' ?>>
                <span><?= e(__('q_recent_infection')) ?></span>
              </label>
              <label class="checkbox-row">
                <input type="checkbox" name="q_pregnancy" value="1" <?= $form['q_pregnancy'] === '1' ? 'checked' : '' ?>>
                <span><?= e(__('q_pregnancy')) ?></span>
              </label>
            </div>

            <div class="form-group full-width">
              <label class="form-label" for="additional_medical_notes"><?= e(__('field_additional_notes')) ?></label>
              <input class="form-control" type="text" id="additional_medical_notes" name="additional_medical_notes" value="<?= e($form['additional_medical_notes']) ?>">
            </div>
          </div>
        </div>

        <!-- 3. FNS Examination Section -->
        <div class="form-section-box">
          <h2 class="form-section-title">3. <?= e(__('fns_form_title')) ?></h2>
          <p class="form-section-desc cms-prose"><?= e($fnsExplanation) ?></p>

          <div class="form-grid">
            <div class="form-group">
              <label class="form-label" for="fns_performed"><?= e(__('field_fns_performed')) ?> <span class="req">*</span></label>
              <select class="form-select" id="fns_performed" name="fns_performed">
                <option value="0" <?= $form['fns_performed'] === '0' ? 'selected' : '' ?>><?= e(__('no_label')) ?></option>
                <option value="1" <?= $form['fns_performed'] === '1' ? 'selected' : '' ?>><?= e(__('yes_label')) ?></option>
              </select>
            </div>

            <div class="form-group">
              <label class="form-label" for="fns_exam_date"><?= e(__('field_fns_date')) ?> <span class="opt"><?= e(__('optional_tag')) ?></span></label>
              <input class="form-control" type="date" id="fns_exam_date" name="fns_exam_date" max="<?= date('Y-m-d') ?>" value="<?= e($form['fns_exam_date']) ?>">
            </div>

            <div class="form-group">
              <label class="form-label" for="fns_hemoglobin"><?= e(__('field_fns_hb')) ?> <span class="opt"><?= e(__('optional_tag')) ?></span></label>
              <input class="form-control" type="number" step="0.1" min="3" max="25" id="fns_hemoglobin" name="fns_hemoglobin" placeholder="13.5" value="<?= e($form['fns_hemoglobin']) ?>">
            </div>

            <div class="form-group">
              <label class="form-label" for="fns_wbc"><?= e(__('field_fns_wbc')) ?> <span class="opt"><?= e(__('optional_tag')) ?></span></label>
              <input class="form-control" type="number" step="10" min="0" max="200000" id="fns_wbc" name="fns_wbc" placeholder="6500" value="<?= e($form['fns_wbc']) ?>">
            </div>

            <div class="form-group">
              <label class="form-label" for="fns_platelets"><?= e(__('field_fns_platelets')) ?> <span class="opt"><?= e(__('optional_tag')) ?></span></label>
              <input class="form-control" type="number" min="0" max="2000000" id="fns_platelets" name="fns_platelets" placeholder="240000" value="<?= e($form['fns_platelets']) ?>">
            </div>

            <div class="form-group">
              <label class="form-label" for="fns_report"><?= e(__('field_fns_file')) ?> <span class="opt"><?= e(__('optional_tag')) ?></span></label>
              <input class="form-control" type="file" id="fns_report" name="fns_report" accept=".pdf,.jpg,.jpeg,.png">
            </div>

            <div class="form-group full-width">
              <label class="form-label" for="fns_results_summary"><?= e(__('field_fns_summary')) ?></label>
              <textarea class="form-control" id="fns_results_summary" name="fns_results_summary" rows="2"><?= e($form['fns_results_summary']) ?></textarea>
            </div>
          </div>

          <div class="alert alert-info" style="margin-top:0.85rem;margin-bottom:0;">
            <span>
              <strong><?= e(__('fns_status_label')) ?> :</strong>
              <span class="badge badge-warning"><?= e(__('fns_status_pending')) ?></span>
            </span>
          </div>
        </div>

        <!-- 4. Account Security & Consent -->
        <div class="form-section-box">
          <h2 class="form-section-title">
            <?= $lang === 'ar' ? '4. تأمين الحساب والموافقة' : '4. Sécurité du Compte & Consentement' ?>
          </h2>

          <div class="form-grid">
            <div class="form-group">
              <label class="form-label" for="is_available"><?= e(__('field_availability')) ?></label>
              <select class="form-select" id="is_available" name="is_available">
                <option value="1" <?= $form['is_available'] === '1' ? 'selected' : '' ?>><?= e(__('avail_yes')) ?></option>
                <option value="0" <?= $form['is_available'] === '0' ? 'selected' : '' ?>><?= e(__('avail_no')) ?></option>
              </select>
            </div>

            <div></div>

            <div class="form-group">
              <label class="form-label" for="password"><?= e(__('field_password')) ?> <span class="req">*</span></label>
              <input class="form-control" type="password" id="password" name="password" minlength="8" data-required required autocomplete="new-password">
              <span class="field-error"></span>
            </div>

            <div class="form-group">
              <label class="form-label" for="password_confirm"><?= e(__('field_password_confirm')) ?> <span class="req">*</span></label>
              <input class="form-control" type="password" id="password_confirm" name="password_confirm" minlength="8" data-required required autocomplete="new-password">
              <span class="field-error"></span>
            </div>

            <div class="form-group full-width">
              <label class="checkbox-row">
                <input type="checkbox" id="privacy_consent" name="privacy_consent" value="1" <?= $form['privacy_consent'] === '1' ? 'checked' : '' ?> required>
                <span><?= e(__('field_consent')) ?> <span class="req">*</span></span>
              </label>
              <span class="field-error"></span>
            </div>
          </div>
        </div>

        <div style="margin-top:1.5rem;">
          <button type="submit" class="btn btn-primary btn-lg"><?= e(__('btn_register_submit')) ?></button>
        </div>
      </form>
    </div>
  </section>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
