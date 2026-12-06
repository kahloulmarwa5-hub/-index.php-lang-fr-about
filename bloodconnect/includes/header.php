<?php
/**
 * Shared HTML Header & Navigation Bar
 * Expected optional variables: $pageTitle, $activeNav, $includeDashboardCss, $pdo
 */

declare(strict_types=1);

$lang = currentLang();
$dir = htmlDir();
$docTitle = isset($pageTitle) && $pageTitle !== '' ? ($pageTitle . ' | ' . __('app_name')) : __('app_name');
$currentUser = isset($pdo) && $pdo instanceof PDO ? currentUser($pdo) : null;
$activeNav = $activeNav ?? '';
$flashes = consumeFlashes();
$isHomePage = ($activeNav === 'home');
$homeBase = $isHomePage ? '' : baseUrl('index.php');
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="bc-base-url" content="<?= e(baseUrl()) ?>">
  <meta name="bc-csrf-token" content="<?= e(getCsrfToken()) ?>">
  <title><?= e($docTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&family=Playfair+Display:ital,wght@0,600;0,700;1,600;1,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/main.css')) ?>">
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/animations.css')) ?>">
  <?php if (!empty($includeDashboardCss)): ?>
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/dashboard.css')) ?>">
  <?php endif; ?>
</head>
<body class="<?= !empty($includeDashboardCss) ? 'admin-body' : '' ?>">
<a class="skip-link" href="#mainContent"><?= $lang === 'ar' ? 'انتقل إلى المحتوى' : 'Aller au contenu principal' ?></a>

<header class="site-header">
  <div class="container">
    <nav class="navbar" aria-label="<?= $lang === 'ar' ? 'التنقل الرئيسي' : 'Navigation principale' ?>">
      <a href="<?= e(baseUrl('index.php')) ?>" class="brand">
        <span class="brand-logo-wrap">
          <img src="<?= e(baseUrl('assets/images/logo.svg')) ?>" alt="Hôpital Mohamed Boudiaf – Bouira">
        </span>
        <span class="brand-text">
          <span class="brand-title">Blood<span>Connect</span></span>
          <span class="brand-sub"><?= e(__('hospital_name')) ?></span>
        </span>
      </a>

      <ul class="nav-links" id="primaryNav">
        <li>
          <a href="<?= e(baseUrl('index.php')) ?>" class="nav-pill-link <?= $activeNav === 'home' ? 'active' : '' ?>">
            <svg class="nav-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 10.5L12 3l9 7.5"/><path d="M5 10v10a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V10"/></svg>
            <span><?= e(__('nav_home')) ?></span>
          </a>
        </li>
        <li>
          <a href="<?= e($homeBase . '#about') ?>" class="nav-pill-link">
            <span><?= e(__('nav_about')) ?></span>
          </a>
        </li>
        <li class="nav-dropdown">
          <button type="button" class="nav-pill-link nav-dropdown-toggle <?= in_array($activeNav, ['stock', 'register', 'appointments', 'requests'], true) ? 'active' : '' ?>" aria-expanded="false">
            <span><?= e(__('nav_services')) ?></span>
            <svg class="nav-caret" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06z" clip-rule="evenodd"/></svg>
          </button>
          <ul class="nav-dropdown-menu">
            <li><a href="<?= e(baseUrl('donors/register.php')) ?>" class="<?= $activeNav === 'register' ? 'active' : '' ?>"><?= e(__('nav_register')) ?></a></li>
            <li><a href="<?= e(baseUrl('appointments/index.php')) ?>" class="<?= $activeNav === 'appointments' ? 'active' : '' ?>"><?= e(__('nav_appointments')) ?></a></li>
            <li><a href="<?= e(baseUrl('requests/index.php')) ?>" class="<?= $activeNav === 'requests' ? 'active' : '' ?>"><?= e(__('nav_requests')) ?></a></li>
            <li><a href="<?= e(baseUrl('blood-stock/index.php')) ?>" class="<?= $activeNav === 'stock' ? 'active' : '' ?>"><?= e(__('nav_stock')) ?></a></li>
          </ul>
        </li>
        <li class="nav-dropdown">
          <button type="button" class="nav-pill-link nav-dropdown-toggle <?= in_array($activeNav, ['history', 'search'], true) ? 'active' : '' ?>" aria-expanded="false">
            <span><?= e(__('nav_infos')) ?></span>
            <svg class="nav-caret" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06z" clip-rule="evenodd"/></svg>
          </button>
          <ul class="nav-dropdown-menu">
            <li><a href="<?= e($homeBase . '#conditions') ?>"><?= e(__('nav_conditions')) ?></a></li>
            <li><a href="<?= e($homeBase . '#fns') ?>"><?= e(__('nav_fns')) ?></a></li>
            <?php if ($currentUser && $currentUser['role'] === 'donor'): ?>
              <li><a href="<?= e(baseUrl('history/index.php')) ?>" class="<?= $activeNav === 'history' ? 'active' : '' ?>"><?= e(__('nav_history')) ?></a></li>
            <?php elseif ($currentUser && isStaffRole($currentUser['role'])): ?>
              <li><a href="<?= e(baseUrl('donors/search.php')) ?>" class="<?= $activeNav === 'search' ? 'active' : '' ?>"><?= e(__('nav_search_donors')) ?></a></li>
            <?php else: ?>
              <li><a href="<?= e(baseUrl('admin/login.php')) ?>"><?= e(__('nav_admin')) ?></a></li>
            <?php endif; ?>
          </ul>
        </li>
        <li>
          <a href="<?= e($homeBase . '#contact') ?>" class="nav-pill-link">
            <span><?= e(__('nav_contact')) ?></span>
          </a>
        </li>
        <?php if ($currentUser && $currentUser['role'] === 'donor'): ?>
          <li>
            <a href="<?= e(baseUrl('dashboard/index.php')) ?>" class="nav-pill-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>">
              <span><?= e(__('nav_dashboard')) ?></span>
            </a>
          </li>
        <?php elseif ($currentUser && isStaffRole($currentUser['role'])): ?>
          <li>
            <a href="<?= e(baseUrl('admin/index.php')) ?>" class="nav-pill-link <?= $activeNav === 'admin' ? 'active' : '' ?>">
              <span><?= e(__('nav_admin')) ?></span>
            </a>
          </li>
        <?php endif; ?>
      </ul>

      <div class="nav-actions">
        <div class="lang-switcher" role="group" aria-label="<?= e(__('switch_lang_label')) ?>">
          <button type="button" class="lang-btn <?= $lang === 'fr' ? 'active' : '' ?>" data-switch-lang="fr">FR</button>
          <button type="button" class="lang-btn <?= $lang === 'ar' ? 'active' : '' ?>" data-switch-lang="ar">AR</button>
        </div>

        <?php if ($currentUser): ?>
          <form action="<?= e(baseUrl('logout.php')) ?>" method="POST" style="display:inline;">
            <?= csrfField() ?>
            <button type="submit" class="btn-header-auth"><?= e(__('nav_logout')) ?></button>
          </form>
        <?php else: ?>
          <a href="<?= e(baseUrl('login.php')) ?>" class="btn-header-auth <?= in_array($activeNav, ['login', 'admin_login'], true) ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <span><?= e(__('nav_login')) ?></span>
          </a>
        <?php endif; ?>

        <button type="button" class="nav-toggle" id="navToggle" aria-controls="primaryNav" aria-expanded="false" aria-label="Menu">
          ☰
        </button>
      </div>
    </nav>
  </div>
</header>

<?php if (!empty($flashes)): ?>
  <div class="container" style="margin-top: 1rem;">
    <?php foreach ($flashes as $f): ?>
      <?php $cls = in_array($f['type'], ['success', 'error', 'warning', 'info'], true) ? $f['type'] : 'info'; ?>
      <div class="alert alert-<?= e($cls) ?>" role="alert">
        <span><?= e($f['message']) ?></span>
        <button type="button" class="bc-modal-close" data-dismiss-alert aria-label="Close">&times;</button>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
