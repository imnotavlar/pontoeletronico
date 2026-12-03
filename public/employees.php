<?php

require dirname(__DIR__) . '/config/bootstrap.php';

require dirname(__DIR__) . '/app/views.php';

use App\Database;

use App\middleware\Auth;

use App\controllers\EmployeeController;

// Carrega PHPMailer caso esteja instalado via Composer.
$composerAutoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
}

$u = Auth::admin();

$db = Database::pdo();

$redirectEmployees = '/ponto/public/employees.php';

$edit = null;

$allowedPositions = ['Vendedor(a)', 'Caixa', 'Supervisor(a)'];

/**
 * Envia as credenciais iniciais. O envio depende da configuração SMTP
 * do PHP/servidor e da variável MAIL_FROM no arquivo .env.
 */
function enviarAcessoFuncionario(string $email, string $nome, string $senha): bool
{
    $from = (string) env('MAIL_FROM', '');
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
        error_log('MAIL_FROM ausente ou inválido; e-mail de acesso não enviado.');
        return false;
    }

    $baseUrl = rtrim((string) env('APP_URL', ''), '/');
    if ($baseUrl === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $baseUrl = $scheme . '://' . $host . '/ponto/public';
    }

    $loginUrl = $baseUrl . '/login.php';
    $assunto = 'Seu acesso ao sistema de ponto - Lidy Modas';
    $mensagem = "Olá, {$nome}!\r\n\r\n"
        . "Seu acesso ao sistema de ponto eletrônico da Lidy Modas foi criado.\r\n\r\n"
        . "E-mail: {$email}\r\n"
        . "Senha temporária: {$senha}\r\n"
        . "Acesse: {$loginUrl}\r\n\r\n"
        . "Por segurança, entre no sistema e altere sua senha assim que possível.\r\n\r\n"
        . "Se você não esperava este e-mail, entre em contato com a administração.\r\n";

    // Preferencial: SMTP autenticado com PHPMailer.
    if (class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
        $host = (string) env('SMTP_HOST', '');
        $username = (string) env('SMTP_USER', '');
        $password = (string) env('SMTP_PASS', '');
        $port = (int) env('SMTP_PORT', '587');
        $secure = strtolower((string) env('SMTP_SECURE', 'tls'));

        if ($host === '' || $username === '' || $password === '') {
            error_log('SMTP_HOST, SMTP_USER e SMTP_PASS devem ser configurados no .env.');
            return false;
        }

        try {
            $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mailer->isSMTP();
            $mailer->Host = $host;
            $mailer->SMTPAuth = true;
            $mailer->Username = $username;
            $mailer->Password = $password;
            $mailer->Port = $port;
            $mailer->CharSet = 'UTF-8';

            if ($secure === 'ssl') {
                $mailer->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mailer->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            }

            $mailer->setFrom($from, 'Lidy Modas');
            $mailer->addAddress($email, $nome);
            $mailer->Subject = $assunto;
            $mailer->Body = $mensagem;
            $mailer->send();
            return true;
        } catch (\Throwable $e) {
            error_log('Falha ao enviar e-mail de acesso: ' . $e->getMessage());
            return false;
        }
    }

    // Alternativa: usa mail() se PHPMailer não estiver instalado.
    $headers = "From: Lidy Modas <{$from}>\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "X-Mailer: PHP/" . phpversion();

    $assuntoCodificado = '=?UTF-8?B?' . base64_encode($assunto) . '?=';
    return @mail($email, $assuntoCodificado, $mensagem, $headers);
}

/*

 * CARREGAR FUNCIONÁRIO PARA EDIÇÃO

 */

if (isset($_GET['edit'])) {

    $q = $db->prepare('SELECT * FROM employees WHERE id = ?');

    $q->execute([(int) $_GET['edit']]);

    $edit = $q->fetch();

    if (!$edit) {

        flash('error', 'Funcionário não encontrado.');

        redirect($redirectEmployees);

    }

}

/*

 * PROCESSAR FORMULÁRIOS

 */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['action'] ?? 'save_employee';

    /*

     * INATIVAR OU REATIVAR FUNCIONÁRIO

     */

    if ($action === 'change_status') {

        $employeeId = (int) ($_POST['employee_id'] ?? 0);

        $newStatus = $_POST['new_status'] ?? '';

        if (

            $employeeId < 1 ||

            !in_array($newStatus, ['active', 'inactive'], true)

        ) {

            flash('error', 'Solicitação inválida.');

            redirect($redirectEmployees);

        }

        try {

            $q = $db->prepare(

                'SELECT id, name, email, status

                 FROM employees

                 WHERE id = ?'

            );

            $q->execute([$employeeId]);

            $employee = $q->fetch();

            if (!$employee) {

                flash('error', 'Funcionário não encontrado.');

            } elseif ($employee['status'] === $newStatus) {

                flash('error', 'O funcionário já possui esse status.');

            } else {

                $q = $db->prepare(

                    'UPDATE employees

                     SET status = ?, updated_at = NOW()

                     WHERE id = ?'

                );

                $q->execute([$newStatus, $employeeId]);

                // Mantém a conta de acesso sincronizada com o status do funcionário.
                $syncUser = $db->prepare(
                    "UPDATE users SET status = ?, updated_at = NOW()
                     WHERE email = ? AND role = 'employee'"
                );
                $syncUser->execute([$newStatus, $employee['email']]);

                $inativando = $newStatus === 'inactive';

                \App\services\Audit::log(

                    (int) $u['id'],

                    $inativando

                        ? 'funcionario_inativado'

                        : 'funcionario_reativado',

                    'Funcionário #' . $employeeId .

                    ($inativando ? ' inativado' : ' reativado'),
                    'funcionario',
                    $employeeId
                );

                flash(

                    'success',

                    $inativando

                        ? 'Funcionário inativado com sucesso.'

                        : 'Funcionário reativado com sucesso.'

                );

            }

        } catch (\Throwable $e) {

            error_log($e->getMessage());
            \App\services\Audit::log((int) $u['id'], 'alteracao_status_funcionario_falhou', 'Falha ao alterar o status do funcionário #' . $employeeId . '.', 'funcionario', $employeeId > 0 ? $employeeId : null, 'failure');

            flash(

                'error',

                'Não foi possível alterar o status do funcionário.'

            );

        }

        redirect($redirectEmployees);

    }

    /*
     * CANCELAR CADASTRO BIOMÉTRICO PENDENTE OU TRAVADO
     */

    if ($action === 'cancel_biometric') {

        $employeeId = (int) ($_POST['employee_id'] ?? 0);

        try {

            $q = $db->prepare(
                "UPDATE biometric_enrollments
                 SET status = 'cancelled', message = ?
                 WHERE employee_id = ?
                 AND status IN ('pending', 'in_progress')"
            );

            $q->execute(['Cancelado pelo administrador.', $employeeId]);

            \App\services\Audit::log(
                (int) $u['id'],
                'cadastro_biometrico_cancelado',
                'Cadastro biométrico do funcionário #' . $employeeId . ' cancelado',
                'funcionario',
                $employeeId
            );

            flash('success', 'Cadastro biométrico cancelado.');

        } catch (\Throwable $e) {

            error_log($e->getMessage());
            \App\services\Audit::log((int) $u['id'], 'cancelamento_biometrico_falhou', 'Falha ao cancelar o cadastro biométrico do funcionário #' . $employeeId . '.', 'funcionario', $employeeId > 0 ? $employeeId : null, 'failure');

            flash('error', 'Não foi possível cancelar o cadastro biométrico.');

        }

        redirect($redirectEmployees);

    }

    /*

     * SOLICITAR CADASTRO BIOMÉTRICO

     */

    if ($action === 'request_biometric') {

        $employeeId = (int) ($_POST['employee_id'] ?? 0);

        try {

            $db->beginTransaction();

            // Evita solicitações simultâneas concorrentes.

            $db->query(

                'SELECT id FROM employees FOR UPDATE'

            )->fetchAll();

            $q = $db->prepare(

                'SELECT id, name, biometric_id, status

                 FROM employees

                 WHERE id = ?

                 FOR UPDATE'

            );

            $q->execute([$employeeId]);

            $employee = $q->fetch();

            if (!$employee) {

                throw new \RuntimeException(

                    'Funcionário não encontrado.'

                );

            }

            if ($employee['status'] !== 'active') {

                throw new \RuntimeException(

                    'Não é possível cadastrar digital de funcionário inativo.'

                );

            }

            if ($employee['biometric_id'] !== null) {

                throw new \RuntimeException(

                    'Este funcionário já possui uma digital vinculada.'

                );

            }

            $q = $db->prepare(

                "SELECT COUNT(*)

                 FROM biometric_enrollments

                 WHERE employee_id = ?

                 AND status IN ('pending', 'in_progress')"

            );

            $q->execute([$employeeId]);

            if ((int) $q->fetchColumn() > 0) {

                throw new \RuntimeException(

                    'Este funcionário já possui um cadastro biométrico em andamento.'

                );

            }

            // IDs biométricos já utilizados ou solicitados.

            $used = [];

            $rows = $db->query(

                'SELECT biometric_id

                 FROM employees

                 WHERE biometric_id IS NOT NULL'

            )->fetchAll();

            foreach ($rows as $row) {

                $used[(int) $row['biometric_id']] = true;

            }

            $rows = $db->query(

                "SELECT biometric_id

                 FROM biometric_enrollments

                 WHERE status IN ('pending', 'in_progress', 'success')"

            )->fetchAll();

            foreach ($rows as $row) {

                $used[(int) $row['biometric_id']] = true;

            }

            // O AS608 normalmente suporta IDs de 1 a 127.

            $biometricId = null;

            for ($i = 1; $i <= 127; $i++) {

                if (!isset($used[$i])) {

                    $biometricId = $i;

                    break;

                }

            }

            if ($biometricId === null) {

                throw new \RuntimeException(

                    'Não há IDs biométricos disponíveis no intervalo de 1 a 127.'

                );

            }

            $q = $db->prepare(

                "INSERT INTO biometric_enrollments

                 (employee_id, biometric_id, status, requested_by, message)

                 VALUES (?, ?, 'pending', ?, ?)"

            );

            $q->execute([

                $employeeId,

                $biometricId,

                $u['id'],

                'Aguardando o leitor biométrico.'

            ]);

            $db->commit();

            \App\services\Audit::log(
                (int) $u['id'],
                'cadastro_biometrico_solicitado',
                "Solicitação biométrica #{$db->lastInsertId()} criada para {$employee['name']} (ID do leitor {$biometricId}).",
                'funcionario',
                $employeeId
            );

            flash(

                'success',

                "Solicitação criada para {$employee['name']}, com ID {$biometricId}. " .

                'Siga as instruções no display do leitor para concluir o cadastro.'

            );

        } catch (\Throwable $e) {

            if ($db->inTransaction()) {

                $db->rollBack();

            }

            error_log($e->getMessage());
            \App\services\Audit::log((int) $u['id'], 'solicitacao_biometrica_falhou', 'Falha ao solicitar cadastro biométrico para o funcionário #' . $employeeId . '.', 'funcionario', $employeeId > 0 ? $employeeId : null, 'failure');

            flash('error', $e->getMessage());

        }

        redirect($redirectEmployees);

    }

    /*
     * SALVAR OU EDITAR FUNCIONÁRIO E CRIAR ACESSO INICIAL
     */
    $employeeIdEdit = isset($_POST['id']) ? (int) $_POST['id'] : null;
    $emailNovo = strtolower(trim((string) ($_POST['email'] ?? '')));
    $cargo = trim((string) ($_POST['position'] ?? ''));

    // Devolve ao formulário sem perder o que foi digitado.
    $voltarAoFormulario = function (string $mensagem) use ($employeeIdEdit, $redirectEmployees): never {
        $_SESSION['employee_form'] = array_intersect_key($_POST, array_flip([
            'name', 'cpf', 'email', 'position', 'admission_date', 'status'
        ]));

        flash('error', $mensagem);
        redirect($redirectEmployees . ($employeeIdEdit ? "?edit={$employeeIdEdit}" : ''));
    };

    if (!in_array($cargo, $allowedPositions, true)) {
        $voltarAoFormulario('Selecione um dos cargos disponíveis.');
    }

    // Guarda o e-mail anterior para atualizar a conta se ele for alterado.
    $employeeAnterior = null;
    if ($employeeIdEdit !== null && $employeeIdEdit > 0) {
        $q = $db->prepare('SELECT id, name, email, status FROM employees WHERE id = ?');
        $q->execute([$employeeIdEdit]);
        $employeeAnterior = $q->fetch();

        if (!$employeeAnterior) {
            flash('error', 'Funcionário não encontrado.');
            redirect($redirectEmployees);
        }
    }

    // Impede reutilização de e-mail de administrador ou de outra conta.
    $q = $db->prepare('SELECT id, role FROM users WHERE email = ? LIMIT 1');
    $q->execute([$emailNovo]);
    $usuarioComEmail = $q->fetch();

    $emailAnterior = strtolower((string) ($employeeAnterior['email'] ?? ''));
    $emailEhDaPropriaConta = $usuarioComEmail
        && $emailAnterior !== ''
        && $emailAnterior === $emailNovo
        && $usuarioComEmail['role'] === 'employee';

    if ($usuarioComEmail && !$emailEhDaPropriaConta) {
        $voltarAoFormulario('Este e-mail já está vinculado a uma conta de acesso. Informe outro e-mail.');
    }

    [$ok, $msg] = EmployeeController::save(
        $_POST,
        $employeeIdEdit,
        (int) $u['id']
    );

    if (!$ok) {
        $voltarAoFormulario($msg);
    }

    $avisoAcesso = '';
    try {
        $q = $db->prepare(
            'SELECT id, name, email, status FROM employees WHERE email = ? LIMIT 1'
        );
        $q->execute([$emailNovo]);
        $employeeSalvo = $q->fetch();

        if (!$employeeSalvo) {
            throw new RuntimeException('Funcionário salvo, mas não foi possível localizar seus dados.');
        }

        // Atualiza a conta já existente caso o e-mail do funcionário tenha mudado.
        if (
            $employeeAnterior &&
            $emailAnterior !== '' &&
            $emailAnterior !== $emailNovo
        ) {
            $q = $db->prepare(
                "UPDATE users
                 SET name = ?, email = ?, status = ?, updated_at = NOW()
                 WHERE email = ? AND role = 'employee'"
            );
            $q->execute([
                $employeeSalvo['name'],
                $employeeSalvo['email'],
                $employeeSalvo['status'],
                $emailAnterior
            ]);
        }

        $q = $db->prepare('SELECT id, role FROM users WHERE email = ? LIMIT 1');
        $q->execute([$employeeSalvo['email']]);
        $conta = $q->fetch();

        // Cria conta para funcionário novo ou para funcionário que ainda não tem acesso.
        if (!$conta) {
            $senhaTemporaria = bin2hex(random_bytes(6));
            $hash = password_hash($senhaTemporaria, PASSWORD_DEFAULT);

            $q = $db->prepare(
                'INSERT INTO users (name, email, password_hash, role, status)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $q->execute([
                $employeeSalvo['name'],
                $employeeSalvo['email'],
                $hash,
                'employee',
                $employeeSalvo['status']
            ]);

            if (enviarAcessoFuncionario(
                $employeeSalvo['email'],
                $employeeSalvo['name'],
                $senhaTemporaria
            )) {
                $avisoAcesso = ' O acesso foi criado e as credenciais iniciais foram encaminhadas por e-mail.';
            } else {
                // Evita deixar conta ativa com senha que o funcionário não recebeu.
                $q = $db->prepare(
                    "DELETE FROM users WHERE email = ? AND role = 'employee'"
                );
                $q->execute([$employeeSalvo['email']]);

                $avisoAcesso = ' Atenção: o funcionário foi salvo, mas o e-mail não pôde ser enviado e a conta de acesso não foi criada. Configure o envio de e-mails e salve o funcionário novamente.';
            }
        } elseif ($conta['role'] === 'employee') {
            $q = $db->prepare(
                "UPDATE users SET name = ?, status = ?, updated_at = NOW()
                 WHERE email = ? AND role = 'employee'"
            );
            $q->execute([
                $employeeSalvo['name'],
                $employeeSalvo['status'],
                $employeeSalvo['email']
            ]);
        }
    } catch (\Throwable $e) {
        error_log('Erro ao criar/sincronizar acesso do funcionário: ' . $e->getMessage());
        $avisoAcesso = ' Atenção: o funcionário foi salvo, mas houve um problema ao criar/sincronizar a conta de acesso. Verifique os logs.';
    }

    flash('success', $msg . $avisoAcesso);
    redirect($redirectEmployees);

}

/*

 * LISTAR FUNCIONÁRIOS

 */

$all = $db->query(

    "SELECT e.*,

        (

            SELECT be.status

            FROM biometric_enrollments be

            WHERE be.employee_id = e.id

            ORDER BY be.id DESC

            LIMIT 1

        ) AS enrollment_status,

        (

            SELECT be.message

            FROM biometric_enrollments be

            WHERE be.employee_id = e.id

            ORDER BY be.id DESC

            LIMIT 1

        ) AS enrollment_message

     FROM employees e

     ORDER BY e.name"

)->fetchAll();

$statusLabels = [

    'pending' => 'Aguardando leitor',

    'in_progress' => 'Siga o display do leitor',

    'success' => 'Concluído',

    'error' => 'Erro no cadastro',

    'cancelled' => 'Cancelado'

];

// Dados digitados antes de um erro de validação têm prioridade na edição.
$formOld = $_SESSION['employee_form'] ?? null;
unset($_SESSION['employee_form']);

$form = array_merge($edit ?? [], $formOld ?? []);
$showFormFirst = $edit || $formOld;

$activeCount = count(array_filter($all, static fn($x) => $x['status'] === 'active'));

page_start('Funcionários', $u);

?>

<style>
    /* Rolagem aplicada somente à listagem de funcionários. */
    .employees-list-scroll {
        max-height: calc(100vh - 340px);
        min-height: 260px;
        overflow: auto;
        overscroll-behavior: contain;
        scrollbar-width: thin;
        scrollbar-color: #b99a70 #f5ecdc;
    }

    .employees-list-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: #f3e8d4;
    }

    /* Coluna Ações: centraliza o cabeçalho e todos os controles. */
    /* Centraliza os cabeçalhos e conteúdos de Funcionário, Matrícula, Biometria e Ações. */
    #employeesTable thead th:first-child,
    #employeesTable thead th:nth-child(2),
    #employeesTable tbody td:nth-child(2),
    #employeesTable tbody td.time,
    #employeesTable tbody td.time * ,
    #employeesTable thead th:nth-child(3),
    #employeesTable tbody td:nth-child(3),
    #employeesTable thead th:last-child,
    #employeesTable tbody td:last-child {
        text-align: center !important;
        vertical-align: middle !important;
    }

    #employeesTable .table-actions {
        display: flex;
        flex-direction: column;
        align-items: center !important;
        justify-content: center;
        gap: 6px;
        width: 100%;
    }

    #employeesTable .table-actions > a {
        align-self: center;
    }

    #employeesTable .table-actions > form {
        display: flex;
        justify-content: center;
        width: 100%;
        margin: 0;
    }

    #employeesTable .btn-biometric {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        width: auto;
        min-width: 0;
        min-height: 30px;
        padding: 5px 9px;
        border: 1px solid #4b2e22 !important;
        border-radius: 6px;
        background: #4b2e22 !important;
        color: #fff !important;
        font-size: .75rem;
        font-weight: 500;
        line-height: 1.1;
        white-space: nowrap;
        box-shadow: none;
    }

    #employeesTable .btn-biometric:hover,
    #employeesTable .btn-biometric:focus {
        border-color: #382117 !important;
        background: #382117 !important;
        color: #fff !important;
    }

    #employeesTable .btn-biometric i {
        flex: 0 0 auto;
        font-size: .85rem;
    }

    @media (max-width: 1199.98px) {
        .employees-list-scroll {
            max-height: 65vh;
        }
    }

    @media (max-width: 575.98px) {
        .employees-list-scroll {
            max-height: 60vh;
        }
    }
</style>

<div class="row g-4">

    <!-- FORMULÁRIO DE CADASTRO E EDIÇÃO -->

    <div class="col-xl-4 <?= $showFormFirst ? '' : 'order-2 order-xl-1' ?>">

        <div class="panel" id="employee-form">

            <div class="panel-title">
                <h2><?= $edit ? 'Editar funcionário' : 'Novo funcionário' ?></h2>
            </div>

            <form method="post">

                <input type="hidden" name="csrf" value="<?= csrf() ?>">

                <input type="hidden" name="action" value="save_employee">

                <?php if ($edit): ?>

                    <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">

                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label" for="field-name">Nome completo</label>
                    <input
                        class="form-control"
                        id="field-name"
                        name="name"
                        value="<?= e($form['name'] ?? '') ?>"
                        autocomplete="off"
                        required
                    >
                </div>

                <div class="mb-3">
                    <label class="form-label" for="field-cpf">CPF</label>
                    <input
                        class="form-control"
                        id="field-cpf"
                        name="cpf"
                        value="<?= e($form['cpf'] ?? '') ?>"
                        inputmode="numeric"
                        placeholder="000.000.000-00"
                        maxlength="14"
                        autocomplete="off"
                        data-cpf
                        required
                    >
                </div>

                <div class="mb-3">
                    <label class="form-label" for="field-email">E-mail</label>
                    <input
                        class="form-control"
                        type="email"
                        id="field-email"
                        name="email"
                        value="<?= e($form['email'] ?? '') ?>"
                        autocomplete="off"
                        required
                    >
                </div>

                <div class="row g-3 mb-3">

                    <div class="col-sm-6 col-xl-12">
                        <label class="form-label" for="field-position">Cargo</label>
                        <select class="form-select" id="field-position" name="position" required>
                            <option value="">Selecione o cargo</option>
                            <?php foreach ($allowedPositions as $position): ?>
                                <option
                                    value="<?= e($position) ?>"
                                    <?= ($form['position'] ?? '') === $position ? 'selected' : '' ?>
                                ><?= e($position) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-sm-6 col-xl-12">
                        <label class="form-label" for="field-admission">Admissão</label>
                        <input
                            class="form-control"
                            type="date"
                            id="field-admission"
                            name="admission_date"
                            value="<?= e($form['admission_date'] ?? '') ?>"
                            required
                        >
                    </div>

                </div>

                <!-- Preserva o vínculo biométrico existente. -->

                <input
                    type="hidden"
                    name="biometric_id"
                    value="<?= e((string) ($edit['biometric_id'] ?? '')) ?>"
                >

                <div class="mb-3">
                    <label class="form-label" for="field-status">Status</label>
                    <select class="form-select" id="field-status" name="status">
                        <option value="active" <?= ($form['status'] ?? '') !== 'inactive' ? 'selected' : '' ?>>Ativo</option>
                        <option value="inactive" <?= ($form['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inativo</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary w-100">Salvar funcionário</button>

            </form>

            <?php if ($edit): ?>

                <a href="/ponto/public/employees.php" class="btn btn-outline-secondary w-100 mt-2">Cancelar edição</a>

                <!-- INATIVAR OU REATIVAR ABAIXO DE CANCELAR -->

                <form
                    method="post"
                    class="mt-2"
                    data-confirm="Tem certeza que deseja <?= $edit['status'] === 'active' ? 'inativar' : 'reativar' ?> <?= e($edit['name']) ?>?"
                >

                    <input type="hidden" name="csrf" value="<?= csrf() ?>">

                    <input type="hidden" name="action" value="change_status">

                    <input type="hidden" name="employee_id" value="<?= (int) $edit['id'] ?>">

                    <input type="hidden" name="new_status" value="<?= $edit['status'] === 'active' ? 'inactive' : 'active' ?>">

                    <button
                        type="submit"
                        class="btn <?= $edit['status'] === 'active' ? 'btn-outline-danger' : 'btn-outline-success' ?> w-100"
                    >
                        <?= $edit['status'] === 'active' ? 'Inativar funcionário' : 'Reativar funcionário' ?>
                    </button>

                </form>

            <?php endif; ?>

        </div>

    </div>

    <!-- TABELA DE FUNCIONÁRIOS -->

    <div class="col-xl-8 <?= $showFormFirst ? '' : 'order-1 order-xl-2' ?>">

        <div class="panel">

            <div class="panel-title">
                <div>
                    <h2>Equipe</h2>
                    <p><?= count($all) ?> cadastrado(s), <?= $activeCount ?> ativo(s)</p>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <span id="reader-status" data-live-refresh="3000"><?= reader_chip() ?></span>

                    <a class="btn btn-sm btn-primary d-xl-none" href="#employee-form">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> Novo funcionário
                    </a>
                </div>
            </div>

            <div class="filter-bar">
                <div class="search-field">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input
                        class="form-control"
                        type="search"
                        placeholder="Buscar por nome, e-mail ou matrícula"
                        aria-label="Buscar funcionário"
                        data-table-search="#employees-body"
                    >
                </div>

                <select class="form-select" aria-label="Filtrar por status" data-table-status="#employees-body">
                    <option value="">Todos os status</option>
                    <option value="active">Ativos</option>
                    <option value="inactive">Inativos</option>
                </select>
            </div>

            <div class="table-responsive employees-list-scroll">

                <table id="employeesTable" class="table table-clean align-middle">

                    <thead>

                        <tr>

                            <th>Funcionário</th>

                            <th>Matrícula</th>

                            <th>Biometria</th>

                            <th>Status</th>

                            <th>Ações</th>

                        </tr>

                    </thead>

                    <tbody id="employees-body" data-live-refresh="3000">

                        <?php foreach ($all as $x): ?>

                            <?php

                            $enrollmentStatus = $x['enrollment_status'];

                            $isEnrolling = in_array(

                                $enrollmentStatus,

                                ['pending', 'in_progress'],

                                true

                            );

                            ?>

                            <tr data-row data-status="<?= e($x['status']) ?>">

                                <td>

                                    <div class="person">

                                        <div class="avatar" aria-hidden="true"><?= e(initials($x['name'])) ?></div>

                                        <div>

                                            <div class="person-name"><?= e($x['name']) ?></div>

                                            <div class="person-meta"><?= e($x['position']) ?> · <?= e($x['email']) ?></div>

                                        </div>

                                    </div>

                                </td>

                                <td class="time">

                                    <?= e($x['registration'] ?? '') ?>

                                </td>

                                <td>

                                    <?php if ($x['biometric_id'] !== null): ?>

                                        <span class="badge text-bg-success">ID <?= e((string) $x['biometric_id']) ?></span>

                                    <?php elseif ($isEnrolling): ?>

                                        <span class="badge text-bg-warning"><?= e($statusLabels[$enrollmentStatus]) ?></span>

                                    <?php elseif ($enrollmentStatus === 'error'): ?>

                                        <span class="badge text-bg-danger">Cadastro com erro</span>

                                        <?php if ($x['enrollment_message']): ?>
                                            <div class="person-meta mt-1"><?= e($x['enrollment_message']) ?></div>
                                        <?php endif; ?>

                                    <?php else: ?>

                                        <span class="text-secondary small">Não cadastrada</span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <span class="badge text-bg-<?= $x['status'] === 'active' ? 'success' : 'secondary' ?>">

                                        <?= $x['status'] === 'active' ? 'Ativo' : 'Inativo' ?>

                                    </span>

                                </td>

                                <td>

                                    <div class="table-actions">

                                        <a class="btn btn-sm btn-outline-primary" href="?edit=<?= (int) $x['id'] ?>#employee-form">

                                            Editar

                                        </a>

                                        <?php if ($isEnrolling): ?>

                                            <form
                                                method="post"
                                                data-confirm="Cancelar o cadastro biométrico de <?= e($x['name']) ?>?"
                                            >

                                                <input type="hidden" name="csrf" value="<?= csrf() ?>">

                                                <input type="hidden" name="action" value="cancel_biometric">

                                                <input type="hidden" name="employee_id" value="<?= (int) $x['id'] ?>">

                                                <button type="submit" class="btn btn-sm btn-outline-secondary">

                                                    Cancelar cadastro

                                                </button>

                                            </form>

                                        <?php endif; ?>

                                        <?php if (

                                            $x['biometric_id'] === null &&

                                            !$isEnrolling &&

                                            $x['status'] === 'active'

                                        ): ?>

                                            <form
                                                method="post"
                                                data-confirm="Solicitar cadastro biométrico para <?= e($x['name']) ?>?"
                                            >

                                                <input type="hidden" name="csrf" value="<?= csrf() ?>">

                                                <input type="hidden" name="action" value="request_biometric">

                                                <input type="hidden" name="employee_id" value="<?= (int) $x['id'] ?>">

                                                <button type="submit" class="btn btn-sm btn-biometric">

                                                    <i class="bi bi-fingerprint" aria-hidden="true"></i>
                                                    <span>Cadastrar digital</span>

                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (!$all): ?>

                            <tr>

                                <td colspan="5">

                                    <?= empty_state('Nenhum funcionário cadastrado', 'Use o formulário para incluir o primeiro.', 'bi-people') ?>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

                <div data-table-empty="#employees-body" hidden>

                    <?= empty_state('Nenhum funcionário encontrado', 'Ajuste a busca ou o filtro de status.', 'bi-search') ?>

                </div>

            </div>

        </div>

    </div>

</div>

<?php page_end($u); ?>