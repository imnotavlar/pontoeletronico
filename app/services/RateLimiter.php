<?php
namespace App\services;
use App\Database;
final class RateLimiter
{
    public static function allow(string $key, int $limit = 8, int $seconds = 300): bool
    {
        $db = Database::pdo();
        $db->prepare('DELETE FROM rate_limits WHERE created_at < DATE_SUB(NOW(), INTERVAL ? SECOND)')->execute([$seconds]);
        $q = $db->prepare('SELECT COUNT(*) FROM rate_limits WHERE rate_key=? AND created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)');
        $q->execute([$key, $seconds]);
        if ((int) $q->fetchColumn() >= $limit)
            return false;
        $db->prepare('INSERT INTO rate_limits(rate_key) VALUES(?)')->execute([$key]);
        return true;
    }
}
