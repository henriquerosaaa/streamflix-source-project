<?php
/**
 * ============================================================
 * LOGIN — autenticação de usuários com sessão
 * ============================================================
 */

require_once __DIR__ . '/functions.php';

// Redireciona se já estiver logado
if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$erros = [];
$email = trim($_POST['email'] ?? '');
$redirect = $_GET['redirect'] ?? ($_POST['redirect'] ?? '');
// Garante que o redirect é interno (evita open redirect)
if ($redirect !== '' && !preg_match('~^(https?:)?//~i', $redirect) && strpos($redirect, '..') === false) {
    $redirect = $redirect;
} else {
    $redirect = 'index.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $senha = $_POST['senha'] ?? '';

    // Validação básica
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Informe um e-mail válido.';
    }
    if ($senha === '') {
        $erros[] = 'Informe sua senha.';
    }

    if (empty($erros)) {
        $user = account_find_by_email($email);
        if (!$user) {
            $user = account_migrate_legacy_from_sql($email);
        }

        if ($user && password_verify($senha, (string)$user['password'])) {
            // Regenera o ID da sessão por segurança
            session_regenerate_id(true);

            $_SESSION['user'] = [
                'id'    => (int)$user['id'],
                'name'  => (string)$user['name'],
                'email' => (string)$user['email'],
            ];

            header('Location: ' . $redirect);
            exit;
        }

        $erros[] = 'E-mail ou senha incorretos.';
    }
}

$pageTitle = 'Entrar';
$bodyClass = 'auth-page';
include __DIR__ . '/includes/header.php';
?>

<main class="auth-page">
    <div class="auth-card">
        <a href="index.php" class="logo">Stream<span>Flix</span></a>
        <p class="auth-subtitle">Bem-vindo de volta! Entre para continuar.</p>

        <?php if (!empty($erros)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <ul style="margin: 4px 0 0 20px;">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= e($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="login.php" novalidate>
            <input type="hidden" name="redirect" value="<?= e($redirect) ?>">

            <div class="form-group">
                <label for="email">E-mail</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    class="form-control"
                    placeholder="voce@email.com"
                    value="<?= e($email) ?>"
                    required
                    autofocus
                >
            </div>

            <div class="form-group">
                <label for="senha">Senha</label>
                <input
                    type="password"
                    id="senha"
                    name="senha"
                    class="form-control"
                    placeholder="Sua senha"
                    required
                >
            </div>

            <button type="submit" class="btn btn-accent btn-block">
                <i class="fas fa-right-to-bracket"></i> Entrar
            </button>
        </form>

        <p class="auth-footer">
            Ainda não tem conta? <a href="cadastro.php">Crie uma grátis</a>
        </p>
    </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
