<?php

require dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Database;

header('Content-Type: application/json; charset=utf-8');

function out(
    bool $success,
    string $message,
    int $status = 200
): never {
    http_response_code($status);

    echo json_encode(
        [
            'success' => $success,
            'message' => $message
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    out(false, 'Método não permitido.', 405);
}

$data = json_decode(
    file_get_contents('php://input'),
    true
);

if (!is_array($data)) {
    out(false, 'JSON inválido.', 400);
}

$deviceId = preg_replace(
    '/[^A-Za-z0-9\_-]/',
    '',
    $data['device_id'] ?? ''
);

$token = $_SERVER['HTTP_X_DEVICE_TOKEN'] ?? '';

$type = $data['type'] ?? 'error';

$message = trim(
    $data['message'] ?? ''
);

if (
    $deviceId === '' ||
    $token === '' ||
    $message === ''
) {
    out(
        false,
        'Dados obrigatórios ausentes.',
        422
    );
}

if (!in_array($type, ['success', 'error'], true)) {
    $type = 'error';
}

$q = Database::pdo()->prepare(
    "SELECT token_hash
     FROM devices
     WHERE device_id = ?
     AND status = 'active'"
);

$q->execute([$deviceId]);

$hash = $q->fetchColumn();

if (
    !$hash ||
    !password_verify($token, $hash)
) {
    out(
        false,
        'Dispositivo não autorizado.',
        401
    );
}

$message = mb_substr(
    $message,
    0,
    255
);

$q = Database::pdo()->prepare(
    "INSERT INTO terminal_events
        (
            event_type,
            message
        )
     VALUES
        (
            ?,
            ?
        )"
);

$q->execute([
    $type,
    $message
]);

out(
    true,
    'Evento registrado.'
);