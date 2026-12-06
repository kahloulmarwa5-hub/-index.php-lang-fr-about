<?php
/**
 * Server-Side Input Validation & Sanitization Utilities
 */

declare(strict_types=1);

function cleanStr(?string $val, int $maxLen = 255): string
{
    $trimmed = trim((string) ($val ?? ''));
    $trimmed = preg_replace('/\s+/u', ' ', $trimmed) ?? $trimmed;
    return mb_substr($trimmed, 0, $maxLen);
}

function cleanEmail(?string $val): string
{
    return mb_strtolower(trim((string) ($val ?? '')));
}

function isValidEmail(string $email): bool
{
    return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false && mb_strlen($email) <= 190;
}

function normalizeAlgerianPhone(string $phone): string
{
    $digits = preg_replace('/[^0-9+]/', '', trim($phone)) ?? '';
    if (str_starts_with($digits, '+213')) {
        $digits = '0' . substr($digits, 4);
    } elseif (str_starts_with($digits, '00213')) {
        $digits = '0' . substr($digits, 5);
    }
    return $digits;
}

function isValidAlgerianPhone(string $phone): bool
{
    $norm = normalizeAlgerianPhone($phone);
    // Algerian mobile (05, 06, 07 + 8 digits) or landline (02/03/04 + 7 digits)
    return preg_match('/^(0[567]\d{8}|0[234]\d{7})$/', $norm) === 1;
}

function isValidDateYmd(string $date): bool
{
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

function calculateAge(string $dob): ?int
{
    if (!isValidDateYmd($dob)) {
        return null;
    }
    $birth = new DateTimeImmutable($dob);
    $today = new DateTimeImmutable('today');
    if ($birth > $today) {
        return null;
    }
    return (int) $birth->diff($today)->y;
}

function generateUniqueReference(PDO $pdo, string $table, string $column, string $prefix): string
{
    $year = date('Y');
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $rand = strtoupper(bin2hex(random_bytes(2))) . random_int(10, 99);
        $ref = sprintf('%s-%s-%s', $prefix, $year, $rand);
        $stmt = $pdo->prepare("SELECT 1 FROM {$table} WHERE {$column} = :ref LIMIT 1");
        $stmt->execute([':ref' => $ref]);
        if (!$stmt->fetchColumn()) {
            return $ref;
        }
    }
    return sprintf('%s-%s-%s', $prefix, $year, strtoupper(bin2hex(random_bytes(4))));
}

/**
 * Neutralize CSV formula injection (=, +, -, @, tab, CR) when exporting CSV cells.
 */
function csvSafeCell(mixed $value): string
{
    $str = (string) ($value ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}
