<?php
/**
 * Website Content Management Console (CMS) for Authorized Medical Staff
 * Edit homepage slogans, about section, eligibility conditions, FNS instructions,
 * services, announcements, and contact information in FR & AR without editing code.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo, 'can_manage_content');
$lang = currentLang();
$activeNav = 'admin';
$activeAdminPage = 'content';
$includeDashboardCss = true;
$pageTitle = __('admin_content');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_content') {
        $key = cleanStr($_POST['content_key'] ?? '', 100);
        $titleFr = cleanStr($_POST['title_fr'] ?? '', 255);
        $titleAr = cleanStr($_POST['title_ar'] ?? '', 255);
        $bodyFr = trim((string) ($_POST['body_fr'] ?? ''));
        $bodyAr = trim((string) ($_POST['body_ar'] ?? ''));

        if ($key !== '') {
            $upd = $pdo->prepare(
                'UPDATE site_content
                 SET title_fr = :tfr, title_ar = :tar, body_fr = :bfr, body_ar = :bar, updated_by_admin_id = :aid
                 WHERE content_key = :k'
            );
            $upd->execute([
                ':tfr' => $titleFr,
                ':tar' => $titleAr,
                ':bfr' => mb_substr($bodyFr, 0, 5000),
                ':bar' => mb_substr($bodyAr, 0, 5000),
                ':aid' => (int) $staffUser['admin_id'],
                ':k' => $key,
            ]);
            logActivity($pdo, 'CMS_CONTENT_UPDATED', "Contenu site mis à jour : {$key}", 'site_content', null);
            setFlash('success', $lang === 'ar' ? 'تم حفظ محتوى الموقع بنجاح.' : 'Contenu du site enregistré.');
        }
    } elseif ($action === 'save_service') {
        $srvId = (int) ($_POST['service_id'] ?? 0);
        $titleFr = cleanStr($_POST['title_fr'] ?? '', 160);
        $titleAr = cleanStr($_POST['title_ar'] ?? '', 160);
        $descFr = cleanStr($_POST['description_fr'] ?? '', 600);
        $descAr = cleanStr($_POST['description_ar'] ?? '', 600);
        $icon = cleanStr($_POST['icon_name'] ?? 'heart-pulse', 40);
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $isActive = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;

        if ($titleFr !== '' && $titleAr !== '' && $descFr !== '' && $descAr !== '') {
            if ($srvId > 0) {
                $upd = $pdo->prepare(
                    'UPDATE site_services
                     SET icon_name = :icon, title_fr = :tfr, title_ar = :tar,
                         description_fr = :dfr, description_ar = :dar,
                         sort_order = :ord, is_active = :act, updated_by_admin_id = :aid
                     WHERE id = :id'
                );
                $upd->execute([
                    ':icon' => $icon, ':tfr' => $titleFr, ':tar' => $titleAr,
                    ':dfr' => $descFr, ':dar' => $descAr, ':ord' => $sortOrder,
                    ':act' => $isActive, ':aid' => (int) $staffUser['admin_id'], ':id' => $srvId,
                ]);
                logActivity($pdo, 'CMS_SERVICE_UPDATED', "Service #{$srvId} mis à jour.", 'site_services', $srvId);
            } else {
                $slug = 'srv-' . bin2hex(random_bytes(4));
                $ins = $pdo->prepare(
                    'INSERT INTO site_services (slug, icon_name, title_fr, title_ar, description_fr, description_ar, sort_order, is_active, updated_by_admin_id)
                     VALUES (:slug, :icon, :tfr, :tar, :dfr, :dar, :ord, :act, :aid)'
                );
                $ins->execute([
                    ':slug' => $slug, ':icon' => $icon, ':tfr' => $titleFr, ':tar' => $titleAr,
                    ':dfr' => $descFr, ':dar' => $descAr, ':ord' => $sortOrder,
                    ':act' => $isActive, ':aid' => (int) $staffUser['admin_id'],
                ]);
                logActivity($pdo, 'CMS_SERVICE_CREATED', "Nouveau service créé : {$titleFr}", 'site_services', (int) $pdo->lastInsertId());
            }
            setFlash('success', $lang === 'ar' ? 'تم حفظ الخدمة بنجاح.' : 'Service enregistré.');
        } else {
            setFlash('error', __('err_required_fields'));
        }
    } elseif ($action === 'create_announcement') {
        $titleFr = cleanStr($_POST['title_fr'] ?? '', 200);
        $titleAr = cleanStr($_POST['title_ar'] ?? '', 200);
        $bodyFr = cleanStr($_POST['body_fr'] ?? '', 1000);
        $bodyAr = cleanStr($_POST['body_ar'] ?? '', 1000);
        $urgency = cleanStr($_POST['urgency_level'] ?? 'info', 20);
        if (!in_array($urgency, ['info', 'campaign', 'urgent'], true)) {
            $urgency = 'info';
        }
        if ($titleFr !== '' && $titleAr !== '' && $bodyFr !== '' && $bodyAr !== '') {
            $ins = $pdo->prepare(
                'INSERT INTO announcements (title_fr, title_ar, body_fr, body_ar, urgency_level, is_active, created_by_admin_id)
                 VALUES (:tfr, :tar, :bfr, :bar, :lvl, 1, :aid)'
            );
            $ins->execute([
                ':tfr' => $titleFr, ':tar' => $titleAr, ':bfr' => $bodyFr,
                ':bar' => $bodyAr, ':lvl' => $urgency, ':aid' => (int) $staffUser['admin_id'],
            ]);
            logActivity($pdo, 'ANNOUNCEMENT_CREATED', "Annonce publiée : {$titleFr}", 'announcements', (int) $pdo->lastInsertId());
            setFlash('success', $lang === 'ar' ? 'تم نشر الإعلان بنجاح.' : 'Annonce publiée.');
        } else {
            setFlash('error', __('err_required_fields'));
        }
    } elseif ($action === 'toggle_announcement') {
        $annId = (int) ($_POST['ann_id'] ?? 0);
        $newState = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;
        if ($annId > 0) {
            $pdo->prepare('UPDATE announcements SET is_active = :st WHERE id = :id')->execute([':st' => $newState, ':id' => $annId]);
            logActivity($pdo, 'ANNOUNCEMENT_TOGGLED', "Annonce #{$annId} -> active={$newState}", 'announcements', $annId);
            setFlash('success', $lang === 'ar' ? 'تم تحديث حالة الإعلان.' : 'Annonce mise à jour.');
        }
    } elseif ($action === 'delete_announcement') {
        $annId = (int) ($_POST['ann_id'] ?? 0);
        if ($annId > 0) {
            $pdo->prepare('DELETE FROM announcements WHERE id = :id')->execute([':id' => $annId]);
            logActivity($pdo, 'ANNOUNCEMENT_DELETED', "Annonce #{$annId} supprimée.", 'announcements', $annId);
            setFlash('success', $lang === 'ar' ? 'تم حذف الإعلان.' : 'Annonce supprimée.');
        }
    }

    redirectTo('admin/content.php');
}

$contentBlocks = $pdo->query('SELECT * FROM site_content ORDER BY id ASC')->fetchAll();
$services = fetchSiteServices($pdo, false);
$announcements = fetchAnnouncements($pdo, false, 20);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-shell">
  <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>
  <main class="admin-main" id="mainContent">
    <div class="admin-topbar">
      <h1><?= e(__('admin_content')) ?></h1>
      <button type="button" class="btn btn-outline btn-sm admin-sidebar-toggle" id="adminSidebarToggle">☰ Menu</button>
    </div>

    <!-- 1. Text Blocks (Hero, About, Conditions, FNS, Contact) -->
    <div class="card" style="margin-bottom:1.5rem;">
      <h2 style="margin-top:0;color:var(--hm-burgundy);font-size:1.18rem;">
        <?= $lang === 'ar' ? 'نصوص وأقسام الصفحة الرئيسية (عربي / فرنسي)' : 'Textes et sections du site public (FR / AR)' ?>
      </h2>
      <div style="display:grid;gap:1.25rem;">
        <?php foreach ($contentBlocks as $cb): ?>
          <form method="POST" action="<?= e(baseUrl('admin/content.php')) ?>" style="border:1px solid var(--hm-border);border-radius:14px;padding:1rem;background:#FFFBFD;">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update_content">
            <input type="hidden" name="content_key" value="<?= e($cb['content_key']) ?>">

            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.75rem;flex-wrap:wrap;gap:0.5rem;">
              <strong style="color:var(--hm-burgundy);"><?= e($lang === 'ar' ? $cb['label_ar'] : $cb['label_fr']) ?></strong>
              <span class="badge badge-neutral"><?= e($cb['content_key']) ?></span>
            </div>

            <div class="grid-2">
              <div class="form-group">
                <label class="form-label">Titre (FR)</label>
                <input class="form-control" type="text" name="title_fr" value="<?= e((string) $cb['title_fr']) ?>">
              </div>
              <div class="form-group">
                <label class="form-label">العنوان (AR)</label>
                <input class="form-control" type="text" name="title_ar" dir="rtl" value="<?= e((string) $cb['title_ar']) ?>">
              </div>
              <div class="form-group">
                <label class="form-label">Contenu (FR)</label>
                <textarea class="form-control" name="body_fr" rows="3"><?= e((string) $cb['body_fr']) ?></textarea>
              </div>
              <div class="form-group">
                <label class="form-label">المحتوى (AR)</label>
                <textarea class="form-control" name="body_ar" dir="rtl" rows="3"><?= e((string) $cb['body_ar']) ?></textarea>
              </div>
            </div>
            <div style="margin-top:0.75rem;">
              <button type="submit" class="btn btn-primary btn-sm"><?= e(__('btn_save')) ?></button>
            </div>
          </form>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- 2. Services Management -->
    <div class="card" style="margin-bottom:1.5rem;">
      <h2 style="margin-top:0;color:var(--hm-burgundy);font-size:1.18rem;">
        <?= $lang === 'ar' ? 'إدارة الخدمات المعروضة' : 'Gestion des services affichés' ?>
      </h2>
      <div style="display:grid;gap:1rem;margin-bottom:1.25rem;">
        <?php foreach ($services as $srv): ?>
          <form method="POST" action="<?= e(baseUrl('admin/content.php')) ?>" style="border:1px solid var(--hm-border);border-radius:14px;padding:1rem;">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_service">
            <input type="hidden" name="service_id" value="<?= (int) $srv['id'] ?>">
            <div class="grid-4">
              <div class="form-group">
                <label class="form-label">Titre (FR)</label>
                <input class="form-control" type="text" name="title_fr" value="<?= e($srv['title_fr']) ?>" required>
              </div>
              <div class="form-group">
                <label class="form-label">العنوان (AR)</label>
                <input class="form-control" type="text" name="title_ar" dir="rtl" value="<?= e($srv['title_ar']) ?>" required>
              </div>
              <div class="form-group">
                <label class="form-label">Icône</label>
                <select class="form-select" name="icon_name">
                  <?php foreach (['droplet', 'microscope', 'siren', 'calendar-heart', 'heart-pulse'] as $ic): ?>
                    <option value="<?= e($ic) ?>" <?= $srv['icon_name'] === $ic ? 'selected' : '' ?>><?= e($ic) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label"><?= $lang === 'ar' ? 'الترتيب والحالة' : 'Ordre & Statut' ?></label>
                <div style="display:flex;gap:0.5rem;">
                  <input class="form-control" type="number" name="sort_order" value="<?= (int) $srv['sort_order'] ?>" style="max-width:80px;">
                  <select class="form-select" name="is_active">
                    <option value="1" <?= (int) $srv['is_active'] === 1 ? 'selected' : '' ?>><?= $lang === 'ar' ? 'ظاهر' : 'Visible' ?></option>
                    <option value="0" <?= (int) $srv['is_active'] === 0 ? 'selected' : '' ?>><?= $lang === 'ar' ? 'مخفي' : 'Masqué' ?></option>
                  </select>
                </div>
              </div>
              <div class="form-group" style="grid-column:span 2;">
                <label class="form-label">Description (FR)</label>
                <input class="form-control" type="text" name="description_fr" value="<?= e($srv['description_fr']) ?>" required>
              </div>
              <div class="form-group" style="grid-column:span 2;">
                <label class="form-label">الوصف (AR)</label>
                <input class="form-control" type="text" name="description_ar" dir="rtl" value="<?= e($srv['description_ar']) ?>" required>
              </div>
            </div>
            <div style="margin-top:0.75rem;">
              <button type="submit" class="btn btn-soft btn-sm"><?= e(__('btn_update')) ?></button>
            </div>
          </form>
        <?php endforeach; ?>
      </div>

      <!-- Add New Service -->
      <form method="POST" action="<?= e(baseUrl('admin/content.php')) ?>" style="border:1px dashed var(--hm-border-strong);border-radius:14px;padding:1rem;background:var(--hm-pink-soft);">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save_service">
        <input type="hidden" name="is_active" value="1">
        <strong style="display:block;margin-bottom:0.65rem;color:var(--hm-burgundy);">
          <?= $lang === 'ar' ? '+ إضافة خدمة جديدة' : '+ Ajouter un nouveau service' ?>
        </strong>
        <div class="grid-4">
          <input class="form-control" type="text" name="title_fr" placeholder="Titre (FR)" required>
          <input class="form-control" type="text" name="title_ar" dir="rtl" placeholder="العنوان (AR)" required>
          <select class="form-select" name="icon_name">
            <option value="heart-pulse">heart-pulse</option>
            <option value="droplet">droplet</option>
            <option value="microscope">microscope</option>
            <option value="siren">siren</option>
            <option value="calendar-heart">calendar-heart</option>
          </select>
          <input class="form-control" type="number" name="sort_order" value="5" placeholder="Ordre">
          <input class="form-control" style="grid-column:span 2;" type="text" name="description_fr" placeholder="Description (FR)" required>
          <input class="form-control" style="grid-column:span 2;" type="text" name="description_ar" dir="rtl" placeholder="الوصف (AR)" required>
        </div>
        <div style="margin-top:0.75rem;">
          <button type="submit" class="btn btn-primary btn-sm"><?= e(__('btn_save')) ?></button>
        </div>
      </form>
    </div>

    <!-- 3. Announcements Management -->
    <div class="card">
      <h2 style="margin-top:0;color:var(--hm-burgundy);font-size:1.18rem;">
        <?= $lang === 'ar' ? 'إدارة الإعلانات والحملات' : 'Gestion des annonces & campagnes' ?>
      </h2>
      <form method="POST" action="<?= e(baseUrl('admin/content.php')) ?>" style="margin-bottom:1.25rem;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create_announcement">
        <div class="grid-3">
          <div class="form-group">
            <label class="form-label">Titre (FR)</label>
            <input class="form-control" type="text" name="title_fr" required>
          </div>
          <div class="form-group">
            <label class="form-label">العنوان (AR)</label>
            <input class="form-control" type="text" name="title_ar" dir="rtl" required>
          </div>
          <div class="form-group">
            <label class="form-label"><?= $lang === 'ar' ? 'النوع' : 'Niveau' ?></label>
            <select class="form-select" name="urgency_level">
              <option value="info">Info</option>
              <option value="campaign">Campagne</option>
              <option value="urgent">Urgent</option>
            </select>
          </div>
          <div class="form-group" style="grid-column:span 2;">
            <label class="form-label">Message (FR)</label>
            <input class="form-control" type="text" name="body_fr" required>
          </div>
          <div class="form-group">
            <label class="form-label">النص (AR)</label>
            <input class="form-control" type="text" name="body_ar" dir="rtl" required>
          </div>
        </div>
        <div style="margin-top:0.75rem;">
          <button type="submit" class="btn btn-primary btn-sm"><?= e(__('btn_save')) ?></button>
        </div>
      </form>

      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th><?= $lang === 'ar' ? 'العنوان' : 'Titre' ?></th>
              <th><?= $lang === 'ar' ? 'النوع' : 'Type' ?></th>
              <th><?= e(__('col_status')) ?></th>
              <th><?= $lang === 'ar' ? 'إجراءات' : 'Actions' ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($announcements as $ann): ?>
              <tr>
                <td>
                  <strong><?= e($lang === 'ar' ? $ann['title_ar'] : $ann['title_fr']) ?></strong>
                  <div style="font-size:0.8rem;color:var(--hm-text-muted);"><?= e($lang === 'ar' ? $ann['body_ar'] : $ann['body_fr']) ?></div>
                </td>
                <td><span class="badge badge-neutral"><?= e($ann['urgency_level']) ?></span></td>
                <td>
                  <span class="badge <?= (int) $ann['is_active'] === 1 ? 'badge-optimal' : 'badge-warning' ?>">
                    <?= (int) $ann['is_active'] === 1 ? ($lang === 'ar' ? 'نشط' : 'Active') : ($lang === 'ar' ? 'مخفي' : 'Masquée') ?>
                  </span>
                </td>
                <td style="display:flex;gap:0.4rem;flex-wrap:wrap;">
                  <form method="POST" action="<?= e(baseUrl('admin/content.php')) ?>">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="toggle_announcement">
                    <input type="hidden" name="ann_id" value="<?= (int) $ann['id'] ?>">
                    <input type="hidden" name="is_active" value="<?= (int) $ann['is_active'] === 1 ? '0' : '1' ?>">
                    <button type="submit" class="btn btn-outline btn-sm">
                      <?= (int) $ann['is_active'] === 1 ? ($lang === 'ar' ? 'إخفاء' : 'Masquer') : ($lang === 'ar' ? 'إظهار' : 'Afficher') ?>
                    </button>
                  </form>
                  <form method="POST" action="<?= e(baseUrl('admin/content.php')) ?>">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="delete_announcement">
                    <input type="hidden" name="ann_id" value="<?= (int) $ann['id'] ?>">
                    <button type="submit" class="btn btn-soft btn-sm"><?= $lang === 'ar' ? 'حذف' : 'Supprimer' ?></button>
                  </form>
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
