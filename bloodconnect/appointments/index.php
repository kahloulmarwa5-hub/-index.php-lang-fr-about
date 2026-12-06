<?php
/**
 * Appointment Booking Module
 * - Real-time slot availability checks
 * - Duplicate active appointment prevention
 * - Status tracking (Pending, Confirmed, Cancelled, Completed)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$lang = currentLang();
$activeNav = 'appointments';
$pageTitle = __('appointments_title');
$user = currentUser($pdo);
global $appConfig;

$bloodGroups = $pdo->query('SELECT id, code FROM blood_groups ORDER BY sort_order ASC')->fetchAll();

$errors = [];
$form = [
    'visitor_name' => $user['full_name'] ?? '',
    'visitor_phone' => $user['phone'] ?? '',
    'visitor_email' => $user['email'] ?? '',
    'blood_group_id' => isset($user['blood_group_id']) ? (string) $user['blood_group_id'] : '',
    'appointment_date' => date('Y-m-d', strtotime('+1 day')),
    'time_slot' => '',
    'notes' => '',
];

$trackedAppt = null;
$trackRef = cleanStr($_GET['ref'] ?? '', 32);
$trackPhone = '';
$trackNotFound = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $action = $_POST['action'] ?? 'book';

    if ($action === 'book') {
        $form['visitor_name'] = cleanStr($_POST['visitor_name'] ?? '', 150);
        $form['visitor_phone'] = normalizeAlgerianPhone(cleanStr($_POST['visitor_phone'] ?? '', 30));
        $form['visitor_email'] = cleanEmail($_POST['visitor_email'] ?? '');
        $form['blood_group_id'] = cleanStr($_POST['blood_group_id'] ?? '', 5);
        $form['appointment_date'] = cleanStr($_POST['appointment_date'] ?? '', 20);
        $form['time_slot'] = cleanStr($_POST['time_slot'] ?? '', 20);
        $form['notes'] = cleanStr($_POST['notes'] ?? '', 500);

        if ($form['visitor_name'] === '' || $form['visitor_phone'] === '' || $form['appointment_date'] === '' || $form['time_slot'] === '') {
            $errors[] = __('err_required_fields');
        }
        if (!isValidAlgerianPhone($form['visitor_phone'])) {
            $errors[] = __('err_invalid_phone');
        }
        if ($form['visitor_email'] !== '' && !isValidEmail($form['visitor_email'])) {
            $errors[] = __('err_invalid_email');
        }
        if (!isValidDateYmd($form['appointment_date']) || $form['appointment_date'] < date('Y-m-d')) {
            $errors[] = __('err_invalid_date_future');
        }
        if (!in_array($form['time_slot'], $appConfig['time_slots'], true)) {
            $errors[] = __('err_required_fields');
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                // Prevent duplicate active booking for same phone or donor user
                $dupSql = "SELECT 1 FROM appointments
                           WHERE status IN ('Pending', 'Confirmed')
                             AND appointment_date >= CURDATE()
                             AND (visitor_phone = :phone";
                $params = [':phone' => $form['visitor_phone']];
                if ($user && !empty($user['donor_id'])) {
                    $dupSql .= ' OR donor_id = :did';
                    $params[':did'] = (int) $user['donor_id'];
                }
                $dupSql .= ') LIMIT 1';
                $dupStmt = $pdo->prepare($dupSql);
                $dupStmt->execute($params);
                if ($dupStmt->fetchColumn()) {
                    $pdo->rollBack();
                    $errors[] = __('err_duplicate_appointment');
                } else {
                    // Lock & check slot capacity
                    $capStmt = $pdo->prepare(
                        "SELECT COUNT(*) FROM appointments
                         WHERE appointment_date = :d AND time_slot = :s AND status IN ('Pending', 'Confirmed')
                         FOR UPDATE"
                    );
                    $capStmt->execute([':d' => $form['appointment_date'], ':s' => $form['time_slot']]);
                    $bookedCount = (int) $capStmt->fetchColumn();

                    if ($bookedCount >= (int) $appConfig['slot_capacity']) {
                        $pdo->rollBack();
                        $errors[] = __('err_slot_full');
                    } else {
                        $apptRef = generateUniqueReference($pdo, 'appointments', 'appointment_reference', 'APT-BR');
                        $bgId = $form['blood_group_id'] !== '' ? (int) $form['blood_group_id'] : null;

                        $ins = $pdo->prepare(
                            'INSERT INTO appointments (
                                appointment_reference, donor_id, user_id, visitor_name, visitor_phone,
                                visitor_email, blood_group_id, appointment_date, time_slot, status, notes, is_demo_data
                             ) VALUES (
                                :ref, :did, :uid, :vname, :vphone,
                                :vemail, :bg_id, :adate, :tslot, :status, :notes, 0
                             )'
                        );
                        $ins->execute([
                            ':ref' => $apptRef,
                            ':did' => ($user && !empty($user['donor_id'])) ? (int) $user['donor_id'] : null,
                            ':uid' => $user ? (int) $user['id'] : null,
                            ':vname' => $form['visitor_name'],
                            ':vphone' => $form['visitor_phone'],
                            ':vemail' => $form['visitor_email'] !== '' ? $form['visitor_email'] : null,
                            ':bg_id' => $bgId,
                            ':adate' => $form['appointment_date'],
                            ':tslot' => $form['time_slot'],
                            ':status' => 'Pending',
                            ':notes' => $form['notes'] !== '' ? $form['notes'] : null,
                        ]);
                        $newApptId = (int) $pdo->lastInsertId();

                        logActivity($pdo, 'APPOINTMENT_BOOKED', 'Rendez-vous réservé : ' . $apptRef, 'appointments', $newApptId);
                        $pdo->commit();

                        setFlash('success', __('appt_submitted', ['ref' => $apptRef]));
                        redirectTo('appointments/index.php?ref=' . urlencode($apptRef));
                    }
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Appointment booking error: ' . $e->getMessage());
                $errors[] = __('err_server');
            }
        }
    } elseif ($action === 'track_appt') {
        $trackRef = strtoupper(cleanStr($_POST['track_ref'] ?? '', 32));
        $trackPhone = normalizeAlgerianPhone(cleanStr($_POST['track_phone'] ?? '', 30));
        if ($trackRef !== '' && $trackPhone !== '') {
            $tStmt = $pdo->prepare(
                'SELECT a.appointment_reference, a.appointment_date, a.time_slot, a.status, a.admin_notes, bg.code AS blood_code
                 FROM appointments a
                 LEFT JOIN blood_groups bg ON bg.id = a.blood_group_id
                 WHERE a.appointment_reference = :ref AND a.visitor_phone = :phone
                 LIMIT 1'
            );
            $tStmt->execute([':ref' => $trackRef, ':phone' => $trackPhone]);
            $trackedAppt = $tStmt->fetch() ?: null;
            if (!$trackedAppt) {
                $trackNotFound = true;
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<main id="mainContent">
  <section class="page-banner">
    <div class="container">
      <h1><?= e(__('appointments_title')) ?></h1>
      <p><?= e(__('appointments_subtitle')) ?></p>
    </div>
  </section>

  <section class="container">
    <div class="grid-2" style="align-items:start;">
      <div class="card">
        <h2 style="margin-top:0;color:var(--bc-burgundy);"><?= e(__('cta_book_appointment')) ?></h2>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-error" role="alert">
            <div>
              <?php foreach ($errors as $err): ?>
                <div>• <?= e($err) ?></div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <form id="appointmentForm" method="POST" action="<?= e(baseUrl('appointments/index.php')) ?>" novalidate>
          <?= csrfField() ?>
          <input type="hidden" name="action" value="book">
          <input type="hidden" id="time_slot" name="time_slot" value="<?= e($form['time_slot']) ?>">

          <div class="form-grid">
            <div class="form-group">
              <label class="form-label" for="visitor_name"><?= e(__('field_full_name')) ?> <span class="req">*</span></label>
              <input class="form-control" type="text" id="visitor_name" name="visitor_name" value="<?= e($form['visitor_name']) ?>" data-required required>
              <span class="field-error"></span>
            </div>

            <div class="form-group">
              <label class="form-label" for="visitor_phone"><?= e(__('field_phone')) ?> <span class="req">*</span></label>
              <input class="form-control" type="tel" id="visitor_phone" name="visitor_phone" placeholder="0551234567" value="<?= e($form['visitor_phone']) ?>" data-required required>
              <span class="field-error"></span>
            </div>

            <div class="form-group">
              <label class="form-label" for="visitor_email"><?= e(__('field_email')) ?></label>
              <input class="form-control" type="email" id="visitor_email" name="visitor_email" value="<?= e($form['visitor_email']) ?>">
              <span class="field-error"></span>
            </div>

            <div class="form-group">
              <label class="form-label" for="blood_group_id"><?= e(__('field_blood_group')) ?></label>
              <select class="form-select" id="blood_group_id" name="blood_group_id">
                <option value=""><?= e(__('select_option')) ?></option>
                <?php foreach ($bloodGroups as $bg): ?>
                  <option value="<?= (int) $bg['id'] ?>" <?= $form['blood_group_id'] === (string) $bg['id'] ? 'selected' : '' ?>><?= e($bg['code']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="form-group full-width">
              <label class="form-label" for="appointment_date"><?= e(__('field_appt_date')) ?> <span class="req">*</span></label>
              <input class="form-control" type="date" id="appointment_date" name="appointment_date" min="<?= date('Y-m-d') ?>" value="<?= e($form['appointment_date']) ?>" data-required required>
              <span class="field-error"></span>
            </div>

            <div class="form-group full-width">
              <label class="form-label"><?= e(__('field_time_slot')) ?> <span class="req">*</span></label>
              <div class="slots-grid" id="slotsContainer"></div>
              <span class="field-error" id="slotError"></span>
            </div>

            <div class="form-group full-width">
              <label class="form-label" for="notes"><?= e(__('field_notes')) ?></label>
              <textarea class="form-control" id="notes" name="notes" rows="2"><?= e($form['notes']) ?></textarea>
            </div>
          </div>

          <div style="margin-top:1rem;">
            <button type="submit" class="btn btn-primary"><?= e(__('btn_book_appt')) ?></button>
          </div>
        </form>
      </div>

      <!-- Track Appointment Card -->
      <div class="card">
        <h2 style="margin-top:0;color:var(--bc-burgundy);"><?= e(__('track_appt_title')) ?></h2>
        <form method="POST" action="<?= e(baseUrl('appointments/index.php')) ?>">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="track_appt">

          <div class="form-group" style="margin-bottom:0.9rem;">
            <label class="form-label" for="track_ref"><?= e(__('track_appt_ref')) ?></label>
            <input class="form-control" type="text" id="track_ref" name="track_ref" value="<?= e($trackRef) ?>" placeholder="APT-BR-2026-0001" required>
          </div>

          <div class="form-group" style="margin-bottom:1rem;">
            <label class="form-label" for="track_phone"><?= e(__('field_phone')) ?></label>
            <input class="form-control" type="tel" id="track_phone" name="track_phone" value="<?= e($trackPhone) ?>" placeholder="0551234567" required>
          </div>

          <button type="submit" class="btn btn-outline"><?= e(__('btn_track')) ?></button>
        </form>

        <?php if ($trackedAppt): ?>
          <div class="card" style="margin-top:1.25rem;background:var(--bc-pink-soft);">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.5rem;">
              <strong style="color:var(--bc-burgundy);"><?= e($trackedAppt['appointment_reference']) ?></strong>
              <span class="badge badge-neutral"><?= e(translateStatus($trackedAppt['status'])) ?></span>
            </div>
            <div style="font-size:0.9rem;display:grid;gap:0.35rem;">
              <div><strong><?= e(__('col_date')) ?>:</strong> <?= e($trackedAppt['appointment_date']) ?> — <?= e($trackedAppt['time_slot']) ?></div>
              <?php if (!empty($trackedAppt['blood_code'])): ?>
                <div><strong><?= e(__('col_blood_group')) ?>:</strong> <?= e($trackedAppt['blood_code']) ?></div>
              <?php endif; ?>
              <?php if (!empty($trackedAppt['admin_notes'])): ?>
                <div><strong><?= $lang === 'ar' ? 'ملاحظة المركز:' : 'Note du CTS :' ?></strong> <?= e($trackedAppt['admin_notes']) ?></div>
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
