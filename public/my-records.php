<?php

require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/app/views.php';

use App\Database;
use App\middleware\Auth;
use App\services\TimeClockService;

$u = Auth::requireLogin();

$dateFilter = trim($_GET['data'] ?? '');
$validDate = false;

// Valida a data recebida pelo formulário.
if ($dateFilter !== '') {
    $dateObject = DateTime::createFromFormat('!Y-m-d', $dateFilter);

    $validDate = $dateObject &&
        $dateObject->format('Y-m-d') === $dateFilter;
}

$sql = '
    SELECT tr.*
    FROM time_records tr
    JOIN employees e ON e.id = tr.employee_id
    WHERE e.email = ?
';

$params = [$u['email']];

// Aplica o filtro quando uma data válida for informada.
if ($validDate) {
    $sql .= ' AND DATE(tr.recorded_at) = ?';
    $params[] = $dateFilter;
}

$sql .= ' ORDER BY tr.recorded_at DESC';

// Sem filtro, mantém o limite dos últimos 100 registros.
if (!$validDate) {
    $sql .= ' LIMIT 100';
}

$q = Database::pdo()->prepare($sql);
$q->execute($params);

$r = $q->fetchAll();

// Agrupa as marcações por dia para exibir como folha de ponto.
$days = [];

foreach ($r as $x) {
    $date = substr($x['recorded_at'], 0, 10);

    $days[$date]['records'][] = $x;
    $days[$date]['times'][$x['record_type']][] = date('H:i', strtotime($x['recorded_at']));
}

page_start('Meus registros', $u);

?>

<div class="panel">

    <!-- RESUMO -->
    <div class="panel-title">

        <div>
            <h2>Folha de ponto</h2>
            <p>
                <?= $validDate
                    ? 'Marcações de ' . e($dateObject->format('d/m/Y')) . '.'
                    : 'Suas marcações mais recentes, agrupadas por dia.' ?>
            </p>
        </div>

        <div class="text-end">
            <div class="kpi-value"><?= e(TimeClockService::hours($r)) ?></div>
            <div class="kpi-note">horas em <?= count($days) ?> dia(s)</div>
        </div>

    </div>

    <!-- PESQUISA POR DATA -->
    <form
        method="GET"
        action="/ponto/public/my-records.php"
        class="form-soft d-flex flex-wrap align-items-end gap-2 mb-3"
    >

        <div class="flex-grow-1">

            <label class="form-label" for="data">
                Pesquisar registros por data
            </label>

            <input
                type="date"
                id="data"
                name="data"
                class="form-control"
                value="<?= e($validDate ? $dateFilter : '') ?>"
                max="<?= e(date('Y-m-d')) ?>"
            >

        </div>

        <button type="submit" class="btn btn-primary">
            Pesquisar
        </button>

        <?php if ($validDate): ?>

            <a href="/ponto/public/my-records.php" class="btn btn-outline-secondary">
                Limpar filtro
            </a>

        <?php endif; ?>

    </form>

    <?php if ($dateFilter !== '' && !$validDate): ?>

        <div class="alert alert-warning">
            A data informada é inválida. Selecione uma data válida.
        </div>

    <?php endif; ?>

    <!-- TABELA DE REGISTROS -->
    <div class="table-scroll">

        <table class="table table-clean align-middle records-table">

            <thead>
                <tr>
                    <th>Data</th>
                    <th>Entrada</th>
                    <th class="text-center">Saída intervalo</th>
                    <th>Retorno</th>
                    <th>Saída</th>
                    <th>Total</th>
                    <th class="text-center">Comprovante</th>
                </tr>
            </thead>

            <tbody>

                <?php if ($days): ?>

                    <?php foreach ($days as $date => $day): ?>

                        <tr>

                            <td class="time fw-semibold">
                                <?= e(date('d/m/Y', strtotime($date))) ?>
                            </td>

                            <?php foreach (['entrada', 'saida_intervalo', 'retorno_intervalo', 'saida'] as $recordType): ?>

                                <td class="time <?= $recordType === 'saida_intervalo' ? 'text-center' : '' ?>">
                                    <?= e(implode(', ', $day['times'][$recordType] ?? ['—'])) ?>
                                </td>

                            <?php endforeach; ?>

                            <td class="time fw-semibold">
                                <?= e(TimeClockService::hours($day['records'])) ?>
                            </td>

                            <td class="text-center">
                                <div class="dropdown">
                                    <button
                                        class="btn btn-sm btn-outline-secondary dropdown-toggle text-nowrap"
                                        type="button"
                                        data-bs-toggle="dropdown"
                                        aria-expanded="false"
                                        title="Consultar comprovantes deste dia"
                                    >
                                        <i class="bi bi-file-earmark-pdf me-1"></i>
                                        <?= count($day['records']) ?>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                        <?php foreach ($day['records'] as $record): ?>
                                            <li>
                                                <a
                                                    class="dropdown-item"
                                                    href="/ponto/public/receipt.php?id=<?= (int) $record['id'] ?>"
                                                    target="_blank"
                                                    rel="noopener"
                                                >
                                                    <i class="bi bi-file-earmark-pdf me-2 text-secondary"></i>
                                                    <?= e(date('H:i', strtotime($record['recorded_at']))) ?>
                                                    · <?= e(str_replace('_', ' ', ucfirst($record['record_type']))) ?>
                                                </a>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7">

                            <?= $validDate
                                ? empty_state('Nenhuma marcação encontrada nesta data.', '', 'bi-calendar-x')
                                : empty_state('Você ainda não possui marcações registradas.', '', 'bi-clock-history') ?>

                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php page_end($u); ?>