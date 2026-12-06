<?php
/**
 * Public Blood Stock Display (MySQL-backed, Demo vs Verified clearly distinguished)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/stock_helpers.php';

$pdo = getDBConnection();
$lang = currentLang();
$activeNav = 'stock';
$pageTitle = __('stock_title');

$stockRows = fetchAllBloodStock($pdo);
$hasDemo = false;
$totalUnits = 0;
foreach ($stockRows as $s) {
    $totalUnits += (int) $s['units_available'];
    if ((int) $s['is_demo_data'] === 1 || $s['data_source'] === 'demonstration') {
        $hasDemo = true;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<main id="mainContent">
  <section class="page-banner">
    <div class="container">
      <h1><?= e(__('stock_title')) ?></h1>
      <p><?= e(__('stock_subtitle')) ?></p>
    </div>
  </section>

  <section class="container">
    <?php if ($hasDemo): ?>
      <div class="alert alert-warning">
        <div>
          <strong>⚠ <?= e(__('demo_banner_title')) ?>:</strong>
          <span><?= e(__('demo_banner_desc')) ?></span>
        </div>
        <span class="badge badge-demo"><?= e(__('data_badge_demo')) ?></span>
      </div>
    <?php endif; ?>

    <div class="grid-4" style="margin-bottom:2rem;">
      <?php foreach ($stockRows as $row): ?>
        <article class="card card-interactive blood-card reveal">
          <div class="blood-card-top">
            <div class="blood-badge"><?= e($row['code']) ?></div>
            <div style="text-align:end;">
              <span class="badge badge-<?= e($row['computed_status']) ?>"><?= e(stockStatusLabel($row['computed_status'])) ?></span>
              <div style="margin-top:0.35rem;">
                <span class="badge <?= $row['is_demo_data'] ? 'badge-demo' : 'badge-verified' ?>">
                  <?= e($row['is_demo_data'] ? __('data_badge_demo') : __('data_badge_verified')) ?>
                </span>
              </div>
            </div>
          </div>

          <div>
            <strong style="font-size:1.75rem;color:var(--bc-burgundy);"><?= (int) $row['units_available'] ?></strong>
            <span style="color:var(--bc-text-muted);">/ <?= (int) $row['target_capacity'] ?> <?= e(__('stock_units')) ?></span>
          </div>

          <div class="progress-track">
            <div class="progress-fill status-<?= e($row['computed_status']) ?>" data-progress="<?= (int) $row['fill_percent'] ?>"></div>
          </div>

          <div style="font-size:0.82rem;color:var(--bc-text-muted);display:grid;gap:0.25rem;">
            <div><strong><?= e(__('stock_donate_to')) ?>:</strong> <?= e($row['can_donate_to']) ?></div>
            <div><strong><?= e(__('stock_receive_from')) ?>:</strong> <?= e($row['can_receive_from']) ?></div>
            <div><strong><?= e(__('stock_updated_at')) ?>:</strong> <?= e(date('d/m/Y H:i', strtotime((string) $row['updated_at']))) ?></div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

    <div class="card" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:1rem;">
      <div>
        <strong style="color:var(--bc-burgundy);"><?= e(__('stat_units_available')) ?>: <?= $totalUnits ?> <?= e(__('stock_units')) ?></strong>
        <p style="margin:0.25rem 0 0;color:var(--bc-text-muted);font-size:0.9rem;"><?= e(__('hero_verified_note')) ?></p>
      </div>
      <div style="display:flex;gap:0.75rem;flex-wrap:wrap;">
        <a href="<?= e(baseUrl('appointments/index.php')) ?>" class="btn btn-primary"><?= e(__('cta_book_appointment')) ?></a>
        <a href="<?= e(baseUrl('requests/index.php')) ?>" class="btn btn-outline"><?= e(__('cta_request_blood')) ?></a>
      </div>
    </div>
  </section>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
