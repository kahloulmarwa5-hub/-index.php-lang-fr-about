<?php
/**
 * Audit & Activity Logging Helper
 */

declare(strict_types=1);

function logActivity(
    PDO $pdo,
    string $action,
    string $description,
    ?string $entityType = null,
    ?int $entityId = null,
    ?int $userId = null,
    ?string $actorRole = null
): void {
    try {
        $resolvedUserId = $userId ?? ($_SESSION['user_id'] ?? null);
        $resolvedRole = $actorRole ?? ($_SESSION['user_role'] ?? 'guest');
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 250) : null;

        $stmt = $pdo->prepare(
            'INSERT INTO activity_logs (user_id, actor_role, action, entity_type, entity_id, description, ip_address, user_agent)
             VALUES (:user_id, :actor_role, :action, :entity_type, :entity_id, :description, :ip_address, :user_agent)'
        );
        $stmt->execute([
            ':user_id' => $resolvedUserId ? (int) $resolvedUserId : null,
            ':actor_role' => mb_substr((string) $resolvedRole, 0, 40),
            ':action' => mb_substr($action, 0, 80),
            ':entity_type' => $entityType !== null ? mb_substr($entityType, 0, 60) : null,
            ':entity_id' => $entityId,
            ':description' => mb_substr($description, 0, 500),
            ':ip_address' => mb_substr((string) $ip, 0, 45),
            ':user_agent' => $ua,
        ]);
    } catch (Throwable $e) {
        // Never break core transaction flow on non-critical log failure, but record to PHP error_log
        error_log('BloodConnect audit log failure: ' . $e->getMessage());
    }
}
