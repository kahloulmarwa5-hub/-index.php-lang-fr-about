<?php
/**
 * Admin / Staff Sidebar Navigation
 * Expected: $staffUser (from requireStaff), $activeAdminPage, $pdo
 */

declare(strict_types=1);

$lang = currentLang();
$activeAdminPage = $activeAdminPage ?? 'overview';

// Live alert counts for sidebar badges
$pendingReqBadge = (int) $pdo->query("SELECT COUNT(*) FROM blood_requests WHERE status IN ('Pending','Under Review')")->fetchColumn();
$pendingApptBadge = (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'Pending'")->fetchColumn();
$lowStockBadge = (int) $pdo->query("SELECT COUNT(*) FROM blood_stock WHERE units_available <= low_stock_threshold")->fetchColumn();
$pendingDonorBadge = (int) $pdo->query("SELECT COUNT(*) FROM donors WHERE medical_eligibility_status = 'pending_staff_assessment' OR fns_verification_status IN ('pending', 'requires_review')")->fetchColumn();
?>
<aside class="admin-sidebar" id="adminSidebar" aria-label="Staff navigation">
  <div class="admin-staff-card">
    <strong><?= e($staffUser['full_name']) ?></strong>
    <small><?= e($lang === 'ar' ? ($staffUser['job_title_ar'] ?? $staffUser['staff_role']) : ($staffUser['job_title_fr'] ?? $staffUser['staff_role'])) ?></small>
    <small style="margin-top:4px;opacity:0.85;"><?= e($staffUser['employee_code'] ?? '') ?></small>
  </div>

  <ul class="admin-menu">
    <li>
      <a href="<?= e(baseUrl('admin/index.php')) ?>" class="<?= $activeAdminPage === 'overview' ? 'active' : '' ?>">
        <span><?= e(__('admin_overview')) ?></span>
      </a>
    </li>
    <li>
      <a href="<?= e(baseUrl('admin/donors.php')) ?>" class="<?= $activeAdminPage === 'donors' ? 'active' : '' ?>">
        <span><?= e(__('admin_donors')) ?></span>
        <?php if ($pendingDonorBadge > 0): ?><span class="badge badge-warning"><?= $pendingDonorBadge ?></span><?php endif; ?>
      </a>
    </li>
    <li>
      <a href="<?= e(baseUrl('donors/search.php')) ?>" class="<?= $activeAdminPage === 'search' ? 'active' : '' ?>">
        <span><?= e(__('nav_search_donors')) ?></span>
      </a>
    </li>
    <li>
      <a href="<?= e(baseUrl('admin/stock.php')) ?>" class="<?= $activeAdminPage === 'stock' ? 'active' : '' ?>">
        <span><?= e(__('admin_stock')) ?></span>
        <?php if ($lowStockBadge > 0): ?><span class="badge badge-critical"><?= $lowStockBadge ?></span><?php endif; ?>
      </a>
    </li>
    <li>
      <a href="<?= e(baseUrl('admin/requests.php')) ?>" class="<?= $activeAdminPage === 'requests' ? 'active' : '' ?>">
        <span><?= e(__('admin_requests')) ?></span>
        <?php if ($pendingReqBadge > 0): ?><span class="badge badge-warning"><?= $pendingReqBadge ?></span><?php endif; ?>
      </a>
    </li>
    <li>
      <a href="<?= e(baseUrl('admin/appointments.php')) ?>" class="<?= $activeAdminPage === 'appointments' ? 'active' : '' ?>">
        <span><?= e(__('admin_appointments')) ?></span>
        <?php if ($pendingApptBadge > 0): ?><span class="badge badge-warning"><?= $pendingApptBadge ?></span><?php endif; ?>
      </a>
    </li>
    <li>
      <a href="<?= e(baseUrl('admin/donations.php')) ?>" class="<?= $activeAdminPage === 'donations' ? 'active' : '' ?>">
        <span><?= e(__('admin_donations')) ?></span>
      </a>
    </li>
    <li>
      <a href="<?= e(baseUrl('admin/reports.php')) ?>" class="<?= $activeAdminPage === 'reports' ? 'active' : '' ?>">
        <span><?= e(__('admin_reports')) ?></span>
      </a>
    </li>
    <?php if (hasStaffPermission($staffUser, 'can_manage_content')): ?>
    <li>
      <a href="<?= e(baseUrl('admin/content.php')) ?>" class="<?= $activeAdminPage === 'content' ? 'active' : '' ?>">
        <span><?= e(__('admin_content')) ?></span>
      </a>
    </li>
    <?php endif; ?>
    <?php if (hasStaffPermission($staffUser, 'can_manage_staff')): ?>
    <li>
      <a href="<?= e(baseUrl('admin/staff.php')) ?>" class="<?= $activeAdminPage === 'staff' ? 'active' : '' ?>">
        <span><?= e(__('admin_staff')) ?></span>
      </a>
    </li>
    <?php endif; ?>
    <li>
      <a href="<?= e(baseUrl('admin/logs.php')) ?>" class="<?= $activeAdminPage === 'logs' ? 'active' : '' ?>">
        <span><?= e(__('admin_logs')) ?></span>
      </a>
    </li>
    <li>
      <a href="<?= e(baseUrl('admin/settings.php')) ?>" class="<?= $activeAdminPage === 'settings' ? 'active' : '' ?>">
        <span><?= e(__('admin_settings')) ?></span>
      </a>
    </li>
  </ul>
</aside>
