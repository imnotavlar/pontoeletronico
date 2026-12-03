<?php
namespace App\middleware;

use App\Database;
use App\services\Audit;

final class Auth
{
    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function requireLogin(): array
    {
        if (!self::user()) {
            redirect('/ponto/public/login.php');
        }

        if ((time() - ($_SESSION['last_activity'] ?? 0)) > (int) env('SESSION_TIMEOUT', '1800')) {
            self::logout();
            redirect('/ponto/public/login.php?expired=1');
        }

        $_SESSION['last_activity'] = time();
        return self::user();
    }

    public static function admin(): array
    {
        $u = self::requireLogin();

        if ($u['role'] !== 'admin') {
            Audit::log($u['id'], 'acesso_negado', 'Tentativa de acesso administrativo.', 'area_administrativa', null, 'failure');
            http_response_code(403);
            exit('Acesso não autorizado.');
        }

        return $u;
    }

    public static function attempt(string $email, string $password): bool
    {
        $s = Database::pdo()->prepare(
            'SELECT id, name, email, password_hash, role, status FROM users WHERE email = ? LIMIT 1'
        );
        $s->execute([$email]);
        $u = $s->fetch();

        if (!$u || $u['status'] !== 'active' || !password_verify($password, $u['password_hash'])) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int) $u['id'],
            'name' => $u['name'],
            'email' => $u['email'],
            'role' => $u['role'],
        ];
        $_SESSION['last_activity'] = time();

        Audit::log((int) $u['id'], 'login', 'Login realizado.', 'conta', (int) $u['id']);
        return true;
    }

    /** Atualiza a senha da própria conta autenticada. */
    public static function changePassword(int $userId, string $newPassword): void
    {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);

        $stmt = Database::pdo()->prepare(
            'UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ? AND status = \'active\''
        );
        $stmt->execute([$hash, $userId]);

        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('Não foi possível atualizar a senha da conta.');
        }

        Audit::log($userId, 'senha_alterada', 'Senha da própria conta alterada pelo perfil.', 'conta', $userId);
    }

    public static function logout(): void
    {
        if (self::user()) {
            Audit::log((int) self::user()['id'], 'logout', 'Logout realizado.', 'conta', (int) self::user()['id']);
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            setcookie(session_name(), '', time() - 3600, '/');
        }

        session_destroy();
    }
}