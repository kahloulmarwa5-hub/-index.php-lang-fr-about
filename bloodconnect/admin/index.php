<?php
/**
 * Admin Dashboard Overview & Private Medical Staff Statistics
 * Strictly accessible to authenticated hospital staff (requireStaff).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/stock_helpers.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo);
$lang = currentLang();
$activeNav = 'admin';
$activeAdminPage = 'overview';
$includeDashboardCss = true;
$includeDashboardJs = true;
$pageTitle = __('admin_overview');

// Real MySQL-computed private statistics (never exposed on public pages)
$totalDonors = (int) $pdo->query('SELECT COUNT(*) FROM donors')->fetchColumn();
$activeDonors = (int) $pdo->query('SELECT COUNT(*) FROM donors WHERE is_available = 1')->fetchColumn();
$pendingDonors = (int) $pdo->query("SELECT COUNT(*) FROM donors WHERE medical_eligibility_status = 'pending_staff_assessment'")->fetchColumn();
$approvedDonors = (int) $pdo->query("SELECT COUNT(*) FROM donors WHERE medical_eligibility_status = 'cleared_by_staff'")->fetchColumn();
$deferredDonors = (int) $pdo->query("SELECT COUNT(*) FROM donors WHERE medical_eligibility_status IN ('temporarily_deferred', 'permanently_deferred')")->fetchColumn();

$fnsPending = (int) $pdo->query("SELECT COUNT(*) FROM donors WHERE fns_verification_status = 'pending'")->fetchColumn();
$fnsVerified = (int) $pdo->query("SELECT COUNT(*) FROM donors WHERE fns_verification_status = 'verified'")->fetchColumn();

$totalDonations = (int) $pdo->query('SELECT COUNT(*) FROM donations')->fetchColumn();
$emergencyRequests = (int) $pdo->query("SELECT COUNT(*) FROM blood_requests WHERE urgency IN ('urgent', 'critical')")->fetchColumn();
$pendingRequests = (int) $pdo->query("SELECT COUNT(*) FROM blood_requests WHERE status IN ('Pending', 'Under Review')")->fetchColumn();
$pendingAppointments = (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'Pending'")->fetchColumn();
$completedAppointments = (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'Completed'")->fetchColumn();

$stockRows = fetchAllBloodStock($pdo);
$lowAlerts = array_values(array_filter($stockRows, fn ($r) => in_array($r['computed_status'], ['critical', 'low'], true)));

// Monthly statistics for the last 6 months
$monthlyData = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-{$i} months"));
    $label = date('m/Y', strtotime("-{$i} months"));

    $dStmt = $pdo->prepare("SELECT COUNT(*) FROM donations WHERE DATE_FORMAT(donation_date, '%Y-%m') = :ym");
    $dStmt->execute([':ym' => $ym]);

    $rStmt = $pdo->prepare("SELECT COUNT(*) FROM blood_requests WHERE DATE_FORMAT(created_at, '%Y-%m') = :ym");
    $rStmt->execute([':ym' => $ym]);

    $monthlyData[] = [
        'month_label' => $label,
        'donations' => (int) $dStmt->fetchColumn(),
        'requests' => (int) $rStmt->fetchColumn(),
    ];
}

$recentLogs = $pdo->query(
    'SELECT al.*, u.full_name AS actor_name
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.user_id
     ORDER BY al.created_at DESC
     LIMIT 8'
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-shell">
  <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>
  <main class="admin-main" id="mainContent">
    <div class="admin-topbar">
      <div>
        <h1><?= e(__('admin_overview')) ?> — <?= e(__('hospital_name')) ?></h1>
        <span class="badge badge-neutral" style="margin-top:0.35rem;">🔒 <?= e(__('admin_stats_private_badge')) ?></span>
      </div>
      <div style="display:flex;gap:0.6rem;flex-wrap:wrap;">
        <button type="button" class="btn btn-outline btn-sm admin-sidebar-toggle" id="adminSidebarToggle">☰ Menu</button>
        <a href="<?= e(baseUrl('admin/reports.php')) ?>" class="btn btn-soft btn-sm"><?= e(__('admin_reports')) ?></a>
        <a href="<?= e(baseUrl('admin/stock.php')) ?>" class="btn btn-primary btn-sm"><?= e(__('admin_stock')) ?></a>
      </div>
    </div>

    <?php if (!empty($lowAlerts)): ?>
      <div class="alert alert-error">
        <div>
          <strong>⚠ <?= e(__('admin_low_stock_alert')) ?> (<?= count($lowAlerts) ?>):</strong>
          <?php foreach ($lowAlerts as $idx => $a): ?>
            <span><?= $idx > 0 ? ' • ' : '' ?><strong><?= e($a['code']) ?></strong> (<?= (int) $a['units_available'] ?> <?= e(__('stock_units')) ?>)</span>
          <?php endforeach; ?>
        </div>
        <a href="<?= e(baseUrl('admin/stock.php')) ?>" class="btn btn-outline btn-sm"><?= e(__('btn_update')) ?></a>
      </div>
    <?php endif; ?>

    <!-- Comprehensive Private KPI Grid -->
    <div class="kpi-grid">
      <div class="card kpi-card stat-card">
        <span class="stat-label"><?= e(__('stat_registered_donors')) ?></span>
        <span class="stat-value" data-counter data-target="<?= $totalDonors ?>">0</span>
        <small style="color:var(--hm-text-muted);"><?= e(__('stat_active_donors')) ?>: <strong><?= $activeDonors ?></strong></small>
      </div>
      <div class="card kpi-card stat-card">
        <span class="stat-label"><?= e(__('stat_pending_donors')) ?></span>
        <span class="stat-value" data-counter data-target="<?= $pendingDonors ?>">0</span>
        <small style="color:var(--hm-text-muted);"><?= e(__('stat_approved_donors')) ?>: <strong><?= $approvedDonors ?></strong> • <?= e(__('stat_deferred_donors')) ?>: <strong><?= $deferredDonors ?></strong></small>
      </div>
      <div class="card kpi-card stat-card">
        <span class="stat-label"><?= e(__('stat_completed_donations')) ?></span>
        <span class="stat-value" data-counter data-target="<?= $totalDonations ?>">0</span>
        <small style="color:var(--hm-text-muted);"><?= e(__('stat_fns_pending')) ?>: <strong><?= $fnsPending ?></strong> • <?= e(__('stat_fns_verified')) ?>: <strong><?= $fnsVerified ?></strong></small>
      </div>
      <div class="card kpi-card stat-card">
        <span class="stat-label"><?= e(__('stat_emergency_requests')) ?></span>
        <span class="stat-value" data-counter data-target="<?= $emergencyRequests ?>">0</span>
        <small style="color:var(--hm-text-muted);"><?= e(__('admin_pending_requests')) ?>: <strong><?= $pendingRequests ?></strong></small>
      </div>
      <div class="card kpi-card stat-card">
        <span class="stat-label"><?= e(__('admin_pending_appts')) ?></span>
        <span class="stat-value" data-counter data-target="<?= $pendingAppointments ?>">0</span>
        <small style="color:var(--hm-text-muted);"><?= e(__('stat_completed_appts')) ?>: <strong><?= $completedAppointments ?></strong></small>
      </div>
      <div class="card kpi-card stat-card">
        <span class="stat-label"><?= e(__('stat_stock_shortages')) ?></span>
        <span class="stat-value" data-counter data-target="<?= count($lowAlerts) ?>">0</span>
        <small style="color:var(--hm-text-muted);"><?= $lang === 'ar' ? 'من أصل 8 زمر دموية' : 'Sur 8 groupes sanguins' ?></small>
      </div>
    </div>

    <div class="grid-2" style="margin-bottom:1.5rem;">
      <div class="card">
        <h2 style="margin-top:0;font-size:1.15rem;color:var(--hm-burgundy);">
          <?= $lang === 'ar' ? 'الإحصائيات الشهرية (التبرعات مقابل الطلبات)' : 'Statistiques mensuelles (Dons vs Demandes)' ?>
        </h2>
        <div id="monthlyStatsChart" class="chart-box" data-chart-json="<?= e(json_encode($monthlyData)) ?>"></div>
      </div>

      <div class="card">
        <h2 style="margin-top:0;font-size:1.15rem;color:var(--hm-burgundy);"><?= e(__('stock_title')) ?></h2>
        <div id="stockDistChart" class="chart-box" data-chart-json="<?= e(json_encode($stockRows)) ?>"></div>
      </div>
    </div>

    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
        <h2 style="margin:0;font-size:1.15rem;color:var(--hm-burgundy);"><?= e(__('admin_logs')) ?></h2>
        <a href="<?= e(baseUrl('admin/logs.php')) ?>" class="btn btn-soft btn-sm"><?= e(__('admin_logs')) ?></a>
      </div>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th><?= e(__('col_date')) ?></th>
              <th><?= $lang === 'ar' ? 'المستخدم' : 'Acteur' ?></th>
              <th><?= $lang === 'ar' ? 'الإجراء' : 'Action' ?></th>
              <th><?= $lang === 'ar' ? 'التفاصيل' : 'Description' ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentLogs as $log): ?>
              <tr>
                <td><?= e(date('d/m/Y H:i', strtotime((string) $log['created_at']))) ?></td>
                <td><?= e($log['actor_name'] ?: $log['actor_role']) ?></td>
                <td><span class="badge badge-neutral"><?= e($log['action']) ?></span></td>
                <td><?= e($log['description']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
