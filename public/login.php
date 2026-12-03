<?php
require dirname(__DIR__) . '/config/bootstrap.php';
require dirname(__DIR__) . '/app/views.php';

use App\middleware\Auth;
use App\services\RateLimiter;
use App\services\Audit;

if (Auth::user()) {
    $loggedUser = Auth::user();
    redirect(($loggedUser['role'] ?? '') === 'employee'
        ? '/ponto/public/employee-overview.php'
        : '/ponto/public/dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!RateLimiter::allow('login:' . ip(), 5, 300)) {
        Audit::log(null, 'login_bloqueado', 'Tentativa de login bloqueada pelo limite de segurança.', 'autenticacao', null, 'failure');
        flash('error', 'Muitas tentativas. Aguarde alguns minutos.');
    } elseif (Auth::attempt(
        trim($_POST['email'] ?? ''),
        $_POST['password'] ?? ''
    )) {
        $loggedUser = Auth::user();
        redirect(($loggedUser['role'] ?? '') === 'employee'
            ? '/ponto/public/employee-overview.php'
            : '/ponto/public/dashboard.php');
    } else {
        Audit::log(
            null,
            'login_falhou',
            'Falha de autenticação para a conta informada.',
            'conta',
            null,
            'failure'
        );

        flash('error', 'E-mail ou senha inválidos.');
        flash('login_email', substr(trim($_POST['email'] ?? ''), 0, 190));
    }

    redirect('/ponto/public/login.php');
}

page_start('Entrar');
?>

<section class="login-page">
    <div class="login-layout">

        <aside class="login-brand">
            <img
                src="/ponto/public/assets/images/logo.png"
                alt="Lidy Modas"
                class="login-logo"
            >

            <h1 class="brand-title">
                Gestão de pessoas,<br>
                <span>com confiança.</span>
            </h1>

            <p class="brand-description">
                Controle de jornada e gestão de ponto eletrônico
                da Lidy Modas.
            </p>
        </aside>

        <div class="login-form-area">
            <h2 class="login-heading">Acesse sua conta</h2>

            <p class="login-subheading">
                Entre com suas credenciais para acessar o sistema
                de gestão de ponto da Lidy Modas.
            </p>

            <?php if ($m = flash('error')): ?>
                <div class="alert alert-danger" role="alert">
                    <?= e($m) ?>
                </div>
            <?php elseif (isset($_GET['expired'])): ?>
                <div class="alert alert-warning" role="status">
                    Sua sessão expirou por inatividade. Entre novamente.
                </div>
            <?php endif ?>

            <form method="post" class="login-form">
                <input
                    type="hidden"
                    name="csrf"
                    value="<?= e(csrf()) ?>"
                >

                <div class="mb-3">
                    <label for="email" class="form-label">
                        E-mail
                    </label>

                    <input
                        id="email"
                        class="form-control"
                        type="email"
                        name="email"
                        value="<?= e(flash('login_email')) ?>"
                        placeholder="seuemail@exemplo.com"
                        required
                        autocomplete="username"
                        autofocus
                    >
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label">
                        Senha
                    </label>

                    <div class="password-wrapper">
                        <input
                            id="password"
                            class="form-control"
                            type="password"
                            name="password"
                            placeholder="Digite sua senha"
                            required
                            autocomplete="current-password"
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            data-toggle-password="#password"
                            aria-label="Mostrar senha"
                            aria-pressed="false"
                        >
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <button
                    type="submit"
                    class="btn btn-primary login-submit w-100"
                >
                    Entrar
                </button>
            </form>
        </div>

    </div>
</section>

<?php page_end(); ?>
