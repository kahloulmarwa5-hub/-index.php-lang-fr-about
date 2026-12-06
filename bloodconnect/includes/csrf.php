<?php
/**
 * CSRF Protection Utilities
 */

declare(strict_types=1);

function getCsrfToken(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(getCsrfToken()) . '">';
}

function verifyCsrfToken(?string $token): bool
{
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function requireValidCsrf(bool $json = false): void
{
    $token = $_POST['csrf_token']
        ?? $_SERVER['HTTP_X_CSRF_TOKEN']
        ?? null;

    if (!verifyCsrfToken(is_string($token) ? $token : null)) {
        if ($json) {
            jsonResponse([
                'success' => false,
                'message' => __('err_csrf_invalid'),
            ], 403);
        }
        http_response_code(403);
        setFlash('error', __('err_csrf_invalid'));
        $back = $_SERVER['HTTP_REFERER'] ?? baseUrl('index.php');
        header('Location: ' . $back);
        exit;
    }
}
