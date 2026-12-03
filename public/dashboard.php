<?php

require dirname(__DIR__) . '/config/bootstrap.php';

require dirname(__DIR__) . '/app/views.php';

use App\Database;

use App\middleware\Auth;

$u = Auth::requireLogin();

// Funcionários acessam somente a própria área de registros.

if (($u['role'] ?? '') === 'employee') {
    redirect('/ponto/public/employee-overview.php');
}

$db = Database::pdo();

$today = date('Y-m-d');

$todayLabel = date('d/m/Y');



// Indicadores gerais.

$activeEmployees = (int) $db->query(

    "SELECT COUNT(*) FROM employees WHERE status = 'active'"

)->fetchColumn();



$stmt = $db->prepare(

    'SELECT COUNT(DISTINCT employee_id)

     FROM time_records

     WHERE DATE(recorded_at) = ?'

);

$stmt->execute([$today]);

$employeesWithRecord = (int) $stmt->fetchColumn();

// Funcionários ativos que ainda não marcaram ponto hoje.

$stmt = $db->prepare(

    "SELECT e.id, e.name, e.position

     FROM employees e

     WHERE e.status = 'active'

     AND NOT EXISTS (

         SELECT 1 FROM time_records tr

         WHERE tr.employee_id = e.id AND DATE(tr.recorded_at) = ?

     )

     ORDER BY e.name"

);

$stmt->execute([$today]);

$missingEmployees = $stmt->fetchAll(PDO::FETCH_ASSOC);

$employeesWithoutRecord = count($missingEmployees);



// Solicitações do banco de horas aguardando análise.

$pendingRequests = (int) $db->query(

    "SELECT COUNT(*) FROM hour_bank_requests WHERE status = 'pending'"

)->fetchColumn();



$stmt = $db->prepare(

    'SELECT COUNT(*) FROM time_records WHERE DATE(recorded_at) = ?'

);

$stmt->execute([$today]);

$todayRecords = (int) $stmt->fetchColumn();



// Distribuição das marcações realizadas hoje por tipo.

$stmt = $db->prepare(

    'SELECT record_type, COUNT(*) AS total

     FROM time_records

     WHERE DATE(recorded_at) = ?

     GROUP BY record_type

     ORDER BY record_type'

);

$stmt->execute([$today]);

$types = $stmt->fetchAll(PDO::FETCH_ASSOC);



// Últimas marcações registradas no sistema.

$recent = $db->query(

    'SELECT tr.*, e.name

     FROM time_records tr

     INNER JOIN employees e ON e.id = tr.employee_id

     ORDER BY tr.recorded_at DESC

     LIMIT 8'

)->fetchAll(PDO::FETCH_ASSOC);



page_start('Visão geral', $u);

?>

<div id="dashboard-live-content" data-live-refresh="3000">

<section class="page-intro">

    <div>

        <h2>Olá, <?= e(first_name((string) ($u['name'] ?? ''))) ?>!</h2>

        <p>Acompanhe a movimentação dos funcionários em um só lugar.</p>

    </div>

    <div class="d-flex flex-wrap gap-2">

        <?= reader_chip() ?>

        <div class="date-chip">

            <i class="bi bi-calendar3" aria-hidden="true"></i>

            <strong><?= e($todayLabel) ?></strong>

        </div>

    </div>

</section>

<?php if ($pendingRequests > 0): ?>

    <a class="alert alert-warning text-decoration-none" href="/ponto/public/hour-bank.php#requests">

        <i class="bi bi-hourglass-split" aria-hidden="true"></i>

        <span class="flex-grow-1"><strong><?= $pendingRequests ?></strong> solicitação(ões) de compensação aguardando análise.</span>

        <span>Analisar <i class="bi bi-arrow-right" aria-hidden="true"></i></span>

    </a>

<?php endif; ?>

<section class="row g-3 mb-4" aria-label="Indicadores do dia">

    <div class="col-6 col-xl-3">

        <a class="kpi" href="/ponto/public/employees.php">

            <div>

                <div class="kpi-label">Funcionários ativos</div>

                <div class="kpi-value"><?= e((string) $activeEmployees) ?></div>

                <div class="kpi-note">Cadastros ativos no sistema</div>

            </div>

            <span class="kpi-icon" aria-hidden="true"><i class="bi bi-people-fill"></i></span>

        </a>

    </div>

    <div class="col-6 col-xl-3">

        <div class="kpi">

            <div>

                <div class="kpi-label">Com registro hoje</div>

                <div class="kpi-value"><?= e((string) $employeesWithRecord) ?></div>

                <div class="kpi-note">Ao menos uma marcação</div>

            </div>

            <span class="kpi-icon" aria-hidden="true"><i class="bi bi-person-check-fill"></i></span>

        </div>

    </div>

    <div class="col-6 col-xl-3">

        <div class="kpi">

            <div>

                <div class="kpi-label">Sem registro hoje</div>

                <div class="kpi-value"><?= e((string) $employeesWithoutRecord) ?></div>

                <div class="kpi-note">Ativos sem marcação hoje</div>

            </div>

            <span class="kpi-icon" aria-hidden="true"><i class="bi bi-person-fill-x"></i></span>

        </div>

    </div>

    <div class="col-6 col-xl-3">

        <a class="kpi" href="/ponto/public/reports.php?start=<?= e($today) ?>&amp;end=<?= e($today) ?>">

            <div>

                <div class="kpi-label">Marcações hoje</div>

                <div class="kpi-value"><?= e((string) $todayRecords) ?></div>

                <div class="kpi-note">Total de pontos registrados</div>

            </div>

            <span class="kpi-icon" aria-hidden="true"><i class="bi bi-clipboard-check-fill"></i></span>

        </a>

    </div>

</section>



<section class="row g-3 mb-4">

    <div class="col-12 col-lg-6">

        <article class="panel h-100">

            <div class="panel-title">

                <div>

                    <h3>Resumo do dia</h3>

                    <p>Distribuição das marcações por tipo</p>

                </div>

                <span class="badge rounded-pill text-bg-light"><?= e((string) $todayRecords) ?> marcações</span>

            </div>

            <?php if ($types): ?>

                <?php foreach ($types as $type): ?>

                    <div class="summary-row">

                        <span><?= e(record_type_label((string) $type['record_type'])) ?></span>

                        <strong><?= e((string) $type['total']) ?></strong>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <?= empty_state('Nenhuma marcação ainda', 'Os registros de hoje aparecerão aqui.', 'bi-clock-history') ?>

            <?php endif; ?>

        </article>

    </div>

    <div class="col-12 col-lg-6">

        <article class="panel h-100">

            <div class="panel-title">

                <div>

                    <h3>Sem registro hoje</h3>

                    <p>Funcionários ativos que ainda não marcaram ponto</p>

                </div>

                <span class="badge rounded-pill text-bg-light"><?= e((string) $employeesWithoutRecord) ?></span>

            </div>

            <?php if ($missingEmployees): ?>

                <?php foreach (array_slice($missingEmployees, 0, 6) as $missing): ?>

                    <div class="summary-row">

                        <div class="person">

                            <div class="avatar" aria-hidden="true"><?= e(initials((string) $missing['name'])) ?></div>

                            <div>

                                <div class="person-name"><?= e($missing['name']) ?></div>

                                <div class="person-meta"><?= e($missing['position']) ?></div>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

                <?php if ($employeesWithoutRecord > 6): ?>

                    <p class="small text-secondary mt-2 mb-0">E mais <?= $employeesWithoutRecord - 6 ?> funcionário(s).</p>

                <?php endif; ?>

            <?php else: ?>

                <?= empty_state('Todos já registraram', 'Nenhum funcionário ativo está sem marcação hoje.', 'bi-check-circle') ?>

            <?php endif; ?>

        </article>

    </div>

</section>



<section class="panel">

    <div class="panel-title">

        <div>

            <h3>Últimos registros</h3>

            <p>As 8 marcações mais recentes do sistema</p>

        </div>

        <a href="/ponto/public/reports.php" class="btn btn-sm btn-outline-secondary">Ver relatórios <i class="bi bi-arrow-right" aria-hidden="true"></i></a>

    </div>

    <div class="table-responsive">

        <table class="table table-clean align-middle">

            <thead>

                <tr>

                    <th>Funcionário</th>

                    <th>Data</th>

                    <th>Horário</th>

                    <th>Tipo</th>

                    <th>Método</th>

                </tr>

            </thead>

            <tbody>

                <?php if ($recent): ?>

                    <?php foreach ($recent as $record): ?>

                        <tr>

                            <td class="person-name"><?= e($record['name']) ?></td>

                            <td class="time"><?= e(date('d/m/Y', strtotime((string) $record['recorded_at']))) ?></td>

                            <td class="time"><?= e(date('H:i:s', strtotime((string) $record['recorded_at']))) ?></td>

                            <td><?= badge((string) $record['record_type']) ?></td>

                            <td class="text-secondary"><?= e(ucfirst((string) ($record['method'] ?? '—'))) ?></td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="5"><?= empty_state('Nenhum registro encontrado', 'Quando houver marcações, elas serão exibidas nesta tabela.') ?></td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

</div>

<p class="live-note mt-3 mb-0">Atualização automática · última às <span data-live-stamp><?= e(date('H:i:s')) ?></span></p>

<?php page_end($u); ?>
