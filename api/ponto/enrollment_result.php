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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responder(405, [
        'success' => false,
        'message' => 'Método não permitido.'
    ]);
}

$token = $_SERVER['HTTP_X_DEVICE_TOKEN'] ?? '';

$dados = json_decode(
    file_get_contents('php://input'),
    true
);

if (
    $token === '' ||
    !is_array($dados) ||
    !isset($dados['device_id'], $dados['enrollment_id'], $dados['success']) ||
    !is_string($dados['device_id']) ||
    !is_numeric($dados['enrollment_id']) ||
    !is_bool($dados['success'])
) {
    responder(400, [
        'success' => false,
        'message' => 'Dados inválidos.'
    ]);
}

$deviceId = $dados['device_id'];
$enrollmentId = (int) $dados['enrollment_id'];
$cadastroSucesso = $dados['success'];
$mensagem = isset($dados['message'])
    ? substr((string) $dados['message'], 0, 255)
    : null;

try {
    $db = Database::pdo();

    // Validar dispositivo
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

    $db->prepare(
        'UPDATE devices SET last_seen_at = NOW() WHERE device_id = ?'
    )->execute([$deviceId]);

    $db->beginTransaction();

    $q = $db->prepare(
        "SELECT be.id, be.employee_id, be.biometric_id, be.requested_by,
                be.status, e.name AS employee_name,
                e.biometric_id AS employee_biometric_id,
                e.status AS employee_status
         FROM biometric_enrollments be
         INNER JOIN employees e ON e.id = be.employee_id
         WHERE be.id = ?
         FOR UPDATE"
    );
    $q->execute([$enrollmentId]);
    $enrollment = $q->fetch();

    if (!$enrollment) {
        throw new RuntimeException('Solicitação não encontrada.');
    }

    if ($enrollment['status'] !== 'in_progress') {
        throw new RuntimeException(
            'A solicitação não está em andamento.'
        );
    }

    if ($cadastroSucesso) {
        if ($enrollment['employee_status'] !== 'active') {
            throw new RuntimeException(
                'O funcionário não está ativo.'
            );
        }

        if ($enrollment['employee_biometric_id'] !== null) {
            throw new RuntimeException(
                'O funcionário já possui uma digital vinculada.'
            );
        }

        $q = $db->prepare(
            "SELECT COUNT(*)
             FROM employees
             WHERE biometric_id = ?"
        );
        $q->execute([(int) $enrollment['biometric_id']]);

        if ((int) $q->fetchColumn() > 0) {
            throw new RuntimeException(
                'Este ID biométrico já está vinculado a outro funcionário.'
            );
        }

        $q = $db->prepare(
            "UPDATE employees
             SET biometric_id = ?, updated_at = NOW()
             WHERE id = ? AND biometric_id IS NULL"
        );
        $q->execute([
            (int) $enrollment['biometric_id'],
            (int) $enrollment['employee_id']
        ]);

        if ($q->rowCount() !== 1) {
            throw new RuntimeException(
                'Não foi possível vincular a digital ao funcionário.'
            );
        }

        $status = 'success';
        $mensagem = $mensagem ?: 'Digital cadastrada com sucesso.';
    } else {
        $status = 'error';
        $mensagem = $mensagem ?: 'Falha ao cadastrar a digital no sensor.';
    }

    $q = $db->prepare(
        "UPDATE biometric_enrollments
         SET status = ?, message = ?
         WHERE id = ?"
    );
    $q->execute([$status, $mensagem, $enrollmentId]);

    $db->commit();

    \App\services\Audit::log(
        $enrollment['requested_by'] !== null ? (int) $enrollment['requested_by'] : null,
        $cadastroSucesso ? 'cadastro_biometrico_concluido' : 'cadastro_biometrico_falhou',
        ($cadastroSucesso ? 'Cadastro biométrico concluído para ' : 'Falha no cadastro biométrico de ')
            . $enrollment['employee_name'] . '. ' . ($mensagem ?? ''),
        'funcionario',
        (int) $enrollment['employee_id'],
        $cadastroSucesso ? 'success' : 'failure'
    );

    responder(200, [
        'success' => true,
        'status' => $status,
        'message' => $mensagem
    ]);

} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log('Enrollment result: ' . $e->getMessage());

    responder(400, [
        'success' => false,
        'message' => $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Erro interno ao atualizar o cadastro.'
    ]);
}