<?php

class AuditService
{
    public static function log(?int $userId, string $action, string $entityType, ?int $entityId = null, array $metadata = []): void
    {
        $stmt = Connection::get()->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, metadata_json)
             VALUES (:user_id, :action, :entity_type, :entity_id, :metadata_json)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':action' => $action,
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':metadata_json' => json_encode($metadata, JSON_UNESCAPED_UNICODE),
        ]);
    }
}
