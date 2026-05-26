<?php
// logout.php — выход из аккаунта (POST + CSRF)

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect('index.php');
}

require_csrf();

if (is_logged_in()) {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }

    session_destroy();
}

// создаём новую сессию, чтобы flash точно записался
session_start();
set_flash('success', 'Вы вышли из аккаунта.');
redirect('index.php');