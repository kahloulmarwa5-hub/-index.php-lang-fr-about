<?php
/**
 * Admin Donor Management, Medical Record Review & FNS Verification Console
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo);
$lang = currentLang();
$activeNav = 'admin';
$activeAdminPage = 'donors';
$includeDashboardCss = true;
$pageTitle = __('admin_donors');

$bloodGroups = $pdo->query('SELECT id, code FROM blood_groups ORDER BY sort_order ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    requireStaff($pdo, 'can_assess_donors');

    $donorId = (int) ($_POST['donor_id'] ?? 0);
    $elig = cleanStr($_POST['medical_eligibility_status'] ?? '', 40);
    $fnsStatus = cleanStr($_POST['fns_verification_status'] ?? 'pending', 30);
    $avail = isset($_POST['is_available']) && $_POST['is_available'] === '1' ? 1 : 0;
    $bgStr = cleanStr($_POST['blood_group_id'] ?? '', 5);
    $notes = cleanStr($_POST['medical_assessment_notes'] ?? '', 800);
    $fnsNotes = cleanStr($_POST['fns_staff_notes'] ?? '', 800);

    $allowedElig = ['pending_staff_assessment', 'cleared_by_staff', 'temporarily_deferred', 'permanently_deferred'];
    $allowedFns = ['pending', 'verified', 'requires_review'];

    $bloodGroupId = null;
    if ($bgStr !== '') {
        $bgChk = $pdo->prepare('SELECT id FROM blood_groups WHERE id = :id LIMIT 1');
        $bgChk->execute([':id' => (int) $bgStr]);
        $foundBg = $bgChk->fetchColumn();
        if ($foundBg) {
            $bloodGroupId = (int) $foundBg;
        }
    }

    if ($donorId > 0 && in_array($elig, $allowedElig, true) && in_array($fnsStatus, $allowedFns, true)) {
        $stmt = $pdo->prepare(
            'UPDATE donors
             SET blood_group_id = :bg_id,
                 medical_eligibility_status = :elig,
                 is_available = :avail,
                 medical_assessment_notes = :notes,
                 assessed_by_admin_id = :admin_id,
                 assessed_at = NOW(),
                 fns_verification_status = :fns_st,
                 fns_staff_notes = :fns_notes,
                 fns_verified_by_admin_id = :fns_admin,
                 fns_verified_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            ':bg_id' => $bloodGroupId,
            ':elig' => $elig,
            ':avail' => $avail,
            ':notes' => $notes !== '' ? $notes : null,
            ':admin_id' => (int) $staffUser['admin_id'],
            ':fns_st' => $fnsStatus,
            ':fns_notes' => $fnsNotes !== '' ? $fnsNotes : null,
            ':fns_admin' => (int) $staffUser['admin_id'],
            ':id' => $donorId,
        ]);

        logActivity(
            $pdo,
            'DONOR_MEDICAL_FNS_REVIEWED',
            "Donneur #{$donorId} évalué : aptitude={$elig}, FNS={$fnsStatus}.",
            'donors',
            $donorId
        );
        setFlash('success', $lang === 'ar' ? 'تم تحديث الملف الطبي وحالة فحص FNS بنجاح.' : 'Fiche médicale et statut FNS mis à jour.');
    } else {
        setFlash('error', __('err_required_fields'));
    }
    redirectTo('admin/donors.php');
}

$q = cleanStr($_GET['q'] ?? '', 120);
$eligFilter = cleanStr($_GET['elig'] ?? '', 40);
$fnsFilter = cleanStr($_GET['fns'] ?? '', 30);

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(d.donor_reference LIKE :q1 OR d.full_name LIKE :q2 OR d.municipality LIKE :q3 OR d.phone LIKE :q4)';
    $params[':q1'] = "%$q%";
    $params[':q2'] = "%$q%";
    $params[':q3'] = "%$q%";
    $params[':q4'] = "%$q%";
}
if ($eligFilter !== '') {
    $where[] = 'd.medical_eligibility_status = :elig';
    $params[':elig'] = $eligFilter;
}
if ($fnsFilter !== '') {
    $where[] = 'd.fns_verification_status = :fns';
    $params[':fns'] = $fnsFilter;
}

$whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmt = $pdo->prepare(
    "SELECT d.*, bg.code AS blood_code, au.full_name AS assessed_by_name, fu.full_name AS fns_verified_by_name
     FROM donors d
     LEFT JOIN blood_groups bg ON bg.id = d.blood_group_id
     LEFT JOIN administrators a ON a.id = d.assessed_by_admin_id
     LEFT JOIN users au ON au.id = a.user_id
     LEFT JOIN administrators fa ON fa.id = d.fns_verified_by_admin_id
     LEFT JOIN users fu ON fu.id = fa.user_id
     {$whereSql}
     ORDER BY d.created_at DESC
     LIMIT 100"
);
$stmt->execute($params);
$donors = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-shell">
  <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>
  <main class="admin-main" id="mainContent">
    <div class="admin-topbar">
      <h1><?= e(__('admin_donors')) ?></h1>
      <button type="button" class="btn btn-outline btn-sm admin-sidebar-toggle" id="adminSidebarToggle">☰ Menu</button>
    </div>

    <div class="card" style="margin-bottom:1.25rem;">
      <form method="GET" action="<?= e(baseUrl('admin/donors.php')) ?>" style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:center;">
        <input class="form-control" style="max-width:280px;" type="text" name="q" value="<?= e($q) ?>" placeholder="<?= $lang === 'ar' ? 'بحث بالمرجع، الاسم، الهاتف، البلدية...' : 'Réf., nom, tél. ou commune...' ?>">
        <select class="form-select" style="max-width:220px;" name="elig">
          <option value=""><?= e(__('filter_all')) ?> (<?= $lang === 'ar' ? 'الأهلية' : 'Aptitude' ?>)</option>
          <option value="pending_staff_assessment" <?= $eligFilter === 'pending_staff_assessment' ? 'selected' : '' ?>><?= e(__('elig_pending')) ?></option>
          <option value="cleared_by_staff" <?= $eligFilter === 'cleared_by_staff' ? 'selected' : '' ?>><?= e(__('elig_cleared')) ?></option>
          <option value="temporarily_deferred" <?= $eligFilter === 'temporarily_deferred' ? 'selected' : '' ?>><?= e(__('elig_temp_deferred')) ?></option>
          <option value="permanently_deferred" <?= $eligFilter === 'permanently_deferred' ? 'selected' : '' ?>><?= e(__('elig_perm_deferred')) ?></option>
        </select>
        <select class="form-select" style="max-width:200px;" name="fns">
          <option value=""><?= e(__('filter_all')) ?> (FNS)</option>
          <option value="pending" <?= $fnsFilter === 'pending' ? 'selected' : '' ?>><?= e(__('fns_status_pending')) ?></option>
          <option value="verified" <?= $fnsFilter === 'verified' ? 'selected' : '' ?>><?= e(__('fns_status_verified')) ?></option>
          <option value="requires_review" <?= $fnsFilter === 'requires_review' ? 'selected' : '' ?>><?= e(__('fns_status_review')) ?></option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm"><?= e(__('btn_filter')) ?></button>
        <a href="<?= e(baseUrl('admin/donors.php')) ?>" class="btn btn-outline btn-sm"><?= e(__('btn_reset')) ?></a>
      </form>
    </div>

    <div class="card">
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th><?= e(__('col_donor_ref')) ?></th>
              <th><?= e(__('field_full_name')) ?></th>
              <th><?= e(__('col_blood_group')) ?></th>
              <th><?= $lang === 'ar' ? 'المعلومات الطبية و FNS' : 'Dossier Médical & FNS' ?></th>
              <th><?= $lang === 'ar' ? 'التقييم الطبي' : 'Évaluation CTS' ?></th>
              <th><?= $lang === 'ar' ? 'إجراء' : 'Décision Médicale' ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($donors as $d):
              $qInfo = [];
              if (!empty($d['additional_medical_info'])) {
                  $dec = json_decode((string) $d['additional_medical_info'], true);
                  if (is_array($dec)) $qInfo = $dec;
              }
            ?>
              <tr>
                <td>
                  <strong><?= e($d['donor_reference']) ?></strong>
                  <div style="font-size:0.75rem;color:var(--hm-text-muted);">
                    <?= e($d['wilaya']) ?> / <?= e($d['municipality']) ?>
                  </div>
                  <?php if ((int) $d['is_demo_data'] === 1): ?>
                    <div style="margin-top:0.2rem;"><span class="badge badge-demo"><?= e(__('data_badge_demo')) ?></span></div>
                  <?php endif; ?>
                  <div style="margin-top:0.35rem;">
                    <a href="<?= e(baseUrl('history/index.php?donor_id=' . (int) $d['id'])) ?>" class="badge badge-neutral">
                      <?= (int) $d['total_donations'] ?> <?= $lang === 'ar' ? 'تبرعات' : 'dons' ?>
                    </a>
                  </div>
                </td>
                <td>
                  <strong><?= e($d['full_name']) ?></strong>
                  <div style="font-size:0.78rem;color:var(--hm-text-muted);"><?= e($d['phone']) ?> • <?= e($d['email']) ?></div>
                  <div style="font-size:0.76rem;color:var(--hm-text-muted);">
                    <?= e($d['date_of_birth']) ?> (<?= e($d['gender'] === 'female' ? __('gender_female') : __('gender_male')) ?>)
                  </div>
                  <div style="font-size:0.75rem;color:var(--hm-text-muted);">
                    <?= $lang === 'ar' ? 'تبرع سابق:' : 'Don antérieur :' ?>
                    <strong><?= (int) ($d['has_donated_before'] ?? 0) === 1 ? e(__('yes_label')) : e(__('no_label')) ?></strong>
                    <?= $d['previous_donation_date'] ? '(' . e($d['previous_donation_date']) . ')' : '' ?>
                  </div>
                </td>
                <td>
                  <span class="badge badge-neutral"><?= e($d['blood_code'] ?: ($lang === 'ar' ? 'غير محدد' : 'Inconnu')) ?></span>
                  <div style="margin-top:0.35rem;">
                    <span class="badge <?= (int) $d['is_available'] === 1 ? 'badge-optimal' : 'badge-neutral' ?>">
                      <?= e((int) $d['is_available'] === 1 ? __('avail_yes') : __('avail_no')) ?>
                    </span>
                  </div>
                </td>
                <td style="min-width:240px;font-size:0.8rem;">
                  <div><strong><?= $lang === 'ar' ? 'الأدوية:' : 'Médicaments :' ?></strong> <?= e($d['medications'] ?: '—') ?></div>
                  <div><strong><?= $lang === 'ar' ? 'الأمراض المزمنة:' : 'Maladies chroniques :' ?></strong> <?= e($d['chronic_diseases'] ?: '—') ?></div>
                  <div><strong><?= $lang === 'ar' ? 'السوابق:' : 'Antécédents :' ?></strong> <?= e($d['medical_history'] ?: '—') ?></div>
                  <?php if (!empty($qInfo)): ?>
                    <div style="color:var(--hm-text-muted);margin-top:0.2rem;">
                      ≥50kg: <?= !empty($qInfo['weight_over_50kg']) ? '✓' : '✕' ?> |
                      Chir/Tatouage: <?= !empty($qInfo['recent_surgery_or_tattoo']) ? '⚠' : 'Non' ?> |
                      Fièvre/Inf.: <?= !empty($qInfo['recent_infection_or_fever']) ? '⚠' : 'Non' ?>
                    </div>
                  <?php endif; ?>
                  <div style="margin-top:0.45rem;padding-top:0.45rem;border-top:1px dashed var(--hm-border);">
                    <span class="badge <?= e(fnsStatusBadgeClass((string) $d['fns_verification_status'])) ?>">
                      FNS: <?= e(fnsStatusLabel((string) $d['fns_verification_status'])) ?>
                    </span>
                    <div style="margin-top:0.2rem;">
                      <?= (int) ($d['fns_performed'] ?? 0) === 1 ? ($lang === 'ar' ? 'مُنجز' : 'Réalisé') : ($lang === 'ar' ? 'غير منجز' : 'Non réalisé') ?>
                      <?= $d['fns_exam_date'] ? '• ' . e($d['fns_exam_date']) : '' ?>
                      <?= $d['fns_hemoglobin'] !== null ? '• Hb: ' . e((string) $d['fns_hemoglobin']) . ' g/dL' : '' ?>
                    </div>
                    <?php if (!empty($d['fns_results_summary'])): ?>
                      <div style="color:var(--hm-text-muted);"><?= e($d['fns_results_summary']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($d['fns_report_path'])): ?>
                      <a href="<?= e(baseUrl('donors/fns_file.php?donor_id=' . (int) $d['id'])) ?>" target="_blank" rel="noopener" style="font-weight:700;">
                        📄 <?= e($d['fns_report_original_name'] ?: 'Voir rapport FNS') ?>
                      </a>
                    <?php endif; ?>
                  </div>
                </td>
                <td>
                  <span class="badge <?= $d['medical_eligibility_status'] === 'cleared_by_staff' ? 'badge-optimal' : ($d['medical_eligibility_status'] === 'permanently_deferred' ? 'badge-critical' : 'badge-warning') ?>">
                    <?= e(translateStatus($d['medical_eligibility_status'])) ?>
                  </span>
                  <?php if (!empty($d['assessed_by_name'])): ?>
                    <div style="font-size:0.75rem;color:var(--hm-text-muted);margin-top:0.25rem;"><?= e($d['assessed_by_name']) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if (hasStaffPermission($staffUser, 'can_assess_donors')): ?>
                    <form method="POST" action="<?= e(baseUrl('admin/donors.php')) ?>" style="display:grid;gap:0.38rem;min-width:240px;">
                      <?= csrfField() ?>
                      <input type="hidden" name="donor_id" value="<?= (int) $d['id'] ?>">

                      <select name="blood_group_id" class="form-select" style="padding:0.32rem 0.5rem;font-size:0.8rem;">
                        <option value=""><?= $lang === 'ar' ? '-- الفصيلة (غير معروفة) --' : '-- Groupe (Inconnu) --' ?></option>
                        <?php foreach ($bloodGroups as $bg): ?>
                          <option value="<?= (int) $bg['id'] ?>" <?= (int) ($d['blood_group_id'] ?? 0) === (int) $bg['id'] ? 'selected' : '' ?>><?= e($bg['code']) ?></option>
                        <?php endforeach; ?>
                      </select>

                      <select name="medical_eligibility_status" class="form-select" style="padding:0.32rem 0.5rem;font-size:0.8rem;">
                        <option value="pending_staff_assessment" <?= $d['medical_eligibility_status'] === 'pending_staff_assessment' ? 'selected' : '' ?>><?= e(__('elig_pending')) ?></option>
                        <option value="cleared_by_staff" <?= $d['medical_eligibility_status'] === 'cleared_by_staff' ? 'selected' : '' ?>><?= e(__('elig_cleared')) ?></option>
                        <option value="temporarily_deferred" <?= $d['medical_eligibility_status'] === 'temporarily_deferred' ? 'selected' : '' ?>><?= e(__('elig_temp_deferred')) ?></option>
                        <option value="permanently_deferred" <?= $d['medical_eligibility_status'] === 'permanently_deferred' ? 'selected' : '' ?>><?= e(__('elig_perm_deferred')) ?></option>
                      </select>

                      <select name="fns_verification_status" class="form-select" style="padding:0.32rem 0.5rem;font-size:0.8rem;">
                        <option value="pending" <?= $d['fns_verification_status'] === 'pending' ? 'selected' : '' ?>>FNS: <?= e(__('fns_status_pending')) ?></option>
                        <option value="verified" <?= $d['fns_verification_status'] === 'verified' ? 'selected' : '' ?>>FNS: <?= e(__('fns_status_verified')) ?></option>
                        <option value="requires_review" <?= $d['fns_verification_status'] === 'requires_review' ? 'selected' : '' ?>>FNS: <?= e(__('fns_status_review')) ?></option>
                      </select>

                      <select name="is_available" class="form-select" style="padding:0.32rem 0.5rem;font-size:0.8rem;">
                        <option value="1" <?= (int) $d['is_available'] === 1 ? 'selected' : '' ?>><?= e(__('avail_yes')) ?></option>
                        <option value="0" <?= (int) $d['is_available'] === 0 ? 'selected' : '' ?>><?= e(__('avail_no')) ?></option>
                      </select>

                      <input type="text" name="medical_assessment_notes" class="form-control" style="padding:0.32rem 0.5rem;font-size:0.8rem;" value="<?= e($d['medical_assessment_notes'] ?? '') ?>" placeholder="<?= $lang === 'ar' ? 'ملاحظات الطبيب...' : 'Notes médicales...' ?>">
                      <input type="text" name="fns_staff_notes" class="form-control" style="padding:0.32rem 0.5rem;font-size:0.8rem;" value="<?= e($d['fns_staff_notes'] ?? '') ?>" placeholder="<?= $lang === 'ar' ? 'ملاحظات FNS...' : 'Notes vérification FNS...' ?>">
                      <button type="submit" class="btn btn-primary btn-sm"><?= e(__('btn_save')) ?></button>
                    </form>
                  <?php else: ?>
                    <span style="color:var(--hm-text-muted);font-size:0.8rem;">—</span>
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
