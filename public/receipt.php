<?php
require dirname(__DIR__) . '/config/bootstrap.php';

use App\Database;
use App\middleware\Auth;
use App\services\ReceiptPdf;

$u = Auth::requireLogin();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(404);
    exit('Comprovante não encontrado.');
}

$q = Database::pdo()->prepare(
    'SELECT tr.id, tr.record_type, tr.recorded_at, tr.method, tr.device_id,
            e.name, e.cpf, e.registration, e.email
     FROM time_records tr
     INNER JOIN employees e ON e.id = tr.employee_id
     WHERE tr.id = ? AND e.email = ?
     LIMIT 1'
);
$q->execute([$id, $u['email']]);
$row = $q->fetch();

if (!$row) {
    http_response_code(404);
    exit('Comprovante não encontrado.');
}

$labels = [
    'entrada' => 'Entrada',
    'saida_intervalo' => 'Saída para intervalo',
    'retorno_intervalo' => 'Retorno do intervalo',
    'saida' => 'Saída'
];

$pdf = ReceiptPdf::make([
    'system' => env('APP_NAME', 'PontoSeguro'),
    'employee' => $row['name'],
    'cpf' => $row['cpf'],
    'registration' => $row['registration'],
    'record_id' => $row['id'],
    'type_label' => $labels[$row['record_type']] ?? $row['record_type'],
    'date' => date('d/m/Y', strtotime($row['recorded_at'])),
    'time' => date('H:i:s', strtotime($row['recorded_at'])),
    'method' => $row['method'],
    'device_id' => $row['device_id'] ?? ''
]);

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="comprovante-ponto-' . (int) $row['id'] . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
