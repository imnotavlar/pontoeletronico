<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Database;

header('Content-Type: application/json; charset=utf-8');

function responder(int $codigo, array $dados): never
{
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    responder(405, [
        'success' => false,
        'message' => 'Método não permitido.'
    ]);
}

$token = $_SERVER['HTTP_X_DEVICE_TOKEN'] ?? '';
$deviceId = $_GET['device_id'] ?? '';

if ($token === '' || $deviceId === '') {
    responder(400, [
        'success' => false,
        'message' => 'Dispositivo e token são obrigatórios.'
    ]);
}

try {
    $db = Database::pdo();

    $q = $db->prepare(
        "SELECT token_hash
         FROM devices
         WHERE device_id = ? AND status = 'active'
         LIMIT 1"
    );
    $q->execute([$deviceId]);
    $device = $q->fetch();

    if (
        !$device ||
        !password_verify($token, $device['token_hash'])
    ) {
        responder(401, [
            'success' => false,
            'message' => 'Dispositivo não autorizado.'
        ]);
    }

    // Esta consulta periódica mostra ao painel que o leitor está ligado.
    $db->prepare(
        'UPDATE devices SET last_seen_at = NOW() WHERE device_id = ?'
    )->execute([$deviceId]);

    $db->beginTransaction();

    $q = $db->query(
        "SELECT be.id, be.employee_id, be.biometric_id, e.name
         FROM biometric_enrollments be
         INNER JOIN employees e ON e.id = be.employee_id
         WHERE be.status = 'pending'
           AND e.status = 'active'
           AND e.biometric_id IS NULL
         ORDER BY be.id ASC
         LIMIT 1
         FOR UPDATE"
    );

    $request = $q->fetch();

    if (!$request) {
        $db->commit();
        responder(200, [
            'success' => true,
            'pending' => false,
            'message' => 'Nenhum cadastro pendente.'
        ]);
    }

    $update = $db->prepare(
        "UPDATE biometric_enrollments
         SET status = 'in_progress',
             message = 'Aguardando leitura da digital no terminal.'
         WHERE id = ? AND status = 'pending'"
    );
    $update->execute([(int) $request['id']]);

    $db->commit();

    responder(200, [
        'success' => true,
        'pending' => true,
        'enrollment_id' => (int) $request['id'],
        'employee_id' => (int) $request['employee_id'],
        'biometric_id' => (int) $request['biometric_id'],
        'employee_name' => $request['name'],
        'message' => 'Posicione a digital no sensor.'
    ]);

} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log('Enrollment next: ' . $e->getMessage());

    responder(500, [
        'success' => false,
        'message' => 'Erro interno ao consultar cadastro.'
    ]);
}
