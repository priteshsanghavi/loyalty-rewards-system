<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? null)) {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }

    session_destroy();

    // Start a fresh session solely to show the logout confirmation message
    session_start();
    flash_set('info', 'You have been signed out.');
}

header('Location: ' . app_url('login.php'));
exit;