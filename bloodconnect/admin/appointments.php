<?php
/**
 * Admin Appointment Management (Confirm, Reschedule, Cancel, Complete)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo);
$lang = currentLang();
$activeNav = 'admin';
$activeAdminPage = 'appointments';
$includeDashboardCss = true;
$pageTitle = __('admin_appointments');
global $appConfig;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    requireStaff($pdo, 'can_manage_appointments');

    $apptId = (int) ($_POST['appointment_id'] ?? 0);
    $status = cleanStr($_POST['status'] ?? '', 30);
    $date = cleanStr($_POST['appointment_date'] ?? '', 20);
    $slot = cleanStr($_POST['time_slot'] ?? '', 20);
    $notes = cleanStr($_POST['admin_notes'] ?? '', 500);

    $allowed = ['Pending', 'Confirmed', 'Cancelled', 'Completed'];
    if ($apptId > 0 && in_array($status, $allowed, true) && isValidDateYmd($date) && in_array($slot, $appConfig['time_slots'], true)) {
        $stmt = $pdo->prepare(
            'UPDATE appointments
             SET status = :st,
                 appointment_date = :adate,
                 time_slot = :tslot,
                 admin_notes = :notes,
                 managed_by_admin_id = :aid
             WHERE id = :id'
        );
        $stmt->execute([
            ':st' => $status,
            ':adate' => $date,
            ':tslot' => $slot,
            ':notes' => $notes !== '' ? $notes : null,
            ':aid' => (int) $staffUser['admin_id'],
            ':id' => $apptId,
        ]);

        logActivity($pdo, 'APPOINTMENT_UPDATED', "Rendez-vous #{$apptId} -> {$status} ({$date} {$slot})", 'appointments', $apptId);
        setFlash('success', $lang === 'ar' ? 'تم تحديث الموعد بنجاح.' : 'Rendez-vous mis à jour.');
    } else {
        setFlash('error', __('err_required_fields'));
    }

    redirectTo('admin/appointments.php');
}

$statusFilter = cleanStr($_GET['status'] ?? '', 30);
$where = '';
$params = [];
if ($statusFilter !== '') {
    $where = 'WHERE a.status = :st';
    $params[':st'] = $statusFilter;
}

$stmt = $pdo->prepare(
    "SELECT a.*, bg.code AS blood_code, d.donor_reference
     FROM appointments a
     LEFT JOIN blood_groups bg ON bg.id = a.blood_group_id
     LEFT JOIN donors d ON d.id = a.donor_id
     {$where}
     ORDER BY a.appointment_date DESC, a.time_slot ASC
     LIMIT 100"
);
$stmt->execute($params);
$appointments = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-shell">
  <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>
  <main class="admin-main" id="mainContent">
    <div class="admin-topbar">
      <h1><?= e(__('admin_appointments')) ?></h1>
      <button type="button" class="btn btn-outline btn-sm admin-sidebar-toggle" id="adminSidebarToggle">☰ Menu</button>
    </div>

    <div class="card" style="margin-bottom:1.25rem;display:flex;gap:0.5rem;flex-wrap:wrap;">
      <?php foreach (['', 'Pending', 'Confirmed', 'Completed', 'Cancelled'] as $st): ?>
        <a href="<?= e(baseUrl('admin/appointments.php' . ($st !== '' ? '?status=' . urlencode($st) : ''))) ?>"
           class="btn btn-sm <?= $statusFilter === $st ? 'btn-primary' : 'btn-outline' ?>">
          <?= e($st === '' ? __('filter_all') : translateStatus($st)) ?>
        </a>
      <?php endforeach; ?>
    </div>

    <div class="card">
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th><?= $lang === 'ar' ? 'المرجع' : 'Référence' ?></th>
              <th><?= e(__('field_full_name')) ?></th>
              <th><?= e(__('col_blood_group')) ?></th>
              <th><?= e(__('col_date')) ?></th>
              <th><?= e(__('col_status')) ?></th>
              <th><?= $lang === 'ar' ? 'تحديث / إعادة جدولة' : 'Gestion / Replanifier' ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($appointments as $ap): ?>
              <tr>
                <td>
                  <strong><?= e($ap['appointment_reference']) ?></strong>
                  <?php if (!empty($ap['donor_reference'])): ?>
                    <div style="font-size:0.78rem;color:var(--bc-text-muted);"><?= e($ap['donor_reference']) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <?= e($ap['visitor_name']) ?>
                  <div style="font-size:0.78rem;color:var(--bc-text-muted);"><?= e($ap['visitor_phone']) ?></div>
                </td>
                <td><?= !empty($ap['blood_code']) ? '<span class="badge badge-neutral">' . e($ap['blood_code']) . '</span>' : '—' ?></td>
                <td><?= e($ap['appointment_date']) ?> — <strong><?= e($ap['time_slot']) ?></strong></td>
                <td><span class="badge badge-neutral"><?= e(translateStatus($ap['status'])) ?></span></td>
                <td>
                  <?php if (hasStaffPermission($staffUser, 'can_manage_appointments')): ?>
                    <form method="POST" action="<?= e(baseUrl('admin/appointments.php')) ?>" style="display:grid;gap:0.35rem;min-width:220px;">
                      <?= csrfField() ?>
                      <input type="hidden" name="appointment_id" value="<?= (int) $ap['id'] ?>">
                      <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.35rem;">
                        <input type="date" name="appointment_date" class="form-control" style="padding:0.3rem;font-size:0.8rem;" value="<?= e($ap['appointment_date']) ?>" required>
                        <select name="time_slot" class="form-select" style="padding:0.3rem;font-size:0.8rem;">
                          <?php foreach ($appConfig['time_slots'] as $ts): ?>
                            <option value="<?= e($ts) ?>" <?= $ap['time_slot'] === $ts ? 'selected' : '' ?>><?= e($ts) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <select name="status" class="form-select" style="padding:0.32rem;font-size:0.8rem;">
                        <?php foreach (['Pending', 'Confirmed', 'Completed', 'Cancelled'] as $opt): ?>
                          <option value="<?= e($opt) ?>" <?= $ap['status'] === $opt ? 'selected' : '' ?>><?= e(translateStatus($opt)) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <input type="text" name="admin_notes" class="form-control" style="padding:0.32rem;font-size:0.8rem;" value="<?= e($ap['admin_notes'] ?? '') ?>" placeholder="<?= $lang === 'ar' ? 'ملاحظات...' : 'Note CTS...' ?>">
                      <button type="submit" class="btn btn-primary btn-sm"><?= e(__('btn_save')) ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
