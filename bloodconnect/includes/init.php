<?php
/**
 * Core Bootstrap & Security Initialization
 */

declare(strict_types=1);

define('ROOT_PATH', realpath(__DIR__ . '/..') ?: dirname(__DIR__));

$appConfig = require ROOT_PATH . '/config/app.php';
date_default_timezone_set($appConfig['timezone']);

/**
 * Compute dynamic base URL path (works in /bloodconnect/ under XAMPP or root under php -S).
 */
function baseUrl(string $path = ''): string
{
    static $prefix = null;

    if ($prefix === null) {
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
        $rootNormalized = str_replace('\\', '/', ROOT_PATH);
        $prefix = '';
        if ($docRoot !== false) {
            $docNormalized = rtrim(str_replace('\\', '/', $docRoot), '/');
            if ($docNormalized !== '' && stripos($rootNormalized, $docNormalized) === 0) {
                $prefix = rtrim(substr($rootNormalized, strlen($docNormalized)), '/');
            }
        }
    }

    if ($path === '') {
        return $prefix;
    }

    return $prefix . '/' . ltrim($path, '/');
}

/**
 * Start hardened PHP session.
 */
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_name($appConfig['session_name']);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => baseUrl() ?: '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Security headers (skip when CLI)
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/includes/csrf.php';
require_once ROOT_PATH . '/includes/i18n.php';
require_once ROOT_PATH . '/includes/validation.php';
require_once ROOT_PATH . '/includes/audit.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/cms_helpers.php';
require_once ROOT_PATH . '/includes/fns_helpers.php';

/**
 * Safe HTML escaping helper.
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * JSON response helper for API endpoints.
 */
function jsonResponse(array $payload, int $statusCode = 200): never
{
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Redirect helper.
 */
function redirectTo(string $relativePath): never
{
    header('Location: ' . baseUrl($relativePath));
    exit;
}

/**
 * Set a one-time flash message in session.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash_messages'][] = [
        'type' => $type,
        'message' => $message,
    ];
}

/**
 * Consume and return flash messages.
 */
function consumeFlashes(): array
{
    $flashes = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return is_array($flashes) ? $flashes : [];
}
