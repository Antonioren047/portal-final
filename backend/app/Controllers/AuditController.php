<?php

class AuditController
{
    public function index(Request $request): void
    {
        AuthMiddleware::superuser($request);
        $stmt = Connection::get()->query(
            'SELECT a.id, a.user_id, u.name AS user_name, a.action, a.entity_type, a.entity_id, a.metadata_json, a.created_at
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             ORDER BY a.created_at DESC
             LIMIT 100'
        );
        Response::json(['logs' => $stmt->fetchAll()]);
    }
}
