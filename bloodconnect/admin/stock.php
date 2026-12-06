<?php
/**
 * Admin Blood Stock Management & Transactional Movement History
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/stock_helpers.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo);
$lang = currentLang();
$activeNav = 'admin';
$activeAdminPage = 'stock';
$includeDashboardCss = true;
$pageTitle = __('admin_stock');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    requireStaff($pdo, 'can_manage_stock');

    $bloodGroupId = (int) ($_POST['blood_group_id'] ?? 0);
    $movementType = cleanStr($_POST['movement_type'] ?? '', 30);
    $unitsQty = (int) ($_POST['units_qty'] ?? 0);
    $dataSource = cleanStr($_POST['data_source'] ?? 'verified_hospital', 30);
    $reason = cleanStr($_POST['reason'] ?? '', 255);

    $allowedMovements = ['addition', 'deduction', 'adjustment', 'expiry_removal', 'verification_sync'];
    $allowedSources = ['demonstration', 'verified_hospital'];

    if (
        $bloodGroupId <= 0 ||
        !in_array($movementType, $allowedMovements, true) ||
        !in_array($dataSource, $allowedSources, true) ||
        $unitsQty < 0 ||
        ($movementType !== 'adjustment' && $movementType !== 'verification_sync' && $unitsQty <= 0) ||
        $reason === ''
    ) {
        setFlash('error', __('err_required_fields'));
        redirectTo('admin/stock.php');
    }

    try {
        $pdo->beginTransaction();

        $lockStmt = $pdo->prepare(
            'SELECT bs.*, bg.code
             FROM blood_stock bs
             INNER JOIN blood_groups bg ON bg.id = bs.blood_group_id
             WHERE bs.blood_group_id = :bg_id
             FOR UPDATE'
        );
        $lockStmt->execute([':bg_id' => $bloodGroupId]);
        $current = $lockStmt->fetch();

        if (!$current) {
            throw new RuntimeException('Blood group stock row not found.');
        }

        $before = (int) $current['units_available'];
        if ($movementType === 'addition') {
            $after = $before + $unitsQty;
        } elseif ($movementType === 'deduction' || $movementType === 'expiry_removal') {
            $after = $before - $unitsQty;
            if ($after < 0) {
                $pdo->rollBack();
                setFlash('error', $lang === 'ar' ? 'الكمية المراد سحبها تتجاوز المخزون المتوفر.' : 'Impossible de déduire plus que le stock disponible.');
                redirectTo('admin/stock.php');
            }
        } else {
            // adjustment or verification_sync sets exact count
            $after = $unitsQty;
        }

        $delta = $after - $before;
        $isDemo = ($dataSource === 'demonstration') ? 1 : 0;

        $upd = $pdo->prepare(
            'UPDATE blood_stock
             SET units_available = :after,
                 data_source = :source,
                 is_demo_data = :is_demo,
                 last_updated_by = :admin_id,
                 notes = :notes
             WHERE blood_group_id = :bg_id'
        );
        $upd->execute([
            ':after' => $after,
            ':source' => $dataSource,
            ':is_demo' => $isDemo,
            ':admin_id' => (int) $staffUser['admin_id'],
            ':notes' => $reason,
            ':bg_id' => $bloodGroupId,
        ]);

        $mov = $pdo->prepare(
            'INSERT INTO blood_stock_movements (
                blood_group_id, movement_type, units_delta, units_before, units_after,
                reference_type, reason, performed_by_admin_id
             ) VALUES (
                :bg_id, :mtype, :delta, :before, :after,
                :ref_type, :reason, :admin_id
             )'
        );
        $mov->execute([
            ':bg_id' => $bloodGroupId,
            ':mtype' => $movementType,
            ':delta' => $delta,
            ':before' => $before,
            ':after' => $after,
            ':ref_type' => 'manual_stock_update',
            ':reason' => $reason,
            ':admin_id' => (int) $staffUser['admin_id'],
        ]);

        logActivity(
            $pdo,
            'STOCK_UPDATED',
            "Stock {$current['code']} modifié ({$before} -> {$after}, source: {$dataSource}) : {$reason}",
            'blood_stock',
            (int) $current['id']
        );

        $pdo->commit();
        setFlash('success', $lang === 'ar' ? 'تم تحديث المخزون وتسجيل الحركة بنجاح.' : 'Stock mis à jour et mouvement journalisé.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Stock update error: ' . $e->getMessage());
        setFlash('error', __('err_server'));
    }

    redirectTo('admin/stock.php');
}

$stockRows = fetchAllBloodStock($pdo);
$movements = $pdo->query(
    'SELECT m.*, bg.code AS blood_code, u.full_name AS admin_name
     FROM blood_stock_movements m
     INNER JOIN blood_groups bg ON bg.id = m.blood_group_id
     LEFT JOIN administrators a ON a.id = m.performed_by_admin_id
     LEFT JOIN users u ON u.id = a.user_id
     ORDER BY m.created_at DESC
     LIMIT 30'
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-shell">
  <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>
  <main class="admin-main" id="mainContent">
    <div class="admin-topbar">
      <h1><?= e(__('admin_stock')) ?></h1>
      <button type="button" class="btn btn-outline btn-sm admin-sidebar-toggle" id="adminSidebarToggle">☰ Menu</button>
    </div>

    <?php if (hasStaffPermission($staffUser, 'can_manage_stock')): ?>
    <div class="card" style="margin-bottom:1.5rem;">
      <h2 style="margin-top:0;font-size:1.15rem;color:var(--bc-burgundy);">
        <?= $lang === 'ar' ? 'تحديث مخزون الدم (معاملة آمنة)' : 'Mettre à jour le stock (Transaction atomique)' ?>
      </h2>
      <form method="POST" action="<?= e(baseUrl('admin/stock.php')) ?>">
        <?= csrfField() ?>
        <div class="grid-4">
          <div class="form-group">
            <label class="form-label" for="blood_group_id"><?= e(__('field_blood_group')) ?></label>
            <select class="form-select" id="blood_group_id" name="blood_group_id" required>
              <?php foreach ($stockRows as $s): ?>
                <option value="<?= (int) $s['blood_group_id'] ?>">
                  <?= e($s['code']) ?> (<?= (int) $s['units_available'] ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="movement_type"><?= $lang === 'ar' ? 'نوع العملية' : 'Opération' ?></label>
            <select class="form-select" id="movement_type" name="movement_type" required>
              <option value="addition"><?= $lang === 'ar' ? 'إضافة أكياس (+)' : 'Ajout (+)' ?></option>
              <option value="deduction"><?= $lang === 'ar' ? 'سحب / صرف (-)' : 'Déduction (-)' ?></option>
              <option value="expiry_removal"><?= $lang === 'ar' ? 'إتلاف منتهي الصلاحية (-)' : 'Retrait péremption (-)' ?></option>
              <option value="verification_sync"><?= $lang === 'ar' ? 'ضبط الكمية الدقيقة الموثقة (=)' : 'Inventaire vérifié exact (=)' ?></option>
              <option value="adjustment"><?= $lang === 'ar' ? 'تعديل الرصيد (=)' : 'Ajustement direct (=)' ?></option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="units_qty"><?= $lang === 'ar' ? 'العدد (أكياس)' : 'Nombre de poches' ?></label>
            <input class="form-control" type="number" id="units_qty" name="units_qty" min="0" max="500" value="1" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="data_source"><?= e(__('stock_source_label')) ?></label>
            <select class="form-select" id="data_source" name="data_source" required>
              <option value="verified_hospital"><?= e(__('data_badge_verified')) ?></option>
              <option value="demonstration"><?= e(__('data_badge_demo')) ?></option>
            </select>
          </div>

          <div class="form-group full-width">
            <label class="form-label" for="reason"><?= $lang === 'ar' ? 'سبب الحركة / المرجع' : 'Motif / Référence du mouvement' ?></label>
            <input class="form-control" type="text" id="reason" name="reason" required placeholder="<?= $lang === 'ar' ? 'مثال: جرد يومي موثق بمركز حقن الدم' : 'Ex : Inventaire vérifié du matin au CTS' ?>">
          </div>
        </div>
        <div style="margin-top:1rem;">
          <button type="submit" class="btn btn-primary"><?= e(__('btn_save')) ?></button>
        </div>
      </form>
    </div>
    <?php endif; ?>

    <div class="grid-4" style="margin-bottom:1.5rem;">
      <?php foreach ($stockRows as $row): ?>
        <div class="card">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.5rem;">
            <strong style="font-size:1.25rem;color:var(--bc-burgundy);"><?= e($row['code']) ?></strong>
            <span class="badge badge-<?= e($row['computed_status']) ?>"><?= e(stockStatusLabel($row['computed_status'])) ?></span>
          </div>
          <div style="font-size:1.45rem;font-weight:800;margin-bottom:0.4rem;">
            <?= (int) $row['units_available'] ?> <small style="font-weight:500;color:var(--bc-text-muted);">/ <?= (int) $row['target_capacity'] ?></small>
          </div>
          <div class="progress-track" style="margin-bottom:0.55rem;">
            <div class="progress-fill status-<?= e($row['computed_status']) ?>" data-progress="<?= (int) $row['fill_percent'] ?>"></div>
          </div>
          <span class="badge <?= $row['is_demo_data'] ? 'badge-demo' : 'badge-verified' ?>">
            <?= e($row['is_demo_data'] ? __('data_badge_demo') : __('data_badge_verified')) ?>
          </span>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="card">
      <h2 style="margin-top:0;font-size:1.15rem;color:var(--bc-burgundy);">
        <?= $lang === 'ar' ? 'سجل حركات المخزون' : 'Historique des mouvements de stock' ?>
      </h2>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th><?= e(__('col_date')) ?></th>
              <th><?= e(__('col_blood_group')) ?></th>
              <th><?= $lang === 'ar' ? 'النوع' : 'Type' ?></th>
              <th><?= $lang === 'ar' ? 'التغيير' : 'Delta' ?></th>
              <th><?= $lang === 'ar' ? 'قبل ← بعد' : 'Avant → Après' ?></th>
              <th><?= $lang === 'ar' ? 'السبب' : 'Motif' ?></th>
              <th><?= e(__('col_staff')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($movements as $m): ?>
              <tr>
                <td><?= e(date('d/m/Y H:i', strtotime((string) $m['created_at']))) ?></td>
                <td><span class="badge badge-neutral"><?= e($m['blood_code']) ?></span></td>
                <td><?= e($m['movement_type']) ?></td>
                <td><strong><?= $m['units_delta'] >= 0 ? '+' . (int) $m['units_delta'] : (int) $m['units_delta'] ?></strong></td>
                <td><?= (int) $m['units_before'] ?> → <?= (int) $m['units_after'] ?></td>
                <td><?= e($m['reason']) ?></td>
                <td><?= e($m['admin_name'] ?: '—') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
