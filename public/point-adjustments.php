<?php
declare(strict_types=1);

require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/app/views.php';

use App\Database;
use App\middleware\Auth;
use App\services\Audit;

$u = Auth::requireLogin();
$db = Database::pdo();
$isAdmin = ($u['role'] ?? '') === 'admin';
$employeeId = null;

if (!$isAdmin) {
    $stmt = $db->prepare('SELECT id, name FROM employees WHERE email = ? LIMIT 1');
    $stmt->execute([$u['email']]);
    $employee = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$employee) {
        http_response_code(403);
        exit('Cadastro de funcionário não encontrado.');
    }
    $employeeId = (int) $employee['id'];
}

$types = [
    'entrada' => 'Entrada',
    'saida_intervalo' => 'Saída para intervalo',
    'retorno_intervalo' => 'Retorno do intervalo',
    'saida' => 'Saída',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'request' && !$isAdmin) {
            $date = trim((string) ($_POST['request_date'] ?? ''));
            $time = trim((string) ($_POST['request_time'] ?? ''));
            $type = (string) ($_POST['record_type'] ?? '');
            $reason = trim((string) ($_POST['reason'] ?? ''));

            $dateObj = DateTime::createFromFormat('!Y-m-d', $date);
            if (!$dateObj || $dateObj->format('Y-m-d') !== $date || $date > date('Y-m-d') || $date < date('Y-m-d', strtotime('-30 days'))) {
                throw new RuntimeException('Informe uma data válida dos últimos 30 dias.');
            }
            if (!isset($types[$type])) {
                throw new RuntimeException('Selecione o tipo de marcação.');
            }
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
                throw new RuntimeException('Informe um horário válido.');
            }
            if (mb_strlen($reason) < 10 || mb_strlen($reason) > 1000) {
                throw new RuntimeException('A justificativa deve ter entre 10 e 1.000 caracteres.');
            }

            $settings = \App\services\HourBankService::settings($employeeId);
            $weekday = (string) date('N', strtotime($date));
            $workdays = array_map('trim', explode(',', (string) $settings['workdays']));
            if (!in_array($weekday, $workdays, true)) {
                throw new RuntimeException('A data selecionada não faz parte da sua jornada cadastrada.');
            }

            $db->beginTransaction();
            $check = $db->prepare('SELECT id FROM time_records WHERE employee_id = ? AND DATE(recorded_at) = ? AND record_type = ? LIMIT 1 FOR UPDATE');
            $check->execute([$employeeId, $date, $type]);
            if ($check->fetchColumn()) {
                throw new RuntimeException('Essa marcação já existe no seu histórico.');
            }

            $pending = $db->prepare("SELECT id FROM point_adjustment_requests WHERE employee_id = ? AND request_date = ? AND record_type = ? AND status = 'pending' LIMIT 1 FOR UPDATE");
            $pending->execute([$employeeId, $date, $type]);
            if ($pending->fetchColumn()) {
                throw new RuntimeException('Já existe uma solicitação pendente para essa marcação.');
            }

            $insert = $db->prepare("INSERT INTO point_adjustment_requests (employee_id, request_date, request_time, record_type, reason, status) VALUES (?, ?, ?, ?, ?, 'pending')");
            $insert->execute([$employeeId, $date, $time, $type, $reason]);
            $requestId = (int) $db->lastInsertId();
            $db->commit();

            Audit::log((int) $u['id'], 'solicitacao_ajuste_ponto', "Solicitação #{$requestId} enviada para {$date} ({$type}).", 'funcionario', $employeeId);
            flash('success', 'Solicitação enviada. Ela ficará pendente até a análise do administrador.');
            redirect('/ponto/public/point-adjustments.php');
        }

        if ($action === 'review' && $isAdmin) {
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $note = trim((string) ($_POST['review_note'] ?? ''));
            if ($requestId <= 0 || !in_array($decision, ['approved', 'rejected'], true)) {
                throw new RuntimeException('Análise inválida.');
            }
            if (mb_strlen($note) > 1000) {
                throw new RuntimeException('A observação pode ter no máximo 1.000 caracteres.');
            }

            $db->beginTransaction();
            $q = $db->prepare('SELECT * FROM point_adjustment_requests WHERE id = ? FOR UPDATE');
            $q->execute([$requestId]);
            $request = $q->fetch(PDO::FETCH_ASSOC);
            if (!$request || $request['status'] !== 'pending') {
                throw new RuntimeException('A solicitação não existe ou já foi analisada.');
            }

            if ($decision === 'approved') {
                $exists = $db->prepare('SELECT id FROM time_records WHERE employee_id = ? AND DATE(recorded_at) = ? AND record_type = ? LIMIT 1 FOR UPDATE');
                $exists->execute([$request['employee_id'], $request['request_date'], $request['record_type']]);
                if ($exists->fetchColumn()) {
                    throw new RuntimeException('Já existe uma marcação desse tipo nessa data. A solicitação não pode ser aprovada.');
                }

                $recordedAt = $request['request_date'] . ' ' . $request['request_time'] . ':00';
                $insertRecord = $db->prepare("INSERT INTO time_records (employee_id, record_type, recorded_at, method, device_id) VALUES (?, ?, ?, 'manual', NULL)");
                $insertRecord->execute([$request['employee_id'], $request['record_type'], $recordedAt]);
                $recordId = (int) $db->lastInsertId();
            }

            $update = $db->prepare('UPDATE point_adjustment_requests SET status = ?, reviewed_by = ?, review_note = ?, reviewed_at = NOW(), inserted_record_id = ? WHERE id = ?');
            $update->execute([$decision, (int) $u['id'], $note !== '' ? $note : null, $decision === 'approved' ? $recordId : null, $requestId]);
            $db->commit();

            Audit::log((int) $u['id'], 'analise_ajuste_ponto', "Solicitação #{$requestId}: {$decision}.", 'funcionario', (int) $request['employee_id']);
            flash('success', $decision === 'approved' ? 'Solicitação aprovada. A marcação foi incluída no histórico como registro manual.' : 'Solicitação recusada.');
            redirect('/ponto/public/point-adjustments.php');
        }

        throw new RuntimeException('Operação não permitida.');
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        flash('error', $e->getMessage());
        redirect('/ponto/public/point-adjustments.php');
    }
}

$filters = [
    'search' => trim((string) ($_GET['busca'] ?? '')),
    'status' => (string) ($_GET['status'] ?? ''),
    'from' => (string) ($_GET['de'] ?? ''),
    'to' => (string) ($_GET['ate'] ?? ''),
];
if (!in_array($filters['status'], ['', 'pending', 'approved', 'rejected'], true)) {
    $filters['status'] = '';
}

if ($isAdmin) {
    $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
    $countRows = $db->query("SELECT status, COUNT(*) AS total FROM point_adjustment_requests GROUP BY status")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($countRows as $row) {
        if (isset($counts[$row['status']])) {
            $counts[$row['status']] = (int) $row['total'];
        }
    }
    $where = [];
    $params = [];
    if ($filters['search'] !== '') {
        $where[] = 'e.name LIKE ?';
        $params[] = '%' . $filters['search'] . '%';
    }
    if ($filters['status'] !== '') {
        $where[] = 'r.status = ?';
        $params[] = $filters['status'];
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['from'])) {
        $where[] = 'r.request_date >= ?';
        $params[] = $filters['from'];
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['to'])) {
        $where[] = 'r.request_date <= ?';
        $params[] = $filters['to'];
    }
    $sql = "SELECT r.*, e.name AS employee_name, e.registration
            FROM point_adjustment_requests r
            JOIN employees e ON e.id = r.employee_id";
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " ORDER BY CASE WHEN r.status = 'pending' THEN 0 ELSE 1 END, r.created_at DESC LIMIT 300";
    $q = $db->prepare($sql);
    $q->execute($params);
    $requests = $q->fetchAll(PDO::FETCH_ASSOC);
} else {
    $q = $db->prepare('SELECT * FROM point_adjustment_requests WHERE employee_id = ? ORDER BY created_at DESC LIMIT 100');
    $q->execute([$employeeId]);
    $requests = $q->fetchAll(PDO::FETCH_ASSOC);
    $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
    foreach ($requests as $item) {
        if (isset($counts[$item['status']])) {
            $counts[$item['status']]++;
        }
    }
}

function adjustment_status(string $status): string
{
    return [
        'pending' => '<span class="badge text-bg-warning">Pendente</span>',
        'approved' => '<span class="badge text-bg-success">Aprovada</span>',
        'rejected' => '<span class="badge text-bg-danger">Recusada</span>',
    ][$status] ?? e($status);
}

page_start('Ajustes de ponto', $u);
?>

<?php if ($isAdmin): ?>
<section class="adjustment-summary mb-4" aria-label="Resumo das solicitações">
    <article class="adjustment-stat">
        <span class="adjustment-stat-icon is-pending"><i class="bi bi-hourglass-split"></i></span>
        <div><span class="adjustment-stat-label">Pendentes</span><strong><?= number_format($counts['pending'], 0, ',', '.') ?></strong></div>
    </article>
    <article class="adjustment-stat">
        <span class="adjustment-stat-icon is-approved"><i class="bi bi-check-circle"></i></span>
        <div><span class="adjustment-stat-label">Aprovadas</span><strong><?= number_format($counts['approved'], 0, ',', '.') ?></strong></div>
    </article>
    <article class="adjustment-stat">
        <span class="adjustment-stat-icon is-rejected"><i class="bi bi-x-circle"></i></span>
        <div><span class="adjustment-stat-label">Recusadas</span><strong><?= number_format($counts['rejected'], 0, ',', '.') ?></strong></div>
    </article>
    <article class="adjustment-stat">
        <span class="adjustment-stat-icon is-total"><i class="bi bi-clipboard-data"></i></span>
        <div><span class="adjustment-stat-label">Total de pedidos</span><strong><?= number_format(array_sum($counts), 0, ',', '.') ?></strong></div>
    </article>
</section>

<section class="panel mb-4">
    <div class="panel-title">
        <div>
            <h2><i class="bi bi-inbox me-2"></i>Análise de solicitações</h2>
            <p>Revise as justificativas e aprove ou recuse a inclusão de marcações manuais.</p>
        </div>
        <span class="badge text-bg-warning"><?= number_format($counts['pending'], 0, ',', '.') ?> pendentes</span>
    </div>
    <div class="alert alert-warning mb-0">
        <i class="bi bi-shield-check" aria-hidden="true"></i>
        Ao aprovar, o sistema inclui uma nova marcação com método manual. A marcação biométrica original nunca é sobrescrita.
    </div>
</section>
<?php else: ?>
<section class="panel mb-4">
    <div class="panel-title">
        <div>
            <h2>Solicitar ajuste de ponto</h2>
            <p>Esqueceu uma marcação? Envie uma solicitação para análise do administrador.</p>
        </div>
        <i class="bi bi-clipboard-check fs-3 text-secondary" aria-hidden="true"></i>
    </div>
    <div class="alert alert-info">
        <i class="bi bi-info-circle me-1"></i>
        A solicitação não altera sua folha de ponto automaticamente. A marcação só será incluída após aprovação.
    </div>

    <form method="POST" class="form-soft adjustment-form">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="action" value="request">
        <div class="row g-3">
            <div class="col-12 col-md-4">
                <label class="form-label" for="request_date">Data da marcação esquecida</label>
                <input class="form-control" type="date" id="request_date" name="request_date" required max="<?= e(date('Y-m-d')) ?>" min="<?= e(date('Y-m-d', strtotime('-30 days'))) ?>" value="<?= e($_GET['data'] ?? '') ?>">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label" for="request_time">Horário aproximado</label>
                <input class="form-control" type="time" id="request_time" name="request_time" required>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label" for="record_type">Tipo de marcação</label>
                <select class="form-select" id="record_type" name="record_type" required>
                    <option value="">Selecione</option>
                    <?php foreach ($types as $value => $label): ?>
                        <option value="<?= e($value) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <label class="form-label" for="reason">Justificativa</label>
                    <small class="text-secondary">Mínimo de 10 caracteres</small>
                </div>
                <textarea class="form-control" id="reason" name="reason" rows="3" minlength="10" maxlength="1000" required placeholder="Conte brevemente o que aconteceu e por que a marcação não foi realizada."></textarea>
            </div>
            <div class="col-12 d-flex justify-content-end">
                <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i> Enviar solicitação</button>
            </div>
        </div>
    </form>
</section>

<section class="adjustment-employee-summary mb-4" aria-label="Resumo das minhas solicitações">
    <div><span class="adjustment-stat-label">Pendentes</span><strong><?= (int) $counts['pending'] ?></strong></div>
    <div><span class="adjustment-stat-label">Aprovadas</span><strong><?= (int) $counts['approved'] ?></strong></div>
    <div><span class="adjustment-stat-label">Recusadas</span><strong><?= (int) $counts['rejected'] ?></strong></div>
</section>
<?php endif; ?>

<section class="panel">
    <div class="panel-title">
        <div>
            <h2><?= $isAdmin ? 'Solicitações recebidas' : 'Minhas solicitações' ?></h2>
            <p><?= $isAdmin ? 'Acompanhe e gerencie os pedidos enviados pelos funcionários.' : 'Consulte o andamento e as decisões dos seus pedidos.' ?></p>
        </div>
        <span class="adjustment-list-count"><?= count($requests) ?> registro(s)</span>
    </div>

    <?php if ($isAdmin): ?>
    <form method="GET" class="adjustment-filters">
        <div class="adjustment-search">
            <label class="visually-hidden" for="filter-search">Buscar funcionário</label>
            <i class="bi bi-search" aria-hidden="true"></i>
            <input class="form-control" type="search" id="filter-search" name="busca" value="<?= e($filters['search']) ?>" placeholder="Buscar funcionário...">
        </div>
        <div>
            <label class="visually-hidden" for="filter-status">Status</label>
            <select class="form-select" id="filter-status" name="status">
                <option value="">Todos status</option>
                <option value="pending" <?= $filters['status'] === 'pending' ? 'selected' : '' ?>>Pendentes</option>
                <option value="approved" <?= $filters['status'] === 'approved' ? 'selected' : '' ?>>Aprovadas</option>
                <option value="rejected" <?= $filters['status'] === 'rejected' ? 'selected' : '' ?>>Recusadas</option>
            </select>
        </div>
        <div><label class="visually-hidden" for="filter-from">Data inicial</label><input class="form-control" type="date" id="filter-from" name="de" value="<?= e($filters['from']) ?>" aria-label="Data inicial"></div>
        <div><label class="visually-hidden" for="filter-to">Data final</label><input class="form-control" type="date" id="filter-to" name="ate" value="<?= e($filters['to']) ?>" aria-label="Data final"></div>
        <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filtrar</button>
        <a class="btn btn-outline-secondary" href="/ponto/public/point-adjustments.php">Limpar</a>
    </form>
    <?php endif; ?>

    <div class="table-responsive adjustment-table-wrap">
        <table class="table table-clean align-middle adjustment-table">
            <thead>
                <tr>
                    <?php if ($isAdmin): ?><th>Funcionário</th><?php endif; ?>
                    <th>Data</th><th>Horário</th><th>Tipo</th><th>Justificativa</th><th>Status</th>
                    <?php if ($isAdmin): ?><th>Decisão</th><?php else: ?><th>Observação</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if ($requests): ?>
                <?php foreach ($requests as $request): ?>
                    <tr>
                        <?php if ($isAdmin): ?>
                            <td><div class="adjustment-employee-name"><span class="avatar"><?= e(initials($request['employee_name'])) ?></span><strong><?= e($request['employee_name']) ?></strong></div></td>
                        <?php endif; ?>
                        <td class="text-nowrap"><?= e(date('d/m/Y', strtotime($request['request_date']))) ?></td>
                        <td class="time fw-semibold"><?= e(substr($request['request_time'], 0, 5)) ?></td>
                        <td><?= e($types[$request['record_type']] ?? $request['record_type']) ?></td>
                        <td class="adjustment-reason"><?= e($request['reason']) ?></td>
                        <td><?= adjustment_status((string) $request['status']) ?></td>
                        <?php if ($isAdmin && $request['status'] === 'pending'): ?>
                            <td class="adjustment-decision">
                                <form method="POST" class="d-grid gap-2">
                                    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                                    <input type="hidden" name="action" value="review">
                                    <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                    <input class="form-control form-control-sm" name="review_note" maxlength="1000" placeholder="Observação (opcional)">
                                    <div class="d-flex gap-2">
                                        <button class="btn btn-sm btn-success" name="decision" value="approved" type="submit" data-confirm="Aprovar e incluir esta marcação na folha de ponto?"><i class="bi bi-check-lg me-1"></i>Aprovar</button>
                                        <button class="btn btn-sm btn-outline-danger" name="decision" value="rejected" type="submit" data-confirm="Deseja recusar esta solicitação?"><i class="bi bi-x-lg me-1"></i>Recusar</button>
                                    </div>
                                </form>
                            </td>
                        <?php else: ?>
                            <td class="adjustment-note"><?= e($request['review_note'] ?? '—') ?></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="<?= $isAdmin ? 7 : 6 ?>"><?= empty_state('Nenhuma solicitação encontrada.', 'Quando houver pedidos, eles aparecerão aqui.', 'bi-clipboard-check') ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($isAdmin && count($requests) >= 300): ?>
        <p class="adjustment-limit-note">Exibindo até 300 solicitações por vez. Use os filtros para refinar a consulta.</p>
    <?php endif; ?>
</section>

<?php page_end($u); ?>
