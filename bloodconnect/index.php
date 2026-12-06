<?php
/**
 * Homepage - BloodConnect Bouira (Hôpital Mohamed Boudiaf – Bouira)
 * Spacious One-Page Landing Page with Dynamic CMS Content & Public Blood Stock Preview.
 * Note: Private medical/donor statistics are strictly confined to the authorized staff dashboard.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/stock_helpers.php';

$pdo = getDBConnection();
$lang = currentLang();
$activeNav = 'home';
$pageTitle = __('nav_home');

$contentMap = fetchSiteContentMap($pdo);
$services = fetchSiteServices($pdo, true);
$announcements = fetchAnnouncements($pdo, true, 4);
$stockRows = fetchAllBloodStock($pdo);

$hasDemoStock = false;
$lowStockGroups = [];
foreach ($stockRows as $s) {
    if ((int) $s['is_demo_data'] === 1 || $s['data_source'] === 'demonstration') {
        $hasDemoStock = true;
    }
    if (in_array($s['computed_status'], ['critical', 'low'], true)) {
        $lowStockGroups[] = $s;
    }
}

$heroTitle = cmsTitle($contentMap, 'hero_main', $lang, $lang === 'ar' ? 'التبرع بالدم' : 'Don de Sang');
$heroWelcome = cmsBody($contentMap, 'hero_main', $lang, __('hero_subtitle'));
$heroSlogan = cmsTitle($contentMap, 'hero_slogan', $lang, $lang === 'ar' ? 'معاً، نُنقذ الأرواح.' : 'Ensemble, sauvons des vies.');
$aboutTitle = cmsTitle($contentMap, 'about_platform', $lang, __('section_about_kicker'));
$aboutBody = cmsBody($contentMap, 'about_platform', $lang, __('footer_about'));
$condTitle = cmsTitle($contentMap, 'eligibility_conditions', $lang, __('section_conditions_title'));
$condBody = cmsBody($contentMap, 'eligibility_conditions', $lang, '');
$fnsTitle = cmsTitle($contentMap, 'fns_protocol', $lang, __('section_fns_title'));
$fnsBody = cmsBody($contentMap, 'fns_protocol', $lang, '');
$contactTitle = cmsTitle($contentMap, 'contact_info', $lang, __('hospital_name'));
$contactBody = cmsBody($contentMap, 'contact_info', $lang, '');

function renderServiceIcon(string $name): string
{
    return match ($name) {
        'droplet' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>',
        'microscope' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 18h8"/><path d="M3 22h18"/><path d="M14 22a7 7 0 1 0 0-14h-1"/><path d="M9 14h2"/><path d="M9 12a2 2 0 0 1-2-2V6h6v4a2 2 0 0 1-2 2Z"/><path d="M12 6V3a1 1 0 0 0-1-1H9a1 1 0 0 0-1 1v3"/></svg>',
        'siren' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 18v-6a5 5 0 1 1 10 0v6"/><path d="M5 21h14"/><path d="M12 2v2"/><path d="M4.2 5.2l1.4 1.4"/><path d="M19.8 5.2l-1.4 1.4"/></svg>',
        'calendar-heart' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/><path d="M12 14.2c-.8-1-2.5-.8-2.8.6-.3 1.2 1.2 2.4 2.8 3.5 1.6-1.1 3.1-2.3 2.8-3.5-.3-1.4-2-1.6-2.8-.6z"/></svg>',
        default => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>',
    };
}

// Highlight second clause of slogan if it contains a comma
$sloganFirst = $heroSlogan;
$sloganSecond = '';
if (str_contains($heroSlogan, ',')) {
    [$sloganFirst, $sloganSecond] = explode(',', $heroSlogan, 2);
    $sloganFirst .= ',';
} elseif (str_contains($heroSlogan, '،')) {
    [$sloganFirst, $sloganSecond] = explode('،', $heroSlogan, 2);
    $sloganFirst .= '،';
}

require_once __DIR__ . '/includes/header.php';
?>
<main id="mainContent">
  <!-- HERO SECTION -->
  <section class="hero-section">
    <!-- Translucent Flowing Red & Pink Silk Ribbons (SVG) -->
    <div class="hero-bg-art" aria-hidden="true">
      <svg class="hero-ribbon-top" viewBox="0 0 800 320" fill="none">
        <defs>
          <linearGradient id="ribbonTopGrad" x1="0%" y1="0%" x2="100%" y2="100%">
            <stop offset="0%" stop-color="#C81E32" stop-opacity="0.88"/>
            <stop offset="48%" stop-color="#FF6B81" stop-opacity="0.34"/>
            <stop offset="100%" stop-color="#FFD6DE" stop-opacity="0.06"/>
          </linearGradient>
        </defs>
        <path d="M-40 210 C95 85, 250 185, 420 95 C565 20, 680 35, 790 -10 L790 60 C665 110, 540 90, 395 168 C225 260, 85 160, -40 275 Z" fill="url(#ribbonTopGrad)"/>
        <path d="M-30 140 C120 55, 295 140, 495 45 C610 -10, 710 5, 795 -25" stroke="rgba(255,255,255,0.65)" stroke-width="2" fill="none"/>
      </svg>

      <svg class="hero-ribbon-bottom" viewBox="0 0 900 300" fill="none">
        <defs>
          <linearGradient id="ribbonBottomGrad" x1="0%" y1="100%" x2="100%" y2="0%">
            <stop offset="0%" stop-color="#FFE0E6" stop-opacity="0.18"/>
            <stop offset="45%" stop-color="#F24B62" stop-opacity="0.45"/>
            <stop offset="100%" stop-color="#B80D24" stop-opacity="0.88"/>
          </linearGradient>
        </defs>
        <path d="M0 290 C190 220, 320 275, 515 190 C680 118, 790 130, 920 40 L920 300 Z" fill="url(#ribbonBottomGrad)"/>
        <path d="M35 270 C220 200, 365 248, 560 162 C715 95, 815 100, 915 24" stroke="rgba(255,255,255,0.7)" stroke-width="2" fill="none"/>
      </svg>
    </div>

    <div class="container">
      <div class="hero-grid">
        <!-- Left Column: Title, Slogan, Welcome, Animated ECG & 2 CTAs -->
        <div class="reveal">
          <div class="hero-hospital-chip">
            <span class="pulse-dot" aria-hidden="true"></span>
            <span><?= e(__('hospital_name')) ?> • <?= e(__('cts_service')) ?></span>
          </div>

          <h1 class="hero-calligraphy-title"><?= e($heroTitle) ?></h1>
          <p class="hero-slogan">
            <?= e($sloganFirst) ?>
            <?php if ($sloganSecond !== ''): ?>
              <span class="accent"><?= e($sloganSecond) ?></span>
            <?php endif; ?>
          </p>
          <p class="hero-subtitle"><?= e($heroWelcome) ?></p>

          <!-- Synchronized Animated ECG Heartbeat -->
          <div class="hero-ecg-wrap" aria-label="<?= $lang === 'ar' ? 'نبض تخطيط القلب المتحرك' : 'Ligne ECG animée' ?>">
            <svg class="hero-ecg-svg" viewBox="0 0 460 64" fill="none" aria-hidden="true">
              <defs>
                <linearGradient id="ecgPulseGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                  <stop offset="0%" stop-color="#FFB3C1" stop-opacity="0.25"/>
                  <stop offset="50%" stop-color="#E62E43" stop-opacity="1"/>
                  <stop offset="100%" stop-color="#7A091E" stop-opacity="0.85"/>
                </linearGradient>
                <filter id="ecgGlowFilter" x="-20%" y="-40%" width="140%" height="180%">
                  <feGaussianBlur stdDeviation="2.5" result="blur"/>
                  <feMerge>
                    <feMergeNode in="blur"/>
                    <feMergeNode in="SourceGraphic"/>
                  </feMerge>
                </filter>
              </defs>
              <!-- Subtle baseline -->
              <path d="M0 32 L110 32 L122 25 L132 39 L144 10 L156 54 L168 24 L178 32 L282 32 L292 25 L302 39 L314 10 L326 54 L338 24 L348 32 L460 32"
                    stroke="rgba(200, 30, 50, 0.24)" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
              <!-- Traveling glowing ECG pulse -->
              <path class="ecg-pulse-path"
                    d="M0 32 L110 32 L122 25 L132 39 L144 10 L156 54 L168 24 L178 32 L282 32 L292 25 L302 39 L314 10 L326 54 L338 24 L348 32 L460 32"
                    stroke="url(#ecgPulseGrad)" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" filter="url(#ecgGlowFilter)"/>
              <circle class="ecg-spark" cx="0" cy="32" r="4" fill="#E62E43" opacity="0" filter="url(#ecgGlowFilter)"/>
            </svg>
            <span class="ecg-heart-badge" aria-hidden="true">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="#C81E32">
                <path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/>
              </svg>
            </span>
          </div>

          <div class="hero-ctas">
            <a href="<?= e(baseUrl('donors/register.php')) ?>" class="btn btn-primary btn-lg">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.5C12 2.5 5 10.6 5 15.2A7 7 0 0 0 19 15.2C19 10.6 12 2.5 12 2.5Z"/></svg>
              <span><?= e(__('cta_become_donor')) ?></span>
            </a>
            <a href="#about" class="btn btn-outline btn-lg">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polygon points="10 8 16 12 10 16 10 8" fill="currentColor"/></svg>
              <span><?= e(__('hero_cta_learn_more')) ?></span>
            </a>
          </div>
        </div>

        <!-- Right Column: 3D Glossy Blood Drop, Orbital Ring, Heart Watermark & Floating Droplets -->
        <div class="hero-art-col reveal" aria-hidden="true">
          <div class="hero-3d-aura"></div>

          <!-- Floating Decorative Mini 3D Droplets -->
          <svg class="floating-mini-drop mini-drop-1 mini-drop-a" viewBox="0 0 48 64">
            <defs><radialGradient id="md1" cx="35%" cy="30%" r="70%"><stop offset="0%" stop-color="#FFA6B0"/><stop offset="40%" stop-color="#E62E43"/><stop offset="100%" stop-color="#7A091E"/></radialGradient></defs>
            <path d="M24 4 C24 4, 6 26, 6 40 A18 18 0 0 0 42 40 C42 26, 24 4, 24 4 Z" fill="url(#md1)"/>
            <ellipse cx="17" cy="34" rx="3" ry="7" transform="rotate(-20 17 34)" fill="#fff" opacity="0.5"/>
          </svg>
          <svg class="floating-mini-drop mini-drop-2 mini-drop-b" viewBox="0 0 48 64">
            <path d="M24 4 C24 4, 6 26, 6 40 A18 18 0 0 0 42 40 C42 26, 24 4, 24 4 Z" fill="url(#md1)"/>
            <ellipse cx="17" cy="34" rx="3" ry="7" transform="rotate(-20 17 34)" fill="#fff" opacity="0.48"/>
          </svg>
          <svg class="floating-mini-drop mini-drop-3 mini-drop-a" viewBox="0 0 48 64">
            <path d="M24 4 C24 4, 6 26, 6 40 A18 18 0 0 0 42 40 C42 26, 24 4, 24 4 Z" fill="url(#md1)"/>
            <ellipse cx="17" cy="34" rx="3" ry="7" transform="rotate(-20 17 34)" fill="#fff" opacity="0.45"/>
          </svg>
          <svg class="floating-mini-drop mini-drop-4 mini-drop-b" viewBox="0 0 48 64">
            <path d="M24 4 C24 4, 6 26, 6 40 A18 18 0 0 0 42 40 C42 26, 24 4, 24 4 Z" fill="url(#md1)"/>
          </svg>

          <!-- Main 3D Blood Drop + Cross + Heart Silhouette + Orbital Ring -->
          <div class="hero-3d-drop-stage">
            <svg viewBox="0 0 420 390" fill="none">
              <defs>
                <radialGradient id="heroDropMain" cx="34%" cy="28%" r="74%">
                  <stop offset="0%" stop-color="#FFB3BC"/>
                  <stop offset="22%" stop-color="#EE3248"/>
                  <stop offset="68%" stop-color="#B80D24"/>
                  <stop offset="100%" stop-color="#5B0513"/>
                </radialGradient>
                <linearGradient id="orbitGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                  <stop offset="0%" stop-color="#FFFFFF" stop-opacity="0.85"/>
                  <stop offset="35%" stop-color="#FF6B81" stop-opacity="0.88"/>
                  <stop offset="75%" stop-color="#B80D24" stop-opacity="0.95"/>
                  <stop offset="100%" stop-color="#FFD1DA" stop-opacity="0.75"/>
                </linearGradient>
                <filter id="dropShadow3d" x="-20%" y="-15%" width="140%" height="145%">
                  <feDropShadow dx="0" dy="18" stdDeviation="16" flood-color="#A80D24" flood-opacity="0.28"/>
                </filter>
              </defs>

              <!-- Pale pink translucent heart watermark behind drop -->
              <path d="M162 110 C138 68, 74 70, 56 116 C38 164, 78 214, 162 274 C246 214, 286 164, 268 116 C250 70, 186 68, 162 110 Z"
                    fill="none" stroke="rgba(230, 46, 67, 0.14)" stroke-width="10"/>

              <!-- Back half of orbital ring -->
              <path d="M72 232 C42 184, 102 122, 206 102 C308 82, 378 112, 368 158"
                    stroke="url(#orbitGrad)" stroke-width="14" stroke-linecap="round" opacity="0.52"/>

              <!-- Glossy 3D Blood Drop with White Cross & Heart Accent -->
              <g filter="url(#dropShadow3d)">
                <path d="M210 38 C210 38, 124 140, 124 208 C124 258, 162.5 296, 210 296 C257.5 296, 296 258, 296 208 C296 140, 210 38, 210 38 Z"
                      fill="url(#heroDropMain)"/>
                <!-- Specular gloss highlight -->
                <ellipse cx="174" cy="172" rx="18" ry="44" transform="rotate(-18 174 172)" fill="#FFFFFF" opacity="0.34"/>
                <circle cx="164" cy="126" r="7" fill="#FFFFFF" opacity="0.55"/>
                <!-- Subtle heart glow inside upper drop -->
                <path d="M210 154 C203 144, 187 145, 184 156 C181 168, 195 178, 210 189 C225 178, 239 168, 236 156 C233 145, 217 144, 210 154 Z"
                      fill="#FFFFFF" opacity="0.22"/>
                <!-- Crisp White Medical Cross -->
                <rect x="196" y="178" width="28" height="72" rx="6" fill="#FFFFFF"/>
                <rect x="174" y="200" width="72" height="28" rx="6" fill="#FFFFFF"/>
              </g>

              <!-- Front half of orbital ring -->
              <path d="M368 158 C358 206, 282 262, 182 280 C94 295, 58 262, 72 232"
                    stroke="url(#orbitGrad)" stroke-width="16" stroke-linecap="round"/>
              <path d="M362 162 C348 208, 272 258, 180 274 C104 287, 74 260, 78 238"
                    stroke="rgba(255,255,255,0.68)" stroke-width="2.2" stroke-linecap="round"/>
              <!-- Sparkle star -->
              <path d="M98 272 L101 280 L109 283 L101 286 L98 294 L95 286 L87 283 L95 280 Z" fill="#FFFFFF" opacity="0.9"/>
            </svg>
            <div class="hero-3d-shadow"></div>
          </div>
        </div>
      </div>

      <div style="text-align:center;">
        <a href="#about" class="hero-scroll-cue">
          <span><?= e(__('hero_scroll_more')) ?></span>
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
        </a>
      </div>
    </div>
  </section>

  <!-- ANNOUNCEMENTS (DYNAMICALLY MANAGED BY MEDICAL STAFF) -->
  <?php if (!empty($announcements)): ?>
  <section class="section" style="padding-bottom:1.5rem;">
    <div class="container">
      <div class="grid-2 reveal">
        <?php foreach ($announcements as $ann): ?>
          <div class="alert <?= $ann['urgency_level'] === 'urgent' ? 'alert-error' : ($ann['urgency_level'] === 'campaign' ? 'alert-info' : 'alert-warning') ?>" style="margin-bottom:0;">
            <div>
              <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.35rem;flex-wrap:wrap;">
                <span class="badge <?= $ann['urgency_level'] === 'urgent' ? 'badge-critical' : 'badge-neutral' ?>">
                  <?= e(__('announcements_kicker')) ?>
                </span>
                <strong><?= e($lang === 'ar' ? $ann['title_ar'] : $ann['title_fr']) ?></strong>
              </div>
              <p style="margin:0;font-size:0.9rem;"><?= e($lang === 'ar' ? $ann['body_ar'] : $ann['body_fr']) ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- ABOUT THE PLATFORM -->
  <section class="section" id="about">
    <div class="container">
      <div class="section-header reveal">
        <span class="section-kicker"><?= e(__('section_about_kicker')) ?></span>
        <h2 class="section-title"><?= e($aboutTitle) ?></h2>
      </div>

      <div class="card reveal" style="max-width:960px;margin:0 auto;">
        <p class="cms-prose" style="margin:0;font-size:1.02rem;"><?= e($aboutBody) ?></p>
        <div class="alert alert-info" style="margin-top:1.35rem;margin-bottom:0;">
          <span>⚕ <?= e(__('medical_disclaimer_box')) ?></span>
        </div>
      </div>
    </div>
  </section>

  <!-- BLOOD DONATION SERVICES -->
  <section class="section section-soft" id="services">
    <div class="container">
      <div class="section-header reveal">
        <span class="section-kicker"><?= e(__('section_services_kicker')) ?></span>
        <h2 class="section-title"><?= e(__('section_services_title')) ?></h2>
        <p class="section-subtitle"><?= e(__('section_services_subtitle')) ?></p>
      </div>

      <div class="grid-4 reveal">
        <?php foreach ($services as $srv): ?>
          <article class="card card-interactive">
            <div class="icon-badge"><?= renderServiceIcon((string) $srv['icon_name']) ?></div>
            <h3 style="margin:0 0 0.5rem;font-size:1.08rem;color:var(--hm-burgundy);">
              <?= e($lang === 'ar' ? $srv['title_ar'] : $srv['title_fr']) ?>
            </h3>
            <p style="margin:0;color:var(--hm-text-muted);font-size:0.92rem;">
              <?= e($lang === 'ar' ? $srv['description_ar'] : $srv['description_fr']) ?>
            </p>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- ELIGIBILITY CONDITIONS & REQUIRED FNS EXAMINATION -->
  <section class="section" id="conditions">
    <div class="container">
      <div class="grid-2" style="align-items:stretch;">
        <article class="card reveal">
          <span class="section-kicker"><?= e(__('section_conditions_kicker')) ?></span>
          <h2 style="margin:0.35rem 0 0.85rem;color:var(--hm-burgundy);font-size:1.45rem;"><?= e($condTitle) ?></h2>
          <p class="cms-prose" style="margin:0 0 1rem;"><?= e($condBody) ?></p>
          <div style="margin-top:auto;padding-top:0.75rem;">
            <a href="<?= e(baseUrl('donors/register.php')) ?>" class="btn btn-primary btn-sm"><?= e(__('cta_become_donor')) ?></a>
          </div>
        </article>

        <article class="card reveal" id="fns" style="border-color:var(--hm-border-strong);background:linear-gradient(180deg,#FFFFFF 0%,#FFF5F7 100%);">
          <span class="section-kicker"><?= e(__('section_fns_kicker')) ?></span>
          <h2 style="margin:0.35rem 0 0.85rem;color:var(--hm-burgundy);font-size:1.45rem;"><?= e($fnsTitle) ?></h2>
          <p class="cms-prose" style="margin:0 0 1rem;"><?= e($fnsBody) ?></p>
          <div class="alert alert-warning" style="margin-bottom:0;">
            <span>
              🩺 <?= $lang === 'ar'
                ? 'يمكنك التصريح بنتائج FNS وإرفاق التقرير أثناء التسجيل أو عبر حسابك الشخصي ليقوم الطاقم الطبي بمراجعته.'
                : 'Vous pouvez renseigner votre bilan FNS et joindre votre compte-rendu lors de l\'inscription ou depuis votre espace donneur pour vérification médicale.' ?>
            </span>
          </div>
        </article>
      </div>
    </div>
  </section>

  <!-- PUBLIC BLOOD STOCK AVAILABILITY -->
  <section class="section section-soft" id="stock">
    <div class="container">
      <div class="section-header reveal">
        <span class="section-kicker"><?= e(__('cts_service')) ?></span>
        <h2 class="section-title"><?= e(__('stock_title')) ?></h2>
        <p class="section-subtitle"><?= e(__('stock_subtitle')) ?></p>
      </div>

      <?php if ($hasDemoStock): ?>
        <div class="alert alert-info reveal" role="status">
          <div>
            <strong>⚠ <?= e(__('demo_banner_title')) ?>:</strong>
            <span><?= e(__('demo_banner_desc')) ?></span>
          </div>
          <span class="badge badge-demo"><?= e(__('data_badge_demo')) ?></span>
        </div>
      <?php endif; ?>

      <div class="grid-4 reveal">
        <?php foreach ($stockRows as $item): ?>
          <article class="card card-interactive blood-card">
            <div class="blood-card-top">
              <div class="blood-badge"><?= e($item['code']) ?></div>
              <div style="text-align:end;">
                <span class="badge badge-<?= e($item['computed_status']) ?>"><?= e(stockStatusLabel($item['computed_status'])) ?></span>
                <div style="margin-top:0.35rem;">
                  <span class="badge <?= $item['is_demo_data'] ? 'badge-demo' : 'badge-verified' ?>">
                    <?= e($item['is_demo_data'] ? __('data_badge_demo') : __('data_badge_verified')) ?>
                  </span>
                </div>
              </div>
            </div>

            <div>
              <strong style="font-size:1.45rem;color:var(--hm-burgundy);"><?= (int) $item['units_available'] ?></strong>
              <span style="color:var(--hm-text-muted);font-size:0.88rem;">/ <?= (int) $item['target_capacity'] ?> <?= e(__('stock_units')) ?></span>
            </div>

            <div class="progress-track">
              <div class="progress-fill status-<?= e($item['computed_status']) ?>" data-progress="<?= (int) $item['fill_percent'] ?>"></div>
            </div>

            <small style="color:var(--hm-text-muted);font-size:0.78rem;">
              <?= e(__('stock_updated_at')) ?>: <?= e(date('d/m/Y H:i', strtotime((string) $item['updated_at']))) ?>
            </small>
          </article>
        <?php endforeach; ?>
      </div>

      <div style="text-align:center;margin-top:2rem;display:flex;justify-content:center;gap:0.85rem;flex-wrap:wrap;">
        <a href="<?= e(baseUrl('blood-stock/index.php')) ?>" class="btn btn-primary"><?= e(__('cta_view_stock')) ?></a>
        <a href="<?= e(baseUrl('admin/stock.php')) ?>" class="btn btn-outline"><?= e(__('admin_stock')) ?></a>
      </div>
    </div>
  </section>

  <!-- ALL PLATFORM PORTALS & ACTIONS -->
  <section class="section" id="portals">
    <div class="container">
      <div class="section-header reveal">
        <span class="section-kicker"><?= e(__('section_actions_kicker')) ?></span>
        <h2 class="section-title"><?= e(__('section_actions_title')) ?></h2>
      </div>

      <div class="grid-3 reveal">
        <article class="card card-interactive">
          <h3 style="margin:0 0 0.45rem;color:var(--hm-burgundy);"><?= e(__('nav_register')) ?></h3>
          <p style="margin:0 0 1rem;color:var(--hm-text-muted);font-size:0.9rem;">
            <?= $lang === 'ar'
              ? 'املأ استمارة المتبرع والمعلومات الطبية وفحص FNS بكل سرية وأمان.'
              : 'Complétez votre fiche donneur, vos informations médicales et votre bilan FNS en toute confidentialité.' ?>
          </p>
          <a href="<?= e(baseUrl('donors/register.php')) ?>" class="btn btn-primary btn-sm"><?= e(__('cta_become_donor')) ?></a>
        </article>

        <article class="card card-interactive">
          <h3 style="margin:0 0 0.45rem;color:var(--hm-burgundy);"><?= e(__('nav_appointments')) ?></h3>
          <p style="margin:0 0 1rem;color:var(--hm-text-muted);font-size:0.9rem;">
            <?= $lang === 'ar'
              ? 'احجز موعداً للتبرع بالدم مع فحص مباشر للأوقات المتاحة بمركز حقن الدم.'
              : 'Réservez un créneau horaire au CTS avec vérification en temps réel des places disponibles.' ?>
          </p>
          <a href="<?= e(baseUrl('appointments/index.php')) ?>" class="btn btn-soft btn-sm"><?= e(__('cta_book_appointment')) ?></a>
        </article>

        <article class="card card-interactive">
          <h3 style="margin:0 0 0.45rem;color:var(--hm-burgundy);"><?= e(__('nav_requests')) ?></h3>
          <p style="margin:0 0 1rem;color:var(--hm-text-muted);font-size:0.9rem;">
            <?= $lang === 'ar'
              ? 'تقديم طلبات الدم والنداءات الاستعجالية ومتابعتها عبر الرقم المرجعي.'
              : 'Soumettez une demande de sang ou une urgence hospitalière et suivez son traitement.' ?>
          </p>
          <a href="<?= e(baseUrl('requests/index.php')) ?>" class="btn btn-soft btn-sm"><?= e(__('cta_request_blood')) ?></a>
        </article>

        <article class="card card-interactive">
          <h3 style="margin:0 0 0.45rem;color:var(--hm-burgundy);"><?= e(__('nav_search_donors')) ?></h3>
          <p style="margin:0 0 1rem;color:var(--hm-text-muted);font-size:0.9rem;">
            <?= $lang === 'ar'
              ? 'بحث عن المتبرعين حسب فصيلة الدم والبلدية — مخصص حصرياً للطاقم الطبي لحماية الخصوصية.'
              : 'Recherche ciblée par groupe sanguin et commune — réservée au personnel médical autorisé.' ?>
          </p>
          <a href="<?= e(baseUrl('donors/search.php')) ?>" class="btn btn-outline btn-sm"><?= e(__('nav_search_donors')) ?></a>
        </article>

        <article class="card card-interactive">
          <h3 style="margin:0 0 0.45rem;color:var(--hm-burgundy);"><?= e(__('nav_history')) ?></h3>
          <p style="margin:0 0 1rem;color:var(--hm-text-muted);font-size:0.9rem;">
            <?= $lang === 'ar'
              ? 'اطلع على سجل تبرعاتك السابقة ونتائج التحقق الطبي عبر حسابك الشخصي.'
              : 'Consultez votre historique personnel de dons et l\'état de vos vérifications depuis votre compte.' ?>
          </p>
          <a href="<?= e(baseUrl('history/index.php')) ?>" class="btn btn-outline btn-sm"><?= e(__('nav_history')) ?></a>
        </article>

        <article class="card card-interactive">
          <h3 style="margin:0 0 0.45rem;color:var(--hm-burgundy);"><?= e(__('nav_admin')) ?></h3>
          <p style="margin:0 0 1rem;color:var(--hm-text-muted);font-size:0.9rem;">
            <?= $lang === 'ar'
              ? 'بوابة الطاقم الطبي والإدارة لمراجعة الملفات، التحقق من FNS، تسيير المخزون والإحصائيات.'
              : 'Console sécurisée du personnel médical : validation des dossiers, FNS, stock et statistiques.' ?>
          </p>
          <a href="<?= e(baseUrl('admin/login.php')) ?>" class="btn btn-outline btn-sm"><?= e(__('nav_admin')) ?></a>
        </article>
      </div>
    </div>
  </section>

  <!-- CONTACT INFORMATION -->
  <section class="section section-soft" id="contact">
    <div class="container">
      <div class="section-header reveal">
        <span class="section-kicker"><?= e(__('section_contact_kicker')) ?></span>
        <h2 class="section-title"><?= e(__('section_contact_title')) ?></h2>
      </div>

      <div class="grid-2 reveal" style="max-width:960px;margin:0 auto;align-items:stretch;">
        <div class="card">
          <h3 style="margin:0 0 0.75rem;color:var(--hm-burgundy);"><?= e($contactTitle) ?></h3>
          <p class="cms-prose" style="margin:0;"><?= e($contactBody) ?></p>
        </div>

        <div class="card" style="display:flex;flex-direction:column;justify-content:space-between;">
          <div>
            <h3 style="margin:0 0 0.75rem;color:var(--hm-burgundy);">
              <?= $lang === 'ar' ? 'الحضور لمركز حقن الدم' : 'Se rendre au CTS de Bouira' ?>
            </h3>
            <p style="margin:0 0 1rem;color:var(--hm-text-muted);font-size:0.92rem;">
              <?= $lang === 'ar'
                ? 'المؤسسة العمومية الاستشفائية محمد بوضياف – ولاية البويرة (10). يرجى إحضار بطاقة التعريف الوطنية ونتائج FNS إن توفرت.'
                : 'Établissement Public Hospitalier Mohamed Boudiaf – Wilaya de Bouira (10). Merci de vous munir d\'une pièce d\'identité et de votre bilan FNS.' ?>
            </p>
          </div>
          <div style="display:flex;gap:0.75rem;flex-wrap:wrap;">
            <a href="<?= e(baseUrl('appointments/index.php')) ?>" class="btn btn-primary btn-sm"><?= e(__('cta_book_appointment')) ?></a>
            <a href="<?= e(baseUrl('donors/register.php')) ?>" class="btn btn-outline btn-sm"><?= e(__('cta_become_donor')) ?></a>
          </div>
        </div>
      </div>
    </div>
  </section>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
