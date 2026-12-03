<?php
declare(strict_types=1);
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/app/views.php';
use App\Database;
use App\middleware\Auth;
use App\services\HourBankService;
use App\services\Audit;
$u = Auth::requireLogin();
$db = Database::pdo();
$isAdmin = $u['role'] === 'admin';
$employeeId = null;
/*
|--------------------------------------------------------------------------
| Identificação do funcionário
|--------------------------------------------------------------------------
*/
if (!$isAdmin) {
    $stmt = $db->prepare(
        'SELECT id FROM employees WHERE email = ? LIMIT 1'
    );
    $stmt->execute([$u['email']]);
    $employeeId = $stmt->fetchColumn();
    if (!$employeeId) {
        http_response_code(403);
        exit('Funcionário não encontrado.');
    }
    $employeeId = (int) $employeeId;
}
/*
|--------------------------------------------------------------------------
| Funções auxiliares
|--------------------------------------------------------------------------
*/
function minutes_label(int $minutes): string
{
    return HourBankService::formatMinutes($minutes);
}
/*
|--------------------------------------------------------------------------
| Processamento dos formulários
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    // Volta para a aba em que a pessoa estava ao enviar o formulário.
    $tab = match ($action) {
        'review' => 'requests',
        'manual' => 'movements',
        'settings' => 'schedule',
        'request' => 'employee-requests',
        default => ''
    };
    try {
        /*
        | Solicitação de compensação pelo funcionário
        */
        if ($action === 'request' && !$isAdmin) {
            $minutes = (int) ($_POST['minutes'] ?? 0);
            $date = $_POST['request_date'] ?? '';
            $reason = trim($_POST['reason'] ?? '');
            if ($minutes <= 0 || $minutes > 1440) {
                throw new RuntimeException(
                    'Informe uma quantidade válida de minutos.'
                );
            }
            $dateObject = DateTime::createFromFormat('Y-m-d', $date);
            if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
                throw new RuntimeException('Informe uma data válida.');
            }
            if ($date > date('Y-m-d')) {
                throw new RuntimeException('A data não pode ser futura.');
            }
            if (strlen($reason) < 5) {
                throw new RuntimeException(
                    'Explique o motivo da solicitação.'
                );
            }
            $stmt = $db->prepare(
                "INSERT INTO hour_bank_requests
                    (employee_id, minutes, request_date, reason)
                 VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([
                $employeeId,
                $minutes,
                $date,
                $reason
            ]);
            Audit::log(
                (int) $u['id'],
                'solicitacao_banco_horas',
                'Solicitação de compensação enviada.',
                'funcionario',
                $employeeId
            );
            flash('success', 'Solicitação enviada para análise.');
        }
        /*
        | Ajuste manual pelo administrador
        */ elseif ($action === 'manual' && $isAdmin) {
            $targetId = (int) ($_POST['employee_id'] ?? 0);
            $minutes = (int) ($_POST['minutes'] ?? 0);
            $direction = $_POST['direction'] ?? '';
            $reason = trim($_POST['reason'] ?? '');
            if ($targetId <= 0 || $minutes <= 0 || $minutes > 100000) {
                throw new RuntimeException(
                    'Informe um funcionário e uma quantidade válida.'
                );
            }
            if (!in_array($direction, ['credit', 'debit'], true)) {
                throw new RuntimeException('Tipo de lançamento inválido.');
            }
            if (strlen($reason) < 5) {
                throw new RuntimeException('Informe uma justificativa.');
            }
            $check = $db->prepare(
                'SELECT id FROM employees WHERE id = ?'
            );
            $check->execute([$targetId]);
            if (!$check->fetchColumn()) {
                throw new RuntimeException('Funcionário não encontrado.');
            }
            $stmt = $db->prepare(
                "INSERT INTO hour_bank_entries
                    (
                        employee_id,
                        minutes,
                        direction,
                        reason,
                        source,
                        created_by,
                        reference_date
                    )
                 VALUES (?, ?, ?, ?, 'manual', ?, CURDATE())"
            );
            $stmt->execute([
                $targetId,
                $minutes,
                $direction,
                $reason,
                $u['id']
            ]);
            Audit::log(
                (int) $u['id'],
                'ajuste_banco_horas',
                "Ajuste manual de {$minutes} minutos para funcionário {$targetId}.",
                'funcionario',
                $targetId
            );
            flash('success', 'Lançamento realizado com sucesso.');
        }
        /*
| Configuração da jornada pelo administrador
*/ elseif ($action === 'settings' && $isAdmin) {
            $targetId = (int) ($_POST['employee_id'] ?? 0);
            $hours = (int) ($_POST['hours'] ?? 0);
            $minutes = (int) ($_POST['extra_minutes'] ?? 0);
            $saturdayHours = (int) ($_POST['saturday_hours'] ?? 4);
            $saturdayMinutes = (int) ($_POST['saturday_extra_minutes'] ?? 0);
            $days = $_POST['workdays'] ?? [];
            if (
                $targetId <= 0 ||
                $hours < 0 ||
                $hours > 24 ||
                $minutes < 0 ||
                $minutes > 59 ||
                $saturdayHours < 0 ||
                $saturdayHours > 24 ||
                $saturdayMinutes < 0 ||
                $saturdayMinutes > 59 ||
                ($hours * 60 + $minutes) <= 0 ||
                ($saturdayHours * 60 + $saturdayMinutes) <= 0
            ) {
                throw new RuntimeException('Jornada inválida.');
            }
            $validDays = ['1', '2', '3', '4', '5', '6', '7'];
            if (!is_array($days)) {
                $days = [];
            }
            $days = array_values(
                array_unique(
                    array_intersect($validDays, $days)
                )
            );
            if (!$days) {
                throw new RuntimeException(
                    'Selecione pelo menos um dia de trabalho.'
                );
            }
            $check = $db->prepare(
                'SELECT id FROM employees WHERE id = ?'
            );
            $check->execute([$targetId]);
            if (!$check->fetchColumn()) {
                throw new RuntimeException('Funcionário não encontrado.');
            }
            $stmt = $db->prepare(
                'INSERT INTO hour_bank_settings
                    (employee_id, expected_minutes_per_day, saturday_expected_minutes, workdays)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    expected_minutes_per_day = VALUES(expected_minutes_per_day),
                    saturday_expected_minutes = VALUES(saturday_expected_minutes),
                    workdays = VALUES(workdays)'
            );
            $stmt->execute([
                $targetId,
                ($hours * 60) + $minutes,
                ($saturdayHours * 60) + $saturdayMinutes,
                implode(',', $days)
            ]);
            Audit::log(
                (int) $u['id'],
                'jornada_banco_horas',
                "Jornada atualizada para funcionário {$targetId}.",
                'funcionario',
                $targetId
            );
            flash('success', 'Jornada atualizada.');
        }
        /*
        | Aprovação ou rejeição de solicitação
        */ elseif ($action === 'review' && $isAdmin) {
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $decision = $_POST['decision'] ?? '';
            $note = trim($_POST['review_note'] ?? '');
            if (
                $requestId <= 0 ||
                !in_array($decision, ['approved', 'rejected'], true)
            ) {
                throw new RuntimeException('Solicitação inválida.');
            }
            $db->beginTransaction();
            $stmt = $db->prepare(
                "SELECT *
                 FROM hour_bank_requests
                 WHERE id = ?
                 FOR UPDATE"
            );
            $stmt->execute([$requestId]);
            $request = $stmt->fetch();
            if (!$request || $request['status'] !== 'pending') {
                throw new RuntimeException(
                    'Essa solicitação já foi analisada.'
                );
            }
            if ($decision === 'approved') {
                $balance = HourBankService::balance(
                    (int) $request['employee_id']
                );
                if ($balance < (int) $request['minutes']) {
                    throw new RuntimeException(
                        'O funcionário não possui saldo suficiente para essa compensação.'
                    );
                }
                $entry = $db->prepare(
                    "INSERT INTO hour_bank_entries
                        (
                            employee_id,
                            minutes,
                            direction,
                            reason,
                            source,
                            source_key,
                            reference_date,
                            created_by
                        )
                     VALUES (?, ?, 'debit', ?, 'request', ?, ?, ?)"
                );
                $entry->execute([
                    $request['employee_id'],
                    $request['minutes'],
                    'Compensação aprovada: ' . $request['reason'],
                    'request:' . $requestId,
                    $request['request_date'],
                    $u['id']
                ]);
            }
            $update = $db->prepare(
                'UPDATE hour_bank_requests
                 SET status = ?,
                     reviewed_by = ?,
                     review_note = ?,
                     reviewed_at = NOW()
                 WHERE id = ?'
            );
            $update->execute([
                $decision,
                $u['id'],
                $note !== '' ? $note : null,
                $requestId
            ]);
            $db->commit();
            Audit::log(
                (int) $u['id'],
                'analise_banco_horas',
                "Solicitação {$requestId}: {$decision}.",
                'funcionario',
                (int) $request['employee_id']
            );
            flash(
                'success',
                $decision === 'approved'
                ? 'Solicitação aprovada e saldo atualizado.'
                : 'Solicitação recusada.'
            );
        } else {
            throw new RuntimeException('Operação não permitida.');
        }
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        flash('error', $exception->getMessage());
        // O formulário de solicitação fica na aba inicial.
        if ($action === 'request') {
            $tab = '';
        }
    }
    redirect('/ponto/public/hour-bank.php' . ($tab !== '' ? "#{$tab}" : ''));
}
/*
|--------------------------------------------------------------------------
| Atualização dos cálculos automáticos
|--------------------------------------------------------------------------
*/
if ($isAdmin) {
    $employees = $db->query(
        "SELECT id, name, email
         FROM employees
         WHERE status = 'active'
         ORDER BY name"
    )->fetchAll();
    foreach ($employees as $employee) {
        HourBankService::syncEmployee((int) $employee['id']);
    }
} else {
    HourBankService::syncEmployee($employeeId);
}
/*
|--------------------------------------------------------------------------
| Dados da página
|--------------------------------------------------------------------------
*/
if ($isAdmin) {
    $stmt = $db->query(
        "SELECT
            e.id,
            e.name,
            e.email,
            COALESCE(
                SUM(
                    CASE
                        WHEN h.direction = 'credit' THEN h.minutes
                        ELSE -h.minutes
                    END
                ), 0
            ) AS balance
         FROM employees e
         LEFT JOIN hour_bank_entries h
            ON h.employee_id = e.id
         WHERE e.status = 'active'
         GROUP BY e.id, e.name, e.email
         ORDER BY e.name"
    );
    $employees = $stmt->fetchAll();
    $balanceById = array_column($employees, 'balance', 'id');
    // Configurações atuais de jornada, usadas para preencher o formulário.
    $settingsRows = $db->query(
        "SELECT employee_id, expected_minutes_per_day, saturday_expected_minutes, workdays
         FROM hour_bank_settings"
    )->fetchAll();
    $settingsByEmployee = [];
    foreach ($settingsRows as $settingRow) {
        $settingsByEmployee[(int) $settingRow['employee_id']] = $settingRow;
    }
    // Últimas movimentações do banco de horas.
    $movements = $db->query(
        "SELECT h.*, e.name AS employee_name
         FROM hour_bank_entries h
         JOIN employees e ON e.id = h.employee_id
         ORDER BY h.created_at DESC
         LIMIT 100"
    )->fetchAll();
    $requests = $db->query(
        "SELECT
            r.*,
            e.name AS employee_name
         FROM hour_bank_requests r
         JOIN employees e ON e.id = r.employee_id
         ORDER BY
            CASE WHEN r.status = 'pending' THEN 0 ELSE 1 END,
            r.created_at DESC
         LIMIT 100"
    )->fetchAll();
    $pendingCount = 0;
    $positiveBalance = 0;
    $negativeBalance = 0;
    foreach ($requests as $requestRow) {
        if ($requestRow['status'] === 'pending')
            $pendingCount++;
    }
    foreach ($employees as $employeeRow) {
        $currentBalance = (int) $employeeRow['balance'];
        if ($currentBalance >= 0)
            $positiveBalance += $currentBalance;
        else
            $negativeBalance += abs($currentBalance);
    }
} else {
    $balance = HourBankService::balance($employeeId);
    $entries = HourBankService::entries($employeeId);
    $stmt = $db->prepare(
        'SELECT * FROM hour_bank_requests
         WHERE employee_id = ?
         ORDER BY created_at DESC
         LIMIT 50'
    );
    $stmt->execute([$employeeId]);
    $requests = $stmt->fetchAll();
    $settings = HourBankService::settings($employeeId);
}
page_start('Banco de horas', $u);
?>
<?php if ($isAdmin): ?>
    <div>
        <div class="page-intro">
            <div>
                <h2>Gestão do banco de horas</h2>
                <p>Acompanhe saldos, analise compensações e gerencie as jornadas da equipe.</p>
            </div>
        </div>
        <div class="row g-3">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="kpi">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Funcionários ativos</div>
                            <div class="kpi-value"><?= count($employees) ?></div>
                            <div class="kpi-note">Com acesso ao banco de horas</div>
                        </div>
                        <span class="kpi-icon" aria-hidden="true"><i class="bi bi-people-fill"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="kpi">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Solicitações pendentes</div>
                            <div class="kpi-value"><?= (int) $pendingCount ?></div>
                            <div class="kpi-note">Aguardando análise</div>
                        </div>
                        <span class="kpi-icon" aria-hidden="true"><i class="bi bi-hourglass-split"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="kpi">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Saldos positivos</div>
                            <div class="kpi-value balance-positive"><?= e(minutes_label($positiveBalance)) ?></div>
                            <div class="kpi-note">Total de horas disponíveis</div>
                        </div>
                        <span class="kpi-icon" aria-hidden="true"><i class="bi bi-graph-up-arrow"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="kpi">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Saldos negativos</div>
                            <div class="kpi-value balance-negative"><?= e(minutes_label($negativeBalance)) ?></div>
                            <div class="kpi-note">Total de horas pendentes</div>
                        </div>
                        <span class="kpi-icon" aria-hidden="true"><i class="bi bi-graph-down-arrow"></i></span>
                    </div>
                </div>
            </div>
        </div>
        <ul class="nav tabs-pill" id="hourBankTabs" role="tablist">
            <li class="nav-item" role="presentation"><button class="nav-link active" id="overview-tab" data-bs-toggle="tab"
                    data-bs-target="#overview-pane" type="button" role="tab">Visão geral</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" id="requests-tab" data-bs-toggle="tab"
                    data-bs-target="#requests-pane" type="button" role="tab">Solicitações
                    <?php if ($pendingCount > 0): ?><span
                            class="badge text-bg-warning ms-1"><?= (int) $pendingCount ?></span><?php endif; ?></button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" id="movements-tab" data-bs-toggle="tab"
                    data-bs-target="#movements-pane" type="button" role="tab">Movimentações</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" id="schedule-tab" data-bs-toggle="tab"
                    data-bs-target="#schedule-pane" type="button" role="tab">Jornadas</button></li>
        </ul>
        <div class="tab-content">
            <div class="tab-pane fade show active" id="overview-pane" role="tabpanel" aria-labelledby="overview-tab">
                <div class="panel">
                    <div class="panel-title">
                        <div>
                            <h3>Saldo por funcionário</h3>
                            <div class="text-secondary small mt-1">Visão consolidada das horas de cada pessoa.</div>
                        </div><span class="badge text-bg-light"><?= count($employees) ?> funcionário(s)</span>
                    </div>
                    <div class="filter-bar">
                        <div class="search-field">
                            <i class="bi bi-search" aria-hidden="true"></i>
                            <input class="form-control" type="search" placeholder="Buscar funcionário"
                                aria-label="Buscar funcionário" data-table-search="#balances-body">
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-clean align-middle">
                            <thead>
                                <tr>
                                    <th>Funcionário</th>
                                    <th>Saldo atual</th>
                                    <th>Situação</th>
                                </tr>
                            </thead>
                            <tbody id="balances-body">
                                <?php foreach ($employees as $employee): ?>
                                    <?php $employeeBalance = (int) $employee['balance']; ?>
                                    <tr data-row>
                                        <td>
                                            <div class="person">
                                                <div class="avatar" aria-hidden="true"><?= e(initials($employee['name'])) ?></div>
                                                <div>
                                                    <div class="person-name"><?= e($employee['name']) ?></div>
                                                    <div class="person-meta"><?= e($employee['email']) ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td><span
                                                class="balance <?= $employeeBalance >= 0 ? 'balance-positive' : 'balance-negative' ?>"><?= e(balance_label($employeeBalance)) ?></span>
                                        </td>
                                        <td><?php if ($employeeBalance > 0): ?><span
                                                    class="badge rounded-pill text-bg-success">Saldo
                                                    positivo</span><?php elseif ($employeeBalance < 0): ?><span
                                                    class="badge rounded-pill text-bg-danger">Saldo
                                                    negativo</span><?php else: ?><span
                                                    class="badge rounded-pill text-bg-secondary">Zerado</span><?php endif; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$employees): ?>
                                    <tr>
                                        <td colspan="4" class="empty-cell">Nenhum funcionário ativo encontrado.</td>
                                    </tr><?php endif; ?>
                            </tbody>
                        </table>
                        <div data-table-empty="#balances-body" hidden>
                            <?= empty_state('Nenhum funcionário encontrado', 'Ajuste o termo da busca.', 'bi-search') ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="tab-pane fade" id="requests-pane" role="tabpanel" aria-labelledby="requests-tab">
                <div class="panel">
                    <div class="panel-title">
                        <div>
                            <h3>Solicitações de compensação</h3>
                            <div class="text-secondary small mt-1">Analise os pedidos enviados pelos funcionários.</div>
                        </div><span class="badge text-bg-warning"><?= (int) $pendingCount ?> pendente(s)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-clean align-middle">
                            <thead>
                                <tr>
                                    <th>Funcionário</th>
                                    <th>Data</th>
                                    <th>Tempo</th>
                                    <th>Motivo</th>
                                    <th>Status</th>
                                    <th>Análise</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($requests as $request): ?>
                                    <tr>
                                        <td>
                                            <div class="person-name"><?= e($request['employee_name']) ?></div>
                                            <?php if ($request['status'] === 'pending'): ?>
                                                <div class="person-meta">Saldo: <?= e(balance_label((int) ($balanceById[$request['employee_id']] ?? 0))) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-nowrap"><?= date('d/m/Y', strtotime($request['request_date'])) ?></td>
                                        <td class="fw-semibold text-nowrap"><?= e(minutes_label((int) $request['minutes'])) ?>
                                        </td>
                                        <td><?= e($request['reason']) ?></td>
                                        <td><?= request_status_badge($request['status']) ?>
                                        </td>
                                        <td class="text-nowrap">
                                            <?php if ($request['status'] === 'pending'): ?>
                                                <form method="POST" class="d-flex flex-column gap-2">
                                                    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                                                    <input type="hidden" name="action" value="review">
                                                    <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                                    <input type="text" name="review_note" class="form-control form-control-sm"
                                                        maxlength="255" placeholder="Observação (opcional)">
                                                    <div class="d-flex gap-2">
                                                        <button name="decision" value="approved"
                                                            class="btn btn-sm btn-success"
                                                            data-confirm="Aprovar <?= e(minutes_label((int) $request['minutes'])) ?> de compensação para <?= e($request['employee_name']) ?>? O saldo será debitado.">Aprovar</button>
                                                        <button name="decision" value="rejected"
                                                            class="btn btn-sm btn-outline-danger"
                                                            data-confirm="Recusar a solicitação de <?= e($request['employee_name']) ?>?">Recusar</button>
                                                    </div>
                                                </form>
                                            <?php else: ?>
                                                <span
                                                    class="small text-secondary"><?= e($request['review_note'] ?? 'Sem observação') ?></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$requests): ?>
                                    <tr>
                                        <td colspan="6" class="empty-cell">Nenhuma solicitação encontrada.</td>
                                    </tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="tab-pane fade" id="movements-pane" role="tabpanel" aria-labelledby="movements-tab">
                <div class="panel mb-3">
                    <div class="panel-title">
                        <div>
                            <h3>Novo lançamento manual</h3>
                            <div class="text-secondary small mt-1">Adicione ou desconte horas do saldo de um funcionário.
                            </div>
                        </div>
                    </div>
                    <form method="POST" class="form-soft">
                        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                        <input type="hidden" name="action" value="manual">
                        <div class="row g-3">
                            <div class="col-12 col-md-4"><label class="form-label" for="manualEmployee">Funcionário</label><select id="manualEmployee" name="employee_id" class="form-select" required>
                                    <option value="">Selecione um funcionário</option>
                                    <?php foreach ($employees as $employee): ?>
                                        <option value="<?= (int) $employee['id'] ?>"><?= e($employee['name']) ?></option>
                                    <?php endforeach; ?>
                                </select></div>
                            <div class="col-6 col-md-2"><label class="form-label" for="manualDirection">Tipo</label><select id="manualDirection" name="direction"
                                    class="form-select" required>
                                    <option value="credit">Crédito</option>
                                    <option value="debit">Débito</option>
                                </select></div>
                            <div class="col-6 col-md-2"><label class="form-label" for="manualMinutes">Minutos</label><input id="manualMinutes" type="number"
                                    name="minutes" class="form-control" min="1" max="100000" placeholder="Ex.: 60" data-minutes-output="#manualMinutesHint" required>
                                <div class="form-text" id="manualMinutesHint">60 minutos equivalem a 1 hora.</div>
                            </div>
                            <div class="col-12 col-md-4"><label class="form-label" for="manualReason">Justificativa</label><input id="manualReason" type="text" name="reason" class="form-control" maxlength="255"
                                    placeholder="Informe o motivo do lançamento" minlength="5" required></div>
                        </div>
                        <div class="mt-3"><button class="btn btn-primary">Registrar lançamento</button></div>
                    </form>
                </div>
                <div class="panel">
                    <div class="panel-title">
                        <div>
                            <h3>Últimas movimentações</h3>
                            <div class="text-secondary small mt-1">Até 100 lançamentos mais recentes.</div>
                        </div>
                    </div>
                    <div class="table-scroll">
                        <table class="table table-clean align-middle">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Funcionário</th>
                                    <th>Descrição</th>
                                    <th>Origem</th>
                                    <th>Tempo</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($movements as $movement): ?>
                                    <tr>
                                        <td class="text-nowrap">
                                            <?= date('d/m/Y', strtotime($movement['reference_date'] ?: $movement['created_at'])) ?>
                                        </td>
                                        <td class="fw-semibold"><?= e($movement['employee_name']) ?></td>
                                        <td><?= e($movement['reason']) ?></td>
                                        <td><span
                                                class="badge text-bg-light"><?= e($movement['source'] === 'automatic' ? 'Automático' : ($movement['source'] === 'request' ? 'Solicitação' : 'Manual')) ?></span>
                                        </td>
                                        <td
                                            class="fw-bold text-nowrap <?= $movement['direction'] === 'credit' ? 'balance-positive' : 'balance-negative' ?>">
                                            <?= $movement['direction'] === 'credit' ? '+' : '−' ?><?= e(minutes_label((int) $movement['minutes'])) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$movements): ?>
                                    <tr>
                                        <td colspan="5" class="empty-cell">Nenhuma movimentação registrada.</td>
                                    </tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="tab-pane fade" id="schedule-pane" role="tabpanel" aria-labelledby="schedule-tab">
                <div class="panel mb-3">
                    <div class="panel-title">
                        <div>
                            <h3>Configurar jornada</h3>
                            <div class="text-secondary small mt-1">Defina a carga horária diária e os dias de trabalho de
                                cada funcionário.</div>
                        </div>
                    </div>
                    <form method="POST" class="form-soft" id="scheduleForm">
                        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                        <input type="hidden" name="action" value="settings">
                        <div class="row g-3">
                            <div class="col-12 col-lg-4"><label class="form-label" for="scheduleEmployee">Funcionário</label><select
                                    name="employee_id" id="scheduleEmployee" class="form-select" required>
                                    <option value="">Selecione um funcionário</option>
                                    <?php foreach ($employees as $employee):
                                        $saved = $settingsByEmployee[(int) $employee['id']] ?? null;
                                        $savedMinutes = $saved ? (int) $saved['expected_minutes_per_day'] : 480;
                                        $savedSaturdayMinutes = $saved ? (int) ($saved['saturday_expected_minutes'] ?? 240) : 240;
                                        $savedDays = $saved['workdays'] ?? '1,2,3,4,5'; ?>
                                        <option value="<?= (int) $employee['id'] ?>" data-minutes="<?= $savedMinutes ?>"
                                            data-saturday-minutes="<?= $savedSaturdayMinutes ?>" data-days="<?= e($savedDays) ?>"><?= e($employee['name']) ?></option>
                                    <?php endforeach; ?>
                                </select></div>
                            <div class="col-6 col-lg-2"><label class="form-label" for="scheduleHours">Horas por dia</label><input
                                    type="number" name="hours" id="scheduleHours" class="form-control" min="0" max="24"
                                    value="8" required></div>
                            <div class="col-6 col-lg-2"><label class="form-label" for="scheduleExtra">Minutos adicionais</label><input
                                    type="number" name="extra_minutes" id="scheduleExtra" class="form-control" min="0"
                                    max="59" value="0" required></div>
                            <div class="col-6 col-lg-2"><label class="form-label" for="saturdayHours">Sábado — horas</label><input
                                    type="number" name="saturday_hours" id="saturdayHours" class="form-control" min="0" max="24"
                                    value="4" required></div>
                            <div class="col-6 col-lg-2"><label class="form-label" for="saturdayExtra">Sábado — minutos</label><input
                                    type="number" name="saturday_extra_minutes" id="saturdayExtra" class="form-control" min="0"
                                    max="59" value="0" required></div>
                            <div class="col-12"><span class="form-label d-block">Dias trabalhados</span>
                                <div class="day-list">
                                    <?php $weekdays = ['1' => 'Segunda', '2' => 'Terça', '3' => 'Quarta', '4' => 'Quinta', '5' => 'Sexta', '6' => 'Sábado', '7' => 'Domingo'];
                                    foreach ($weekdays as $value => $label): ?><label><input
                                                class="form-check-input schedule-day" type="checkbox" name="workdays[]"
                                                value="<?= $value ?>" <?= (int) $value <= 5 ? 'checked' : '' ?>>
                                            <?= e($label) ?></label><?php endforeach; ?></div>
                            </div>
                        </div>
                        <div class="mt-3"><button class="btn btn-primary">Salvar jornada</button></div>
                    </form>
                </div>
                <style>
                    .day-list {
                        display: flex;
                        flex-wrap: nowrap;
                        align-items: center;
                        gap: 18px;
                        overflow-x: auto;
                        white-space: nowrap;
                        padding-bottom: 2px;
                    }
                    .day-list label {
                        display: inline-flex;
                        align-items: center;
                        gap: 6px;
                        flex: 0 0 auto;
                        white-space: nowrap;
                        margin: 0;
                    }
                    .day-list .form-check-input {
                        margin: 0;
                        flex: 0 0 auto;
                    }
                    .schedule-table {
                        width: max-content;
                        min-width: 100%;
                    }
                    .schedule-table th,
                    .schedule-table td {
                        text-align: center;
                        vertical-align: middle;
                    }
                    .schedule-table th:last-child,
                    .schedule-table td:last-child {
                        white-space: nowrap !important;
                        min-width: max-content;
                    }
                </style>
                <div class="panel">
                    <div class="panel-title">
                        <div>
                            <h3>Jornadas cadastradas</h3>
                            <div class="text-secondary small mt-1">Configuração atual de cada funcionário.</div>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-clean align-middle schedule-table">
                            <thead>
                                <tr>
                                    <th>Funcionário</th>
                                    <th>Segunda a sexta</th>
                                    <th>Sábado</th>
                                    <th>Dias de trabalho</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($employees as $employee):
                                    $saved = $settingsByEmployee[(int) $employee['id']] ?? null;
                                    $dayNames = [];
                                    foreach (explode(',', $saved['workdays'] ?? '1,2,3,4,5') as $day) {
                                        $dayNames[] = $weekdays[$day] ?? $day;
                                    } ?>
                                    <tr>
                                        <td class="fw-semibold text-center"><?= e($employee['name']) ?></td>
                                        <td class="text-center"><?= e(minutes_label((int) ($saved['expected_minutes_per_day'] ?? 480))) ?></td>
                                        <td class="text-center"><?= e(minutes_label((int) ($saved['saturday_expected_minutes'] ?? 240))) ?></td>
                                        <td class="text-secondary small text-center text-nowrap"><?= e(implode(', ', $dayNames)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$employees): ?>
                                    <tr>
                                        <td colspan="4" class="empty-cell">Nenhum funcionário ativo encontrado.</td>
                                    </tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const employeeSelect = document.getElementById('scheduleEmployee');
            if (!employeeSelect) return;
            const hoursInput = document.getElementById('scheduleHours');
            const extraInput = document.getElementById('scheduleExtra');
            const saturdayHoursInput = document.getElementById('saturdayHours');
            const saturdayExtraInput = document.getElementById('saturdayExtra');
            const dayInputs = document.querySelectorAll('.schedule-day');
            employeeSelect.addEventListener('change', function () {
                const option = employeeSelect.options[employeeSelect.selectedIndex];
                if (!option || !option.value) return;
                const totalMinutes = parseInt(option.dataset.minutes || '480', 10);
                hoursInput.value = Math.floor(totalMinutes / 60);
                extraInput.value = totalMinutes % 60;
                const saturdayTotal = parseInt(option.dataset.saturdayMinutes || '240', 10);
                saturdayHoursInput.value = Math.floor(saturdayTotal / 60);
                saturdayExtraInput.value = saturdayTotal % 60;
                const selectedDays = (option.dataset.days || '1,2,3,4,5').split(',');
                dayInputs.forEach(function (input) { input.checked = selectedDays.includes(input.value); });
            });
        });
    </script>
<?php else: ?>
    <?php
    $weekdayNames = [
        '1' => 'Segunda-feira',
        '2' => 'Terça-feira',
        '3' => 'Quarta-feira',
        '4' => 'Quinta-feira',
        '5' => 'Sexta-feira',
        '6' => 'Sábado',
        '7' => 'Domingo'
    ];
    $workdayNumbers = array_filter(array_map('trim', explode(',', (string) ($settings['workdays'] ?? '1,2,3,4,5'))));
    $workdayLabels = array_map(static fn($day) => $weekdayNames[$day] ?? $day, $workdayNumbers);
    $balanceClass = $balance > 0 ? 'balance balance-positive' : ($balance < 0 ? 'balance balance-negative' : '');
    ?>
    <div>
        <div class="page-intro">
            <div>
                <h2>Meu banco de horas</h2>
                <p>Acompanhe seu saldo, consulte as movimentações e envie solicitações de compensação.</p>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-12 col-md-6">
                <div class="kpi">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <div class="kpi-label">Meu saldo atual</div>
                            <div class="kpi-value <?= $balanceClass ?>">
                                <?= e(balance_label($balance)) ?></div>
                            <div class="kpi-note">
                                <?= $balance > 0 ? 'Você possui horas positivas disponíveis.' : ($balance < 0 ? 'Seu saldo está negativo.' : 'Seu banco de horas está zerado.') ?>
                            </div>
                        </div>
                        <span class="kpi-icon" aria-hidden="true"><i class="bi bi-hourglass-split"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="kpi">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div class="flex-grow-1">
                            <div class="kpi-label">Minha jornada</div>
                            <div class="row g-3">
                                <div class="col-6">
                                    <div class="kpi-value"><?= e(minutes_label((int) $settings['expected_minutes_per_day'])) ?></div>
                                    <div class="kpi-note">Segunda a sexta</div>
                                </div>
                                <div class="col-6">
                                    <div class="kpi-value"><?= e(minutes_label((int) ($settings['saturday_expected_minutes'] ?? 240))) ?></div>
                                    <div class="kpi-note">Sábado</div>
                                </div>
                            </div>
                        </div>
                        <span class="kpi-icon" aria-hidden="true"><i class="bi bi-calendar-week"></i></span>
                    </div>
                </div>
            </div>
        </div>

        <ul class="nav tabs-pill" role="tablist">
            <li class="nav-item" role="presentation"><button class="nav-link active" id="employee-overview-tab"
                    data-bs-toggle="tab" data-bs-target="#employee-overview-pane" type="button" role="tab">Visão
                    geral</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" id="employee-requests-tab"
                    data-bs-toggle="tab" data-bs-target="#employee-requests-pane" type="button" role="tab">Solicitações
                    <span class="badge text-bg-light ms-1"><?= count($requests) ?></span></button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" id="employee-history-tab" data-bs-toggle="tab"
                    data-bs-target="#employee-history-pane" type="button" role="tab">Histórico</button></li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="employee-overview-pane" role="tabpanel"
                aria-labelledby="employee-overview-tab">
                <div class="panel mb-3">
                    <h3 class="panel-heading">Resumo da minha jornada</h3>
                    <div class="row g-3 align-items-center">
                        <div class="col-12 col-md-3">
                            <div class="kpi-label">Dias de trabalho</div>
                            <div class="fw-semibold"><?= e(implode(', ', $workdayLabels)) ?></div>
                        </div>
                        <div class="col-12 col-md-3 d-flex flex-column justify-content-center">
                            <div class="kpi-label">Segunda a sexta</div>
                            <div class="fw-semibold"><?= e(minutes_label((int) $settings['expected_minutes_per_day'])) ?></div>
                        </div>
                        <div class="col-12 col-md-3 d-flex flex-column justify-content-center">
                            <div class="kpi-label">Sábado</div>
                            <div class="fw-semibold"><?= e(minutes_label((int) ($settings['saturday_expected_minutes'] ?? 240))) ?></div>
                        </div>
                        <div class="col-12 col-md-3 d-flex flex-column justify-content-center">
                            <div class="kpi-label">Solicitações registradas</div>
                            <div class="fw-semibold"><?= count($requests) ?></div>
                        </div>
                    </div>
                </div>
                <div class="panel">
                    <h3 class="panel-heading">Solicitar compensação</h3>
                    <p class="text-secondary small mb-3">Preencha os dados abaixo. Sua solicitação ficará disponível para
                        análise do administrador.</p>
                    <form method="POST">
                        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                        <input type="hidden" name="action" value="request">
                        <div class="form-soft">
                            <div class="row g-3">
                                <div class="col-12 col-md-3">
                                    <label class="form-label" for="requestDate">Data da compensação</label>
                                    <input type="date" id="requestDate" name="request_date" class="form-control" max="<?= date('Y-m-d') ?>"
                                        required>
                                </div>
                                <div class="col-12 col-md-3">
                                    <label class="form-label" for="requestMinutes">Tempo solicitado (minutos)</label>
                                    <input type="number" id="requestMinutes" name="minutes" class="form-control" min="1" max="1440"
                                        placeholder="Ex.: 60" data-minutes-output="#requestMinutesHint" required>
                                    <div class="form-text" id="requestMinutesHint">60 minutos equivalem a 1 hora.</div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label" for="requestReason">Motivo</label>
                                    <input type="text" id="requestReason" name="reason" class="form-control" maxlength="500"
                                        placeholder="Explique o motivo da compensação" minlength="5" required>
                                </div>
                            </div>
                        </div>
                        <button class="btn btn-primary mt-3">Enviar solicitação</button>
                    </form>
                </div>
            </div>
            <div class="tab-pane fade" id="employee-requests-pane" role="tabpanel" aria-labelledby="employee-requests-tab">
                <div class="panel">
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                        <div>
                            <h3 class="panel-heading mb-1">Minhas solicitações</h3>
                            <div class="text-secondary small">Acompanhe o andamento dos pedidos enviados.</div>
                        </div>
                        <span class="badge text-bg-light"><?= count($requests) ?> registro(s)</span>
                    </div>
                    <div class="table-scroll">
                        <table class="table table-clean align-middle">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Tempo</th>
                                    <th>Motivo</th>
                                    <th>Status</th>
                                    <th>Observação</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($requests as $request): ?>
                                    <tr>
                                        <td class="text-nowrap"><?= date('d/m/Y', strtotime($request['request_date'])) ?></td>
                                        <td class="text-nowrap"><?= e(minutes_label((int) $request['minutes'])) ?></td>
                                        <td><?= e($request['reason']) ?></td>
                                        <td><?= request_status_badge($request['status']) ?>
                                        </td>
                                        <td><?= e($request['review_note'] ?? '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$requests): ?>
                                    <tr>
                                        <td colspan="5" class="empty-cell">Você ainda não possui solicitações.</td>
                                    </tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="employee-history-pane" role="tabpanel" aria-labelledby="employee-history-tab">
                <div class="panel">
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                        <div>
                            <h3 class="panel-heading mb-1">Histórico de movimentações</h3>
                            <div class="text-secondary small">Consulte os créditos e débitos lançados no seu banco de horas.
                            </div>
                        </div>
                        <span class="badge text-bg-light"><?= count($entries) ?> movimentação(ões)</span>
                    </div>
                    <div class="table-scroll">
                        <table class="table table-clean align-middle">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Descrição</th>
                                    <th>Tipo</th>
                                    <th>Tempo</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($entries as $entry): ?>
                                    <tr>
                                        <td class="text-nowrap">
                                            <?= $entry['reference_date'] ? date('d/m/Y', strtotime($entry['reference_date'])) : date('d/m/Y', strtotime($entry['created_at'])) ?>
                                        </td>
                                        <td><?= e($entry['reason']) ?></td>
                                        <td><span
                                                class="badge rounded-pill text-bg-<?= $entry['direction'] === 'credit' ? 'success' : 'danger' ?>"><?= $entry['direction'] === 'credit' ? 'Crédito' : 'Débito' ?></span>
                                        </td>
                                        <td class="<?= $entry['direction'] === 'credit' ? 'balance balance-positive' : 'balance balance-negative' ?>">
                                            <?= $entry['direction'] === 'credit' ? '+' : '−' ?><?= e(minutes_label((int) $entry['minutes'])) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$entries): ?>
                                    <tr>
                                        <td colspan="4" class="empty-cell">Nenhuma movimentação registrada.</td>
                                    </tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php page_end($u); ?>