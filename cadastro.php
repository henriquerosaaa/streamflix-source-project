<?php
/**
 * ============================================================
 * CADASTRO — criação de conta com nome, e-mail e senha (hash)
 * ============================================================
 */

require_once __DIR__ . '/functions.php';

// Redireciona se já estiver logado
if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$erros = [];
$nome  = trim($_POST['nome'] ?? '');
$email = trim($_POST['email'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $senha     = $_POST['senha'] ?? '';
    $confirma  = $_POST['confirmar_senha'] ?? '';

    // --- Validações ---
    if (strlen($nome) < 2) {
        $erros[] = 'Informe seu nome completo.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Informe um e-mail válido.';
    }
    if (strlen($senha) < 6) {
        $erros[] = 'A senha deve ter pelo menos 6 caracteres.';
    }
    if ($senha !== $confirma) {
        $erros[] = 'As senhas não coincidem.';
    }

    // --- Verifica e-mail duplicado ---
    if (empty($erros)) {
        if (account_find_by_email($email)) {
            $erros[] = 'Este e-mail já está cadastrado. <a href="login.php">Fazer login</a>.';
        }
    }

    // --- Cria o usuário ---
    if (empty($erros)) {
        $hash = password_hash($senha, PASSWORD_DEFAULT);
        $account = account_create(
            trim(preg_replace('/\s+/', ' ', $nome)),
            strtolower($email),
            $hash
        );

        // Faz login automático após o cadastro
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'    => (int)$account['id'],
            'name'  => (string)$account['name'],
            'email' => (string)$account['email'],
        ];

        header('Location: index.php?cadastro=ok');
        exit;
    }
}

$pageTitle = 'Criar conta';
$bodyClass = 'auth-page';
include __DIR__ . '/includes/header.php';
?>

<main class="auth-page">
    <div class="auth-card">
        <a href="index.php" class="logo">Stream<span>Flix</span></a>
        <p class="auth-subtitle">Crie sua conta grátis e salve favoritos e histórico.</p>

        <?php if (!empty($erros)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <ul style="margin: 4px 0 0 20px;">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= $erro ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="cadastro.php" novalidate>
            <div class="form-group">
                <label for="nome">Nome</label>
                <input
                    type="text"
                    id="nome"
                    name="nome"
                    class="form-control"
                    placeholder="Seu nome completo"
                    value="<?= e($nome) ?>"
                    required
                    autofocus
                >
            </div>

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
                >
            </div>

            <div class="form-group">
                <label for="senha">Senha</label>
                <input
                    type="password"
                    id="senha"
                    name="senha"
                    class="form-control"
                    placeholder="Mínimo 6 caracteres"
                    required
                >
            </div>

            <div class="form-group">
                <label for="confirmar_senha">Confirmar senha</label>
                <input
                    type="password"
                    id="confirmar_senha"
                    name="confirmar_senha"
                    class="form-control"
                    placeholder="Repita a senha"
                    required
                >
            </div>

            <button type="submit" class="btn btn-accent btn-block">
                <i class="fas fa-user-plus"></i> Criar conta
            </button>
        </form>

        <p class="auth-footer">
            Já tem conta? <a href="login.php">Entrar</a>
        </p>
    </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
