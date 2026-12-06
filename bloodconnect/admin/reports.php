<?php
/**
 * Admin Private Statistics, Monthly & Yearly Trends & CSV Reports Page
 * Strictly restricted to authorized medical staff & administrators.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/stock_helpers.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo, 'can_export_reports');
$lang = currentLang();
$activeNav = 'admin';
$activeAdminPage = 'reports';
$includeDashboardCss = true;
$includeDashboardJs = true;
$pageTitle = __('admin_reports');

// Real DB-driven private statistics
$stats = [
    'total_donors' => (int) $pdo->query('SELECT COUNT(*) FROM donors')->fetchColumn(),
    'active_donors' => (int) $pdo->query('SELECT COUNT(*) FROM donors WHERE is_available = 1')->fetchColumn(),
    'pending_donors' => (int) $pdo->query("SELECT COUNT(*) FROM donors WHERE medical_eligibility_status = 'pending_staff_assessment'")->fetchColumn(),
    'approved_donors' => (int) $pdo->query("SELECT COUNT(*) FROM donors WHERE medical_eligibility_status = 'cleared_by_staff'")->fetchColumn(),
    'deferred_donors' => (int) $pdo->query("SELECT COUNT(*) FROM donors WHERE medical_eligibility_status IN ('temporarily_deferred', 'permanently_deferred')")->fetchColumn(),
    'total_donations' => (int) $pdo->query('SELECT COUNT(*) FROM donations')->fetchColumn(),
    'emergency_requests' => (int) $pdo->query("SELECT COUNT(*) FROM blood_requests WHERE urgency IN ('urgent', 'critical')")->fetchColumn(),
    'completed_appts' => (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'Completed'")->fetchColumn(),
    'pending_appts' => (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'Pending'")->fetchColumn(),
    'fns_pending' => (int) $pdo->query("SELECT COUNT(*) FROM donors WHERE fns_verification_status = 'pending'")->fetchColumn(),
    'fns_verified' => (int) $pdo->query("SELECT COUNT(*) FROM donors WHERE fns_verification_status = 'verified'")->fetchColumn(),
];

$stockRows = fetchAllBloodStock($pdo);
$shortages = array_values(array_filter($stockRows, fn ($r) => in_array($r['computed_status'], ['critical', 'low'], true)));

// Monthly trends (last 12 months)
$monthlyData = [];
for ($i = 11; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-{$i} months"));
    $label = date('m/y', strtotime("-{$i} months"));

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

// Yearly donation & request trends
$yearlyRows = $pdo->query(
    "SELECT y.yr,
            COALESCE(d.cnt, 0) AS donations,
            COALESCE(r.cnt, 0) AS requests
     FROM (
        SELECT YEAR(donation_date) AS yr FROM donations
        UNION
        SELECT YEAR(created_at) AS yr FROM blood_requests
        UNION
        SELECT YEAR(CURDATE()) AS yr
     ) y
     LEFT JOIN (SELECT YEAR(donation_date) AS yr, COUNT(*) AS cnt FROM donations GROUP BY YEAR(donation_date)) d ON d.yr = y.yr
     LEFT JOIN (SELECT YEAR(created_at) AS yr, COUNT(*) AS cnt FROM blood_requests GROUP BY YEAR(created_at)) r ON r.yr = y.yr
     ORDER BY y.yr ASC"
)->fetchAll();

$groupDist = $pdo->query(
    'SELECT bg.code, COUNT(d.id) AS donor_count
     FROM blood_groups bg
     LEFT JOIN donors d ON d.blood_group_id = bg.id
     GROUP BY bg.id, bg.code
     ORDER BY bg.sort_order ASC'
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-shell">
  <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>
  <main class="admin-main" id="mainContent">
    <div class="admin-topbar">
      <div>
        <h1><?= e(__('admin_reports')) ?></h1>
        <span class="badge badge-neutral" style="margin-top:0.35rem;">🔒 <?= e(__('admin_stats_private_badge')) ?></span>
      </div>
      <button type="button" class="btn btn-outline btn-sm admin-sidebar-toggle" id="adminSidebarToggle">☰ Menu</button>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card stat-card">
        <span class="stat-label"><?= e(__('stat_registered_donors')) ?></span>
        <span class="stat-value"><?= $stats['total_donors'] ?></span>
        <small style="color:var(--hm-text-muted);"><?= e(__('stat_active_donors')) ?>: <strong><?= $stats['active_donors'] ?></strong></small>
      </div>
      <div class="card kpi-card stat-card">
        <span class="stat-label"><?= e(__('stat_pending_donors')) ?></span>
        <span class="stat-value"><?= $stats['pending_donors'] ?></span>
        <small style="color:var(--hm-text-muted);"><?= e(__('stat_approved_donors')) ?>: <strong><?= $stats['approved_donors'] ?></strong> • <?= e(__('stat_deferred_donors')) ?>: <strong><?= $stats['deferred_donors'] ?></strong></small>
      </div>
      <div class="card kpi-card stat-card">
        <span class="stat-label"><?= e(__('stat_completed_donations')) ?></span>
        <span class="stat-value"><?= $stats['total_donations'] ?></span>
        <small style="color:var(--hm-text-muted);"><?= e(__('stat_fns_verified')) ?>: <strong><?= $stats['fns_verified'] ?></strong> • <?= e(__('stat_fns_pending')) ?>: <strong><?= $stats['fns_pending'] ?></strong></small>
      </div>
      <div class="card kpi-card stat-card">
        <span class="stat-label"><?= e(__('stat_emergency_requests')) ?></span>
        <span class="stat-value"><?= $stats['emergency_requests'] ?></span>
        <small style="color:var(--hm-text-muted);"><?= e(__('stat_stock_shortages')) ?>: <strong><?= count($shortages) ?></strong></small>
      </div>
      <div class="card kpi-card stat-card">
        <span class="stat-label"><?= e(__('stat_completed_appts')) ?></span>
        <span class="stat-value"><?= $stats['completed_appts'] ?></span>
        <small style="color:var(--hm-text-muted);"><?= e(__('admin_pending_appts')) ?>: <strong><?= $stats['pending_appts'] ?></strong></small>
      </div>
    </div>

    <div class="grid-2" style="margin-bottom:1.5rem;">
      <div class="card">
        <h2 style="margin-top:0;font-size:1.15rem;color:var(--hm-burgundy);">
          <?= $lang === 'ar' ? 'الاتجاه الشهري (12 شهراً)' : 'Tendance mensuelle (12 mois)' ?>
        </h2>
        <div id="monthlyStatsChart" class="chart-box" data-chart-json="<?= e(json_encode($monthlyData)) ?>"></div>
      </div>

      <div class="card">
        <h2 style="margin-top:0;font-size:1.15rem;color:var(--hm-burgundy);">
          <?= $lang === 'ar' ? 'المخزون المتوفر حسب الزمرة الدموية' : 'Stock disponible par groupe sanguin' ?>
        </h2>
        <div id="stockDistChart" class="chart-box" data-chart-json="<?= e(json_encode($stockRows)) ?>"></div>
      </div>
    </div>

    <div class="grid-2" style="margin-bottom:1.5rem;">
      <div class="card">
        <h2 style="margin-top:0;font-size:1.15rem;color:var(--hm-burgundy);">
          <?= $lang === 'ar' ? 'الاتجاه السنوي للتبرعات والطلبات' : 'Tendance annuelle (Dons & Demandes)' ?>
        </h2>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th><?= $lang === 'ar' ? 'السنة' : 'Année' ?></th>
                <th><?= $lang === 'ar' ? 'التبرعات' : 'Dons' ?></th>
                <th><?= $lang === 'ar' ? 'الطلبات' : 'Demandes' ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($yearlyRows as $yr): ?>
                <tr>
                  <td><strong><?= (int) $yr['yr'] ?></strong></td>
                  <td><span class="badge badge-optimal"><?= (int) $yr['donations'] ?></span></td>
                  <td><span class="badge badge-neutral"><?= (int) $yr['requests'] ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <h2 style="margin-top:0;font-size:1.15rem;color:var(--hm-burgundy);">
          <?= $lang === 'ar' ? 'توزيع المتبرعين حسب الزمرة' : 'Répartition des donneurs par groupe' ?>
        </h2>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th><?= e(__('col_blood_group')) ?></th>
                <th><?= e(__('stat_registered_donors')) ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($groupDist as $gd): ?>
                <tr>
                  <td><span class="badge badge-neutral"><?= e($gd['code']) ?></span></td>
                  <td><strong><?= (int) $gd['donor_count'] ?></strong></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="card">
      <h2 style="margin-top:0;font-size:1.15rem;color:var(--hm-burgundy);"><?= e(__('admin_export_csv')) ?></h2>
      <p style="color:var(--hm-text-muted);font-size:0.9rem;">
        <?= $lang === 'ar'
          ? 'تصدير التقارير الرسمية بصيغة CSV متوافقة مع Excel (مع حماية ضد حقن الصيغ وتسجيل العملية).'
          : 'Exportez les registres officiels au format CSV compatible Excel (avec protection contre l\'injection de formules et traçabilité).' ?>
      </p>
      <div style="display:flex;gap:0.75rem;flex-wrap:wrap;">
        <?php
        $exports = [
            'stock' => __('admin_stock'),
            'donors' => __('admin_donors'),
            'requests' => __('admin_requests'),
            'donations' => __('admin_donations'),
        ];
        foreach ($exports as $key => $label):
        ?>
          <form method="POST" action="<?= e(baseUrl('api/export_csv.php')) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="dataset" value="<?= e($key) ?>">
            <button type="submit" class="btn btn-outline">⬇ <?= e($label) ?> (CSV)</button>
          </form>
        <?php endforeach; ?>
      </div>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
