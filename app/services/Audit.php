<?php

namespace App\services;

use App\Database;

final class Audit
{
    /**
     * Registra uma ação relevante. Não recebe nem armazena senhas, tokens
     * ou dados biométricos. targetType/targetId identificam o objeto afetado.
     */
    public static function log(
        ?int $userId,
        string $action,
        string $description,
        ?string $targetType = null,
        ?int $targetId = null,
        string $result = 'success'
    ): void {
        try {
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
            $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
            $result = in_array($result, ['success', 'failure'], true)
                ? $result
                : 'success';

            $stmt = Database::pdo()->prepare(
                'INSERT INTO audit_logs
                    (user_id, action, description, ip_address, user_agent,
                     target_type, target_id, result)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $stmt->execute([
                $userId,
                substr($action, 0, 100),
                substr($description, 0, 500),
                $ipAddress,
                $userAgent,
                $targetType !== null ? substr($targetType, 0, 50) : null,
                $targetId,
                $result
            ]);
        } catch (\Throwable $e) {
            error_log('Erro ao registrar auditoria: ' . $e->getMessage());
        }
    }
}
