<?php

namespace App\services;

use App\Database;
use PDO;

final class HourBankService
{
    /**
     * Retorna a configuração de jornada de um funcionário.
     */
    public static function settings(int $employeeId): array
    {
        $db = Database::pdo();

        $stmt = $db->prepare(
            'SELECT expected_minutes_per_day, saturday_expected_minutes, workdays
             FROM hour_bank_settings
             WHERE employee_id = ?'
        );
        $stmt->execute([$employeeId]);

        $settings = $stmt->fetch();

        if (!$settings) {
            return [
                'expected_minutes_per_day' => 480,
                'saturday_expected_minutes' => 240,
                'workdays' => '1,2,3,4,5'
            ];
        }

        return $settings;
    }

    /**
     * Retorna o saldo em minutos.
     * Créditos somam e débitos subtraem.
     */
    public static function balance(int $employeeId): int
    {
        $db = Database::pdo();

        $stmt = $db->prepare(
            "SELECT COALESCE(
                SUM(
                    CASE
                        WHEN direction = 'credit' THEN minutes
                        ELSE -minutes
                    END
                ), 0
            )
            FROM hour_bank_entries
            WHERE employee_id = ?"
        );

        $stmt->execute([$employeeId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Formata minutos em horas e minutos.
     * Exemplo: 150 => 02:30.
     */
    public static function formatMinutes(int $minutes): string
    {
        $negative = $minutes < 0;
        $minutes = abs($minutes);

        $hours = intdiv($minutes, 60);
        $remaining = $minutes % 60;

        return ($negative ? '-' : '')
            . sprintf('%02d:%02d', $hours, $remaining);
    }

    /**
     * Lista os lançamentos do funcionário.
     */
    public static function entries(
        int $employeeId,
        int $limit = 100
    ): array {
        $db = Database::pdo();

        $limit = max(1, min($limit, 500));

        $stmt = $db->prepare(
            "SELECT
                id,
                minutes,
                direction,
                reason,
                source,
                reference_date,
                created_at
             FROM hour_bank_entries
             WHERE employee_id = ?
             ORDER BY created_at DESC, id DESC
             LIMIT {$limit}"
        );

        $stmt->execute([$employeeId]);

        return $stmt->fetchAll();
    }

    /**
     * Verifica se o dia faz parte da jornada do funcionário.
     * ISO-8601: segunda = 1, domingo = 7.
     */
    private static function isWorkday(
        string $date,
        string $workdays
    ): bool {
        $day = (int) date('N', strtotime($date));

        $days = array_map(
            'intval',
            explode(',', $workdays)
        );

        return in_array($day, $days, true);
    }

    /**
     * Calcula os minutos efetivamente trabalhados no dia.
     *
     * Só considera o dia completo quando existe uma saída final.
     */
    private static function workedMinutes(array $records): ?int
    {
        usort($records, function ($a, $b) {
            return strtotime($a['recorded_at'])
                <=> strtotime($b['recorded_at']);
        });

        $total = 0;
        $start = null;
        $hasFinalExit = false;

        foreach ($records as $record) {
            $type = $record['record_type'];
            $timestamp = strtotime($record['recorded_at']);

            if ($timestamp === false) {
                continue;
            }

            if (
                $type === 'entrada' ||
                $type === 'retorno_intervalo'
            ) {
                $start = $timestamp;
                continue;
            }

            if (
                $type === 'saida_intervalo' ||
                $type === 'saida'
            ) {
                if ($start !== null && $timestamp > $start) {
                    $total += $timestamp - $start;
                }

                $start = null;

                if ($type === 'saida') {
                    $hasFinalExit = true;
                }
            }
        }

        if (!$hasFinalExit || $start !== null) {
            return null;
        }

        return intdiv($total, 60);
    }

    /**
     * Apura automaticamente o banco de horas de um dia.
     *
     * O source_key impede que o mesmo dia seja lançado duas vezes.
     */
    public static function calculateDay(
        int $employeeId,
        string $date
    ): bool {
        $db = Database::pdo();

        $settings = self::settings($employeeId);

        if (!self::isWorkday($date, $settings['workdays'])) {
            return false;
        }

        $stmt = $db->prepare(
            'SELECT record_type, recorded_at
             FROM time_records
             WHERE employee_id = ?
             AND DATE(recorded_at) = ?
             ORDER BY recorded_at'
        );

        $stmt->execute([$employeeId, $date]);

        $records = $stmt->fetchAll();

        if (!$records) {
            return false;
        }

        $worked = self::workedMinutes($records);

        // Não apura jornadas que ainda não foram finalizadas.
        if ($worked === null) {
            return false;
        }

        // Sábado possui carga horária própria, configurada por funcionário.
        // Nos demais dias, permanece a carga horária diária padrão.
        $weekday = (int) date('N', strtotime($date));
        $expected = $weekday === 6
            ? (int) ($settings['saturday_expected_minutes'] ?? 240)
            : (int) $settings['expected_minutes_per_day'];

        $difference = $worked - $expected;
        $sourceKey = "automatic:{$employeeId}:{$date}";

        // Se a jornada foi cumprida, remove eventual lançamento automático
        // antigo desse dia (por exemplo, criado antes da regra de sábado).
        if ($difference === 0) {
            $delete = $db->prepare(
                "DELETE FROM hour_bank_entries
                 WHERE employee_id = ?
                   AND source = 'automatic'
                   AND source_key = ?"
            );
            $delete->execute([$employeeId, $sourceKey]);
            return $delete->rowCount() > 0;
        }

        $direction = $difference > 0 ? 'credit' : 'debit';
        $minutes = abs($difference);

        $reason = $direction === 'credit'
            ? 'Crédito automático de horas trabalhadas'
            : 'Débito automático por jornada inferior à prevista';

        // Atualiza também um lançamento automático já existente, permitindo
        // corrigir sábados que foram apurados anteriormente com a jornada antiga.
        $stmt = $db->prepare(
            "INSERT INTO hour_bank_entries
                (
                    employee_id,
                    minutes,
                    direction,
                    reason,
                    source,
                    source_key,
                    reference_date
                )
             VALUES (?, ?, ?, ?, 'automatic', ?, ?)
             ON DUPLICATE KEY UPDATE
                minutes = VALUES(minutes),
                direction = VALUES(direction),
                reason = VALUES(reason),
                reference_date = VALUES(reference_date)"
        );

        $stmt->execute([
            $employeeId,
            $minutes,
            $direction,
            $reason,
            $sourceKey,
            $date
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Reprocessa os dias que possuem registros de ponto.
     */
    public static function syncEmployee(int $employeeId): int
    {
        $db = Database::pdo();

        $stmt = $db->prepare(
            'SELECT DISTINCT DATE(recorded_at) AS work_date
             FROM time_records
             WHERE employee_id = ?
             ORDER BY work_date'
        );

        $stmt->execute([$employeeId]);

        $dates = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $created = 0;

        foreach ($dates as $date) {
            if (self::calculateDay($employeeId, $date)) {
                $created++;
            }
        }

        return $created;
    }
}