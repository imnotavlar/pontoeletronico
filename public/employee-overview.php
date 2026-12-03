<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/app/views.php';

use App\Database;
use App\middleware\Auth;
use App\services\HourBankService;
use App\services\TimeClockService;

$u = Auth::requireLogin();

// Esta página é exclusiva para funcionários.
if (($u['role'] ?? '') === 'admin') {
    redirect('/ponto/public/dashboard.php');
}

$db = Database::pdo();

// Localiza o cadastro do funcionário pelo e-mail da conta autenticada.
$stmt = $db->prepare('SELECT id, name, email FROM employees WHERE email = ? LIMIT 1');
$stmt->execute([$u['email']]);
$employee = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$employee) {
    http_response_code(403);
    exit('Cadastro de funcionário não encontrado. Entre em contato com o administrador.');
}

$employeeId = (int) $employee['id'];

// Atualiza os lançamentos automáticos do banco de horas antes de exibir o saldo.
HourBankService::syncEmployee($employeeId);

$balance = (int) HourBankService::balance($employeeId);
$settings = HourBankService::settings($employeeId);

if (!$settings) {
    $settings = [
        'expected_minutes_per_day' => 480,
        'workdays' => '1,2,3,4,5'
    ];
}

$today = date('Y-m-d');
$todayLabel = date('d/m/Y');

// Identifica dias anteriores com jornada incompleta para facilitar a solicitação de ajuste.
$possibleMissingDays = [];
$workdayNumbers = array_map('trim', explode(',', (string) ($settings['workdays'] ?? '1,2,3,4,5')));
$missingQuery = $db->prepare(
    "SELECT DATE(tr.recorded_at) AS work_date, COUNT(DISTINCT tr.record_type) AS record_count,
            GROUP_CONCAT(DISTINCT tr.record_type ORDER BY FIELD(tr.record_type, 'entrada', 'saida_intervalo', 'retorno_intervalo', 'saida')) AS recorded_types
     FROM time_records tr
     WHERE tr.employee_id = ?
       AND DATE(tr.recorded_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
       AND DATE(tr.recorded_at) < CURDATE()
     GROUP BY DATE(tr.recorded_at)
     HAVING COUNT(DISTINCT tr.record_type) < 4
     ORDER BY work_date DESC
     LIMIT 10"
);
$missingQuery->execute([$employeeId]);
foreach ($missingQuery->fetchAll(PDO::FETCH_ASSOC) as $incompleteDay) {
    $weekday = (string) date('N', strtotime($incompleteDay['work_date']));
    if (!in_array($weekday, $workdayNumbers, true)) {
        continue;
    }
    $pendingCheck = $db->prepare(
        "SELECT COUNT(*) FROM point_adjustment_requests
         WHERE employee_id = ? AND request_date = ? AND status IN ('pending', 'approved')"
    );
    $pendingCheck->execute([$employeeId, $incompleteDay['work_date']]);
    if ((int) $pendingCheck->fetchColumn() === 0) {
        $recordedTypes = array_filter(explode(',', (string) ($incompleteDay['recorded_types'] ?? '')));
        $expectedTypes = ['entrada', 'saida_intervalo', 'retorno_intervalo', 'saida'];
        $incompleteDay['missing_types'] = array_values(array_diff($expectedTypes, $recordedTypes));
        $possibleMissingDays[] = $incompleteDay;
    }
}

// Marcações realizadas pelo funcionário na data atual.
$stmt = $db->prepare(
    'SELECT * FROM time_records
     WHERE employee_id = ? AND DATE(recorded_at) = ?
     ORDER BY recorded_at ASC'
);
$stmt->execute([$employeeId, $today]);
$todayRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);
$todayHours = TimeClockService::hours($todayRecords);

// Etapas previstas da jornada, com o horário de cada marcação já feita.
$todayTimes = [];
foreach ($todayRecords as $record) {
    $todayTimes[$record['record_type']] = date('H:i', strtotime($record['recorded_at']));
}
$nextStep = null;
foreach (['entrada', 'saida_intervalo', 'retorno_intervalo', 'saida'] as $step) {
    if (!isset($todayTimes[$step])) {
        $nextStep = $step;
        break;
    }
}

// Cinco marcações mais recentes.
$stmt = $db->prepare(
    'SELECT * FROM time_records
     WHERE employee_id = ?
     ORDER BY recorded_at DESC
     LIMIT 5'
);
$stmt->execute([$employeeId]);
$recentRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Solicitações recentes e quantidade ainda aguardando análise.
$stmt = $db->prepare(
    'SELECT * FROM hour_bank_requests
     WHERE employee_id = ?
     ORDER BY created_at DESC
     LIMIT 3'
);
$stmt->execute([$employeeId]);
$recentRequests = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $db->prepare(
    "SELECT COUNT(*) FROM hour_bank_requests
     WHERE employee_id = ? AND status = 'pending'"
);
$stmt->execute([$employeeId]);
$pendingRequests = (int) $stmt->fetchColumn();

$weekdayNames = [
    '1' => 'Segunda-feira',
    '2' => 'Terça-feira',
    '3' => 'Quarta-feira',
    '4' => 'Quinta-feira',
    '5' => 'Sexta-feira',
    '6' => 'Sábado',
    '7' => 'Domingo'
];
$workdayLabels = [];
foreach (explode(',', (string) ($settings['workdays'] ?? '1,2,3,4,5')) as $day) {
    $day = trim($day);
    if (isset($weekdayNames[$day])) {
        $workdayLabels[] = $weekdayNames[$day];
    }
}

function employee_status_label(string $status): string
{
    return [
        'pending' => 'Pendente',
        'approved' => 'Aprovada',
        'rejected' => 'Recusada',
        'cancelled' => 'Cancelada'
    ][$status] ?? $status;
}

function employee_status_class(string $status): string
{
    return [
        'pending' => 'warning',
        'approved' => 'success',
        'rejected' => 'danger',
        'cancelled' => 'secondary'
    ][$status] ?? 'secondary';
}

page_start('Visão geral', $u);
?>

<section class="page-intro">
    <div>
        <h2>Olá, <?= e(first_name((string) ($u['name'] ?? ''))) ?>!</h2>
        <p>Acompanhe suas informações e sua jornada de trabalho.</p>
    </div>
    <div class="date-chip">
        <i class="bi bi-calendar3" aria-hidden="true"></i>
        <strong><?= e($todayLabel) ?></strong>
    </div>
</section>

<?php if ($possibleMissingDays): ?>
<?php
$missingAlertSignature = hash('sha256', json_encode(array_map(static function (array $day): array {
    return [$day['work_date'], $day['missing_types']];
}, $possibleMissingDays), JSON_UNESCAPED_UNICODE));
$missingAlertStorageKey = 'ponto_missing_alert_' . $employeeId;
?>
<section class="panel mb-4 border-warning" id="possible-missing-alert"
         data-alert-signature="<?= e($missingAlertSignature) ?>"
         data-storage-key="<?= e($missingAlertStorageKey) ?>">
    <div class="panel-title">
        <div>
            <h3><i class="bi bi-exclamation-circle text-warning me-1" aria-hidden="true"></i> Possíveis marcações faltantes</h3>
            <p>Encontramos dias anteriores da sua jornada com possíveis marcações faltantes. Confira se esqueceu algum registro.</p>
        </div>
        <button type="button" class="btn-close" id="dismiss-missing-alert" aria-label="Fechar aviso" title="Fechar aviso"></button>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php foreach (array_slice($possibleMissingDays, 0, 5) as $incompleteDay): ?>
            <a class="btn btn-sm btn-outline-secondary" href="/ponto/public/point-adjustments.php?data=<?= e($incompleteDay['work_date']) ?>">
                <?= e(date('d/m/Y', strtotime($incompleteDay['work_date']))) ?>
                <span class="badge text-bg-warning ms-1"><?= (int) $incompleteDay['record_count'] ?>/4</span>
            </a>
        <?php endforeach; ?>
        <a class="btn btn-sm btn-primary" href="/ponto/public/point-adjustments.php">Solicitar ajuste</a>
    </div>
    <small class="text-secondary d-block mt-2">Este aviso é apenas uma conferência automática; nem toda jornada com menos de quatro marcações representa um erro.</small>
</section>
<script>
(() => {
    const alertBox = document.getElementById('possible-missing-alert');
    const closeButton = document.getElementById('dismiss-missing-alert');
    if (!alertBox || !closeButton) return;

    const signature = alertBox.dataset.alertSignature;
    const storageKey = alertBox.dataset.storageKey;

    try {
        if (localStorage.getItem(storageKey) === signature) {
            alertBox.hidden = true;
        }
    } catch (error) {
        // Se o navegador bloquear o armazenamento, o aviso continua funcionando normalmente.
    }

    closeButton.addEventListener('click', () => {
        try {
            localStorage.setItem(storageKey, signature);
        } catch (error) {
            // O fechamento visual ainda funciona mesmo sem persistência local.
        }
        alertBox.hidden = true;
    });
})();
</script>
<?php endif; ?>

<section class="panel mb-4" aria-label="Marcações de hoje">
    <div class="panel-title">
        <div>
            <h3>Meu ponto hoje</h3>
            <p>
                <?= $nextStep
                    ? 'Próxima marcação: ' . e(record_type_label($nextStep)) . '.'
                    : 'Todas as marcações de hoje foram feitas.' ?>
            </p>
        </div>
        <span class="badge rounded-pill text-bg-light"><?= e($todayHours) ?> trabalhadas</span>
    </div>

    <ol class="day-track">
        <?php foreach (['entrada', 'saida_intervalo', 'retorno_intervalo', 'saida'] as $step): ?>
            <li class="day-step <?= isset($todayTimes[$step]) ? 'is-done' : ($step === $nextStep ? 'is-next' : '') ?>">
                <span class="day-step-label"><?= e(record_type_label($step)) ?></span>
                <span class="day-step-time"><?= e($todayTimes[$step] ?? '--:--') ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
</section>

<section class="row g-3 mb-4" aria-label="Resumo do funcionário">
    <div class="col-12 col-sm-6 col-xl-4">
        <a class="kpi" href="/ponto/public/hour-bank.php">
            <div>
                <div class="kpi-label">Meu banco de horas</div>
                <div class="kpi-value <?= balance_class($balance) ?>"><?= e(balance_label($balance)) ?></div>
                <div class="kpi-note">Saldo acumulado até o momento</div>
            </div>
            <span class="kpi-icon" aria-hidden="true"><i class="bi bi-hourglass-split"></i></span>
        </a>
    </div>
    <div class="col-12 col-sm-6 col-xl-4">
        <div class="kpi">
            <div>
                <div class="kpi-label">Jornada diária</div>
                <div class="kpi-value"><?= e(HourBankService::formatMinutes((int) $settings['expected_minutes_per_day'])) ?></div>
                <div class="kpi-note">Carga horária prevista por dia</div>
            </div>
            <span class="kpi-icon" aria-hidden="true"><i class="bi bi-calendar-week"></i></span>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-4">
        <a class="kpi" href="/ponto/public/hour-bank.php#employee-requests">
            <div>
                <div class="kpi-label">Solicitações pendentes</div>
                <div class="kpi-value"><?= $pendingRequests ?></div>
                <div class="kpi-note">Aguardando análise do administrador</div>
            </div>
            <span class="kpi-icon" aria-hidden="true"><i class="bi bi-send-check"></i></span>
        </a>
    </div>
</section>

<section class="row g-3 mb-4">
    <div class="col-12 col-xl-7">
        <article class="panel h-100">
            <div class="panel-title">
                <div>
                    <h3>Últimas marcações</h3>
                    <p>Suas cinco marcações mais recentes.</p>
                </div>
                <a class="btn btn-sm btn-outline-secondary" href="/ponto/public/my-records.php">Ver todos</a>
            </div>
            <div class="table-responsive">
                <table class="table table-clean align-middle">
                    <thead><tr><th>Data</th><th>Horário</th><th>Tipo</th></tr></thead>
                    <tbody>
                    <?php if ($recentRecords): ?>
                        <?php foreach ($recentRecords as $record): ?>
                            <tr>
                                <td class="time"><?= e(date('d/m/Y', strtotime($record['recorded_at']))) ?></td>
                                <td class="time"><?= e(date('H:i:s', strtotime($record['recorded_at']))) ?></td>
                                <td><?= badge((string) $record['record_type']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="3"><?= empty_state('Você ainda não possui marcações registradas.', '', 'bi-clock-history') ?></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </article>
    </div>

    <div class="col-12 col-xl-5">
        <article class="panel h-100">
            <div class="panel-title">
                <div>
                    <h3>Minha jornada</h3>
                    <p>Configuração cadastrada para seu expediente.</p>
                </div>
            </div>
            <dl class="info-list mb-2">
                <div>
                    <dt>Dias de trabalho</dt>
                    <dd><?= e($workdayLabels ? implode(', ', $workdayLabels) : 'Não informado') ?></dd>
                </div>
            </dl>
            <a class="shortcut" href="/ponto/public/hour-bank.php">
                <div><strong>Banco de horas</strong><small>Consultar saldo e movimentações</small></div>
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </a>
            <a class="shortcut" href="/ponto/public/my-records.php">
                <div><strong>Meus registros</strong><small>Consultar histórico completo de ponto</small></div>
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </a>
        </article>
    </div>
</section>

<section class="panel">
    <div class="panel-title">
        <div>
            <h3>Solicitações de compensação</h3>
            <p>Acompanhe o andamento das suas solicitações mais recentes.</p>
        </div>
        <a class="btn btn-sm btn-outline-secondary" href="/ponto/public/hour-bank.php">Nova solicitação</a>
    </div>
    <?php if ($recentRequests): ?>
        <div class="table-responsive">
            <table class="table table-clean align-middle">
                <thead><tr><th>Data solicitada</th><th>Tempo</th><th>Motivo</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($recentRequests as $request): ?>
                    <tr>
                        <td class="time"><?= e(date('d/m/Y', strtotime($request['request_date']))) ?></td>
                        <td class="time"><?= e(HourBankService::formatMinutes((int) $request['minutes'])) ?></td>
                        <td><?= e($request['reason']) ?></td>
                        <td><?= request_status_badge((string) $request['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <?= empty_state('Você ainda não enviou solicitações de compensação.', '', 'bi-send') ?>
    <?php endif; ?>
</section>

<?php page_end($u); ?>
