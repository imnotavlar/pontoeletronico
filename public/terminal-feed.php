<?php

require dirname(__DIR__) . '/config/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$after = (int) ($_GET['after'] ?? 0);

$db = \App\Database::pdo();

$readerOnline = \App\services\TimeClockService::readerOnline();

/*
 * Primeira consulta do terminal.
 *
 * Quando after = 0, queremos somente o ÚLTIMO
 * evento existente no banco.
 *
 * Assim, o terminal ignora todo o histórico.
 */
if ($after === 0) {

    $q = $db->query(
        "SELECT
            id,
            event_type,
            employee_name,
            record_type,
            message,
            created_at
         FROM terminal_events
         ORDER BY id DESC
         LIMIT 1"
    );

} else {

    /*
     * Consultas normais.
     *
     * Busca somente eventos criados depois
     * do último evento conhecido pelo terminal.
     */
    $q = $db->prepare(
        "SELECT
            id,
            event_type,
            employee_name,
            record_type,
            message,
            created_at
         FROM terminal_events
         WHERE id > ?
         ORDER BY id ASC
         LIMIT 1"
    );

    $q->execute([$after]);
}

$row = $q->fetch();

/*
 * Nenhum evento encontrado.
 */
if (!$row) {

    echo json_encode(
        [
            'event' => null,
            'id' => $after,
            'reader_online' => $readerOnline
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}


/*
 * Retorna o evento encontrado.
 */
echo json_encode(
    [
        'event' => [
            'type' => $row['event_type'],
            'employee' => $row['employee_name'],
            'record_type' => $row['record_type'],
            'message' => $row['message'],
            'time' => date(
                'H:i:s',
                strtotime($row['created_at'])
            )
        ],
        'id' => (int) $row['id'],
        'reader_online' => $readerOnline
    ],
    JSON_UNESCAPED_UNICODE
);