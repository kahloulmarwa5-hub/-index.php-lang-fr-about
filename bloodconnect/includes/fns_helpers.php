<?php
/**
 * FNS (Complete Blood Count) Report Upload & Status Helpers
 */

declare(strict_types=1);

function handleFnsUpload(array $file, string $lang = 'fr'): array
{
    if (empty($file) || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'uploaded' => false];
    }

    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        return [
            'ok' => false,
            'error' => $lang === 'ar' ? 'تعذر رفع ملف فحص FNS.' : 'Échec du téléversement du rapport FNS.',
        ];
    }

    $maxBytes = 5 * 1024 * 1024;
    if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > $maxBytes) {
        return [
            'ok' => false,
            'error' => $lang === 'ar'
                ? 'حجم ملف FNS يجب أن يكون أقل من 5 ميغابايت.'
                : 'Le fichier FNS ne doit pas dépasser 5 Mo.',
        ];
    }

    $originalName = basename((string) ($file['name'] ?? 'report'));
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowedExts = ['pdf', 'jpg', 'jpeg', 'png'];
    if (!in_array($ext, $allowedExts, true)) {
        return [
            'ok' => false,
            'error' => $lang === 'ar'
                ? 'صيغة الملف غير مدعومة (PDF أو JPG أو PNG فقط).'
                : 'Format de fichier non autorisé (PDF, JPG ou PNG uniquement).',
        ];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return [
            'ok' => false,
            'error' => $lang === 'ar' ? 'ملف غير صالح.' : 'Fichier téléversé invalide.',
        ];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpPath);
    $allowedMimes = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];
    if (!isset($allowedMimes[$mime])) {
        return [
            'ok' => false,
            'error' => $lang === 'ar'
                ? 'نوع الملف الحقيقي غير مسموح (PDF/JPG/PNG فقط).'
                : 'Type MIME du fichier non autorisé (PDF, JPG ou PNG uniquement).',
        ];
    }

    $uploadDir = ROOT_PATH . '/uploads/fns';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0750, true);
    }

    $safeExt = $allowedMimes[$mime];
    $storedName = 'fns_' . bin2hex(random_bytes(16)) . '.' . $safeExt;
    $destPath = $uploadDir . '/' . $storedName;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        return [
            'ok' => false,
            'error' => $lang === 'ar' ? 'تعذر حفظ ملف FNS على الخادم.' : 'Impossible d\'enregistrer le fichier FNS.',
        ];
    }

    return [
        'ok' => true,
        'uploaded' => true,
        'stored_name' => $storedName,
        'original_name' => mb_substr($originalName, 0, 200),
    ];
}

function fnsStatusLabel(string $status): string
{
    return match ($status) {
        'verified' => __('fns_status_verified'),
        'requires_review' => __('fns_status_review'),
        default => __('fns_status_pending'),
    };
}

function fnsStatusBadgeClass(string $status): string
{
    return match ($status) {
        'verified' => 'badge-optimal',
        'requires_review' => 'badge-critical',
        default => 'badge-warning',
    };
}
