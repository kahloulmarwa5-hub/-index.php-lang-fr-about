<?php
/**
 * Admin Staff Accounts & Role-Based Permissions Management (System Admin Restricted)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo, 'can_manage_staff');
$lang = currentLang();
$activeNav = 'admin';
$activeAdminPage = 'staff';
$includeDashboardCss = true;
$pageTitle = __('admin_staff');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_staff') {
        $fullName = cleanStr($_POST['full_name'] ?? '', 150);
        $email = cleanEmail($_POST['email'] ?? '');
        $phone = normalizeAlgerianPhone(cleanStr($_POST['phone'] ?? '', 30));
        $empCode = strtoupper(cleanStr($_POST['employee_code'] ?? '', 32));
        $staffRole = cleanStr($_POST['staff_role'] ?? 'medical_staff', 30);
        $jobFr = cleanStr($_POST['job_title_fr'] ?? 'Personnel CTS', 120);
        $jobAr = cleanStr($_POST['job_title_ar'] ?? 'عضو الطاقم الطبي', 120);
        $password = (string) ($_POST['password'] ?? '');

        $allowedRoles = ['super_admin', 'blood_bank_manager', 'medical_staff', 'reception_staff'];
        if ($fullName === '' || !isValidEmail($email) || $empCode === '' || strlen($password) < 8 || !in_array($staffRole, $allowedRoles, true)) {
            setFlash('error', __('err_required_fields'));
            redirectTo('admin/staff.php');
        }

        $userRole = ($staffRole === 'super_admin') ? 'super_admin' : (($staffRole === 'blood_bank_manager') ? 'admin' : 'staff');
        $canStock = isset($_POST['can_manage_stock']) ? 1 : 0;
        $canReq = isset($_POST['can_review_requests']) ? 1 : 0;
        $canAppt = isset($_POST['can_manage_appointments']) ? 1 : 0;
        $canAssess = isset($_POST['can_assess_donors']) ? 1 : 0;
        $canStaff = isset($_POST['can_manage_staff']) ? 1 : 0;
        $canExport = isset($_POST['can_export_reports']) ? 1 : 0;
        $canContent = isset($_POST['can_manage_content']) ? 1 : 0;

        try {
            $pdo->beginTransaction();
            $uStmt = $pdo->prepare(
                'INSERT INTO users (email, password_hash, role, full_name, phone, preferred_lang, is_active)
                 VALUES (:email, :hash, :role, :name, :phone, :lang, 1)'
            );
            $uStmt->execute([
                ':email' => $email,
                ':hash' => password_hash($password, PASSWORD_BCRYPT),
                ':role' => $userRole,
                ':name' => $fullName,
                ':phone' => $phone !== '' ? $phone : null,
                ':lang' => $lang,
            ]);
            $uid = (int) $pdo->lastInsertId();

            $aStmt = $pdo->prepare(
                'INSERT INTO administrators (
                    user_id, employee_code, job_title_fr, job_title_ar, staff_role,
                    can_manage_stock, can_review_requests, can_manage_appointments,
                    can_assess_donors, can_manage_staff, can_export_reports, can_manage_content
                 ) VALUES (
                    :uid, :code, :jfr, :jar, :srole,
                    :c1, :c2, :c3, :c4, :c5, :c6, :c7
                 )'
            );
            $aStmt->execute([
                ':uid' => $uid,
                ':code' => $empCode,
                ':jfr' => $jobFr,
                ':jar' => $jobAr,
                ':srole' => $staffRole,
                ':c1' => $canStock,
                ':c2' => $canReq,
                ':c3' => $canAppt,
                ':c4' => $canAssess,
                ':c5' => $canStaff,
                ':c6' => $canExport,
                ':c7' => $canContent,
            ]);

            logActivity($pdo, 'STAFF_CREATED', "Compte personnel créé : {$empCode} ({$email})", 'administrators', (int) $pdo->lastInsertId());
            $pdo->commit();
            setFlash('success', $lang === 'ar' ? 'تم إنشاء حساب الموظف بنجاح.' : 'Compte personnel créé avec succès.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', $lang === 'ar' ? 'البريد الإلكتروني أو الرقم الوظيفي مستخدم مسبقاً.' : 'E-mail ou matricule déjà utilisé.');
        }
    } elseif ($action === 'update_permissions') {
        $targetUserId = (int) ($_POST['target_user_id'] ?? 0);
        $staffRole = cleanStr($_POST['staff_role'] ?? 'medical_staff', 30);
        $allowedRoles = ['super_admin', 'blood_bank_manager', 'medical_staff', 'reception_staff'];
        if ($targetUserId > 0 && $targetUserId !== (int) $staffUser['id'] && in_array($staffRole, $allowedRoles, true)) {
            $userRole = ($staffRole === 'super_admin') ? 'super_admin' : (($staffRole === 'blood_bank_manager') ? 'admin' : 'staff');
            $pdo->prepare('UPDATE users SET role = :r WHERE id = :id')->execute([':r' => $userRole, ':id' => $targetUserId]);
            $pdo->prepare(
                'UPDATE administrators
                 SET staff_role = :sr,
                     can_manage_stock = :c1,
                     can_review_requests = :c2,
                     can_manage_appointments = :c3,
                     can_assess_donors = :c4,
                     can_export_reports = :c5,
                     can_manage_content = :c6,
                     can_manage_staff = :c7
                 WHERE user_id = :uid'
            )->execute([
                ':sr' => $staffRole,
                ':c1' => isset($_POST['can_manage_stock']) ? 1 : 0,
                ':c2' => isset($_POST['can_review_requests']) ? 1 : 0,
                ':c3' => isset($_POST['can_manage_appointments']) ? 1 : 0,
                ':c4' => isset($_POST['can_assess_donors']) ? 1 : 0,
                ':c5' => isset($_POST['can_export_reports']) ? 1 : 0,
                ':c6' => isset($_POST['can_manage_content']) ? 1 : 0,
                ':c7' => isset($_POST['can_manage_staff']) ? 1 : 0,
                ':uid' => $targetUserId,
            ]);
            logActivity($pdo, 'STAFF_PERMISSIONS_UPDATED', "Permissions mises à jour pour utilisateur #{$targetUserId} ({$staffRole})", 'users', $targetUserId);
            setFlash('success', $lang === 'ar' ? 'تم تحديث الصلاحيات بنجاح.' : 'Permissions mises à jour.');
        }
    } elseif ($action === 'toggle_active') {
        $targetUserId = (int) ($_POST['target_user_id'] ?? 0);
        $newState = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;
        if ($targetUserId > 0 && $targetUserId !== (int) $staffUser['id']) {
            $upd = $pdo->prepare('UPDATE users SET is_active = :st WHERE id = :id');
            $upd->execute([':st' => $newState, ':id' => $targetUserId]);
            logActivity($pdo, 'STAFF_STATUS_CHANGED', "Statut compte utilisateur #{$targetUserId} -> {$newState}", 'users', $targetUserId);
            setFlash('success', $lang === 'ar' ? 'تم تحديث حالة الحساب.' : 'Statut du compte mis à jour.');
        }
    }
    redirectTo('admin/staff.php');
}

$staffList = $pdo->query(
    'SELECT u.id AS user_id, u.email, u.full_name, u.phone, u.role, u.is_active, u.last_login_at,
            a.employee_code, a.staff_role, a.job_title_fr, a.job_title_ar,
            a.can_manage_stock, a.can_review_requests, a.can_manage_appointments,
            a.can_assess_donors, a.can_manage_staff, a.can_export_reports, a.can_manage_content
     FROM administrators a
     INNER JOIN users u ON u.id = a.user_id
     ORDER BY a.id ASC'
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-shell">
  <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>
  <main class="admin-main" id="mainContent">
    <div class="admin-topbar">
      <h1><?= e(__('admin_staff')) ?></h1>
      <button type="button" class="btn btn-outline btn-sm admin-sidebar-toggle" id="adminSidebarToggle">☰ Menu</button>
    </div>

    <div class="card" style="margin-bottom:1.5rem;">
      <h2 style="margin-top:0;font-size:1.15rem;color:var(--hm-burgundy);">
        <?= $lang === 'ar' ? 'إضافة حساب طاقم طبي / إداري' : 'Créer un compte personnel CTS' ?>
      </h2>
      <form method="POST" action="<?= e(baseUrl('admin/staff.php')) ?>">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create_staff">
        <div class="grid-3">
          <div class="form-group">
            <label class="form-label" for="full_name"><?= e(__('field_full_name')) ?></label>
            <input class="form-control" type="text" id="full_name" name="full_name" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="email"><?= e(__('field_email')) ?></label>
            <input class="form-control" type="email" id="email" name="email" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="employee_code"><?= $lang === 'ar' ? 'الرقم الوظيفي' : 'Matricule' ?></label>
            <input class="form-control" type="text" id="employee_code" name="employee_code" placeholder="EMP-CTS-003" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="staff_role"><?= $lang === 'ar' ? 'الدور' : 'Rôle' ?></label>
            <select class="form-select" id="staff_role" name="staff_role">
              <option value="medical_staff">Medical Staff</option>
              <option value="reception_staff">Reception Staff</option>
              <option value="blood_bank_manager">Blood Bank Manager</option>
              <option value="super_admin">Super Admin</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="job_title_fr">Titre (FR)</label>
            <input class="form-control" type="text" id="job_title_fr" name="job_title_fr" value="Biologiste CTS" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="job_title_ar">المسمى الوظيفي (AR)</label>
            <input class="form-control" type="text" id="job_title_ar" name="job_title_ar" value="أخصائي بمركز حقن الدم" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="phone"><?= e(__('field_phone')) ?></label>
            <input class="form-control" type="tel" id="phone" name="phone">
          </div>
          <div class="form-group">
            <label class="form-label" for="password"><?= e(__('field_password')) ?> (min 8)</label>
            <input class="form-control" type="password" id="password" name="password" minlength="8" required>
          </div>
        </div>

        <div style="display:flex;gap:1rem;flex-wrap:wrap;margin:1rem 0;">
          <label class="checkbox-row"><input type="checkbox" name="can_manage_stock" value="1" checked><span>Stock</span></label>
          <label class="checkbox-row"><input type="checkbox" name="can_review_requests" value="1" checked><span>Demandes</span></label>
          <label class="checkbox-row"><input type="checkbox" name="can_manage_appointments" value="1" checked><span>Rendez-vous</span></label>
          <label class="checkbox-row"><input type="checkbox" name="can_assess_donors" value="1" checked><span>Évaluation Donneurs & FNS</span></label>
          <label class="checkbox-row"><input type="checkbox" name="can_export_reports" value="1" checked><span>Stats & CSV</span></label>
          <label class="checkbox-row"><input type="checkbox" name="can_manage_content" value="1"><span>Contenu Site</span></label>
          <label class="checkbox-row"><input type="checkbox" name="can_manage_staff" value="1"><span>Gestion Staff (Admin)</span></label>
        </div>

        <button type="submit" class="btn btn-primary"><?= e(__('btn_save')) ?></button>
      </form>
    </div>

    <div class="card">
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th><?= $lang === 'ar' ? 'الرقم الوظيفي' : 'Matricule' ?></th>
              <th><?= e(__('field_full_name')) ?></th>
              <th><?= $lang === 'ar' ? 'الدور والصلاحيات' : 'Rôle & Permissions' ?></th>
              <th><?= e(__('col_status')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($staffList as $st): ?>
              <tr>
                <td><strong><?= e($st['employee_code']) ?></strong></td>
                <td><?= e($st['full_name']) ?><div style="font-size:0.78rem;color:var(--hm-text-muted);"><?= e($st['email']) ?></div></td>
                <td>
                  <?php if ((int) $st['user_id'] !== (int) $staffUser['id']): ?>
                    <form method="POST" action="<?= e(baseUrl('admin/staff.php')) ?>" style="display:grid;gap:0.4rem;">
                      <?= csrfField() ?>
                      <input type="hidden" name="action" value="update_permissions">
                      <input type="hidden" name="target_user_id" value="<?= (int) $st['user_id'] ?>">
                      <select name="staff_role" class="form-select" style="padding:0.3rem;font-size:0.8rem;max-width:210px;">
                        <?php foreach (['medical_staff', 'reception_staff', 'blood_bank_manager', 'super_admin'] as $sr): ?>
                          <option value="<?= e($sr) ?>" <?= $st['staff_role'] === $sr ? 'selected' : '' ?>><?= e($sr) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <div style="display:flex;gap:0.65rem;flex-wrap:wrap;font-size:0.76rem;">
                        <label><input type="checkbox" name="can_manage_stock" value="1" <?= $st['can_manage_stock'] ? 'checked' : '' ?>> Stock</label>
                        <label><input type="checkbox" name="can_review_requests" value="1" <?= $st['can_review_requests'] ? 'checked' : '' ?>> Req</label>
                        <label><input type="checkbox" name="can_manage_appointments" value="1" <?= $st['can_manage_appointments'] ? 'checked' : '' ?>> RDV</label>
                        <label><input type="checkbox" name="can_assess_donors" value="1" <?= $st['can_assess_donors'] ? 'checked' : '' ?>> Donneurs</label>
                        <label><input type="checkbox" name="can_export_reports" value="1" <?= $st['can_export_reports'] ? 'checked' : '' ?>> CSV</label>
                        <label><input type="checkbox" name="can_manage_content" value="1" <?= !empty($st['can_manage_content']) ? 'checked' : '' ?>> CMS</label>
                        <label><input type="checkbox" name="can_manage_staff" value="1" <?= $st['can_manage_staff'] ? 'checked' : '' ?>> Admin</label>
                      </div>
                      <div><button type="submit" class="btn btn-soft btn-sm"><?= e(__('btn_update')) ?></button></div>
                    </form>
                  <?php else: ?>
                    <span class="badge badge-neutral"><?= e($st['staff_role']) ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ((int) $st['user_id'] !== (int) $staffUser['id']): ?>
                    <form method="POST" action="<?= e(baseUrl('admin/staff.php')) ?>">
                      <?= csrfField() ?>
                      <input type="hidden" name="action" value="toggle_active">
                      <input type="hidden" name="target_user_id" value="<?= (int) $st['user_id'] ?>">
                      <input type="hidden" name="is_active" value="<?= (int) $st['is_active'] === 1 ? '0' : '1' ?>">
                      <button type="submit" class="btn btn-sm <?= (int) $st['is_active'] === 1 ? 'btn-soft' : 'btn-outline' ?>">
                        <?= (int) $st['is_active'] === 1 ? ($lang === 'ar' ? 'نشط (تعطيل)' : 'Actif (Désactiver)') : ($lang === 'ar' ? 'معطل (تفعيل)' : 'Inactif (Activer)') ?>
                      </button>
                    </form>
                  <?php else: ?>
                    <span class="badge badge-optimal"><?= $lang === 'ar' ? 'الحساب الحالي' : 'Session actuelle' ?></span>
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
