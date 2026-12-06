<?php
/**
 * Authentication & Role-Based Access Control (RBAC)
 */

declare(strict_types=1);

function currentUser(PDO $pdo): ?array
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }

    if (empty($_SESSION['user_id'])) {
        $cached = null;
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT u.id, u.email, u.role, u.full_name, u.phone, u.preferred_lang, u.is_active, u.last_login_at,
                a.id AS admin_id, a.employee_code, a.department, a.job_title_fr, a.job_title_ar, a.staff_role,
                a.can_manage_stock, a.can_review_requests, a.can_manage_appointments,
                a.can_assess_donors, a.can_manage_staff, a.can_export_reports, a.can_manage_content,
                d.id AS donor_id, d.donor_reference, d.blood_group_id, d.is_available, d.medical_eligibility_status
         FROM users u
         LEFT JOIN administrators a ON a.user_id = u.id
         LEFT JOIN donors d ON d.user_id = u.id
         WHERE u.id = :id AND u.is_active = 1
         LIMIT 1'
    );
    $stmt->execute([':id' => (int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        logoutUser();
        $cached = null;
        return null;
    }

    // Session timeout check
    global $appConfig;
    $lastActivity = (int) ($_SESSION['last_activity'] ?? time());
    if ((time() - $lastActivity) > (int) $appConfig['session_lifetime']) {
        logoutUser();
        $cached = null;
        return null;
    }
    $_SESSION['last_activity'] = time();

    $cached = $user;
    return $cached;
}

function isStaffRole(?string $role): bool
{
    return in_array($role, ['staff', 'admin', 'super_admin'], true);
}

function hasStaffPermission(array $user, string $permission): bool
{
    if (!isStaffRole($user['role'] ?? null)) {
        return false;
    }
    if (($user['role'] ?? '') === 'super_admin' || ($user['staff_role'] ?? '') === 'super_admin') {
        return true;
    }
    return !empty($user[$permission]);
}

function loginUserSession(array $userRow): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $userRow['id'];
    $_SESSION['user_role'] = $userRow['role'];
    $_SESSION['last_activity'] = time();
    if (!empty($userRow['preferred_lang']) && in_array($userRow['preferred_lang'], ['ar', 'fr'], true)) {
        $_SESSION['lang'] = $userRow['preferred_lang'];
    }
    // Rotate CSRF token on authentication change
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function logoutUser(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function requireAuth(PDO $pdo, bool $json = false): array
{
    $user = currentUser($pdo);
    if (!$user) {
        if ($json) {
            jsonResponse(['success' => false, 'message' => __('err_auth_required')], 401);
        }
        setFlash('error', __('err_auth_required'));
        redirectTo('login.php');
    }
    return $user;
}

function requireStaff(PDO $pdo, ?string $permission = null, bool $json = false): array
{
    $user = currentUser($pdo);
    if (!$user) {
        if ($json) {
            jsonResponse(['success' => false, 'message' => __('err_auth_required')], 401);
        }
        setFlash('error', __('err_auth_required'));
        redirectTo('admin/login.php');
    }

    if (!isStaffRole($user['role']) || empty($user['admin_id'])) {
        if ($json) {
            jsonResponse(['success' => false, 'message' => __('err_forbidden')], 403);
        }
        http_response_code(403);
        setFlash('error', __('err_forbidden'));
        redirectTo('index.php');
    }

    if ($permission !== null && !hasStaffPermission($user, $permission)) {
        if ($json) {
            jsonResponse(['success' => false, 'message' => __('err_permission_denied')], 403);
        }
        http_response_code(403);
        setFlash('error', __('err_permission_denied'));
        redirectTo('admin/index.php');
    }

    return $user;
}
