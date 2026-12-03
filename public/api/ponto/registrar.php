<?php

require dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Database;
use App\services\RateLimiter;
use App\services\TimeClockService;

header('Content-Type: application/json; charset=utf-8');

function out(
    bool $success,
    string $message,
    array $more = [],
    int $status = 200
): never {
    http_response_code($status);

    echo json_encode(
        array_merge(
            [
                'success' => $success,
                'message' => $message
            ],
            $more
        ),
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    out(
        false,
        'Método não permitido',
        [],
        405
    );
}

if (!RateLimiter::allow('api:' . ip(), 30, 60)) {
    out(
        false,
        'Muitas requisições. Tente novamente.',
        [],
        429
    );
}

$data = json_decode(
    file_get_contents('php://input'),
    true
);

if (!is_array($data)) {
    out(
        false,
        'JSON inválido.',
        [],
        400
    );
}

$bid = filter_var(
    $data['biometric_id'] ?? null,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);

$did = preg_replace(
    '/[^A-Za-z0-9\_-]/',
    '',
    $data['device_id'] ?? ''
);

$token = $_SERVER['HTTP_X_DEVICE_TOKEN'] ?? '';

if (!$bid || $did === '' || $token === '') {
    out(
        false,
        'Dados obrigatórios ausentes.',
        [],
        422
    );
}

/*
 * Valida o dispositivo
 */
$q = Database::pdo()->prepare(
    "SELECT token_hash
     FROM devices
     WHERE device_id = ?
     AND status = 'active'"
);

$q->execute([$did]);

$hash = $q->fetchColumn();

if (!$hash || !password_verify($token, $hash)) {
    out(
        false,
        'Dispositivo não autorizado.',
        [],
        401
    );
}

try {

    /*
     * Registra o ponto normalmente
     */
    $r = TimeClockService::register(
        $bid,
        $did
    );

    /*
     * Envia o comprovante por e-mail. Uma falha no SMTP não desfaz
     * a marcação já registrada nem impede a resposta de sucesso ao ESP32.
     */
    try {
        App\services\ReceiptMailer::send($r);
    } catch (Throwable $mailError) {
        error_log(
            'Falha ao enviar comprovante da marcacao #' .
            ($r['record_id'] ?? 'desconhecida') . ': ' .
            $mailError->getMessage()
        );
    }

    /*
     * Registra o sucesso para o terminal
     */
    $q = Database::pdo()->prepare(
        "INSERT INTO terminal_events
            (
                event_type,
                employee_name,
                record_type,
                message
            )
         VALUES
            (
                'success',
                ?,
                ?,
                ?
            )"
    );

    $q->execute([
        $r['employee'],
        $r['type'],
        'Ponto registrado com sucesso.'
    ]);

    /*
     * Retorna sucesso para o ESP32
     */
    out(
        true,
        'Ponto registrado com sucesso',
        $r
    );

} catch (DomainException $e) {

    /*
     * Registra o erro para o terminal
     */
    $q = Database::pdo()->prepare(
        "INSERT INTO terminal_events
            (
                event_type,
                message
            )
         VALUES
            (
                'error',
                ?
            )"
    );

    $q->execute([
        $e->getMessage()
    ]);

    /*
     * Retorna o erro para o ESP32
     */
    out(
        false,
        $e->getMessage(),
        [],
        422
    );

} catch (Throwable $e) {

    /*
     * Registra o erro inesperado no log do servidor
     */
    error_log(
        'Erro API ponto: ' . $e->getMessage()
    );

    /*
     * Registra o erro para o terminal
     */
    $q = Database::pdo()->prepare(
        "INSERT INTO terminal_events
            (
                event_type,
                message
            )
         VALUES
            (
                'error',
                ?
            )"
    );

    $q->execute([
        'Não foi possível registrar o ponto.'
    ]);

    /*
     * Retorna erro para o ESP32
     */
    out(
        false,
        'Não foi possível registrar o ponto.',
        [],
        500
    );
}