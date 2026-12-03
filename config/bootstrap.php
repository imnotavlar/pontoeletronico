<?php
declare(strict_types=1);
date_default_timezone_set('America/Sao_Paulo');
if (!defined('PONTO_SKIP_SESSION')) {
    session_name('ponto_session');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    ]);
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}
function env(string $key, ?string $default = null): ?string
{
    static $data = null;
    if ($data === null) {
        $data = [];
        $p = dirname(__DIR__) . '/.env';
        if (is_file($p))
            foreach (file($p, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                if ($line[0] !== '#' && str_contains($line, '=')) {
                    [$k, $v] = explode('=', $line, 2);
                    $data[trim($k)] = trim($v);
                }
            }
    }
    return $data[$key] ?? $default;
}
spl_autoload_register(function (string $class): void {
    if ($class === 'App\\Database') {
        require __DIR__ . '/Database.php';
        return; }$file = dirname(__DIR__) . '/app/' . str_replace('App\\', '', $class) . '.php';
    $file = str_replace('\\', '/', $file);
    if (is_file($file))
        require $file; });
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}
function csrf(): string
{
    if (empty($_SESSION['csrf']))
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verify_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Solicitação inválida. Atualize a página e tente novamente.');
    }
}
function flash(string $key, ?string $value = null): ?string
{
    if ($value !== null) {
        $_SESSION['flash'][$key] = $value;
        return null;
    }
    $v = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $v;
}
function ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'desconhecido';
}
