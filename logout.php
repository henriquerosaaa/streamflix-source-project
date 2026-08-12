<?php
/**
 * ============================================================
 * LOGOUT — encerra a sessão e redireciona
 * ============================================================
 */

require_once __DIR__ . '/functions.php';

// Limpa os dados da sessão
$_SESSION = [];

// Invalida o cookie de sessão
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destrói a sessão no servidor
session_destroy();

// Redireciona para a home
header('Location: index.php');
exit;
