<?php

require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/app/views.php';

use App\Database;
use App\middleware\Auth;

$u = Auth::requireLogin();
$db = Database::pdo();

// Busca os dados pessoais vinculados ao e-mail da conta autenticada.
$stmt = $db->prepare(
    'SELECT name, cpf, email, registration, position, admission_date
     FROM employees
     WHERE email = ?
     LIMIT 1'
);

$stmt->execute([$u['email']]);
$employee = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

// Processa a alteração de senha.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($newPassword === '' || $confirmPassword === '') {
        \App\services\Audit::log((int) $u['id'], 'alteracao_senha_falhou', 'Tentativa de alteração de senha sem preencher todos os campos.', 'conta', (int) $u['id'], 'failure');
        flash('error', 'Preencha os dois campos de senha.');

    } elseif ($newPassword !== $confirmPassword) {
        \App\services\Audit::log((int) $u['id'], 'alteracao_senha_falhou', 'Confirmação de senha não corresponde.', 'conta', (int) $u['id'], 'failure');
        flash('error', 'A nova senha e a confirmação não são iguais.');

    } elseif (strlen($newPassword) < 8) {
        \App\services\Audit::log((int) $u['id'], 'alteracao_senha_falhou', 'Senha rejeitada por não atender ao tamanho mínimo.', 'conta', (int) $u['id'], 'failure');
        flash('error', 'A senha deve ter pelo menos 8 caracteres.');

    } elseif (strlen($newPassword) > 72) {
        \App\services\Audit::log((int) $u['id'], 'alteracao_senha_falhou', 'Senha rejeitada por exceder o tamanho máximo permitido.', 'conta', (int) $u['id'], 'failure');
        flash('error', 'A senha deve ter no máximo 72 bytes.');

    } else {
        try {
            Auth::changePassword((int) $u['id'], $newPassword);

            flash('success', 'Sua senha foi alterada com sucesso.');

        } catch (Throwable $e) {
            error_log($e->getMessage());
            \App\services\Audit::log((int) $u['id'], 'alteracao_senha_falhou', 'Falha interna ao alterar a senha da própria conta.', 'conta', (int) $u['id'], 'failure');

            flash('error', 'Não foi possível alterar sua senha. Tente novamente.');
        }
    }

    redirect('/ponto/public/profile.php');
}

// Evita exibir campos vazios.
function profile_value($value): string
{
    return ($value !== null && $value !== '')
        ? (string) $value
        : 'Não informado';
}

// Formata o CPF.
$cpf = $employee['cpf'] ?? null;

if ($cpf) {
    $cpf = preg_replace('/\D/', '', $cpf);

    if (strlen($cpf) === 11) {
        $cpf = substr($cpf, 0, 3) . '.' .
               substr($cpf, 3, 3) . '.' .
               substr($cpf, 6, 3) . '-' .
               substr($cpf, 9, 2);
    }
}

// Formata a data de admissão.
$admissionDate = $employee['admission_date'] ?? null;

if ($admissionDate) {
    $date = DateTime::createFromFormat('Y-m-d', $admissionDate);

    $admissionDate = $date
        ? $date->format('d/m/Y')
        : $admissionDate;
}

page_start('Perfil', $u);
?>

<div class="row g-4">

    <!-- INFORMAÇÕES PESSOAIS -->
    <div class="col-12 col-xl-7">

        <section class="card border-0 shadow-sm h-100">

            <div class="card-body p-4">

                <div class="mb-4">
                    <h2 class="h5 mb-1">Informações pessoais</h2>

                    <p class="text-muted mb-0">
                        Dados cadastrados no sistema. Para solicitar alterações,
                        procure o administrador.
                    </p>
                </div>

                <div class="row g-3">

                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted">
                            Nome completo
                        </label>

                        <div class="form-control bg-light">
                            <?= e(profile_value($employee['name'] ?? $u['name'])) ?>
                        </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted">
                            CPF
                        </label>

                        <div class="form-control bg-light">
                            <?= e(profile_value($cpf)) ?>
                        </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted">
                            E-mail
                        </label>

                        <div class="form-control bg-light">
                            <?= e(profile_value($employee['email'] ?? $u['email'])) ?>
                        </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted">
                            Matrícula
                        </label>

                        <div class="form-control bg-light">
                            <?= e(profile_value($employee['registration'] ?? null)) ?>
                        </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted">
                            Cargo
                        </label>

                        <div class="form-control bg-light">
                            <?= e(profile_value($employee['position'] ?? null)) ?>
                        </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted">
                            Data de admissão
                        </label>

                        <div class="form-control bg-light">
                            <?= e(profile_value($admissionDate)) ?>
                        </div>
                    </div>

                </div>

                <?php if (!$employee && ($u['role'] ?? '') === 'admin'): ?>

                    <div class="alert alert-info mt-4 mb-0">
                        Esta conta administrativa não possui um cadastro
                        correspondente na lista de funcionários. Por isso,
                        somente nome e e-mail estão disponíveis aqui.
                    </div>

                <?php endif; ?>

            </div>

        </section>

    </div>

    <!-- SEGURANÇA -->
    <div class="col-12 col-xl-5">

        <section class="panel">

            <div class="panel-title">
                <div>
                    <h2>Segurança</h2>

                    <p>
                        Defina uma nova senha para acessar sua conta.
                    </p>
                </div>
            </div>

            <form
                method="post"
                action="/ponto/public/profile.php"
                autocomplete="off"
            >

                <!-- Token CSRF oculto -->
                <input
                    type="hidden"
                    name="csrf"
                    value="<?= e(csrf()) ?>"
                >

                <div class="mb-3">

                    <label
                        for="new_password"
                        class="form-label"
                    >
                        Nova senha
                    </label>

                    <div class="password-wrapper">
                        <input
                            type="password"
                            class="form-control"
                            id="new_password"
                            name="new_password"
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                            aria-describedby="new_password_help"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            data-toggle-password="#new_password"
                            aria-label="Mostrar senha"
                            aria-pressed="false"
                        >
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </button>
                    </div>

                    <div class="form-text" id="new_password_help">
                        Use pelo menos 8 caracteres.
                    </div>

                </div>

                <div class="mb-4">

                    <label
                        for="confirm_password"
                        class="form-label"
                    >
                        Confirmar nova senha
                    </label>

                    <div class="password-wrapper">
                        <input
                            type="password"
                            class="form-control"
                            id="confirm_password"
                            name="confirm_password"
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                            data-match="#new_password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            data-toggle-password="#confirm_password"
                            aria-label="Mostrar senha"
                            aria-pressed="false"
                        >
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </button>
                    </div>

                </div>

                <button
                    type="submit"
                    class="btn btn-primary w-100"
                >
                    Alterar senha
                </button>

            </form>

        </section>

    </div>

</div>

<?php page_end($u); ?>