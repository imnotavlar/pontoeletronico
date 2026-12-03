<?php

require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/app/views.php';

use App\Database;
use App\middleware\Auth;

$u = Auth::admin();

$logs = Database::pdo()->query(
    'SELECT a.*, u.name
     FROM audit_logs a
     LEFT JOIN users u ON u.id = a.user_id
     ORDER BY a.created_at DESC
     LIMIT 200'
)->fetchAll();

page_start('Logs de segurança', $u);

?>

<style>
    /* A tabela deve caber no painel, sem criar rolagem horizontal. */
    .security-logs-wrap {
        display: block !important;
        width: 100% !important;
        max-width: 100% !important;
        min-width: 0 !important;
        overflow-x: hidden !important;
    }

    .security-logs-table {
        display: table !important;
        width: 100% !important;
        max-width: 100% !important;
        min-width: 0 !important;
        table-layout: fixed !important;
        border-collapse: collapse;
    }

    .security-logs-table th,
    .security-logs-table td {
        box-sizing: border-box;
        min-width: 0 !important;
        max-width: 0;
        padding: 0.65rem 0.45rem;
        white-space: normal !important;
        overflow-wrap: anywhere !important;
        word-break: break-word;
        vertical-align: middle;
    }

    .security-logs-table .time {
        white-space: normal !important;
        overflow-wrap: anywhere !important;
        word-break: break-all;
    }

    @media (max-width: 900px) {
        .security-logs-table {
            font-size: 0.78rem;
        }

        .security-logs-table th,
        .security-logs-table td {
            padding: 0.45rem 0.3rem;
        }
    }
</style>

<div class="panel">

    <div class="panel-title">
        <div>
            <h2>Eventos recentes</h2>
            <p>
                Eventos de segurança e operações administrativas recentes.
                Segredos não são registrados.
            </p>
        </div>
    </div>

    <div class="filter-bar">
        <div class="search-field">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input
                class="form-control"
                type="search"
                placeholder="Buscar por ação, descrição, usuário ou IP"
                aria-label="Buscar nos logs"
                data-table-search="#logs-body"
            >
        </div>
    </div>

    <div class="table-scroll security-logs-wrap">
        <table class="table table-clean align-middle security-logs-table">
            <colgroup>
                <col style="width: 17%">
                <col style="width: 16%">
                <col style="width: 27%">
                <col style="width: 12%">
                <col style="width: 15%">
                <col style="width: 13%">
            </colgroup>

            <thead>
                <tr>
                    <th>Quando</th>
                    <th>Ação</th>
                    <th>Descrição</th>
                    <th>Usuário</th>
                    <th>Alvo</th>
                    <th>IP</th>
                </tr>
            </thead>

            <tbody id="logs-body">
                <?php foreach ($logs as $x): ?>
                    <tr data-row>
                        <td class="time">
                            <?= date(
                                'd/m/Y H:i:s',
                                strtotime($x['created_at'])
                            ) ?>
                        </td>

                        <td>
                            <?= e(ucfirst(str_replace('_', ' ', $x['action']))) ?>
                        </td>

                        <td>
                            <?= e($x['description']) ?>
                        </td>

                        <td>
                            <?= e($x['name'] ?? 'Sistema') ?>
                        </td>

                        <td>
                            <?php if (!empty($x['target_type']) && !empty($x['target_id'])): ?>
                                <?= e(ucfirst($x['target_type'])) ?> #<?= (int) $x['target_id'] ?>
                            <?php else: ?>
                                <span class="text-secondary">—</span>
                            <?php endif; ?>
                        </td>

                        <td class="time">
                            <?= e($x['ip_address']) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$logs): ?>
                    <tr>
                        <td colspan="6">
                            <?= empty_state('Nenhum registro de log encontrado.', '', 'bi-shield-check') ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>

        </table>

        <div data-table-empty="#logs-body" hidden>
            <?= empty_state('Nenhum evento encontrado', 'Ajuste o termo da busca.', 'bi-search') ?>
        </div>
    </div>

    <small class="text-secondary d-block mt-2">
        Exibindo até 200 eventos recentes. Os eventos técnicos do terminal são consultados separadamente.
    </small>

</div>

<?php page_end($u); ?>