<?php
require dirname(__DIR__) . '/config/bootstrap.php';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#4b2e22">
    <title>Terminal de Ponto | Lidy Modas</title>

    <link rel="stylesheet" href="/ponto/public/assets/css/app.css">

</head>

<body class="terminal">

<main id="box">

    <!-- TELA DE ESPERA -->
    <section class="screen waiting" id="waiting" aria-live="polite">
        <div class="brand">
            <img src="/ponto/public/assets/images/logo.png"
                 alt="Lidy Modas" class="terminal-logo">
        </div>

        <div class="finger" aria-hidden="true">
            <svg viewBox="0 0 64 64" fill="none"
                 stroke="currentColor" stroke-width="3"
                 stroke-linecap="round">
                <path d="M32 9c-12 0-20 9-20 21v5"/>
                <path d="M32 16c-8 0-13 6-13 14v8"/>
                <path d="M32 23c-4 0-7 3-7 8v8"/>
                <path d="M39 29v10c0 9-3 15-7 19"/>
                <path d="M46 27v12c0 7-2 13-5 18"/>
                <path d="M18 43c1 7 4 12 8 16"/>
                <path d="M11 41c1 8 4 14 9 19"/>
                <path d="M53 35c0 7-1 13-4 18"/>
            </svg>
        </div>

        <h1>Terminal de ponto</h1>
        <h2>Coloque o dedo no leitor para registrar seu ponto.</h2>

        <div class="clock" id="clock">00:00:00</div>
        <p id="date"></p>

        <div class="hint">
            <span class="status-dot" id="connection-dot"></span>
            <span id="connection-status">Conectando ao leitor...</span>
        </div>
    </section>

    <!-- TELA DE SUCESSO -->
    <section class="screen result" id="result" aria-live="assertive">
        <div class="brand">
            <img src="/ponto/public/assets/images/logo.png"
                 alt="Lidy Modas" class="terminal-logo">
        </div>

        <div class="finger" aria-hidden="true">✓</div>
        <h1>Ponto registrado!</h1>
        <h2 id="name"></h2>
        <p id="type"></p>

        <div class="clock" id="result-time"></div>
        <p class="return-note">Seu registro foi recebido pelo sistema.</p>

        <div class="progress-track">
            <div class="progress-bar" id="success-progress"></div>
        </div>
    </section>

    <!-- TELA DE ERRO -->
    <section class="screen error-result" id="error-result" aria-live="assertive">
        <div class="brand">
            <img src="/ponto/public/assets/images/logo.png"
                 alt="Lidy Modas" class="terminal-logo">
        </div>

        <div class="finger" aria-hidden="true">✕</div>
        <h1>Ponto não registrado</h1>
        <h2 id="error-message"></h2>

        <div class="clock" id="error-time"></div>
        <p class="return-note">Verifique a mensagem e tente novamente.</p>

        <div class="progress-track">
            <div class="progress-bar" id="error-progress"></div>
        </div>
    </section>

</main>

<script>
'use strict';

const FEED_URL = '/ponto/public/terminal-feed.php';
const POLL_INTERVAL = 2500;
const SCREEN_DURATION = 5000;

let seen = null;
let polling = false;
let screenTimeout = null;

const waiting = document.getElementById('waiting');
const result = document.getElementById('result');
const errorResult = document.getElementById('error-result');

const clock = document.getElementById('clock');
const date = document.getElementById('date');

const nameElement = document.getElementById('name');
const typeElement = document.getElementById('type');
const resultTime = document.getElementById('result-time');

const errorMessage = document.getElementById('error-message');
const errorTime = document.getElementById('error-time');

const connectionDot = document.getElementById('connection-dot');
const connectionStatus = document.getElementById('connection-status');

function setConnection(online, readerOnline) {
    connectionDot.classList.toggle('offline', !online || !readerOnline);

    if (!online) {
        connectionStatus.textContent = 'Reconectando ao sistema...';
    } else {
        connectionStatus.textContent = readerOnline
            ? 'Leitor conectado · Aguardando digital'
            : 'Leitor desconectado · Verifique o ESP32';
    }
}

function showScreen(screen) {
    if (screenTimeout) {
        clearTimeout(screenTimeout);
        screenTimeout = null;
    }

    waiting.style.display = 'none';
    result.style.display = 'none';
    errorResult.style.display = 'none';

    screen.style.display = 'block';
}

function showWaiting() {
    showScreen(waiting);
}

function scheduleWaiting() {
    if (screenTimeout) {
        clearTimeout(screenTimeout);
    }

    screenTimeout = setTimeout(showWaiting, SCREEN_DURATION);
}

function currentTime() {
    return new Date().toLocaleTimeString('pt-BR');
}

function formatType(value) {
    const labels = {
        entrada: 'Entrada',
        saida_intervalo: 'Saída para intervalo',
        retorno_intervalo: 'Retorno do intervalo',
        saida: 'Saída'
    };

    return labels[value] || value.replace(/_/g, ' ');
}

function restartProgress(id) {
    const bar = document.getElementById(id);
    bar.style.animation = 'none';
    void bar.offsetWidth;
    bar.style.animation = '';
}

function showSuccess(event) {
    nameElement.textContent = event.employee || 'Funcionário';
    typeElement.textContent = formatType(
        event.record_type || event.type || ''
    );
    resultTime.textContent = event.time || currentTime();

    showScreen(result);
    restartProgress('success-progress');
    scheduleWaiting();
}

function showError(event) {
    errorMessage.textContent =
        event.message || 'Digital não cadastrada ou não reconhecida.';

    errorTime.textContent = event.time || currentTime();

    showScreen(errorResult);
    restartProgress('error-progress');
    scheduleWaiting();
}

async function fetchFeed(after) {
    const response = await fetch(
        `${FEED_URL}?after=${encodeURIComponent(after)}&_=${Date.now()}`,
        {
            cache: 'no-store',
            headers: { 'Accept': 'application/json' }
        }
    );

    if (!response.ok) {
        throw new Error(`Erro HTTP ${response.status}`);
    }

    return response.json();
}

async function poll() {
    if (polling) {
        return;
    }

    polling = true;

    try {
        const data = await fetchFeed(seen === null ? 0 : seen);
        setConnection(true, data.reader_online !== false);

        // Ao abrir, ignora eventos antigos.
        if (seen === null) {
            seen = data.event && data.id != null
                ? Number(data.id)
                : 0;
            return;
        }

        if (!data.event || data.id == null) {
            return;
        }

        const eventId = Number(data.id);

        if (!Number.isFinite(eventId) || eventId <= seen) {
            return;
        }

        seen = eventId;

        const eventType = String(data.event.type || '')
            .trim()
            .toLowerCase();

        if (eventType === 'success') {
            showSuccess(data.event);
        } else if (eventType === 'error') {
            showError(data.event);
        } else {
            console.warn('Tipo de evento desconhecido:', data);
        }
    } catch (error) {
        setConnection(false, false);
        console.error('Erro ao consultar terminal:', error);
    } finally {
        polling = false;
    }
}

function tick() {
    const now = new Date();

    clock.textContent = now.toLocaleTimeString('pt-BR');

    date.textContent = now.toLocaleDateString('pt-BR', {
        weekday: 'long',
        day: '2-digit',
        month: 'long',
        year: 'numeric'
    });
}

tick();
setInterval(tick, 1000);

showWaiting();
poll();
setInterval(poll, POLL_INTERVAL);
</script>

</body>
</html>