<?php
namespace App\services;

use PHPMailer\PHPMailer\PHPMailer;

final class ReceiptMailer
{
    public static function send(array $record): void
    {
        $email = trim((string) ($record['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Funcionário sem e-mail válido cadastrado.');
        }

        $q = \App\Database::pdo()->prepare(
            'SELECT e.name, e.cpf, e.registration
             FROM employees e WHERE e.id = ? LIMIT 1'
        );
        $q->execute([(int) $record['employee_id']]);
        $employee = $q->fetch();
        if (!$employee) {
            throw new \RuntimeException('Funcionário não encontrado para gerar comprovante.');
        }

        $typeLabels = [
            'entrada' => 'Entrada',
            'saida_intervalo' => 'Saída para intervalo',
            'retorno_intervalo' => 'Retorno do intervalo',
            'saida' => 'Saída'
        ];
        $date = date('d/m/Y', strtotime($record['datetime']));
        $time = date('H:i:s', strtotime($record['datetime']));
        $pdf = ReceiptPdf::make([
            'system' => env('APP_NAME', 'Lidy Modas'),
            'employee' => $employee['name'],
            'cpf' => $employee['cpf'],
            'registration' => $employee['registration'],
            'record_id' => $record['record_id'],
            'type_label' => $typeLabels[$record['type']] ?? $record['type'],
            'date' => $date,
            'time' => $time,
            'method' => $record['method'] ?? 'Biometria',
            'device_id' => $record['device_id'] ?? ''
        ]);

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) env('SMTP_HOST', '');
        $mail->Port = (int) env('SMTP_PORT', '587');
        $mail->SMTPAuth = trim((string) env('SMTP_USER', '')) !== '';
        if ($mail->SMTPAuth) {
            $mail->Username = (string) env('SMTP_USER', '');
            $mail->Password = (string) env('SMTP_PASS', '');
        }

        $secure = strtolower((string) env('SMTP_SECURE', 'tls'));
        if (in_array($secure, ['ssl', 'smtps'], true)) {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif (in_array($secure, ['tls', 'starttls'], true)) {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }

        $from = (string) env('MAIL_FROM', '');
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('MAIL_FROM não está configurado com um e-mail válido.');
        }

        $mail->CharSet = 'UTF-8';
        $mail->setFrom($from, (string) env('APP_NAME', 'Lidy Modas'));
        $mail->addAddress($email, $employee['name']);
        $mail->Subject = 'Comprovante de registro de ponto - ' . $date;
        $mail->Body = "Olá, {$employee['name']}!\n\nSegue em anexo o comprovante da sua marcação de ponto realizada em {$date}, às {$time}.\n\nAtenciosamente,\n" . env('APP_NAME', 'Lidy Modas');
        $mail->AltBody = $mail->Body;
        $mail->addStringAttachment(
            $pdf,
            'comprovante-ponto-' . (int) $record['record_id'] . '.pdf',
            'base64',
            'application/pdf'
        );
        $mail->send();
    }
}
