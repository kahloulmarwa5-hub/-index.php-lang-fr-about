<?php
/**
 * Admin Password Management & Account Security Settings
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo);
$lang = currentLang();
$activeNav = 'admin';
$activeAdminPage = 'settings';
$includeDashboardCss = true;
$pageTitle = __('admin_settings');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $currentPwd = (string) ($_POST['current_password'] ?? '');
    $newPwd = (string) ($_POST['new_password'] ?? '');
    $confirmPwd = (string) ($_POST['confirm_password'] ?? '');

    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int) $staffUser['id']]);
    $hash = (string) $stmt->fetchColumn();

    if (!password_verify($currentPwd, $hash)) {
        setFlash('error', $lang === 'ar' ? 'كلمة المرور الحالية غير صحيحة.' : 'Mot de passe actuel incorrect.');
    } elseif (strlen($newPwd) < 8) {
        setFlash('error', __('err_password_length'));
    } elseif ($newPwd !== $confirmPwd) {
        setFlash('error', __('err_password_mismatch'));
    } else {
        $upd = $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id');
        $upd->execute([':h' => password_hash($newPwd, PASSWORD_BCRYPT), ':id' => (int) $staffUser['id']]);
        logActivity($pdo, 'PASSWORD_CHANGED', 'Mot de passe personnel modifié.', 'users', (int) $staffUser['id']);
        setFlash('success', $lang === 'ar' ? 'تم تحديث كلمة المرور بنجاح.' : 'Mot de passe mis à jour avec succès.');
    }
    redirectTo('admin/settings.php');
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-shell">
  <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>
  <main class="admin-main" id="mainContent">
    <div class="admin-topbar">
      <h1><?= e(__('admin_settings')) ?></h1>
      <button type="button" class="btn btn-outline btn-sm admin-sidebar-toggle" id="adminSidebarToggle">☰ Menu</button>
    </div>

    <div class="card" style="max-width:560px;">
      <h2 style="margin-top:0;font-size:1.15rem;color:var(--bc-burgundy);">
        <?= $lang === 'ar' ? 'تغيير كلمة المرور' : 'Changer mon mot de passe' ?>
      </h2>
      <form method="POST" action="<?= e(baseUrl('admin/settings.php')) ?>">
        <?= csrfField() ?>
        <div class="form-group" style="margin-bottom:1rem;">
          <label class="form-label" for="current_password"><?= $lang === 'ar' ? 'كلمة المرور الحالية' : 'Mot de passe actuel' ?></label>
          <input class="form-control" type="password" id="current_password" name="current_password" required>
        </div>
        <div class="form-group" style="margin-bottom:1rem;">
          <label class="form-label" for="new_password"><?= $lang === 'ar' ? 'كلمة المرور الجديدة (8 أحرف على الأقل)' : 'Nouveau mot de passe (min 8 caractères)' ?></label>
          <input class="form-control" type="password" id="new_password" name="new_password" minlength="8" required>
        </div>
        <div class="form-group" style="margin-bottom:1.25rem;">
          <label class="form-label" for="confirm_password"><?= e(__('field_password_confirm')) ?></label>
          <input class="form-control" type="password" id="confirm_password" name="confirm_password" minlength="8" required>
        </div>
        <button type="submit" class="btn btn-primary"><?= e(__('btn_update')) ?></button>
      </form>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
