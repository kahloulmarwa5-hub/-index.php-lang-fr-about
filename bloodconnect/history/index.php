<?php
/**
 * Donation History Module
 * Security: Donors can ONLY view their own records via secure authenticated account.
 * Staff can view records in admin/donations.php or here for a specific donor_id.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$user = requireAuth($pdo);
$lang = currentLang();
$activeNav = 'history';
$pageTitle = __('history_title');

$isStaff = isStaffRole($user['role']);
$records = [];

if (!$isStaff) {
    // Donor strictly isolated to their own donor_id
    if (!empty($user['donor_id'])) {
        $stmt = $pdo->prepare(
            'SELECT dn.donation_reference, dn.donation_date, dn.volume_ml, dn.status, dn.department, dn.is_demo_data,
                    d.donor_reference, bg.code AS blood_code, u.full_name AS staff_name
             FROM donations dn
             INNER JOIN donors d ON d.id = dn.donor_id
             INNER JOIN blood_groups bg ON bg.id = dn.blood_group_id
             INNER JOIN administrators a ON a.id = dn.recorded_by_admin_id
             INNER JOIN users u ON u.id = a.user_id
             WHERE dn.donor_id = :donor_id
             ORDER BY dn.donation_date DESC, dn.created_at DESC'
        );
        $stmt->execute([':donor_id' => (int) $user['donor_id']]);
        $records = $stmt->fetchAll();
    }
} else {
    // Staff view (redirects or shows filtered by donor_id if requested)
    $donorIdFilter = isset($_GET['donor_id']) ? (int) $_GET['donor_id'] : 0;
    if ($donorIdFilter > 0) {
        $stmt = $pdo->prepare(
            'SELECT dn.donation_reference, dn.donation_date, dn.volume_ml, dn.status, dn.department, dn.is_demo_data,
                    d.donor_reference, bg.code AS blood_code, u.full_name AS staff_name
             FROM donations dn
             INNER JOIN donors d ON d.id = dn.donor_id
             INNER JOIN blood_groups bg ON bg.id = dn.blood_group_id
             INNER JOIN administrators a ON a.id = dn.recorded_by_admin_id
             INNER JOIN users u ON u.id = a.user_id
             WHERE dn.donor_id = :donor_id
             ORDER BY dn.donation_date DESC'
        );
        $stmt->execute([':donor_id' => $donorIdFilter]);
        $records = $stmt->fetchAll();
    } else {
        redirectTo('admin/donations.php');
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<main id="mainContent">
  <section class="page-banner">
    <div class="container">
      <h1><?= e(__('history_title')) ?></h1>
      <p><?= e(__('history_subtitle')) ?></p>
    </div>
  </section>

  <section class="container">
    <div class="card">
      <?php if (empty($records)): ?>
        <p style="color:var(--bc-text-muted);margin:0;"><?= e(__('no_records')) ?></p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th><?= e(__('col_donation_ref')) ?></th>
                <th><?= e(__('col_donor_ref')) ?></th>
                <th><?= e(__('col_date')) ?></th>
                <th><?= e(__('col_blood_group')) ?></th>
                <th><?= e(__('col_volume')) ?></th>
                <th><?= e(__('col_status')) ?></th>
                <th><?= e(__('col_department')) ?></th>
                <th><?= e(__('col_staff')) ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($records as $r): ?>
                <tr>
                  <td><strong><?= e($r['donation_reference']) ?></strong></td>
                  <td><?= e($r['donor_reference']) ?></td>
                  <td><?= e($r['donation_date']) ?></td>
                  <td><span class="badge badge-neutral"><?= e($r['blood_code']) ?></span></td>
                  <td><?= (int) $r['volume_ml'] ?> ml</td>
                  <td><span class="badge badge-optimal"><?= e(translateStatus($r['status'])) ?></span></td>
                  <td><?= e($r['department']) ?></td>
                  <td><?= e($r['staff_name']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </section>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
