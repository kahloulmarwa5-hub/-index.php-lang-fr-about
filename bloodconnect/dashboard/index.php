<?php
/**
 * Donor Personal Portal Dashboard (Role-Protected)
 * Allows donors to view medical status, FNS verification status, appointments, donation history,
 * and edit their contact, availability, medical info, and FNS details (always reviewed by medical staff).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$user = requireAuth($pdo);

if (isStaffRole($user['role'])) {
    redirectTo('admin/index.php');
}

$lang = currentLang();
$activeNav = 'dashboard';
$pageTitle = __('nav_dashboard');

$bloodGroups = $pdo->query('SELECT id, code, label_fr, label_ar FROM blood_groups ORDER BY sort_order ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($user['donor_id'])) {
    requireValidCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_availability') {
        $newAvail = isset($_POST['is_available']) && $_POST['is_available'] === '1' ? 1 : 0;
        $upd = $pdo->prepare('UPDATE donors SET is_available = :avail WHERE id = :id AND user_id = :uid');
        $upd->execute([
            ':avail' => $newAvail,
            ':id' => (int) $user['donor_id'],
            ':uid' => (int) $user['id'],
        ]);
        logActivity($pdo, 'DONOR_AVAILABILITY_UPDATED', 'Disponibilité modifiée par le donneur.', 'donors', (int) $user['donor_id']);
        setFlash('success', $lang === 'ar' ? 'تم تحديث حالة الجاهزية بنجاح.' : 'Votre disponibilité a été mise à jour.');
        redirectTo('dashboard/index.php');
    } elseif ($action === 'update_medical_profile') {
        $phone = normalizeAlgerianPhone(cleanStr($_POST['phone'] ?? '', 30));
        $municipality = cleanStr($_POST['municipality'] ?? '', 120);
        $address = cleanStr($_POST['address'] ?? '', 255);
        $bgStr = cleanStr($_POST['blood_group_id'] ?? '', 5);
        $hasDonated = isset($_POST['has_donated_before']) && $_POST['has_donated_before'] === '1' ? 1 : 0;
        $prevDate = cleanStr($_POST['previous_donation_date'] ?? '', 20);
        $medications = cleanStr($_POST['medications'] ?? '', 1000);
        $chronic = cleanStr($_POST['chronic_diseases'] ?? '', 1000);
        $history = cleanStr($_POST['medical_history'] ?? '', 1500);
        $addNotes = cleanStr($_POST['additional_medical_notes'] ?? '', 1000);
        $fnsPerf = isset($_POST['fns_performed']) && $_POST['fns_performed'] === '1' ? 1 : 0;
        $fnsDate = cleanStr($_POST['fns_exam_date'] ?? '', 20);
        $fnsHbStr = cleanStr($_POST['fns_hemoglobin'] ?? '', 10);
        $fnsWbcStr = cleanStr($_POST['fns_wbc'] ?? '', 12);
        $fnsPltStr = cleanStr($_POST['fns_platelets'] ?? '', 12);
        $fnsSummary = cleanStr($_POST['fns_results_summary'] ?? '', 1000);

        $errors = [];
        if ($phone === '' || !isValidAlgerianPhone($phone)) {
            $errors[] = __('err_invalid_phone');
        }
        if ($municipality === '' || $address === '') {
            $errors[] = __('err_required_fields');
        }
        if ($prevDate !== '' && (!isValidDateYmd($prevDate) || $prevDate > date('Y-m-d'))) {
            $errors[] = $lang === 'ar' ? 'تاريخ التبرع السابق غير صالح.' : 'La date du dernier don est invalide.';
        }
        if ($fnsDate !== '' && (!isValidDateYmd($fnsDate) || $fnsDate > date('Y-m-d'))) {
            $errors[] = $lang === 'ar' ? 'تاريخ فحص FNS غير صالح.' : 'La date de l\'examen FNS est invalide.';
        }

        $bloodGroupId = null;
        if ($bgStr !== '') {
            $bgStmt = $pdo->prepare('SELECT id FROM blood_groups WHERE id = :id LIMIT 1');
            $bgStmt->execute([':id' => (int) $bgStr]);
            $foundBg = $bgStmt->fetchColumn();
            if (!$foundBg) {
                $errors[] = __('err_required_fields');
            } else {
                $bloodGroupId = (int) $foundBg;
            }
        }

        $fnsHb = null;
        if ($fnsHbStr !== '') {
            $hb = str_replace(',', '.', $fnsHbStr);
            if (!is_numeric($hb) || (float) $hb < 3 || (float) $hb > 25) {
                $errors[] = $lang === 'ar' ? 'قيمة الهيموغلوبين غير صالحة.' : 'Valeur d\'hémoglobine invalide.';
            } else {
                $fnsHb = number_format((float) $hb, 2, '.', '');
            }
        }
        $fnsWbc = null;
        if ($fnsWbcStr !== '') {
            $wbc = str_replace(',', '.', $fnsWbcStr);
            if (!is_numeric($wbc) || (float) $wbc < 0 || (float) $wbc > 200000) {
                $errors[] = $lang === 'ar' ? 'قيمة الكريات البيضاء غير صالحة.' : 'Valeur des globules blancs invalide.';
            } else {
                $fnsWbc = number_format((float) $wbc, 2, '.', '');
            }
        }
        $fnsPlt = null;
        if ($fnsPltStr !== '') {
            if (!ctype_digit($fnsPltStr) || (int) $fnsPltStr > 2000000) {
                $errors[] = $lang === 'ar' ? 'قيمة الصفائح الدموية غير صالحة.' : 'Valeur des plaquettes invalide.';
            } else {
                $fnsPlt = (int) $fnsPltStr;
            }
        }

        // Check phone uniqueness against other donors
        $pDup = $pdo->prepare('SELECT 1 FROM donors WHERE phone = :p AND id != :id LIMIT 1');
        $pDup->execute([':p' => $phone, ':id' => (int) $user['donor_id']]);
        if ($pDup->fetchColumn()) {
            $errors[] = __('err_duplicate_donor');
        }

        $fnsUpload = ['ok' => true, 'uploaded' => false];
        if (empty($errors) && isset($_FILES['fns_report'])) {
            $fnsUpload = handleFnsUpload($_FILES['fns_report'], $lang);
            if (!$fnsUpload['ok']) {
                $errors[] = $fnsUpload['error'];
            }
        }

        if (!empty($errors)) {
            setFlash('error', implode(' ', $errors));
            redirectTo('dashboard/index.php');
        }

        $questionnaire = json_encode([
            'weight_over_50kg' => isset($_POST['q_weight_50']) && $_POST['q_weight_50'] === '1',
            'recent_surgery_or_tattoo' => isset($_POST['q_recent_surgery']) && $_POST['q_recent_surgery'] === '1',
            'recent_infection_or_fever' => isset($_POST['q_recent_infection']) && $_POST['q_recent_infection'] === '1',
            'pregnancy_or_recent_birth' => isset($_POST['q_pregnancy']) && $_POST['q_pregnancy'] === '1',
            'notes' => $addNotes,
        ], JSON_UNESCAPED_UNICODE);

        $curStmt = $pdo->prepare('SELECT fns_report_path, fns_report_original_name FROM donors WHERE id = :id AND user_id = :uid LIMIT 1');
        $curStmt->execute([':id' => (int) $user['donor_id'], ':uid' => (int) $user['id']]);
        $curDonor = $curStmt->fetch();

        $reportPath = $fnsUpload['uploaded'] ? $fnsUpload['stored_name'] : ($curDonor['fns_report_path'] ?? null);
        $reportOrig = $fnsUpload['uploaded'] ? $fnsUpload['original_name'] : ($curDonor['fns_report_original_name'] ?? null);

        // Updating medical or FNS details always puts medical review & FNS verification back to pending staff verification
        $upd = $pdo->prepare(
            'UPDATE donors
             SET phone = :phone,
                 municipality = :muni,
                 address = :addr,
                 blood_group_id = :bg_id,
                 has_donated_before = :has_don,
                 previous_donation_date = :prev_date,
                 medications = :meds,
                 chronic_diseases = :chronic,
                 medical_history = :history,
                 additional_medical_info = :add_med,
                 fns_performed = :fns_perf,
                 fns_exam_date = :fns_date,
                 fns_hemoglobin = :fns_hb,
                 fns_wbc = :fns_wbc,
                 fns_platelets = :fns_plt,
                 fns_results_summary = :fns_sum,
                 fns_report_path = :fns_path,
                 fns_report_original_name = :fns_orig,
                 fns_verification_status = :fns_st,
                 medical_eligibility_status = :elig_st
             WHERE id = :id AND user_id = :uid'
        );
        $upd->execute([
            ':phone' => $phone,
            ':muni' => $municipality,
            ':addr' => $address,
            ':bg_id' => $bloodGroupId,
            ':has_don' => $hasDonated,
            ':prev_date' => $prevDate !== '' ? $prevDate : null,
            ':meds' => $medications !== '' ? $medications : null,
            ':chronic' => $chronic !== '' ? $chronic : null,
            ':history' => $history !== '' ? $history : null,
            ':add_med' => $questionnaire,
            ':fns_perf' => $fnsPerf,
            ':fns_date' => $fnsDate !== '' ? $fnsDate : null,
            ':fns_hb' => $fnsHb,
            ':fns_wbc' => $fnsWbc,
            ':fns_plt' => $fnsPlt,
            ':fns_sum' => $fnsSummary !== '' ? $fnsSummary : null,
            ':fns_path' => $reportPath,
            ':fns_orig' => $reportOrig,
            ':fns_st' => 'pending',
            ':elig_st' => 'pending_staff_assessment',
            ':id' => (int) $user['donor_id'],
            ':uid' => (int) $user['id'],
        ]);

        $pdo->prepare('UPDATE users SET phone = :p WHERE id = :uid')->execute([':p' => $phone, ':uid' => (int) $user['id']]);
        logActivity($pdo, 'DONOR_PROFILE_UPDATED', 'Dossier médical / FNS mis à jour par le donneur (révision staff requise).', 'donors', (int) $user['donor_id']);
        setFlash('success', $lang === 'ar'
            ? 'تم تحديث ملفك الطبي ونتائج FNS. سيقوم الطاقم الطبي بمراجعتها.'
            : 'Dossier médical et bilan FNS mis à jour. Une révision par le personnel médical est requise.');
        redirectTo('dashboard/index.php');
    }
}

$stmt = $pdo->prepare(
    'SELECT d.*, bg.code AS blood_code, bg.label_fr, bg.label_ar
     FROM donors d
     LEFT JOIN blood_groups bg ON bg.id = d.blood_group_id
     WHERE d.user_id = :uid LIMIT 1'
);
$stmt->execute([':uid' => (int) $user['id']]);
$donor = $stmt->fetch();

$qData = [];
if ($donor && !empty($donor['additional_medical_info'])) {
    $decoded = json_decode((string) $donor['additional_medical_info'], true);
    if (is_array($decoded)) {
        $qData = $decoded;
    }
}

$appts = [];
$donations = [];
if ($donor) {
    $aStmt = $pdo->prepare(
        'SELECT * FROM appointments WHERE donor_id = :did ORDER BY appointment_date DESC, created_at DESC LIMIT 10'
    );
    $aStmt->execute([':did' => (int) $donor['id']]);
    $appts = $aStmt->fetchAll();

    $dStmt = $pdo->prepare(
        'SELECT dn.*, bg.code AS blood_code, u.full_name AS staff_name
         FROM donations dn
         INNER JOIN blood_groups bg ON bg.id = dn.blood_group_id
         INNER JOIN administrators a ON a.id = dn.recorded_by_admin_id
         INNER JOIN users u ON u.id = a.user_id
         WHERE dn.donor_id = :did
         ORDER BY dn.donation_date DESC LIMIT 5'
    );
    $dStmt->execute([':did' => (int) $donor['id']]);
    $donations = $dStmt->fetchAll();
}

require_once __DIR__ . '/../includes/header.php';
?>
<main id="mainContent">
  <section class="page-banner">
    <div class="container">
      <h1><?= e(__('nav_dashboard')) ?> — <?= e($user['full_name']) ?></h1>
      <p><?= e(__('hospital_name')) ?></p>
    </div>
  </section>

  <section class="container">
    <?php if ($donor): ?>
      <div class="grid-4" style="margin-bottom:1.5rem;">
        <div class="card">
          <span class="stat-label"><?= e(__('col_donor_ref')) ?></span>
          <div style="font-size:1.25rem;font-weight:800;color:var(--hm-burgundy);margin-top:0.25rem;"><?= e($donor['donor_reference']) ?></div>
          <div style="margin-top:0.6rem;display:flex;gap:0.35rem;flex-wrap:wrap;">
            <span class="badge badge-neutral"><?= e($donor['blood_code'] ?: ($lang === 'ar' ? 'غير محدد' : 'Non connu')) ?></span>
            <span class="badge <?= $donor['medical_eligibility_status'] === 'cleared_by_staff' ? 'badge-optimal' : 'badge-warning' ?>">
              <?= e(translateStatus($donor['medical_eligibility_status'])) ?>
            </span>
          </div>
        </div>

        <div class="card">
          <span class="stat-label"><?= e(__('fns_status_label')) ?></span>
          <div style="margin-top:0.6rem;">
            <span class="badge <?= e(fnsStatusBadgeClass((string) $donor['fns_verification_status'])) ?>">
              <?= e(fnsStatusLabel((string) $donor['fns_verification_status'])) ?>
            </span>
          </div>
          <small style="color:var(--hm-text-muted);display:block;margin-top:0.5rem;">
            <?= $donor['fns_exam_date'] ? e($donor['fns_exam_date']) : ($lang === 'ar' ? 'لم يُسجل تاريخ' : 'Date non renseignée') ?>
          </small>
        </div>

        <div class="card">
          <span class="stat-label"><?= e(__('stat_completed_donations')) ?></span>
          <div class="stat-value" style="margin-top:0.25rem;"><?= (int) $donor['total_donations'] ?></div>
          <small style="color:var(--hm-text-muted);">
            <?= $lang === 'ar' ? 'آخر تبرع:' : 'Dernier don :' ?>
            <?= e($donor['previous_donation_date'] ?: ($lang === 'ar' ? 'غير مسجل' : 'Non renseigné')) ?>
          </small>
        </div>

        <div class="card">
          <span class="stat-label"><?= e(__('field_availability')) ?></span>
          <form method="POST" action="<?= e(baseUrl('dashboard/index.php')) ?>" style="margin-top:0.65rem;">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="toggle_availability">
            <select name="is_available" class="form-select" style="margin-bottom:0.65rem;">
              <option value="1" <?= (int) $donor['is_available'] === 1 ? 'selected' : '' ?>><?= e(__('avail_yes')) ?></option>
              <option value="0" <?= (int) $donor['is_available'] === 0 ? 'selected' : '' ?>><?= e(__('avail_no')) ?></option>
            </select>
            <button type="submit" class="btn btn-primary btn-sm"><?= e(__('btn_update')) ?></button>
          </form>
        </div>
      </div>

      <div class="alert alert-info">
        <span>⚕ <?= e(__('medical_disclaimer_box')) ?></span>
      </div>

      <!-- Editable Medical & FNS Profile -->
      <div class="card" style="margin-bottom:1.5rem;">
        <h2 style="margin-top:0;color:var(--hm-burgundy);font-size:1.2rem;"><?= e(__('btn_update_profile')) ?></h2>
        <form method="POST" action="<?= e(baseUrl('dashboard/index.php')) ?>" enctype="multipart/form-data">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="update_medical_profile">

          <div class="form-grid">
            <div class="form-group">
              <label class="form-label" for="phone"><?= e(__('field_phone')) ?> <span class="req">*</span></label>
              <input class="form-control" type="tel" id="phone" name="phone" value="<?= e($donor['phone']) ?>" required>
            </div>
            <div class="form-group">
              <label class="form-label" for="blood_group_id"><?= e(__('field_blood_group_if_known')) ?></label>
              <select class="form-select" id="blood_group_id" name="blood_group_id">
                <option value=""><?= e(__('blood_group_unknown')) ?></option>
                <?php foreach ($bloodGroups as $bg): ?>
                  <option value="<?= (int) $bg['id'] ?>" <?= (int) ($donor['blood_group_id'] ?? 0) === (int) $bg['id'] ? 'selected' : '' ?>>
                    <?= e($bg['code']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label" for="municipality"><?= e(__('field_municipality')) ?> <span class="req">*</span></label>
              <input class="form-control" type="text" id="municipality" name="municipality" value="<?= e($donor['municipality']) ?>" required>
            </div>
            <div class="form-group">
              <label class="form-label" for="address"><?= e(__('field_address')) ?> <span class="req">*</span></label>
              <input class="form-control" type="text" id="address" name="address" value="<?= e($donor['address']) ?>" required>
            </div>
            <div class="form-group">
              <label class="form-label" for="has_donated_before"><?= e(__('field_has_donated_before')) ?></label>
              <select class="form-select" id="has_donated_before" name="has_donated_before">
                <option value="0" <?= (int) ($donor['has_donated_before'] ?? 0) === 0 ? 'selected' : '' ?>><?= e(__('no_label')) ?></option>
                <option value="1" <?= (int) ($donor['has_donated_before'] ?? 0) === 1 ? 'selected' : '' ?>><?= e(__('yes_label')) ?></option>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label" for="previous_donation_date"><?= e(__('field_prev_donation')) ?></label>
              <input class="form-control" type="date" id="previous_donation_date" name="previous_donation_date" max="<?= date('Y-m-d') ?>" value="<?= e((string) ($donor['previous_donation_date'] ?? '')) ?>">
            </div>

            <div class="form-group full-width">
              <label class="form-label" for="medications"><?= e(__('field_medications')) ?></label>
              <textarea class="form-control" id="medications" name="medications" rows="2"><?= e((string) ($donor['medications'] ?? '')) ?></textarea>
            </div>
            <div class="form-group full-width">
              <label class="form-label" for="chronic_diseases"><?= e(__('field_chronic_diseases')) ?></label>
              <textarea class="form-control" id="chronic_diseases" name="chronic_diseases" rows="2"><?= e((string) ($donor['chronic_diseases'] ?? '')) ?></textarea>
            </div>
            <div class="form-group full-width">
              <label class="form-label" for="medical_history"><?= e(__('field_medical_history')) ?></label>
              <textarea class="form-control" id="medical_history" name="medical_history" rows="2"><?= e((string) ($donor['medical_history'] ?? '')) ?></textarea>
            </div>

            <div class="form-group full-width" style="background:var(--hm-pink-soft);padding:0.9rem;border-radius:12px;border:1px solid var(--hm-border);gap:0.55rem;">
              <label class="checkbox-row">
                <input type="checkbox" name="q_weight_50" value="1" <?= !empty($qData['weight_over_50kg']) ? 'checked' : '' ?>>
                <span><?= e(__('q_weight_50')) ?></span>
              </label>
              <label class="checkbox-row">
                <input type="checkbox" name="q_recent_surgery" value="1" <?= !empty($qData['recent_surgery_or_tattoo']) ? 'checked' : '' ?>>
                <span><?= e(__('q_recent_surgery')) ?></span>
              </label>
              <label class="checkbox-row">
                <input type="checkbox" name="q_recent_infection" value="1" <?= !empty($qData['recent_infection_or_fever']) ? 'checked' : '' ?>>
                <span><?= e(__('q_recent_infection')) ?></span>
              </label>
              <label class="checkbox-row">
                <input type="checkbox" name="q_pregnancy" value="1" <?= !empty($qData['pregnancy_or_recent_birth']) ? 'checked' : '' ?>>
                <span><?= e(__('q_pregnancy')) ?></span>
              </label>
              <input class="form-control" type="text" name="additional_medical_notes" value="<?= e((string) ($qData['notes'] ?? '')) ?>" placeholder="<?= e(__('field_additional_notes')) ?>">
            </div>

            <div class="form-group">
              <label class="form-label" for="fns_performed"><?= e(__('field_fns_performed')) ?></label>
              <select class="form-select" id="fns_performed" name="fns_performed">
                <option value="0" <?= (int) ($donor['fns_performed'] ?? 0) === 0 ? 'selected' : '' ?>><?= e(__('no_label')) ?></option>
                <option value="1" <?= (int) ($donor['fns_performed'] ?? 0) === 1 ? 'selected' : '' ?>><?= e(__('yes_label')) ?></option>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label" for="fns_exam_date"><?= e(__('field_fns_date')) ?></label>
              <input class="form-control" type="date" id="fns_exam_date" name="fns_exam_date" max="<?= date('Y-m-d') ?>" value="<?= e((string) ($donor['fns_exam_date'] ?? '')) ?>">
            </div>
            <div class="form-group">
              <label class="form-label" for="fns_hemoglobin"><?= e(__('field_fns_hb')) ?></label>
              <input class="form-control" type="number" step="0.1" id="fns_hemoglobin" name="fns_hemoglobin" value="<?= e((string) ($donor['fns_hemoglobin'] ?? '')) ?>">
            </div>
            <div class="form-group">
              <label class="form-label" for="fns_wbc"><?= e(__('field_fns_wbc')) ?></label>
              <input class="form-control" type="number" step="10" id="fns_wbc" name="fns_wbc" value="<?= e((string) ($donor['fns_wbc'] ?? '')) ?>">
            </div>
            <div class="form-group">
              <label class="form-label" for="fns_platelets"><?= e(__('field_fns_platelets')) ?></label>
              <input class="form-control" type="number" id="fns_platelets" name="fns_platelets" value="<?= e((string) ($donor['fns_platelets'] ?? '')) ?>">
            </div>
            <div class="form-group">
              <label class="form-label" for="fns_report"><?= e(__('field_fns_file')) ?></label>
              <input class="form-control" type="file" id="fns_report" name="fns_report" accept=".pdf,.jpg,.jpeg,.png">
              <?php if (!empty($donor['fns_report_path'])): ?>
                <small>
                  <a href="<?= e(baseUrl('donors/fns_file.php?donor_id=' . (int) $donor['id'])) ?>" target="_blank" rel="noopener">
                    📄 <?= e($donor['fns_report_original_name'] ?: 'FNS Report') ?>
                  </a>
                </small>
              <?php endif; ?>
            </div>
            <div class="form-group full-width">
              <label class="form-label" for="fns_results_summary"><?= e(__('field_fns_summary')) ?></label>
              <textarea class="form-control" id="fns_results_summary" name="fns_results_summary" rows="2"><?= e((string) ($donor['fns_results_summary'] ?? '')) ?></textarea>
            </div>
          </div>

          <div style="margin-top:1.15rem;">
            <button type="submit" class="btn btn-primary"><?= e(__('btn_save')) ?></button>
          </div>
        </form>
      </div>

      <div class="grid-2">
        <div class="card">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
            <h2 style="margin:0;font-size:1.15rem;color:var(--hm-burgundy);"><?= e(__('nav_appointments')) ?></h2>
            <a href="<?= e(baseUrl('appointments/index.php')) ?>" class="btn btn-soft btn-sm"><?= e(__('cta_book_appointment')) ?></a>
          </div>
          <?php if (empty($appts)): ?>
            <p style="color:var(--hm-text-muted);"><?= e(__('no_records')) ?></p>
          <?php else: ?>
            <div class="table-wrap">
              <table class="data-table">
                <thead>
                  <tr>
                    <th><?= $lang === 'ar' ? 'المرجع' : 'Réf.' ?></th>
                    <th><?= e(__('col_date')) ?></th>
                    <th><?= e(__('field_time_slot')) ?></th>
                    <th><?= e(__('col_status')) ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($appts as $a): ?>
                    <tr>
                      <td><strong><?= e($a['appointment_reference']) ?></strong></td>
                      <td><?= e($a['appointment_date']) ?></td>
                      <td><?= e($a['time_slot']) ?></td>
                      <td><span class="badge badge-neutral"><?= e(translateStatus($a['status'])) ?></span></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

        <div class="card">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
            <h2 style="margin:0;font-size:1.15rem;color:var(--hm-burgundy);"><?= e(__('history_title')) ?></h2>
            <a href="<?= e(baseUrl('history/index.php')) ?>" class="btn btn-soft btn-sm"><?= e(__('nav_history')) ?></a>
          </div>
          <?php if (empty($donations)): ?>
            <p style="color:var(--hm-text-muted);"><?= e(__('no_records')) ?></p>
          <?php else: ?>
            <div class="table-wrap">
              <table class="data-table">
                <thead>
                  <tr>
                    <th><?= e(__('col_donation_ref')) ?></th>
                    <th><?= e(__('col_date')) ?></th>
                    <th><?= e(__('col_status')) ?></th>
                    <th><?= e(__('col_staff')) ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($donations as $dn): ?>
                    <tr>
                      <td><strong><?= e($dn['donation_reference']) ?></strong></td>
                      <td><?= e($dn['donation_date']) ?></td>
                      <td><span class="badge badge-optimal"><?= e(translateStatus($dn['status'])) ?></span></td>
                      <td><?= e($dn['staff_name']) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
