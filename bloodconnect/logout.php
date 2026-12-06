<?php
/**
 * Secure Logout Endpoint (POST with CSRF verification)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

$pdo = getDBConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $uid = $_SESSION['user_id'] ?? null;
    $role = $_SESSION['user_role'] ?? 'guest';
    if ($uid) {
        logActivity($pdo, 'LOGOUT', 'Déconnexion sécurisée.', 'users', (int) $uid, (int) $uid, (string) $role);
    }
    logoutUser();
    // Restart fresh session for flash message
    session_start();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    setFlash('success', __('logout_success'));
}

redirectTo('index.php');
