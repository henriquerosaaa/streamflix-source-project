<?php
/**
 * ============================================================
 * HEADER GLOBAL — navegação, busca e sessão do usuário
 * ============================================================
 * Espera que config.php e functions.php já tenham sido incluídos.
 */

$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$activeUser  = current_user();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= e(SITE_TAGLINE) ?>">
    <title><?= e($pageTitle ?? 'Início') ?> — <?= e(SITE_NAME) ?></title>

    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Estilos -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="<?= e($bodyClass ?? '') ?>">

<header class="site-header">
    <nav class="navbar">
        <button class="menu-toggle" aria-label="Abrir menu">
            <i class="fas fa-bars"></i>
        </button>

        <a href="index.php" class="logo">Stream<span>Flix</span></a>

        <ul class="nav-links">
            <li><a href="index.php"><i class="fas fa-home"></i> Início</a></li>
            <li><a href="index.php?categoria=filme"><i class="fas fa-film"></i> Filmes</a></li>
            <li><a href="index.php?categoria=serie"><i class="fas fa-tv"></i> Séries</a></li>
            <li><a href="index.php?categoria=anime"><i class="fas fa-dragon"></i> Animes</a></li>
            <li><a href="index.php?categoria=dorama"><i class="fas fa-heart"></i> Doramas</a></li>
            <li><a href="canais.php"><i class="fas fa-satellite-dish"></i> Canais</a></li>
            <li><a href="eventos.php"><i class="fas fa-futbol"></i> Eventos</a></li>
        </ul>

        <div class="nav-right">
            <!-- Busca global -->
            <form class="search-form" action="buscar.php" method="get" role="search">
                <input
                    type="search"
                    name="q"
                    placeholder="Buscar filmes, séries..."
                    value="<?= e($_GET['q'] ?? '') ?>"
                    aria-label="Buscar conteúdo"
                    required
                >
                <button type="submit" aria-label="Buscar">
                    <i class="fas fa-search"></i>
                </button>
            </form>

            <?php if ($activeUser): ?>
                <!-- Usuário logado -->
                <div class="user-menu">
                    <button class="user-avatar">
                        <span class="avatar-circle">
                            <?= e(strtoupper(substr($activeUser['name'], 0, 1))) ?>
                        </span>
                        <span class="user-name"><?= e(explode(' ', $activeUser['name'])[0]) ?></span>
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="user-dropdown">
                        <a href="perfil.php"><i class="fas fa-user"></i> Meu perfil</a>
                        <a href="perfil.php#favoritos"><i class="fas fa-heart"></i> Favoritos</a>
                        <a href="perfil.php#historico"><i class="fas fa-clock-rotate-left"></i> Histórico</a>
                        <hr>
                        <a href="logout.php"><i class="fas fa-right-from-bracket"></i> Sair</a>
                    </div>
                </div>
            <?php else: ?>
                <a href="login.php" class="btn btn-outline btn-sm">Entrar</a>
                <a href="cadastro.php" class="btn btn-accent btn-sm">Criar conta</a>
            <?php endif; ?>
        </div>
    </nav>
</header>
