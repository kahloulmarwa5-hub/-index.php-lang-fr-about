<?php
/**
 * Confidential FNS Report File Viewer (RBAC-Protected)
 * Only the owning donor or authorized medical staff may access uploaded FNS reports.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$user = requireAuth($pdo);
$donorId = (int) ($_GET['donor_id'] ?? 0);

$isStaff = isStaffRole($user['role']) && !empty($user['admin_id']);
$isOwner = !empty($user['donor_id']) && (int) $user['donor_id'] === $donorId;

if ($donorId <= 0 || (!$isStaff && !$isOwner)) {
    http_response_code(403);
    exit('Accès refusé / Access denied.');
}

$stmt = $pdo->prepare('SELECT id, fns_report_path, fns_report_original_name FROM donors WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $donorId]);
$donor = $stmt->fetch();

if (!$donor || empty($donor['fns_report_path'])) {
    http_response_code(404);
    exit('Rapport FNS introuvable.');
}

$safeFile = basename((string) $donor['fns_report_path']);
$fullPath = ROOT_PATH . '/uploads/fns/' . $safeFile;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Fichier introuvable.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($fullPath) ?: 'application/octet-stream';
$allowed = ['application/pdf', 'image/jpeg', 'image/png'];
if (!in_array($mime, $allowed, true)) {
    http_response_code(403);
    exit('Type de fichier non autorisé.');
}

$downloadName = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) ($donor['fns_report_original_name'] ?: $safeFile));

if ($isStaff) {
    logActivity($pdo, 'FNS_REPORT_VIEWED', "Consultation du rapport FNS du donneur #{$donorId}.", 'donors', $donorId);
}

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($fullPath);
exit;
