<?php
/**
 * Admin Blood Requests Review & Transactional Fulfillment
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo);
$lang = currentLang();
$activeNav = 'admin';
$activeAdminPage = 'requests';
$includeDashboardCss = true;
$pageTitle = __('admin_requests');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    requireStaff($pdo, 'can_review_requests');

    $reqId = (int) ($_POST['request_id'] ?? 0);
    $newStatus = cleanStr($_POST['status'] ?? '', 30);
    $unitsApproved = $_POST['units_approved'] !== '' ? (int) $_POST['units_approved'] : null;
    $staffNotes = cleanStr($_POST['staff_notes'] ?? '', 500);
    $deductStock = isset($_POST['deduct_stock']) && $_POST['deduct_stock'] === '1';

    $allowedStatuses = ['Pending', 'Under Review', 'Approved', 'Rejected', 'Completed'];
    if ($reqId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
        setFlash('error', __('err_required_fields'));
        redirectTo('admin/requests.php');
    }

    try {
        $pdo->beginTransaction();

        $rStmt = $pdo->prepare('SELECT * FROM blood_requests WHERE id = :id FOR UPDATE');
        $rStmt->execute([':id' => $reqId]);
        $req = $rStmt->fetch();
        if (!$req) {
            throw new RuntimeException('Request not found');
        }

        if ($deductStock && $newStatus === 'Completed') {
            $unitsToDeduct = $unitsApproved !== null && $unitsApproved > 0 ? $unitsApproved : (int) $req['units_requested'];
            $sStmt = $pdo->prepare('SELECT * FROM blood_stock WHERE blood_group_id = :bg FOR UPDATE');
            $sStmt->execute([':bg' => (int) $req['blood_group_id']]);
            $stock = $sStmt->fetch();
            if (!$stock || (int) $stock['units_available'] < $unitsToDeduct) {
                $pdo->rollBack();
                setFlash('error', $lang === 'ar' ? 'المخزون المتوفر غير كافٍ لإتمام هذه العملية.' : 'Stock insuffisant pour déduire et finaliser cette demande.');
                redirectTo('admin/requests.php');
            }
            $before = (int) $stock['units_available'];
            $after = $before - $unitsToDeduct;

            $updStock = $pdo->prepare('UPDATE blood_stock SET units_available = :after, last_updated_by = :aid WHERE id = :sid');
            $updStock->execute([
                ':after' => $after,
                ':aid' => (int) $staffUser['admin_id'],
                ':sid' => (int) $stock['id'],
            ]);

            $mov = $pdo->prepare(
                'INSERT INTO blood_stock_movements (blood_group_id, movement_type, units_delta, units_before, units_after, reference_type, reference_id, reason, performed_by_admin_id)
                 VALUES (:bg, :mtype, :delta, :before, :after, :rtype, :rid, :reason, :aid)'
            );
            $mov->execute([
                ':bg' => (int) $req['blood_group_id'],
                ':mtype' => 'deduction',
                ':delta' => -$unitsToDeduct,
                ':before' => $before,
                ':after' => $after,
                ':rtype' => 'blood_request',
                ':rid' => $reqId,
                ':reason' => 'Délivrance demande ' . $req['request_reference'],
                ':aid' => (int) $staffUser['admin_id'],
            ]);
            $unitsApproved = $unitsToDeduct;
        }

        $updReq = $pdo->prepare(
            'UPDATE blood_requests
             SET status = :status,
                 units_approved = :uapp,
                 staff_notes = :notes,
                 reviewed_by_admin_id = :aid,
                 reviewed_at = NOW()
             WHERE id = :id'
        );
        $updReq->execute([
            ':status' => $newStatus,
            ':uapp' => $unitsApproved,
            ':notes' => $staffNotes !== '' ? $staffNotes : null,
            ':aid' => (int) $staffUser['admin_id'],
            ':id' => $reqId,
        ]);

        logActivity($pdo, 'BLOOD_REQUEST_REVIEWED', "Demande {$req['request_reference']} -> {$newStatus}", 'blood_requests', $reqId);
        $pdo->commit();
        setFlash('success', $lang === 'ar' ? 'تم تحديث حالة طلب الدم.' : 'Statut de la demande mis à jour.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Request review error: ' . $e->getMessage());
        setFlash('error', __('err_server'));
    }

    redirectTo('admin/requests.php');
}

$statusFilter = cleanStr($_GET['status'] ?? '', 30);
$where = '';
$params = [];
if ($statusFilter !== '') {
    $where = 'WHERE br.status = :st';
    $params[':st'] = $statusFilter;
}

$stmt = $pdo->prepare(
    "SELECT br.*, bg.code AS blood_code, u.full_name AS reviewer_name
     FROM blood_requests br
     INNER JOIN blood_groups bg ON bg.id = br.blood_group_id
     LEFT JOIN administrators a ON a.id = br.reviewed_by_admin_id
     LEFT JOIN users u ON u.id = a.user_id
     {$where}
     ORDER BY FIELD(br.urgency, 'critical', 'urgent', 'routine'), br.created_at DESC
     LIMIT 100"
);
$stmt->execute($params);
$requests = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-shell">
  <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>
  <main class="admin-main" id="mainContent">
    <div class="admin-topbar">
      <h1><?= e(__('admin_requests')) ?></h1>
      <button type="button" class="btn btn-outline btn-sm admin-sidebar-toggle" id="adminSidebarToggle">☰ Menu</button>
    </div>

    <div class="card" style="margin-bottom:1.25rem;display:flex;gap:0.5rem;flex-wrap:wrap;">
      <?php foreach (['', 'Pending', 'Under Review', 'Approved', 'Completed', 'Rejected'] as $st): ?>
        <a href="<?= e(baseUrl('admin/requests.php' . ($st !== '' ? '?status=' . urlencode($st) : ''))) ?>"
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
              <th><?= $lang === 'ar' ? 'المرجع / المريض' : 'Réf. / Patient' ?></th>
              <th><?= e(__('col_blood_group')) ?></th>
              <th><?= e(__('field_department')) ?></th>
              <th><?= e(__('field_urgency')) ?></th>
              <th><?= e(__('col_status')) ?></th>
              <th><?= $lang === 'ar' ? 'المراجعة' : 'Décision Staff' ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($requests as $r): ?>
              <tr>
                <td>
                  <strong><?= e($r['request_reference']) ?></strong>
                  <div style="font-size:0.8rem;color:var(--bc-text-muted);"><?= e($r['patient_reference']) ?> • <?= e($r['contact_name']) ?> (<?= e($r['contact_phone']) ?>)</div>
                </td>
                <td><span class="badge badge-neutral"><?= e($r['blood_code']) ?></span> × <?= (int) $r['units_requested'] ?></td>
                <td><?= e($r['department']) ?><div style="font-size:0.78rem;color:var(--bc-text-muted);"><?= e($r['needed_date']) ?></div></td>
                <td>
                  <span class="badge <?= $r['urgency'] === 'critical' ? 'badge-critical' : ($r['urgency'] === 'urgent' ? 'badge-low' : 'badge-info') ?>">
                    <?= e(translateStatus($r['urgency'])) ?>
                  </span>
                </td>
                <td><span class="badge badge-neutral"><?= e(translateStatus($r['status'])) ?></span></td>
                <td>
                  <?php if (hasStaffPermission($staffUser, 'can_review_requests')): ?>
                    <form method="POST" action="<?= e(baseUrl('admin/requests.php')) ?>" style="display:grid;gap:0.35rem;min-width:230px;">
                      <?= csrfField() ?>
                      <input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">
                      <select name="status" class="form-select" style="padding:0.32rem 0.5rem;font-size:0.82rem;">
                        <?php foreach (['Pending', 'Under Review', 'Approved', 'Completed', 'Rejected'] as $opt): ?>
                          <option value="<?= e($opt) ?>" <?= $r['status'] === $opt ? 'selected' : '' ?>><?= e(translateStatus($opt)) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <input type="number" name="units_approved" class="form-control" style="padding:0.32rem 0.5rem;font-size:0.82rem;" min="0" max="20" value="<?= e((string) ($r['units_approved'] ?? $r['units_requested'])) ?>" placeholder="Unités">
                      <input type="text" name="staff_notes" class="form-control" style="padding:0.32rem 0.5rem;font-size:0.82rem;" value="<?= e($r['staff_notes'] ?? '') ?>" placeholder="<?= $lang === 'ar' ? 'ملاحظات...' : 'Notes...' ?>">
                      <label class="checkbox-row" style="font-size:0.78rem;">
                        <input type="checkbox" name="deduct_stock" value="1">
                        <span><?= $lang === 'ar' ? 'خصم من المخزون عند الإكمال' : 'Déduire du stock si Terminée' ?></span>
                      </label>
                      <button type="submit" class="btn btn-primary btn-sm"><?= e(__('btn_update')) ?></button>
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
