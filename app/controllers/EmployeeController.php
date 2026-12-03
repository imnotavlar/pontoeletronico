<?php

namespace App\controllers;

use App\Database;
use App\services\Audit;

final class EmployeeController
{
    private static function validCpf(string $cpf): bool
    {
        if (
            !preg_match('/^\d{11}$/', $cpf) ||
            preg_match('/^(\d)\1{10}$/', $cpf)
        ) {
            return false;
        }

        for ($p = 9; $p < 11; $p++) {
            $sum = 0;

            for ($i = 0; $i < $p; $i++) {
                $sum += (int) $cpf[$i] * (($p + 1) - $i);
            }

            $digit = (($sum * 10) % 11) % 10;

            if ($digit !== (int) $cpf[$p]) {
                return false;
            }
        }

        return true;
    }

    public static function save(
        array $data,
        ?int $id,
        int $actor
    ): array {
        $required = [
            'name',
            'cpf',
            'email',
            'position',
            'admission_date'
        ];

        foreach ($required as $field) {
            if (trim($data[$field] ?? '') === '') {
                return [false, 'Preencha todos os campos obrigatórios.'];
            }
        }

        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            return [false, 'E-mail inválido.'];
        }

        $cpf = preg_replace('/\D/', '', $data['cpf']);

        if (!self::validCpf($cpf)) {
            return [false, 'CPF inválido.'];
        }

        $biometric = trim((string) ($data['biometric_id'] ?? ''));

        if (
            $biometric !== '' &&
            (!ctype_digit($biometric) || (int) $biometric < 1)
        ) {
            return [false, 'ID biométrico inválido.'];
        }

        $db = Database::pdo();

        try {
            $db->beginTransaction();

            if ($id !== null) {
                $registration = 'EMP-' . str_pad(
                    (string) $id,
                    6,
                    '0',
                    STR_PAD_LEFT
                );

                $stmt = $db->prepare(
                    "UPDATE employees SET
                        name = ?,
                        cpf = ?,
                        email = ?,
                        position = ?,
                        admission_date = ?,
                        biometric_id = ?,
                        status = ?,
                        registration = COALESCE(
                            NULLIF(registration, ''),
                            ?
                        ),
                        updated_at = NOW()
                     WHERE id = ?"
                );

                $stmt->execute([
                    trim($data['name']),
                    $cpf,
                    trim($data['email']),
                    trim($data['position']),
                    $data['admission_date'],
                    $biometric !== '' ? (int) $biometric : null,
                    $data['status'] ?? 'active',
                    $registration,
                    $id
                ]);

                $message = "Funcionário #{$id} alterado";
                $event = 'funcionario_alterado';
            } else {
                $stmt = $db->prepare(
                    "INSERT INTO employees (
                        name, cpf, email, position,
                        admission_date, biometric_id, status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?)"
                );

                $stmt->execute([
                    trim($data['name']),
                    $cpf,
                    trim($data['email']),
                    trim($data['position']),
                    $data['admission_date'],
                    $biometric !== '' ? (int) $biometric : null,
                    $data['status'] ?? 'active'
                ]);

                $newId = (int) $db->lastInsertId();

                $registration = 'EMP-' . str_pad(
                    (string) $newId,
                    6,
                    '0',
                    STR_PAD_LEFT
                );

                $stmt = $db->prepare(
                    'UPDATE employees SET registration = ? WHERE id = ?'
                );

                $stmt->execute([$registration, $newId]);

                $message = 'Funcionário criado com matrícula ' . $registration;
                $event = 'funcionario_criado';
            }

            $db->commit();

            Audit::log($actor, $event, $message, 'funcionario', $id ?? $newId);

            return [true, 'Funcionário salvo com sucesso.'];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            if (
                $e instanceof \PDOException &&
                $e->getCode() === '23000'
            ) {
                return [
                    false,
                    'CPF, e-mail, matrícula ou ID biométrico já está em uso.'
                ];
            }

            error_log($e->getMessage());

            return [
                false,
                'Não foi possível salvar o funcionário. Verifique os dados e tente novamente.'
            ];
        }
    }
}