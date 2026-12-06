<?php
/**
 * Donor & User Login Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

$pdo = getDBConnection();
$lang = currentLang();
$activeNav = 'login';
$pageTitle = __('login_title');

$existing = currentUser($pdo);
if ($existing) {
    if (isStaffRole($existing['role'])) {
        redirectTo('admin/index.php');
    }
    redirectTo('dashboard/index.php');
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
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email AND is_active = 1 LIMIT 1');
        $stmt->execute([':email' => $emailInput]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            logActivity($pdo, 'LOGIN_FAILED', 'Tentative de connexion échouée pour ' . $emailInput, 'users', null, null, 'guest');
            $error = __('err_invalid_credentials');
        } else {
            loginUserSession($user);
            $upd = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
            $upd->execute([':id' => (int) $user['id']]);
            logActivity($pdo, 'LOGIN_SUCCESS', 'Connexion réussie.', 'users', (int) $user['id'], (int) $user['id'], $user['role']);
            setFlash('success', __('login_success', ['name' => $user['full_name']]));

            if (isStaffRole($user['role'])) {
                redirectTo('admin/index.php');
            }
            redirectTo('dashboard/index.php');
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<main id="mainContent">
  <section class="page-banner">
    <div class="container">
      <h1><?= e(__('login_title')) ?></h1>
      <p><?= e(__('login_subtitle')) ?></p>
    </div>
  </section>

  <section class="container" style="max-width: 540px;">
    <div class="card">
      <?php if ($error !== ''): ?>
        <div class="alert alert-error" role="alert"><span><?= e($error) ?></span></div>
      <?php endif; ?>

      <form method="POST" action="<?= e(baseUrl('login.php')) ?>" novalidate>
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

      <div style="margin-top:1.25rem;padding-top:1rem;border-top:1px solid var(--bc-border);display:flex;justify-content:space-between;flex-wrap:wrap;gap:0.5rem;font-size:0.88rem;">
        <a href="<?= e(baseUrl('donors/register.php')) ?>"><?= e(__('nav_register')) ?></a>
        <a href="<?= e(baseUrl('admin/login.php')) ?>"><?= e(__('staff_portal_link')) ?></a>
      </div>
    </div>
  </section>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
