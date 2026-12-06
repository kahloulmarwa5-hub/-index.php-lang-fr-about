<?php
/**
 * Donor Search Module (STRICTLY AUTHORIZED STAFF ONLY)
 * - Filters by blood group, wilaya, municipality, availability
 * - Protects personal details & exposes minimum necessary data (masked phone/email unless needed)
 * - Logs search queries in activity_logs
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/algeria_locations.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo);
$lang = currentLang();
$activeNav = 'search';
$activeAdminPage = 'search';
$includeDashboardCss = true;
$pageTitle = __('search_donors_title');

$bloodGroups = $pdo->query('SELECT id, code FROM blood_groups ORDER BY sort_order ASC')->fetchAll();
$wilayas = getAlgerianWilayas();

$bgFilter = isset($_GET['blood_group_id']) ? (int) $_GET['blood_group_id'] : 0;
$wilayaFilter = cleanStr($_GET['wilaya_code'] ?? '', 4);
$muniFilter = cleanStr($_GET['municipality'] ?? '', 120);
$availFilter = isset($_GET['availability']) && in_array($_GET['availability'], ['1', '0'], true) ? $_GET['availability'] : '';

$where = [];
$params = [];

if ($bgFilter > 0) {
    $where[] = 'd.blood_group_id = :bg';
    $params[':bg'] = $bgFilter;
}
if ($wilayaFilter !== '') {
    $where[] = 'd.wilaya_code = :wc';
    $params[':wc'] = $wilayaFilter;
}
if ($muniFilter !== '') {
    $where[] = 'd.municipality LIKE :muni';
    $params[':muni'] = '%' . $muniFilter . '%';
}
if ($availFilter !== '') {
    $where[] = 'd.is_available = :avail';
    $params[':avail'] = (int) $availFilter;
}

$sql = 'SELECT d.id, d.donor_reference, d.full_name, d.phone, d.wilaya_code, d.wilaya, d.municipality,
               d.is_available, d.medical_eligibility_status, d.fns_verification_status, d.previous_donation_date, d.total_donations,
               bg.code AS blood_code
        FROM donors d
        LEFT JOIN blood_groups bg ON bg.id = d.blood_group_id';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY d.is_available DESC, d.updated_at DESC LIMIT 100';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$donors = $stmt->fetchAll();

if (!empty($_GET)) {
    logActivity($pdo, 'DONOR_SEARCH', 'Recherche donneurs effectuée par le personnel.', 'donors', null);
}

function maskPhoneMinimal(string $phone): string
{
    $len = strlen($phone);
    if ($len <= 4) return '****';
    return substr($phone, 0, 4) . '****' . substr($phone, -2);
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-shell">
  <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>
  <main class="admin-main" id="mainContent">
    <div class="admin-topbar">
      <div>
        <h1><?= e(__('search_donors_title')) ?></h1>
        <p style="margin:0.25rem 0 0;color:var(--bc-text-muted);font-size:0.9rem;"><?= e(__('search_donors_subtitle')) ?></p>
      </div>
      <button type="button" class="btn btn-outline btn-sm admin-sidebar-toggle" id="adminSidebarToggle">☰ Menu</button>
    </div>

    <div class="alert alert-info">
      <span>🔒 <?= e(__('privacy_notice_staff')) ?></span>
    </div>

    <div class="card" style="margin-bottom:1.5rem;">
      <form method="GET" action="<?= e(baseUrl('donors/search.php')) ?>">
        <div class="grid-4">
          <div class="form-group">
            <label class="form-label" for="blood_group_id"><?= e(__('field_blood_group')) ?></label>
            <select class="form-select" id="blood_group_id" name="blood_group_id">
              <option value="0"><?= e(__('filter_all')) ?></option>
              <?php foreach ($bloodGroups as $bg): ?>
                <option value="<?= (int) $bg['id'] ?>" <?= $bgFilter === (int) $bg['id'] ? 'selected' : '' ?>><?= e($bg['code']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="wilaya_code"><?= e(__('field_wilaya')) ?></label>
            <select class="form-select" id="wilaya_code" name="wilaya_code">
              <option value=""><?= e(__('filter_all')) ?></option>
              <?php foreach ($wilayas as $code => $labels): $codeStr = sprintf('%02d', (int) $code); ?>
                <option value="<?= e($codeStr) ?>" <?= $wilayaFilter === $codeStr ? 'selected' : '' ?>>
                  <?= e($lang === 'ar' ? $labels['ar'] : $labels['fr']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="municipality"><?= e(__('field_municipality')) ?></label>
            <input class="form-control" type="text" id="municipality" name="municipality" value="<?= e($muniFilter) ?>" placeholder="<?= $lang === 'ar' ? 'البويرة، الأخضرية...' : 'Bouira, Lakhdaria...' ?>">
          </div>

          <div class="form-group">
            <label class="form-label" for="availability"><?= e(__('field_availability')) ?></label>
            <select class="form-select" id="availability" name="availability">
              <option value=""><?= e(__('filter_all')) ?></option>
              <option value="1" <?= $availFilter === '1' ? 'selected' : '' ?>><?= e(__('avail_yes')) ?></option>
              <option value="0" <?= $availFilter === '0' ? 'selected' : '' ?>><?= e(__('avail_no')) ?></option>
            </select>
          </div>
        </div>

        <div style="margin-top:1rem;display:flex;gap:0.75rem;">
          <button type="submit" class="btn btn-primary btn-sm"><?= e(__('btn_filter')) ?></button>
          <a href="<?= e(baseUrl('donors/search.php')) ?>" class="btn btn-outline btn-sm"><?= e(__('btn_reset')) ?></a>
        </div>
      </form>
    </div>

    <div class="card">
      <?php if (empty($donors)): ?>
        <p style="margin:0;color:var(--bc-text-muted);"><?= e(__('no_records')) ?></p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th><?= e(__('col_donor_ref')) ?></th>
                <th><?= e(__('field_full_name')) ?></th>
                <th><?= e(__('col_blood_group')) ?></th>
                <th><?= e(__('field_wilaya')) ?> / <?= e(__('field_municipality')) ?></th>
                <th><?= e(__('field_phone')) ?></th>
                <th><?= e(__('field_availability')) ?></th>
                <th><?= $lang === 'ar' ? 'التقييم الطبي' : 'Évaluation CTS' ?></th>
                <th><?= e(__('stat_completed_donations')) ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($donors as $d): ?>
                <tr>
                  <td><strong><?= e($d['donor_reference']) ?></strong></td>
                  <td><?= e($d['full_name']) ?></td>
                  <td><span class="badge badge-neutral"><?= e($d['blood_code'] ?: '—') ?></span></td>
                  <td><?= e($d['wilaya']) ?> — <?= e($d['municipality']) ?></td>
                  <td>
                    <span title="<?= $lang === 'ar' ? 'محمي جزئياً' : 'Affichage minimal' ?>">
                      <?= e(hasStaffPermission($staffUser, 'can_assess_donors') ? $d['phone'] : maskPhoneMinimal($d['phone'])) ?>
                    </span>
                  </td>
                  <td>
                    <span class="badge <?= (int) $d['is_available'] === 1 ? 'badge-optimal' : 'badge-warning' ?>">
                      <?= e((int) $d['is_available'] === 1 ? __('avail_yes') : __('avail_no')) ?>
                    </span>
                  </td>
                  <td>
                    <span class="badge <?= $d['medical_eligibility_status'] === 'cleared_by_staff' ? 'badge-optimal' : 'badge-warning' ?>">
                      <?= e(translateStatus($d['medical_eligibility_status'])) ?>
                    </span>
                  </td>
                  <td>
                    <a href="<?= e(baseUrl('history/index.php?donor_id=' . (int) $d['id'])) ?>" class="btn btn-soft btn-sm">
                      <?= (int) $d['total_donations'] ?>
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
