<?php
/**
 * Admin & Hospital Staff Secure Login Portal
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$lang = currentLang();
$activeNav = 'admin_login';
$pageTitle = __('admin_login_title');

$existing = currentUser($pdo);
if ($existing && isStaffRole($existing['role'])) {
    redirectTo('admin/index.php');
}

$error = '';
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $emailInput = cleanEmail($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if (!isValidEmail($emailInput) || $password === '') {
        $error = __('err_required_fields');
    } else {
        $stmt = $pdo->prepare(
            "SELECT u.*, a.id AS admin_id
             FROM users u
             INNER JOIN administrators a ON a.user_id = u.id
             WHERE u.email = :email AND u.is_active = 1 AND u.role IN ('staff', 'admin', 'super_admin')
             LIMIT 1"
        );
        $stmt->execute([':email' => $emailInput]);
        $staff = $stmt->fetch();

        if (!$staff || !password_verify($password, $staff['password_hash'])) {
            logActivity($pdo, 'STAFF_LOGIN_FAILED', 'Échec de connexion portail staff : ' . $emailInput, 'users', null, null, 'guest');
            $error = __('err_invalid_credentials');
        } else {
            loginUserSession($staff);
            $upd = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
            $upd->execute([':id' => (int) $staff['id']]);
            logActivity($pdo, 'STAFF_LOGIN_SUCCESS', 'Connexion personnel CTS réussie.', 'users', (int) $staff['id'], (int) $staff['id'], $staff['role']);
            setFlash('success', __('login_success', ['name' => $staff['full_name']]));
            redirectTo('admin/index.php');
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<main id="mainContent">
  <section class="page-banner">
    <div class="container">
      <h1><?= e(__('admin_login_title')) ?></h1>
      <p><?= e(__('admin_login_subtitle')) ?></p>
    </div>
  </section>

  <section class="container" style="max-width:540px;">
    <div class="card">
      <?php if ($error !== ''): ?>
        <div class="alert alert-error" role="alert"><span><?= e($error) ?></span></div>
      <?php endif; ?>

      <form method="POST" action="<?= e(baseUrl('admin/login.php')) ?>" novalidate>
        <?= csrfField() ?>

        <div class="form-group" style="margin-bottom:1rem;">
          <label class="form-label" for="email"><?= e(__('field_email')) ?> <span class="req">*</span></label>
          <input class="form-control" type="email" id="email" name="email" value="<?= e($emailInput) ?>" required autocomplete="email">
        </div>

        <div class="form-group" style="margin-bottom:1.25rem;">
          <label class="form-label" for="password"><?= e(__('field_password')) ?> <span class="req">*</span></label>
          <input class="form-control" type="password" id="password" name="password" required autocomplete="current-password">
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;"><?= e(__('btn_login')) ?></button>
      </form>

      <div style="margin-top:1.25rem;padding-top:1rem;border-top:1px solid var(--bc-border);font-size:0.88rem;">
        <a href="<?= e(baseUrl('login.php')) ?>"><?= e(__('donor_portal_link')) ?></a>
      </div>
    </div>
  </section>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
