<?php
/**
 * Shared Footer & JavaScript Imports
 */

declare(strict_types=1);
$lang = currentLang();
?>
<footer class="site-footer">
  <div class="container">
    <div class="footer-grid">
      <div>
        <h4><?= e(__('app_name')) ?> — <?= e(__('hospital_name')) ?></h4>
        <p class="footer-desc"><?= e(__('footer_about')) ?></p>
        <p class="footer-loc">📍 <?= e(__('footer_location')) ?></p>
      </div>

      <div>
        <h4><?= e(__('footer_links_title')) ?></h4>
        <ul class="footer-links">
          <li><a href="<?= e(baseUrl('blood-stock/index.php')) ?>"><?= e(__('nav_stock')) ?></a></li>
          <li><a href="<?= e(baseUrl('donors/register.php')) ?>"><?= e(__('nav_register')) ?></a></li>
          <li><a href="<?= e(baseUrl('appointments/index.php')) ?>"><?= e(__('nav_appointments')) ?></a></li>
          <li><a href="<?= e(baseUrl('requests/index.php')) ?>"><?= e(__('nav_requests')) ?></a></li>
          <li><a href="<?= e(baseUrl('admin/login.php')) ?>"><?= e(__('nav_admin')) ?></a></li>
        </ul>
      </div>

      <div>
        <h4><?= e(__('footer_hours_title')) ?></h4>
        <ul class="footer-links">
          <li><?= e(__('footer_hours_1')) ?></li>
          <li><?= e(__('footer_hours_2')) ?></li>
          <li><?= $lang === 'ar' ? 'الهاتف: 026.94.01.00' : 'Tél : 026.94.01.00' ?></li>
        </ul>
      </div>
    </div>

    <div class="footer-bottom">
      <span>&copy; <?= date('Y') ?> <?= e(__('footer_rights')) ?></span>
      <span><?= e(__('cts_service')) ?></span>
    </div>
  </div>
</footer>

<script src="<?= e(baseUrl('assets/js/i18n.js')) ?>"></script>
<script src="<?= e(baseUrl('assets/js/main.js')) ?>"></script>
<script src="<?= e(baseUrl('assets/js/animations.js')) ?>"></script>
<script src="<?= e(baseUrl('assets/js/forms.js')) ?>"></script>
<?php if (!empty($includeDashboardJs)): ?>
<script src="<?= e(baseUrl('assets/js/dashboard.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
