<?php
/**
 * Admin Security & Operational Audit Logs
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo);
$lang = currentLang();
$activeNav = 'admin';
$activeAdminPage = 'logs';
$includeDashboardCss = true;
$pageTitle = __('admin_logs');

$logs = $pdo->query(
    'SELECT al.*, u.full_name AS actor_name
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.user_id
     ORDER BY al.created_at DESC
     LIMIT 120'
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-shell">
  <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>
  <main class="admin-main" id="mainContent">
    <div class="admin-topbar">
      <h1><?= e(__('admin_logs')) ?></h1>
      <button type="button" class="btn btn-outline btn-sm admin-sidebar-toggle" id="adminSidebarToggle">☰ Menu</button>
    </div>

    <div class="card">
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th><?= e(__('col_date')) ?></th>
              <th><?= $lang === 'ar' ? 'المستخدم / الدور' : 'Acteur / Rôle' ?></th>
              <th><?= $lang === 'ar' ? 'العملية' : 'Action' ?></th>
              <th><?= $lang === 'ar' ? 'التفاصيل' : 'Description' ?></th>
              <th>IP</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($logs as $l): ?>
              <tr>
                <td><?= e(date('d/m/Y H:i:s', strtotime((string) $l['created_at']))) ?></td>
                <td><?= e($l['actor_name'] ?: 'System') ?> <small style="color:var(--bc-text-muted);">(<?= e($l['actor_role']) ?>)</small></td>
                <td><span class="badge badge-neutral"><?= e($l['action']) ?></span></td>
                <td><?= e($l['description']) ?></td>
                <td><code><?= e($l['ip_address'] ?? '') ?></code></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
