<?php
/**
 * CMS & Dynamic Hospital Content Helpers (FR/AR)
 */

declare(strict_types=1);

function fetchSiteContentMap(PDO $pdo): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $cached = [];
    try {
        $rows = $pdo->query('SELECT * FROM site_content ORDER BY id ASC')->fetchAll();
        foreach ($rows as $row) {
            $cached[$row['content_key']] = $row;
        }
    } catch (Throwable $e) {
        error_log('CMS fetchSiteContentMap error: ' . $e->getMessage());
    }
    return $cached;
}

function cmsTitle(array $contentMap, string $key, string $lang, string $fallback = ''): string
{
    if (!isset($contentMap[$key])) {
        return $fallback;
    }
    $col = $lang === 'ar' ? 'title_ar' : 'title_fr';
    $val = trim((string) ($contentMap[$key][$col] ?? ''));
    return $val !== '' ? $val : $fallback;
}

function cmsBody(array $contentMap, string $key, string $lang, string $fallback = ''): string
{
    if (!isset($contentMap[$key])) {
        return $fallback;
    }
    $col = $lang === 'ar' ? 'body_ar' : 'body_fr';
    $val = trim((string) ($contentMap[$key][$col] ?? ''));
    return $val !== '' ? $val : $fallback;
}

function fetchSiteServices(PDO $pdo, bool $onlyActive = true): array
{
    try {
        $sql = 'SELECT * FROM site_services';
        if ($onlyActive) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';
        return $pdo->query($sql)->fetchAll();
    } catch (Throwable $e) {
        error_log('CMS fetchSiteServices error: ' . $e->getMessage());
        return [];
    }
}

function fetchAnnouncements(PDO $pdo, bool $onlyActive = true, int $limit = 6): array
{
    try {
        $sql = 'SELECT * FROM announcements';
        if ($onlyActive) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY created_at DESC LIMIT ' . max(1, $limit);
        return $pdo->query($sql)->fetchAll();
    } catch (Throwable $e) {
        error_log('CMS fetchAnnouncements error: ' . $e->getMessage());
        return [];
    }
}
