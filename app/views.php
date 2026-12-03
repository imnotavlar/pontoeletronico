/* Identidade visual Lidy Modas: marrom-escuro, dourado e creme claro */
:root {
    --brown-900: #2b1a14;
    --brown-700: #4b2e22;
    --brown-600: #634332;
    --brown-500: #6f4b36;
    --gold-700: #8a6220;
    --gold-500: #c9932e;
    --gold-300: #e4c477;
    --gold-100: #f4e7c8;
    --cream: #fbf8f1;
    --cream-deep: #f3ead8;
    --surface: #fffdf8;
    --border: #e7dcc7;
    --muted: #6f5f54;
    --green: #1f7a4d;
    --red: #b83a33;
    --shadow-sm: 0 3px 12px rgba(43, 26, 20, .05);
    --radius: 14px;
    --sidebar-width: 244px;

    --bs-body-bg: var(--cream);
    --bs-body-color: var(--brown-900);
    --bs-border-color: var(--border);
    --bs-secondary-color: var(--muted);
    --bs-link-color-rgb: 111, 75, 54;
    --bs-link-hover-color-rgb: 75, 46, 34;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
}

:focus-visible {
    outline: 2px solid var(--gold-500);
    outline-offset: 2px;
}

.skip-link {
    position: fixed;
    top: 8px;
    left: 8px;
    z-index: 2000;
    padding: 8px 14px;
    border-radius: 8px;
    background: var(--surface);
    color: var(--brown-900);
    transform: translateY(-200%);
}

.skip-link:focus {
    transform: none;
}

/* Componentes do Bootstrap na identidade da marca */
.btn-primary {
    --bs-btn-color: #fff;
    --bs-btn-bg: var(--brown-700);
    --bs-btn-border-color: var(--brown-700);
    --bs-btn-hover-color: #fff;
    --bs-btn-hover-bg: var(--brown-600);
    --bs-btn-hover-border-color: var(--brown-600);
    --bs-btn-active-color: #fff;
    --bs-btn-active-bg: var(--brown-900);
    --bs-btn-active-border-color: var(--brown-900);
    --bs-btn-disabled-bg: var(--brown-600);
    --bs-btn-disabled-border-color: var(--brown-600);
    --bs-btn-focus-shadow-rgb: 201, 147, 46;
}

.btn-outline-primary {
    --bs-btn-color: var(--brown-900);
    --bs-btn-border-color: var(--gold-500);
    --bs-btn-hover-color: var(--brown-900);
    --bs-btn-hover-bg: var(--gold-100);
    --bs-btn-hover-border-color: var(--gold-700);
    --bs-btn-active-color: var(--brown-900);
    --bs-btn-active-bg: var(--gold-100);
    --bs-btn-active-border-color: var(--gold-700);
    --bs-btn-focus-shadow-rgb: 201, 147, 46;
}

.btn-outline-secondary {
    --bs-btn-color: var(--brown-700);
    --bs-btn-border-color: #cdbf9f;
    --bs-btn-hover-color: var(--brown-900);
    --bs-btn-hover-bg: var(--gold-100);
    --bs-btn-hover-border-color: var(--gold-500);
    --bs-btn-active-color: var(--brown-900);
    --bs-btn-active-bg: var(--gold-100);
    --bs-btn-active-border-color: var(--gold-500);
    --bs-btn-focus-shadow-rgb: 201, 147, 46;
}

.btn.is-loading::after {
    content: "";
    display: inline-block;
    width: .85em;
    height: .85em;
    margin-left: .5em;
    border: 2px solid currentColor;
    border-right-color: transparent;
    border-radius: 50%;
    vertical-align: -.1em;
    animation: spin .7s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

.form-control,
.form-select {
    color: var(--brown-900);
    background-color: #fffefa;
    border-color: #dccfb6;
}

.form-control:focus,
.form-select:focus {
    border-color: var(--gold-500);
    box-shadow: 0 0 0 .2rem rgba(201, 147, 46, .18);
}

.form-control::placeholder {
    color: #8d7f73;
}

.form-label {
    margin-bottom: 6px;
    color: var(--brown-700);
    font-size: .85rem;
    font-weight: 600;
}

.form-check-input:checked {
    background-color: var(--brown-700);
    border-color: var(--brown-700);
}

.card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    box-shadow: var(--shadow-sm);
}

.alert {
    display: flex;
    align-items: center;
    gap: .6rem;
    border-radius: 10px;
}

.alert .btn-close {
    padding: .95rem 1rem;
}

.badge.text-bg-light {
    border: 1px solid var(--border);
    color: var(--brown-700) !important;
    background: var(--cream-deep) !important;
}

.modal-content {
    border: 1px solid var(--border);
    border-radius: var(--radius);
    background: var(--surface);
}

.modal-footer {
    border-top: 0;
    padding-top: 0;
}

/* Estrutura da aplicação */
.app-shell {
    min-height: 100vh;
}

.sidebar {
    --bs-offcanvas-width: 270px;
    border-right: 0 !important;
}

.sidebar:focus-visible {
    outline: 0;
}

.sidebar-inner {
    display: flex;
    flex-direction: column;
    height: 100%;
    padding: 16px 12px 12px;
    overflow-y: hidden;
    background: var(--brown-900);
    color: #f8eee0;
}

/* Compacta apenas o menu administrativo para manter todos os itens visíveis. */
.sidebar:has(.nav-item-link[href*="employees.php"]) .sidebar-top {
    margin-bottom: 12px;
}

.sidebar:has(.nav-item-link[href*="employees.php"]) .nav-label {
    padding-top: 10px;
    padding-bottom: 4px;
}

.sidebar:has(.nav-item-link[href*="employees.php"]) .nav-item-link {
    min-height: 38px;
    padding-top: 7px;
    padding-bottom: 7px;
}

.sidebar:has(.nav-item-link[href*="employees.php"]) .sidebar-user {
    margin-top: 10px;
}

/* Em telas pequenas, preserva a rolagem do menu recolhível. */
@media (max-width: 991.98px) {
    .sidebar-inner {
        overflow-y: auto;
    }
}

.sidebar-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 18px;
    padding: 4px 8px;
}

.sidebar-brand {
    display: block;
    width: 112px;
}

.brand-logo {
    display: block;
    width: 100%;
    height: auto;
}

.sidebar-nav {
    flex: 1;
}

.nav-label {
    display: block;
    padding: 14px 10px 6px;
    color: var(--gold-300);
    font-size: .7rem;
    font-weight: 600;
    letter-spacing: .08em;
    text-transform: uppercase;
}

.nav-item-link {
    display: flex;
    align-items: center;
    gap: 11px;
    min-height: 42px;
    margin: 2px 0;
    padding: 9px 10px;
    border-radius: 8px;
    color: #f8eee0;
    font-size: .94rem;
    text-decoration: none;
}

.nav-item-link .bi {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 18px;
    width: 18px;
    height: 18px;
    color: var(--gold-300);
    font-size: 1.05rem;
    line-height: 1;
    vertical-align: middle;
}

/* Compensa o alinhamento óptico do desenho deste ícone do Bootstrap Icons. */
.nav-item-link .bi-file-earmark-bar-graph {
    transform: translateY(1px);
}

.nav-item-link:hover {
    background: var(--brown-700);
    color: #fff;
}

.nav-item-link[aria-current="page"] {
    background: var(--gold-100);
    color: var(--brown-900);
    font-weight: 600;
}

.nav-item-link[aria-current="page"] .bi {
    color: var(--brown-700);
}

.sidebar-user {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 16px;
    padding: 12px 6px 2px;
    border-top: 1px solid rgba(228, 196, 119, .25);
}

.sidebar-user .avatar {
    background: var(--gold-100);
    color: var(--brown-900);
}

.sidebar-user-info {
    flex: 1;
    min-width: 0;
    line-height: 1.25;
}

.sidebar-user-info strong,
.sidebar-user-info span {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.sidebar-user-info strong {
    font-size: .86rem;
    font-weight: 600;
}

.sidebar-user-info span {
    color: var(--gold-300);
    font-size: .75rem;
}

.sidebar-logout {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border-radius: 8px;
    color: #f8eee0;
    font-size: 1.15rem;
}

.sidebar-logout:hover {
    background: var(--brown-700);
    color: #fff;
}

.content {
    min-width: 0;
    padding: 24px 28px 40px;
}

.page-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 20px;
}

.page-header h1 {
    margin: 0;
    font-size: 1.5rem;
    font-weight: 700;
}

.menu-toggle {
    display: grid;
    place-items: center;
    width: 42px;
    height: 42px;
    padding: 0;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface);
    color: var(--brown-900);
    font-size: 1.4rem;
}

@media (min-width: 992px) {
    .sidebar {
        position: fixed;
        top: 0;
        bottom: 0;
        left: 0;
        width: var(--sidebar-width);
        z-index: 1040;
    }

    .content {
        margin-left: var(--sidebar-width);
    }
}

@media (max-width: 991.98px) {
    .content {
        padding: 0 16px 32px;
    }

    .page-header {
        position: sticky;
        top: 0;
        z-index: 1020;
        margin: 0 -16px 16px;
        padding: 10px 16px;
        background: var(--cream);
        border-bottom: 1px solid var(--border);
    }

    .page-header h1 {
        font-size: 1.2rem;
    }
}

/* Blocos reutilizados pelas páginas */
.page-intro {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
}

.page-intro h2 {
    margin: 0 0 4px;
    font-size: clamp(1.25rem, 2.5vw, 1.55rem);
    font-weight: 700;
}

.page-intro p {
    margin: 0;
    color: var(--muted);
}

.date-chip {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 12px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface);
    font-size: .9rem;
    white-space: nowrap;
}

.reader-chip {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 12px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface);
    font-size: .85rem;
    font-weight: 600;
    white-space: nowrap;
}

.reader-chip.is-online {
    color: var(--green);
}

.reader-chip.is-offline {
    color: var(--red);
}

.kpi {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    height: 100%;
    padding: 18px;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    background: var(--surface);
    box-shadow: var(--shadow-sm);
    color: inherit;
    text-decoration: none;
}

a.kpi:hover {
    border-color: var(--gold-500);
}

.kpi-label {
    margin-bottom: 8px;
    color: var(--muted);
    font-size: .85rem;
}

.kpi-value {
    font-size: 1.75rem;
    font-weight: 700;
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
}

.kpi-note {
    margin-top: 6px;
    color: var(--muted);
    font-size: .78rem;
}

.kpi-icon {
    display: grid;
    flex: 0 0 auto;
    place-items: center;
    width: 40px;
    height: 40px;
    border-radius: 11px;
    background: var(--cream-deep);
    color: var(--brown-700);
    font-size: 1.1rem;
}

.panel {
    padding: 20px;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    background: var(--surface);
    box-shadow: var(--shadow-sm);
}

.panel-title {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 14px;
}

.panel-title h3,
.panel-title h2 {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
}

.panel-title p {
    margin: 3px 0 0;
    color: var(--muted);
    font-size: .84rem;
}

.kpi > .d-flex {
    width: 100%;
}

.panel-heading {
    margin: 0 0 14px;
    font-size: 1.05rem;
    font-weight: 700;
}

.empty-cell {
    padding: 28px 12px;
    color: var(--muted);
    text-align: center;
}

.form-soft {
    padding: 16px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: var(--cream);
}

.filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 14px;
}

.filter-bar .search-field {
    position: relative;
    flex: 1 1 220px;
}

.search-field .bi {
    position: absolute;
    top: 50%;
    left: 12px;
    color: var(--muted);
    transform: translateY(-50%);
}

.search-field .form-control {
    padding-left: 36px;
}

.filter-bar .form-select {
    flex: 0 1 180px;
    width: auto;
}

.quick-ranges {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}

.quick-ranges span {
    margin-right: 4px;
    color: var(--muted);
    font-size: .85rem;
}

.day-list {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 14px;
    padding-top: 8px;
}

.day-list label {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: .87rem;
}

.info-list {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 16px;
    margin: 0;
}

.info-list dt {
    margin-bottom: 2px;
    color: var(--muted);
    font-size: .82rem;
    font-weight: 400;
}

.info-list dd {
    margin: 0;
    font-weight: 600;
    overflow-wrap: anywhere;
}

/* Tabelas */
.table-clean {
    --bs-table-bg: transparent;
    --bs-table-color: var(--brown-900);
    --bs-table-border-color: var(--border);
    margin-bottom: 0;
}

.table-clean thead th {
    color: var(--muted);
    background: var(--surface);
    font-size: .75rem;
    font-weight: 700;
    letter-spacing: .03em;
    text-transform: uppercase;
    white-space: nowrap;
}

.table-clean td {
    vertical-align: middle;
}

.table-clean tbody tr:hover > * {
    --bs-table-bg: #fbf3e3;
}

.table-clean .time {
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.table-scroll {
    max-height: 60vh;
    overflow: auto;
    border: 1px solid var(--border);
    border-radius: 10px;
}

.table-scroll thead th {
    position: sticky;
    top: 0;
    z-index: 2;
    background: var(--cream-deep);
    color: var(--brown-700);
    box-shadow: 0 1px 0 var(--border);
}

.table-scroll tbody tr:last-child td {
    border-bottom: 0;
}

.table-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    padding: 28px 12px;
    color: var(--muted);
    text-align: center;
}

.empty-state .bi {
    margin-bottom: 4px;
    font-size: 1.6rem;
}

.empty-state strong {
    color: var(--brown-700);
}

.empty-state span {
    font-size: .88rem;
}

.person {
    display: flex;
    align-items: center;
    gap: 10px;
}

.avatar {
    display: grid;
    flex: 0 0 auto;
    place-items: center;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: var(--cream-deep);
    color: var(--brown-500);
    font-size: .8rem;
    font-weight: 700;
}

.person-name {
    font-weight: 600;
}

.person-meta {
    color: var(--muted);
    font-size: .8rem;
    overflow-wrap: anywhere;
}

.balance-positive {
    color: var(--green);
}

.balance-negative {
    color: var(--red);
}

.balance {
    font-weight: 700;
    white-space: nowrap;
}

.live-note {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: var(--muted);
    font-size: .8rem;
}

.live-note::before {
    content: "";
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--green);
}

/* Linhas de resumo */
.summary-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 9px 0;
    border-bottom: 1px solid var(--border);
}

.summary-row:last-child {
    border-bottom: 0;
}

.summary-row strong {
    font-variant-numeric: tabular-nums;
}

/* Jornada do dia do funcionário */
.day-track {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 10px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.day-step {
    padding: 12px;
    border: 1px dashed #cdbf9f;
    border-radius: 12px;
    color: var(--muted);
}

.day-step-label {
    display: block;
    font-size: .8rem;
}

.day-step-time {
    display: block;
    margin-top: 2px;
    font-size: 1.25rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.day-step.is-done {
    border: 1px solid #bfe0cc;
    background: #eef8f2;
    color: var(--green);
}

.day-step.is-next {
    border: 1px solid var(--gold-500);
    background: var(--gold-100);
    color: var(--brown-900);
}

@media (max-width: 575.98px) {
    .day-track {
        grid-template-columns: repeat(2, 1fr);
    }
}

.shortcut {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 10px;
    padding: 12px 14px;
    border: 1px solid var(--border);
    border-radius: 11px;
    color: inherit;
    text-decoration: none;
}

.shortcut:hover {
    border-color: var(--gold-500);
    background: var(--cream);
}

.shortcut small {
    display: block;
    color: var(--muted);
}

/* Abas */
.tabs-pill {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin: 22px 0 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--border);
}

.tabs-pill .nav-link {
    padding: 9px 14px;
    border-radius: 9px;
    color: var(--brown-500);
    font-size: .9rem;
    font-weight: 600;
}

.tabs-pill .nav-link:hover {
    background: var(--cream-deep);
    color: var(--brown-900);
}

.tabs-pill .nav-link.active {
    background: var(--brown-700);
    color: #fff;
}

/* Página de login */
.auth-main {
    position: relative;
    display: grid;
    place-items: center;
    min-height: 100vh;
    overflow: hidden;
    background:
        radial-gradient(circle at 12% 18%, rgba(228, 196, 119, .18), transparent 30%),
        radial-gradient(circle at 88% 82%, rgba(197, 164, 119, .22), transparent 32%),
        linear-gradient(135deg, #241914 0%, #463025 38%, #72543d 72%, #a8875f 100%);
}

.login-page {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    padding: 24px 16px;
}

.login-layout {
    display: grid;
    grid-template-columns: .9fr 1.1fr;
    width: 100%;
    max-width: 900px;
    min-height: 500px;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: 22px;
    background: var(--surface);
    box-shadow: 0 18px 55px rgba(75, 46, 34, .1);
}

.login-brand {
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: center;
    padding: 38px 32px;
    overflow: hidden;
    background: var(--brown-900);
    color: #fffdf9;
}

.login-brand::after {
    content: "";
    position: absolute;
    right: -120px;
    bottom: -100px;
    width: 260px;
    height: 260px;
    border: 1px solid rgba(201, 147, 46, .35);
    border-radius: 50%;
    box-shadow:
        0 0 0 25px rgba(201, 147, 46, .05),
        0 0 0 55px rgba(201, 147, 46, .04);
    pointer-events: none;
}

.login-logo {
    display: block;
    width: 150px;
    max-width: 100%;
    height: auto;
    margin-bottom: 28px;
}

.brand-title {
    margin: 0 0 14px;
    color: #fffdf9;
    font-family: Georgia, "Times New Roman", serif;
    font-size: clamp(28px, 3.5vw, 36px);
    line-height: 1.2;
}

.brand-title span {
    color: var(--gold-300);
}

.brand-description {
    max-width: 290px;
    margin: 0;
    color: #e5d8ce;
    font-size: 14px;
    line-height: 1.8;
}

.login-form-area {
    display: flex;
    flex-direction: column;
    justify-content: center;
    padding: 44px clamp(24px, 5vw, 54px);
}

.login-heading {
    margin: 0 0 8px;
    color: var(--brown-700);
    font-size: 26px;
    font-weight: 700;
    letter-spacing: -.5px;
}

.login-subheading {
    margin-bottom: 26px;
    color: var(--muted);
    font-size: 14px;
    line-height: 1.7;
}

.login-form .form-control {
    min-height: 48px;
    border-radius: 10px;
    padding: 12px 14px;
}

.login-submit {
    min-height: 49px;
    margin-top: 8px;
    border-radius: 10px;
    font-weight: 700;
}

/* Botão para mostrar ou ocultar a senha */
.password-wrapper {
    position: relative;
}

.password-wrapper .form-control {
    padding-right: 48px;
}

.toggle-password {
    position: absolute;
    top: 50%;
    right: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--muted);
    font-size: 1.1rem;
    transform: translateY(-50%);
}

.toggle-password:hover {
    color: var(--gold-700);
}

@media (max-width: 700px) {
    .login-layout {
        grid-template-columns: 1fr;
        max-width: 440px;
        min-height: 0;
        border-radius: 18px;
    }

    .login-brand {
        padding: 24px;
    }

    .login-logo {
        width: 110px;
        margin-bottom: 14px;
    }

    .brand-title {
        margin-bottom: 0;
        font-size: 24px;
    }

    .brand-description {
        display: none;
    }

    .login-form-area {
        padding: 28px 24px;
    }
}

/* Respeita a preferência por movimento reduzido */
@media (prefers-reduced-motion: reduce) {
    .btn.is-loading::after {
        animation-duration: 2s;
    }

    .modal.fade .modal-dialog,
    .offcanvas-lg {
        transition: none;
    }
}

/* Identidade visual e estilos da tela do terminal biométrico */
body.terminal {
    --brown: #4b2e22;
    --brown-light: #684634;
    --gold: #c9932e;
    --white: #fffdf9;
    --border: #ead9bd;
    --muted: #82756b;
    --green: #218653;
    --red: #c43d36;
    margin: 0;
    min-height: 100vh;
    padding: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--brown);
    font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    background: radial-gradient(ellipse at top left, #f2dfbd 0, transparent 42%), radial-gradient(ellipse at bottom right, #ead6b8 0, transparent 40%), var(--cream);
}
#box {
    position: relative;
    width: min(100%, 850px);
    min-height: 570px;
    padding: clamp(28px, 6vw, 64px);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    text-align: center;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 30px;
    box-shadow: 0 24px 70px rgba(75, 46, 34, .12);
}
#box::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 7px;
    background: linear-gradient(90deg, var(--brown), var(--gold));
}
.screen { width: 100%; animation: terminal-appear .35s ease both; }
.brand { margin-bottom: 30px; display: flex; align-items: center; justify-content: center; }
.terminal-logo { display: block; width: 144px; height: 144px; object-fit: contain; }
.finger { width: 116px; height: 116px; margin: 0 auto 28px; display: flex; align-items: center; justify-content: center; color: var(--brown); background: #f6ead5; border: 1px solid var(--border); border-radius: 32px; font-size: 3.7rem; }
.finger svg { width: 58px; height: 58px; }
body.terminal h1 { margin: 0 0 14px; color: var(--brown); font-size: clamp(1.55rem, 4vw, 2.4rem); font-weight: 850; letter-spacing: -.045em; }
body.terminal h2 { margin: 0; color: var(--muted); font-size: clamp(1rem, 2.6vw, 1.3rem); font-weight: 500; line-height: 1.6; overflow-wrap: anywhere; }
.clock { margin-top: 28px; color: var(--brown); font-size: clamp(2.8rem, 8vw, 5rem); font-weight: 750; letter-spacing: -.06em; font-variant-numeric: tabular-nums; line-height: 1.1; }
#date { margin: 12px 0 0; color: var(--muted); font-size: 1rem; text-transform: capitalize; }
.hint { margin: 34px 0 0; display: inline-flex; align-items: center; justify-content: center; gap: 10px; color: var(--brown-light); font-size: .95rem; }
.status-dot { width: 10px; height: 10px; flex: 0 0 10px; background: var(--green); border-radius: 50%; box-shadow: 0 0 0 5px rgba(33, 134, 83, .1); }
.status-dot.offline { background: var(--red); box-shadow: 0 0 0 5px rgba(196, 61, 54, .1); }
.result .finger { color: var(--green); background: #e5f5eb; border-color: #c5e8d1; font-size: 4rem; font-weight: 800; }
.error-result .finger { color: var(--red); background: #fff0ee; border-color: #f2cfca; font-size: 4rem; font-weight: 800; }
body.terminal .result h1 { color: var(--green); }
body.terminal .error-result h1 { color: var(--red); }
#type { width: fit-content; max-width: 100%; margin: 20px auto 0; padding: 9px 18px; color: var(--brown); background: #f6ead5; border: 1px solid var(--border); border-radius: 999px; font-size: .95rem; font-weight: 750; text-transform: capitalize; }
.result .clock, .error-result .clock { margin-top: 22px; font-size: clamp(2rem, 6vw, 3.5rem); }
.return-note { margin: 30px 0 0; color: var(--muted); font-size: .88rem; }
.progress-track { width: min(240px, 80%); height: 4px; margin: 16px auto 0; overflow: hidden; background: #eee4d5; border-radius: 10px; }
.progress-bar { width: 100%; height: 100%; background: var(--gold); transform-origin: left; animation: terminal-countdown 5s linear forwards; }
.waiting, .result, .error-result { display: none; }
@keyframes terminal-appear {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}
@keyframes terminal-countdown {
    from { transform: scaleX(1); }
    to { transform: scaleX(0); }
}
@media (max-width: 600px) {
    body.terminal { padding: 14px; }
    #box { min-height: 520px; padding: 32px 20px; border-radius: 22px; }
    .brand { margin-bottom: 25px; }
    .terminal-logo { width: 120px; height: 120px; }
    .finger { width: 94px; height: 94px; margin-bottom: 24px; border-radius: 26px; font-size: 3rem; }
}
@media (prefers-reduced-motion: reduce) {
    body.terminal *, body.terminal *::before, body.terminal *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        scroll-behavior: auto !important;
    }
}

/* Ajustes de ponto */
.adjustment-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
}
.adjustment-stat {
    display: flex;
    align-items: center;
    gap: 13px;
    min-width: 0;
    padding: 17px 18px;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    background: var(--surface);
    box-shadow: var(--shadow-sm);
}
.adjustment-stat-icon {
    display: grid;
    flex: 0 0 42px;
    place-items: center;
    width: 42px;
    height: 42px;
    border-radius: 12px;
    background: var(--cream-deep);
    color: var(--brown-700);
    font-size: 1.15rem;
}
.adjustment-stat-icon.is-pending { background: #fff3d6; color: #95620c; }
.adjustment-stat-icon.is-approved { background: #e8f5ed; color: var(--green); }
.adjustment-stat-icon.is-rejected { background: #fbeceb; color: var(--red); }
.adjustment-stat-icon.is-total { background: var(--gold-100); color: var(--brown-700); }
.adjustment-stat-label {
    display: block;
    color: var(--muted);
    font-size: .8rem;
}
.adjustment-stat strong {
    display: block;
    margin-top: 2px;
    color: var(--brown-900);
    font-size: 1.5rem;
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
}
.adjustment-employee-summary {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}
.adjustment-employee-summary > div {
    flex: 1 1 120px;
    padding: 12px 16px;
    border: 1px solid var(--border);
    border-radius: 11px;
    background: var(--surface);
}
.adjustment-employee-summary strong {
    display: block;
    margin-top: 2px;
    font-size: 1.25rem;
}
.adjustment-form {
    padding: 18px;
}
.adjustment-list-count {
    padding: 5px 9px;
    border-radius: 20px;
    background: var(--cream-deep);
    color: var(--brown-700);
    font-size: .78rem;
    font-weight: 600;
    white-space: nowrap;
}
.adjustment-filters {
    display: grid;
    grid-template-columns: minmax(190px, 1.5fr) repeat(3, minmax(135px, 1fr)) auto auto;
    gap: 9px;
    margin-bottom: 16px;
    padding: 13px;
    border: 1px solid var(--border);
    border-radius: 11px;
    background: var(--cream);
}
.adjustment-search {
    position: relative;
}
.adjustment-search > .bi {
    position: absolute;
    top: 50%;
    left: 12px;
    color: var(--muted);
    transform: translateY(-50%);
}
.adjustment-search .form-control {
    padding-left: 35px;
}
.adjustment-employee-name {
    display: flex;
    align-items: center;
    gap: 9px;
    min-width: 150px;
}
.adjustment-employee-name .avatar {
    width: 30px;
    height: 30px;
    font-size: .7rem;
}
.adjustment-employee-name strong {
    font-size: .9rem;
}
.adjustment-reason,
.adjustment-note {
    min-width: 190px;
    max-width: 330px;
    white-space: normal;
    overflow-wrap: anywhere;
}
.adjustment-decision {
    min-width: 245px;
}
.adjustment-table th {
    padding-top: 12px;
    padding-bottom: 12px;
}
.adjustment-table td {
    padding-top: 13px;
    padding-bottom: 13px;
}
.adjustment-limit-note {
    margin: 12px 0 0;
    color: var(--muted);
    font-size: .8rem;
}
@media (max-width: 1199.98px) {
    .adjustment-filters {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .adjustment-search {
        grid-column: span 2;
    }
}
@media (max-width: 767.98px) {
    .adjustment-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 9px;
    }
    .adjustment-stat {
        padding: 13px;
        gap: 9px;
    }
    .adjustment-stat-icon {
        flex-basis: 36px;
        width: 36px;
        height: 36px;
    }
    .adjustment-stat strong {
        font-size: 1.3rem;
    }
    .adjustment-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .adjustment-search {
        grid-column: 1 / -1;
    }
}
@media (max-width: 420px) {
    .adjustment-filters {
        grid-template-columns: 1fr;
    }
    .adjustment-search {
        grid-column: auto;
    }
    .adjustment-filters > button,
    .adjustment-filters > a {
        width: 100%;
    }
}


/* Meus registros: tabela completa, colunas equilibradas e dropdown visível */
.table-scroll:has(.records-table) {
    max-height: none;
    overflow: visible;
}
.table-scroll > .records-table {
    width: 100%;
    table-layout: fixed;
}
/* Larguras somam 100% e não afetam tabelas de outras páginas. */
.records-table th:nth-child(1) { width: 15%; }
.records-table th:nth-child(2) { width: 13%; }
.records-table th:nth-child(3) { width: 17%; }
.records-table th:nth-child(4) { width: 13%; }
.records-table th:nth-child(5) { width: 12%; }
.records-table th:nth-child(6) { width: 12%; }
.records-table th:nth-child(7) { width: 18%; }
.records-table th:nth-child(n+2),
.records-table td:nth-child(n+2) { text-align: center; }
.records-table .dropdown-menu { text-align: left; }
@media (max-width: 900px) {
    .table-scroll:has(.records-table) { overflow-x: auto; }
    .table-scroll > .records-table { min-width: 900px; }
}