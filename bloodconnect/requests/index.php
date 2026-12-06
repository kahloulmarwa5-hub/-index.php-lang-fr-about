<?php
/**
 * Public / Hospital Blood Requests Submission & Reference Status Tracker
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$lang = currentLang();
$activeNav = 'requests';
$pageTitle = __('requests_title');
$user = currentUser($pdo);
global $appConfig;

$bloodGroups = $pdo->query('SELECT id, code, label_fr, label_ar FROM blood_groups ORDER BY sort_order ASC')->fetchAll();
$departments = $appConfig['departments'];

$errors = [];
$form = [
    'patient_reference' => '',
    'blood_group_id' => '',
    'units_requested' => '1',
    'department' => '',
    'urgency' => 'urgent',
    'needed_date' => date('Y-m-d'),
    'contact_name' => $user['full_name'] ?? '',
    'contact_phone' => $user['phone'] ?? '',
    'extra_info' => '',
];

$trackedRequest = null;
$trackRef = '';
$trackPhone = '';
$trackNotFound = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $action = $_POST['action'] ?? 'create_request';

    if ($action === 'create_request') {
        $form['patient_reference'] = cleanStr($_POST['patient_reference'] ?? '', 64);
        $form['blood_group_id'] = cleanStr($_POST['blood_group_id'] ?? '', 5);
        $form['units_requested'] = cleanStr($_POST['units_requested'] ?? '1', 3);
        $form['department'] = cleanStr($_POST['department'] ?? '', 100);
        $form['urgency'] = cleanStr($_POST['urgency'] ?? 'urgent', 20);
        $form['needed_date'] = cleanStr($_POST['needed_date'] ?? '', 20);
        $form['contact_name'] = cleanStr($_POST['contact_name'] ?? '', 120);
        $form['contact_phone'] = normalizeAlgerianPhone(cleanStr($_POST['contact_phone'] ?? '', 30));
        $form['extra_info'] = cleanStr($_POST['extra_info'] ?? '', 600);

        $unitsInt = (int) $form['units_requested'];

        if (
            $form['patient_reference'] === '' ||
            $form['blood_group_id'] === '' ||
            $form['department'] === '' ||
            $form['needed_date'] === '' ||
            $form['contact_name'] === '' ||
            $form['contact_phone'] === ''
        ) {
            $errors[] = __('err_required_fields');
        }

        if ($unitsInt < 1 || $unitsInt > 20) {
            $errors[] = $lang === 'ar' ? 'يجب أن يكون عدد الأكياس بين 1 و 20.' : 'Le nombre de poches doit être compris entre 1 et 20.';
        }

        if (!in_array($form['urgency'], ['routine', 'urgent', 'critical'], true)) {
            $errors[] = __('err_required_fields');
        }

        if (!isValidDateYmd($form['needed_date']) || $form['needed_date'] < date('Y-m-d')) {
            $errors[] = __('err_invalid_date_future');
        }

        if (!isValidAlgerianPhone($form['contact_phone'])) {
            $errors[] = __('err_invalid_phone');
        }

        $bgCheck = $pdo->prepare('SELECT id FROM blood_groups WHERE id = :id LIMIT 1');
        $bgCheck->execute([':id' => (int) $form['blood_group_id']]);
        if (!$bgCheck->fetchColumn()) {
            $errors[] = __('err_required_fields');
        }

        if (empty($errors)) {
            $reqRef = generateUniqueReference($pdo, 'blood_requests', 'request_reference', 'REQ-BR');
            $stmt = $pdo->prepare(
                'INSERT INTO blood_requests (
                    request_reference, patient_reference, blood_group_id, units_requested,
                    department, urgency, needed_date, contact_name, contact_phone,
                    extra_info, status, submitted_by_user_id, is_demo_data
                 ) VALUES (
                    :ref, :pat_ref, :bg_id, :units,
                    :dept, :urgency, :needed, :cname, :cphone,
                    :extra, :status, :uid, 0
                 )'
            );
            $stmt->execute([
                ':ref' => $reqRef,
                ':pat_ref' => $form['patient_reference'],
                ':bg_id' => (int) $form['blood_group_id'],
                ':units' => $unitsInt,
                ':dept' => $form['department'],
                ':urgency' => $form['urgency'],
                ':needed' => $form['needed_date'],
                ':cname' => $form['contact_name'],
                ':cphone' => $form['contact_phone'],
                ':extra' => $form['extra_info'] !== '' ? $form['extra_info'] : null,
                ':status' => 'Pending',
                ':uid' => $user ? (int) $user['id'] : null,
            ]);
            $newId = (int) $pdo->lastInsertId();

            logActivity($pdo, 'BLOOD_REQUEST_CREATED', 'Nouvelle demande de sang soumise : ' . $reqRef, 'blood_requests', $newId);
            setFlash('success', __('request_submitted', ['ref' => $reqRef]));
            redirectTo('requests/index.php?ref=' . urlencode($reqRef));
        }
    } elseif ($action === 'track_request') {
        $trackRef = strtoupper(cleanStr($_POST['track_ref'] ?? '', 32));
        $trackPhone = normalizeAlgerianPhone(cleanStr($_POST['track_phone'] ?? '', 30));
        if ($trackRef !== '' && $trackPhone !== '') {
            $tStmt = $pdo->prepare(
                'SELECT br.request_reference, br.units_requested, br.units_approved, br.department,
                        br.urgency, br.needed_date, br.status, br.created_at, br.updated_at,
                        bg.code AS blood_code
                 FROM blood_requests br
                 INNER JOIN blood_groups bg ON bg.id = br.blood_group_id
                 WHERE br.request_reference = :ref AND br.contact_phone = :phone
                 LIMIT 1'
            );
            $tStmt->execute([':ref' => $trackRef, ':phone' => $trackPhone]);
            $trackedRequest = $tStmt->fetch() ?: null;
            if (!$trackedRequest) {
                $trackNotFound = true;
            }
        }
    }
} elseif (!empty($_GET['ref'])) {
    $trackRef = strtoupper(cleanStr($_GET['ref'], 32));
}

require_once __DIR__ . '/../includes/header.php';
?>
<main id="mainContent">
  <section class="page-banner">
    <div class="container">
      <h1><?= e(__('requests_title')) ?></h1>
      <p><?= e(__('requests_subtitle')) ?></p>
    </div>
  </section>

  <section class="container">
    <div class="grid-2" style="align-items:start;">
      <!-- Submit Request Form -->
      <div class="card">
        <h2 style="margin-top:0;color:var(--bc-burgundy);"><?= e(__('cta_request_blood')) ?></h2>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-error" role="alert">
            <div>
              <?php foreach ($errors as $err): ?>
                <div>• <?= e($err) ?></div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <form id="bloodRequestForm" method="POST" action="<?= e(baseUrl('requests/index.php')) ?>" novalidate>
          <?= csrfField() ?>
          <input type="hidden" name="action" value="create_request">

          <div class="form-grid">
            <div class="form-group">
              <label class="form-label" for="patient_reference"><?= e(__('field_patient_ref')) ?> <span class="req">*</span></label>
              <input class="form-control" type="text" id="patient_reference" name="patient_reference" placeholder="PAT-2026-..." value="<?= e($form['patient_reference']) ?>" data-required required>
              <span class="field-error"></span>
            </div>

            <div class="form-group">
              <label class="form-label" for="blood_group_id"><?= e(__('field_blood_group')) ?> <span class="req">*</span></label>
              <select class="form-select" id="blood_group_id" name="blood_group_id" data-required required>
                <option value=""><?= e(__('select_option')) ?></option>
                <?php foreach ($bloodGroups as $bg): ?>
                  <option value="<?= (int) $bg['id'] ?>" <?= $form['blood_group_id'] === (string) $bg['id'] ? 'selected' : '' ?>><?= e($bg['code']) ?></option>
                <?php endforeach; ?>
              </select>
              <span class="field-error"></span>
            </div>

            <div class="form-group">
              <label class="form-label" for="units_requested"><?= e(__('field_units_needed')) ?> <span class="req">*</span></label>
              <input class="form-control" type="number" id="units_requested" name="units_requested" min="1" max="20" value="<?= e($form['units_requested']) ?>" data-required required>
              <span class="field-error"></span>
            </div>

            <div class="form-group">
              <label class="form-label" for="urgency"><?= e(__('field_urgency')) ?> <span class="req">*</span></label>
              <select class="form-select" id="urgency" name="urgency" data-required required>
                <option value="routine" <?= $form['urgency'] === 'routine' ? 'selected' : '' ?>><?= e(__('urgency_routine')) ?></option>
                <option value="urgent" <?= $form['urgency'] === 'urgent' ? 'selected' : '' ?>><?= e(__('urgency_urgent')) ?></option>
                <option value="critical" <?= $form['urgency'] === 'critical' ? 'selected' : '' ?>><?= e(__('urgency_critical')) ?></option>
              </select>
              <span class="field-error"></span>
            </div>

            <div class="form-group">
              <label class="form-label" for="department"><?= e(__('field_department')) ?> <span class="req">*</span></label>
              <select class="form-select" id="department" name="department" data-required required>
                <option value=""><?= e(__('select_option')) ?></option>
                <?php foreach ($departments as $key => $labels): ?>
                  <option value="<?= e($key) ?>" <?= $form['department'] === $key ? 'selected' : '' ?>>
                    <?= e($lang === 'ar' ? $labels['ar'] : $labels['fr']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <span class="field-error"></span>
            </div>

            <div class="form-group">
              <label class="form-label" for="needed_date"><?= e(__('field_needed_date')) ?> <span class="req">*</span></label>
              <input class="form-control" type="date" id="needed_date" name="needed_date" min="<?= date('Y-m-d') ?>" value="<?= e($form['needed_date']) ?>" data-required required>
              <span class="field-error"></span>
            </div>

            <div class="form-group">
              <label class="form-label" for="contact_name"><?= e(__('field_contact_name')) ?> <span class="req">*</span></label>
              <input class="form-control" type="text" id="contact_name" name="contact_name" value="<?= e($form['contact_name']) ?>" data-required required>
              <span class="field-error"></span>
            </div>

            <div class="form-group">
              <label class="form-label" for="contact_phone"><?= e(__('field_contact_phone')) ?> <span class="req">*</span></label>
              <input class="form-control" type="tel" id="contact_phone" name="contact_phone" placeholder="0551234567" value="<?= e($form['contact_phone']) ?>" data-required required>
              <span class="field-error"></span>
            </div>

            <div class="form-group full-width">
              <label class="form-label" for="extra_info"><?= e(__('field_extra_info')) ?></label>
              <textarea class="form-control" id="extra_info" name="extra_info" rows="3"><?= e($form['extra_info']) ?></textarea>
            </div>
          </div>

          <div style="margin-top:1rem;">
            <button type="submit" class="btn btn-primary"><?= e(__('btn_submit_request')) ?></button>
          </div>
        </form>
      </div>

      <!-- Status Tracker Card -->
      <div class="card">
        <h2 style="margin-top:0;color:var(--bc-burgundy);"><?= e(__('track_request_title')) ?></h2>
        <p style="color:var(--bc-text-muted);font-size:0.9rem;">
          <?= $lang === 'ar'
            ? 'للحفاظ على سرية ملف المريض، يُرجى إدخال رقم الطلب ورقم هاتف الاتصال المرتبط به.'
            : 'Pour protéger la confidentialité du dossier patient, saisissez la référence de demande et le numéro de contact associé.' ?>
        </p>

        <form method="POST" action="<?= e(baseUrl('requests/index.php')) ?>">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="track_request">

          <div class="form-group" style="margin-bottom:0.9rem;">
            <label class="form-label" for="track_ref"><?= e(__('track_request_ref')) ?></label>
            <input class="form-control" type="text" id="track_ref" name="track_ref" value="<?= e($trackRef) ?>" placeholder="REQ-BR-2026-0001" required>
          </div>

          <div class="form-group" style="margin-bottom:1rem;">
            <label class="form-label" for="track_phone"><?= e(__('track_contact_phone')) ?></label>
            <input class="form-control" type="tel" id="track_phone" name="track_phone" value="<?= e($trackPhone) ?>" placeholder="026940120" required>
          </div>

          <button type="submit" class="btn btn-outline"><?= e(__('btn_track')) ?></button>
        </form>

        <?php if ($trackedRequest): ?>
          <div class="card" style="margin-top:1.25rem;background:var(--bc-pink-soft);">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.65rem;">
              <strong style="color:var(--bc-burgundy);"><?= e($trackedRequest['request_reference']) ?></strong>
              <span class="badge badge-neutral"><?= e(translateStatus($trackedRequest['status'])) ?></span>
            </div>
            <div style="font-size:0.9rem;display:grid;gap:0.35rem;">
              <div><strong><?= e(__('col_blood_group')) ?>:</strong> <?= e($trackedRequest['blood_code']) ?> (<?= (int) $trackedRequest['units_requested'] ?> <?= e(__('stock_units')) ?>)</div>
              <div><strong><?= e(__('field_department')) ?>:</strong> <?= e($trackedRequest['department']) ?></div>
              <div><strong><?= e(__('field_urgency')) ?>:</strong> <?= e(translateStatus($trackedRequest['urgency'])) ?></div>
              <div><strong><?= e(__('field_needed_date')) ?>:</strong> <?= e($trackedRequest['needed_date']) ?></div>
              <?php if ($trackedRequest['units_approved'] !== null): ?>
                <div><strong><?= $lang === 'ar' ? 'الأكياس المعتمدة:' : 'Unités approuvées :' ?></strong> <?= (int) $trackedRequest['units_approved'] ?></div>
              <?php endif; ?>
            </div>
          </div>
        <?php elseif ($trackNotFound): ?>
          <div class="alert alert-warning" style="margin-top:1.25rem;margin-bottom:0;">
            <span><?= e(__('no_records')) ?></span>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
