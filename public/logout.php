<?php require dirname(__DIR__) . '/config/bootstrap.php';
\App\middleware\Auth::logout();
redirect('/ponto/public/login.php');