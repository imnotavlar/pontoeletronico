<?php require dirname(__DIR__) . '/config/bootstrap.php';
if (\App\middleware\Auth::user())
    redirect('/ponto/public/dashboard.php');
redirect('/ponto/public/login.php');
