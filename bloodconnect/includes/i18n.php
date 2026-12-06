<?php
/**
 * Bilingual Internationalization Engine (French LTR / Arabic RTL)
 */

declare(strict_types=1);

function initLanguage(): string
{
    $supported = ['fr', 'ar'];

    if (isset($_GET['lang']) && in_array($_GET['lang'], $supported, true)) {
        $_SESSION['lang'] = $_GET['lang'];
        setcookie('bc_lang', $_GET['lang'], [
            'expires' => time() + 86400 * 180,
            'path' => baseUrl() ?: '/',
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
    } elseif (!empty($_SESSION['lang']) && in_array($_SESSION['lang'], $supported, true)) {
        // Keep session lang
    } elseif (!empty($_COOKIE['bc_lang']) && in_array($_COOKIE['bc_lang'], $supported, true)) {
        $_SESSION['lang'] = $_COOKIE['bc_lang'];
    } else {
        $_SESSION['lang'] = 'fr';
    }

    return $_SESSION['lang'];
}

function currentLang(): string
{
    return $_SESSION['lang'] ?? initLanguage();
}

function isRtl(): bool
{
    return currentLang() === 'ar';
}

function htmlDir(): string
{
    return isRtl() ? 'rtl' : 'ltr';
}

function getTranslations(?string $lang = null): array
{
    static $cache = [];
    $target = $lang ?? currentLang();
    if (!isset($cache[$target])) {
        $file = ROOT_PATH . '/includes/lang_' . ($target === 'ar' ? 'ar' : 'fr') . '.php';
        $cache[$target] = file_exists($file) ? require $file : [];
    }
    return $cache[$target];
}

function __(string $key, array $params = []): string
{
    $dict = getTranslations();
    $text = $dict[$key] ?? $key;
    foreach ($params as $k => $v) {
        $text = str_replace(':' . $k, (string) $v, $text);
    }
    return $text;
}

/**
 * Translate database status values cleanly into current language.
 */
function translateStatus(string $status): string
{
    $map = [
        'Pending' => 'status_pending',
        'Under Review' => 'status_under_review',
        'Approved' => 'status_approved',
        'Rejected' => 'status_rejected',
        'Completed' => 'status_completed',
        'Confirmed' => 'status_confirmed',
        'Cancelled' => 'status_cancelled',
        'Recorded' => 'status_recorded',
        'Screened' => 'status_screened',
        'Cleared & Stocked' => 'status_cleared_stocked',
        'Deferred' => 'status_deferred',
        'pending_staff_assessment' => 'elig_pending',
        'cleared_by_staff' => 'elig_cleared',
        'temporarily_deferred' => 'elig_temp_deferred',
        'permanently_deferred' => 'elig_perm_deferred',
        'routine' => 'urgency_routine',
        'urgent' => 'urgency_urgent',
        'critical' => 'urgency_critical',
    ];

    return isset($map[$status]) ? __($map[$status]) : $status;
}

initLanguage();
