<?php
namespace App\controllers;
use App\Database;
use App\services\TimeClockService;
final class ReportController
{
    public static function records(array $f): array
    {
        $sql = 'SELECT tr.*,e.name FROM time_records tr JOIN employees e ON e.id=tr.employee_id WHERE DATE(tr.recorded_at) BETWEEN ? AND ?';
        $p = [$f['start'], $f['end']];
        if (!empty($f['employee_id'])) {
            $sql .= ' AND e.id=?';
            $p[] = $f['employee_id'];
        }
        if (!empty($f['type'])) {
            $sql .= ' AND tr.record_type=?';
            $p[] = $f['type'];
        }
        $sql .= ' ORDER BY tr.recorded_at DESC';
        $q = Database::pdo()->prepare($sql);
        $q->execute($p);
        return $q->fetchAll();
    }
}
