<?php
/**
 * Admin Donation Records Management (Transactional Recording & Optional Stock Increment)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo);
$lang = currentLang();
$activeNav = 'admin';
$activeAdminPage = 'donations';
$includeDashboardCss = true;
$pageTitle = __('admin_donations');
global $appConfig;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    requireStaff($pdo, 'can_assess_donors');

    $donorId = (int) ($_POST['donor_id'] ?? 0);
    $donationDate = cleanStr($_POST['donation_date'] ?? date('Y-m-d'), 20);
    $volumeMl = (int) ($_POST['volume_ml'] ?? 450);
    $status = cleanStr($_POST['status'] ?? 'Cleared & Stocked', 30);
    $department = cleanStr($_POST['department'] ?? 'Centre de Transfusion Sanguine (CTS)', 120);
    $notes = cleanStr($_POST['notes'] ?? '', 500);
    $addToStock = isset($_POST['add_to_stock']) && $_POST['add_to_stock'] === '1';

    $allowedStatus = ['Recorded', 'Screened', 'Cleared & Stocked', 'Deferred'];

    if ($donorId <= 0 || !isValidDateYmd($donationDate) || $volumeMl < 200 || $volumeMl > 550 || !in_array($status, $allowedStatus, true)) {
        setFlash('error', __('err_required_fields'));
        redirectTo('admin/donations.php');
    }

    try {
        $pdo->beginTransaction();

        $dStmt = $pdo->prepare('SELECT id, donor_reference, blood_group_id FROM donors WHERE id = :id FOR UPDATE');
        $dStmt->execute([':id' => $donorId]);
        $donor = $dStmt->fetch();
        if (!$donor) {
            throw new RuntimeException('Donor not found');
        }
        if (empty($donor['blood_group_id'])) {
            $pdo->rollBack();
            setFlash('error', $lang === 'ar'
                ? 'يرجى تحديد فصيلة دم المتبرع أولاً من صفحة إدارة المتبرعين قبل تسجيل التبرع.'
                : 'Veuillez d\'abord renseigner le groupe sanguin du donneur dans Gestion Donneurs.');
            redirectTo('admin/donations.php');
        }

        $donRef = generateUniqueReference($pdo, 'donations', 'donation_reference', 'DON-BR');
        $ins = $pdo->prepare(
            'INSERT INTO donations (
                donation_reference, donor_id, blood_group_id, donation_date,
                volume_ml, units_collected, status, department, recorded_by_admin_id, notes, is_demo_data
             ) VALUES (
                :ref, :did, :bg, :ddate,
                :vol, 1, :st, :dept, :aid, :notes, 0
             )'
        );
        $ins->execute([
            ':ref' => $donRef,
            ':did' => $donorId,
            ':bg' => (int) $donor['blood_group_id'],
            ':ddate' => $donationDate,
            ':vol' => $volumeMl,
            ':st' => $status,
            ':dept' => $department,
            ':aid' => (int) $staffUser['admin_id'],
            ':notes' => $notes !== '' ? $notes : null,
        ]);
        $newDonId = (int) $pdo->lastInsertId();

        if ($status !== 'Deferred') {
            $updDonor = $pdo->prepare(
                'UPDATE donors
                 SET total_donations = total_donations + 1,
                     previous_donation_date = :ddate
                 WHERE id = :id'
            );
            $updDonor->execute([':ddate' => $donationDate, ':id' => $donorId]);
        }

        if ($addToStock && $status === 'Cleared & Stocked') {
            $sStmt = $pdo->prepare('SELECT * FROM blood_stock WHERE blood_group_id = :bg FOR UPDATE');
            $sStmt->execute([':bg' => (int) $donor['blood_group_id']]);
            $stock = $sStmt->fetch();
            if ($stock) {
                $before = (int) $stock['units_available'];
                $after = $before + 1;
                $updS = $pdo->prepare(
                    "UPDATE blood_stock
                     SET units_available = :after,
                         data_source = 'verified_hospital',
                         is_demo_data = 0,
                         last_updated_by = :aid
                     WHERE id = :sid"
                );
                $updS->execute([
                    ':after' => $after,
                    ':aid' => (int) $staffUser['admin_id'],
                    ':sid' => (int) $stock['id'],
                ]);

                $mov = $pdo->prepare(
                    'INSERT INTO blood_stock_movements (
                        blood_group_id, movement_type, units_delta, units_before, units_after,
                        reference_type, reference_id, reason, performed_by_admin_id
                     ) VALUES (:bg, :mtype, 1, :before, :after, :rtype, :rid, :reason, :aid)'
                );
                $mov->execute([
                    ':bg' => (int) $donor['blood_group_id'],
                    ':mtype' => 'addition',
                    ':before' => $before,
                    ':after' => $after,
                    ':rtype' => 'donation',
                    ':rid' => $newDonId,
                    ':reason' => 'Don qualifié ' . $donRef,
                    ':aid' => (int) $staffUser['admin_id'],
                ]);
            }
        }

        logActivity($pdo, 'DONATION_RECORDED', "Don enregistré : {$donRef} pour {$donor['donor_reference']}", 'donations', $newDonId);
        $pdo->commit();
        setFlash('success', $lang === 'ar' ? "تم تسجيل التبرع بنجاح ({$donRef})." : "Don enregistré avec succès ({$donRef}).");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Donation record error: ' . $e->getMessage());
        setFlash('error', __('err_server'));
    }

    redirectTo('admin/donations.php');
}

$donorsList = $pdo->query(
    'SELECT d.id, d.donor_reference, d.full_name, COALESCE(bg.code, "?") AS blood_code
     FROM donors d
     LEFT JOIN blood_groups bg ON bg.id = d.blood_group_id
     ORDER BY d.full_name ASC'
)->fetchAll();

$donations = $pdo->query(
    'SELECT dn.*, d.donor_reference, d.full_name AS donor_name, bg.code AS blood_code, u.full_name AS staff_name
     FROM donations dn
     INNER JOIN donors d ON d.id = dn.donor_id
     INNER JOIN blood_groups bg ON bg.id = dn.blood_group_id
     INNER JOIN administrators a ON a.id = dn.recorded_by_admin_id
     INNER JOIN users u ON u.id = a.user_id
     ORDER BY dn.donation_date DESC, dn.created_at DESC
     LIMIT 100'
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-shell">
  <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>
  <main class="admin-main" id="mainContent">
    <div class="admin-topbar">
      <h1><?= e(__('admin_donations')) ?></h1>
      <button type="button" class="btn btn-outline btn-sm admin-sidebar-toggle" id="adminSidebarToggle">☰ Menu</button>
    </div>

    <?php if (hasStaffPermission($staffUser, 'can_assess_donors')): ?>
    <div class="card" style="margin-bottom:1.5rem;">
      <h2 style="margin-top:0;font-size:1.15rem;color:var(--bc-burgundy);">
        <?= $lang === 'ar' ? 'تسجيل عملية تبرع جديدة' : 'Enregistrer un nouveau don' ?>
      </h2>
      <form method="POST" action="<?= e(baseUrl('admin/donations.php')) ?>">
        <?= csrfField() ?>
        <div class="grid-4">
          <div class="form-group">
            <label class="form-label" for="donor_id"><?= $lang === 'ar' ? 'المتبرع' : 'Donneur' ?></label>
            <select class="form-select" id="donor_id" name="donor_id" required>
              <option value=""><?= e(__('select_option')) ?></option>
              <?php foreach ($donorsList as $dl): ?>
                <option value="<?= (int) $dl['id'] ?>">
                  <?= e($dl['donor_reference'] . ' — ' . $dl['full_name'] . ' (' . $dl['blood_code'] . ')') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="donation_date"><?= e(__('col_date')) ?></label>
            <input class="form-control" type="date" id="donation_date" name="donation_date" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="volume_ml"><?= e(__('col_volume')) ?> (ml)</label>
            <input class="form-control" type="number" id="volume_ml" name="volume_ml" min="200" max="550" value="450" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="status"><?= e(__('col_status')) ?></label>
            <select class="form-select" id="status" name="status" required>
              <option value="Cleared & Stocked"><?= e(translateStatus('Cleared & Stocked')) ?></option>
              <option value="Screened"><?= e(translateStatus('Screened')) ?></option>
              <option value="Recorded"><?= e(translateStatus('Recorded')) ?></option>
              <option value="Deferred"><?= e(translateStatus('Deferred')) ?></option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="department"><?= e(__('col_department')) ?></label>
            <input class="form-control" type="text" id="department" name="department" value="Centre de Transfusion Sanguine (CTS)" required>
          </div>

          <div class="form-group" style="grid-column:span 2;">
            <label class="form-label" for="notes"><?= e(__('field_notes')) ?></label>
            <input class="form-control" type="text" id="notes" name="notes">
          </div>

          <div class="form-group" style="justify-content:flex-end;">
            <label class="checkbox-row">
              <input type="checkbox" name="add_to_stock" value="1" checked>
              <span><?= $lang === 'ar' ? 'إضافة +1 كيس إلى المخزون الموثق' : 'Ajouter +1 poche au stock vérifié' ?></span>
            </label>
          </div>
        </div>
        <div style="margin-top:1rem;">
          <button type="submit" class="btn btn-primary"><?= e(__('btn_save')) ?></button>
        </div>
      </form>
    </div>
    <?php endif; ?>

    <div class="card">
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th><?= e(__('col_donation_ref')) ?></th>
              <th><?= e(__('col_donor_ref')) ?></th>
              <th><?= e(__('field_full_name')) ?></th>
              <th><?= e(__('col_blood_group')) ?></th>
              <th><?= e(__('col_date')) ?></th>
              <th><?= e(__('col_volume')) ?></th>
              <th><?= e(__('col_status')) ?></th>
              <th><?= e(__('col_staff')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($donations as $dn): ?>
              <tr>
                <td><strong><?= e($dn['donation_reference']) ?></strong></td>
                <td><?= e($dn['donor_reference']) ?></td>
                <td><?= e($dn['donor_name']) ?></td>
                <td><span class="badge badge-neutral"><?= e($dn['blood_code']) ?></span></td>
                <td><?= e($dn['donation_date']) ?></td>
                <td><?= (int) $dn['volume_ml'] ?> ml</td>
                <td><span class="badge badge-optimal"><?= e(translateStatus($dn['status'])) ?></span></td>
                <td><?= e($dn['staff_name']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
