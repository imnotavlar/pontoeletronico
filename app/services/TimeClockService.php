<?php

namespace App\services;

use App\Database;

final class TimeClockService
{
    public static function register(
        int $biometricId,
        string $deviceId,
        string $method = 'biometria'
    ): array {
        $db = Database::pdo();
        $db->beginTransaction();

        try {
            $q = $db->prepare(
                "SELECT * FROM employees
                 WHERE biometric_id = ? AND status = 'active'
                 FOR UPDATE"
            );
            $q->execute([$biometricId]);
            $employee = $q->fetch();

            if (!$employee) {
                throw new \DomainException(
                    'Biometria não cadastrada ou funcionário inativo.'
                );
            }

            $cooldown = (int) env('RECORD_COOLDOWN_SECONDS', '30');

            $q = $db->prepare(
                'SELECT recorded_at FROM time_records
                 WHERE employee_id = ?
                 ORDER BY recorded_at DESC LIMIT 1'
            );
            $q->execute([$employee['id']]);
            $last = $q->fetchColumn();

            if ($last && (time() - strtotime($last)) < $cooldown) {
                throw new \DomainException(
                    'Registro muito próximo do anterior. Aguarde alguns segundos.'
                );
            }

            $today = date('Y-m-d');

            $q = $db->prepare(
                'SELECT record_type FROM time_records
                 WHERE employee_id = ? AND DATE(recorded_at) = ?
                 ORDER BY recorded_at'
            );
            $q->execute([$employee['id'], $today]);
            $types = $q->fetchAll(\PDO::FETCH_COLUMN);

            $sequence = [
                'entrada',
                'saida_intervalo',
                'retorno_intervalo',
                'saida'
            ];

            if (count($types) >= count($sequence)) {
                throw new \DomainException(
                    'A jornada de hoje já possui todos os registros previstos.'
                );
            }

            $type = $sequence[count($types)];
            $now = date('Y-m-d H:i:s');

            $insert = $db->prepare(
                'INSERT INTO time_records
                 (employee_id, record_type, recorded_at, method, device_id)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $insert->execute([
                $employee['id'],
                $type,
                $now,
                $method,
                $deviceId
            ]);
            $recordId = (int) $db->lastInsertId();

            $db->prepare(
                'UPDATE devices SET last_seen_at = NOW()
                 WHERE device_id = ?'
            )->execute([$deviceId]);

            $db->commit();

            \App\services\Audit::log(
                null,
                'ponto_registrado',
                "Ponto {$type} para funcionário {$employee['name']} (#{$employee['id']}).",
                'funcionario',
                (int) $employee['id']
            );

            return [
                'record_id' => $recordId,
                'employee_id' => (int) $employee['id'],
                'employee' => $employee['name'],
                'email' => $employee['email'],
                'type' => $type,
                'datetime' => $now,
                'device_id' => $deviceId,
                'method' => $method
            ];

        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            \App\services\Audit::log(
                null,
                'ponto_nao_registrado',
                'Tentativa de registro de ponto recusada: ' . ($e instanceof \DomainException ? $e->getMessage() : 'falha interna ao processar o registro.'),
                'terminal',
                null,
                'failure'
            );

            throw $e;
        }
    }

    /**
     * Indica se o leitor ESP32/AS608 falou com o servidor recentemente.
     * O ESP32 consulta a fila de cadastro a cada 5 segundos.
     */
    public static function readerOnline(): bool
    {
        $db = Database::pdo();

        $idle = $db->query(
            "SELECT TIMESTAMPDIFF(SECOND, MAX(last_seen_at), NOW())
             FROM devices
             WHERE status = 'active'"
        )->fetchColumn();

        if ($idle === null || $idle === false) {
            return false;
        }

        if ((int) $idle <= 30) {
            return true;
        }

        // Durante um cadastro o ESP32 fica até 3 minutos sem consultar a fila.
        $enrolling = (int) $db->query(
            "SELECT COUNT(*) FROM biometric_enrollments
             WHERE status = 'in_progress'"
        )->fetchColumn();

        return $enrolling > 0 && (int) $idle <= 180;
    }

    public static function hours(array $records): string
    {
        $by = [];

        foreach ($records as $record) {
            if (empty($record['recorded_at'])) {
                continue;
            }

            // Cada jornada pertence a um funcionário em um dia.
            $key = ($record['employee_id'] ?? '') . '|' . substr($record['recorded_at'], 0, 10);
            $by[$key][] = $record;
        }

        $total = 0;

        foreach ($by as $rows) {
            usort($rows, function ($a, $b) {
                return strtotime($a['recorded_at'])
                    <=> strtotime($b['recorded_at']);
            });

            $start = null;

            foreach ($rows as $record) {
                $timestamp = strtotime($record['recorded_at']);

                if ($timestamp === false) {
                    continue;
                }

                $type = $record['record_type'] ?? '';

                if (in_array(
                    $type,
                    ['entrada', 'retorno_intervalo'],
                    true
                )) {
                    $start = $timestamp;
                    continue;
                }

                if (in_array(
                    $type,
                    ['saida_intervalo', 'saida'],
                    true
                )) {
                    if (
                        $start !== null &&
                        $timestamp > $start
                    ) {
                        $total += $timestamp - $start;
                    }

                    $start = null;
                }
            }
        }

        $hours = intdiv($total, 3600);
        $minutes = intdiv($total % 3600, 60);

        return sprintf('%02d:%02d', $hours, $minutes);
    }
}