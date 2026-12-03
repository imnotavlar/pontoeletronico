<?php

require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/app/views.php';

use App\Database;
use App\middleware\Auth;
use App\controllers\ReportController;
use App\services\TimeClockService;
use App\services\ReportPdf;

$u = Auth::admin();
$db = Database::pdo();

$startDefault = date('Y-m-01');
$endDefault = date('Y-m-d');

$start = $_GET['start'] ?? $startDefault;
$end = $_GET['end'] ?? $endDefault;
$employeeId = $_GET['employee_id'] ?? '';
$type = $_GET['type'] ?? '';

$isValidDate = static function ($date): bool {
    if (!is_string($date)) {
        return false;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed && $parsed->format('Y-m-d') === $date;
};

if (!$isValidDate($start)) {
    $start = $startDefault;
}

if (!$isValidDate($end) || $end < $start) {
    $end = $start >= $startDefault ? $start : $endDefault;
}

if (!ctype_digit((string) $employeeId) && $employeeId !== '') {
    $employeeId = '';
}

$filters = [
    'start' => $start,
    'end' => $end,
    'employee_id' => $employeeId,
    'type' => ''
];

/*
 * Busca os registros do período e funcionário.
 * O filtro por tipo é aplicado abaixo para que as opções
 * sejam obtidas dos registros realmente encontrados.
 */
$allRecords = ReportController::records($filters);

$types = [];

foreach ($allRecords as $record) {
    $recordType = (string) ($record['record_type'] ?? '');

    if ($recordType !== '') {
        $types[$recordType] = $recordType;
    }
}

natcasesort($types);

$records = $allRecords;

if ($type !== '') {
    $records = array_values(array_filter(
        $allRecords,
        static fn($record) =>
            (string) ($record['record_type'] ?? '') === $type
    ));
}

$employees = $db->query(
    'SELECT id, name FROM employees ORDER BY name'
)->fetchAll();

/*
 * Exportação PDF com os mesmos filtros aplicados na tela.
 */
if (isset($_GET['pdf'])) {
    $employeeNames = array_column($employees, 'name', 'id');

    $pdf = ReportPdf::make($records, [
        'start' => $start,
        'end' => $end,
        'employee' => $employeeId !== ''
            ? (string) ($employeeNames[$employeeId] ?? 'Funcionário selecionado')
            : 'Todos os funcionários',
        'type' => $type !== '' ? record_type_label($type) : 'Todos os tipos',
    ]);

    $filename = 'relatorio_ponto_' . $start . '_a_' . $end . '.pdf';

    \App\services\Audit::log(
        (int) $u['id'],
        'relatorio_pdf_exportado',
        "PDF exportado: {$start} a {$end}; " . count($records) . ' registro(s).',
        $employeeId !== '' ? 'funcionario' : 'relatorio',
        $employeeId !== '' ? (int) $employeeId : null
    );

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, no-store, no-cache, must-revalidate');

    echo $pdf;
    exit;
}

/*
 * Exportação CSV com os mesmos filtros da tela.
 */
if (isset($_GET['csv'])) {
    $filename = 'relatorio_ponto_' . $start . '_a_' . $end . '.csv';

    \App\services\Audit::log(
        (int) $u['id'],
        'relatorio_csv_exportado',
        "CSV exportado: {$start} a {$end}; " . count($records) . ' registro(s).',
        $employeeId !== '' ? 'funcionario' : 'relatorio',
        $employeeId !== '' ? (int) $employeeId : null
    );

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'w');

    // BOM para facilitar a abertura de caracteres acentuados no Excel.
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Funcionário',
        'Data',
        'Horário',
        'Data/hora completa',
        'Tipo',
        'Método'
    ], ';');

    foreach ($records as $record) {
        $timestamp = strtotime($record['recorded_at']);

        fputcsv($output, [
            $record['name'] ?? '',
            date('d/m/Y', $timestamp),
            date('H:i:s', $timestamp),
            date('d/m/Y H:i:s', $timestamp),
            record_type_label((string) ($record['record_type'] ?? '')),
            $record['method'] ?? ''
        ], ';');
    }

    fclose($output);
    exit;
}

$totalRecords = count($records);

$employeeCount = count(array_unique(array_map(
    static fn($record) => (string) ($record['name'] ?? ''),
    $records
)));

$totalHours = TimeClockService::hours($allRecords);

// Atalhos de período, mantendo os demais filtros.
$rangeLink = static fn(string $from, string $to): string => '?' . http_build_query([
    'start' => $from,
    'end' => $to,
    'employee_id' => $employeeId,
    'type' => $type
]);

$quickRanges = [
    'Hoje' => [date('Y-m-d'), date('Y-m-d')],
    'Esta semana' => [date('Y-m-d', strtotime('monday this week')), date('Y-m-d')],
    'Este mês' => [date('Y-m-01'), date('Y-m-d')],
    'Mês passado' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
];

?>
<style>
    .report-type-filter {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 2px;
    }

    .report-type-filter .form-label {
        display: block;
        width: 100%;
        margin-bottom: 4px;
        text-align: center;
    }

    .report-type-select {
        display: block;
        width: 100%;
        max-width: 250px;
        min-height: 42px;
        height: 42px;
        margin: 0 auto;
        padding-top: 7px;
        padding-bottom: 7px;
        font-size: 1rem;
        line-height: 1.25;
        text-align: center !important;
        text-align-last: center !important;
    }

    .report-type-select option {
        text-align: center;
    }

    .table-clean th.text-center,
    .table-clean td.text-center {
        vertical-align: middle;
    }
</style>
<?php
page_start('Relatórios', $u);

?>

<div class="d-flex flex-column gap-3">

    <!-- FILTROS -->
    <div class="panel">
        <div class="panel-title">
            <h2>Filtros do relatório</h2>

            <div class="quick-ranges">
                <span>Período:</span>

                <?php foreach ($quickRanges as $label => [$from, $to]): ?>
                    <a
                        class="btn btn-sm <?= $from === $start && $to === $end ? 'btn-primary' : 'btn-outline-secondary' ?>"
                        href="<?= e($rangeLink($from, $to)) ?>"
                    >
                        <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <form method="get" class="row g-3">

            <div class="col-md-6 col-xl-3">
                <label class="form-label" for="start">Data inicial</label>
                <input
                    class="form-control"
                    type="date"
                    id="start"
                    name="start"
                    value="<?= e($start) ?>"
                    data-range-end="#end"
                    required
                >
            </div>

            <div class="col-md-6 col-xl-3">
                <label class="form-label" for="end">Data final</label>
                <input
                    class="form-control"
                    type="date"
                    id="end"
                    name="end"
                    value="<?= e($end) ?>"
                    min="<?= e($start) ?>"
                    required
                >
            </div>

            <div class="col-md-6 col-xl-3">
                <label class="form-label" for="employee_id">Funcionário</label>
                <select
                    class="form-select"
                    id="employee_id"
                    name="employee_id"
                >
                    <option value="">Todos os funcionários</option>

                    <?php foreach ($employees as $employee): ?>
                        <option
                            value="<?= (int) $employee['id'] ?>"
                            <?= (string) $employeeId === (string) $employee['id']
                                ? 'selected'
                                : '' ?>
                        >
                            <?= e($employee['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6 col-xl-3 report-type-filter">
                <label class="form-label" for="type">Tipo de marcação</label>
                <select class="form-select report-type-select" id="type" name="type">
                    <option value="">Todos os tipos</option>

                    <?php foreach ($types as $recordType): ?>
                        <option
                            value="<?= e($recordType) ?>"
                            <?= $type === $recordType ? 'selected' : '' ?>
                        >
                            <?= e(record_type_label($recordType)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">
                    Filtrar relatório
                </button>

                <button
                    type="submit"
                    name="pdf"
                    value="1"
                    class="btn btn-outline-secondary"
                >
                    <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
                    Baixar PDF
                </button>

                <button
                    type="submit"
                    name="csv"
                    value="1"
                    class="btn btn-outline-secondary"
                >
                    <i class="bi bi-download" aria-hidden="true"></i>
                    Exportar CSV
                </button>

                <a
                    href="/ponto/public/reports.php"
                    class="btn btn-outline-secondary"
                >
                    Limpar filtros
                </a>
            </div>

        </form>
    </div>

    <!-- INDICADORES -->
    <div class="row g-3">

        <div class="col-12 col-md-4">
            <div class="kpi">
                <div>
                    <div class="kpi-label">Total de marcações</div>
                    <div class="kpi-value">
                        <?= number_format($totalRecords, 0, ',', '.') ?>
                    </div>
                </div>
                <span class="kpi-icon" aria-hidden="true"><i class="bi bi-list-check"></i></span>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="kpi">
                <div>
                    <div class="kpi-label">Funcionários com registros</div>
                    <div class="kpi-value">
                        <?= number_format($employeeCount, 0, ',', '.') ?>
                    </div>
                </div>
                <span class="kpi-icon" aria-hidden="true"><i class="bi bi-people-fill"></i></span>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="kpi">
                <div>
                    <div class="kpi-label">Horas contabilizadas</div>
                    <div class="kpi-value">
                        <?= e((string) $totalHours) ?>
                    </div>
                </div>
                <span class="kpi-icon" aria-hidden="true"><i class="bi bi-clock-history"></i></span>
            </div>
        </div>

    </div>

    <!-- TABELA -->
    <div class="panel">

        <div class="panel-title">
            <div>
                <h2>Registros de ponto</h2>
                <p>
                    Período: <?= date('d/m/Y', strtotime($start)) ?>
                    a <?= date('d/m/Y', strtotime($end)) ?>
                </p>
            </div>

            <span class="badge rounded-pill text-bg-light">
                <?= number_format($totalRecords, 0, ',', '.') ?>
                registro(s)
            </span>
        </div>

        <div class="table-scroll">
            <table class="table table-clean align-middle">

                <thead>
                    <tr>
                        <th>Funcionário</th>
                        <th>Data</th>
                        <th>Horário</th>
                        <th class="text-center">Tipo</th>
                        <th>Método</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($records as $record): ?>
                        <?php $timestamp = strtotime($record['recorded_at']); ?>

                        <tr>
                            <td class="person-name">
                                <?= e($record['name'] ?? 'Funcionário não identificado') ?>
                            </td>

                            <td class="time">
                                <?= date('d/m/Y', $timestamp) ?>
                            </td>

                            <td class="time">
                                <?= date('H:i:s', $timestamp) ?>
                            </td>

                            <td class="text-center">
                                <?= badge($record['record_type']) ?>
                            </td>

                            <td class="text-secondary">
                                <?= e(ucfirst((string) ($record['method'] ?? ''))) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (!$records): ?>
                        <tr>
                            <td colspan="5">
                                <?= empty_state('Nenhum registro encontrado', 'Ajuste o período ou os filtros selecionados.', 'bi-search') ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>

            </table>
        </div>

        <small class="text-secondary d-block mt-2">
            As exportações PDF e CSV respeitam os filtros selecionados.
        </small>

    </div>

</div>

<?php page_end($u); ?>