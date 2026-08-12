<?php
/**
 * ============================================================
 * PERFIL — dados da conta, histórico e favoritos
 * ============================================================
 */

require_once __DIR__ . '/functions.php';

// Página protegida
require_login();

$user = current_user();
$userId = (int)$user['id'];

$pageTitle = 'Meu perfil';

// ------------------------------------------------------------------
// Ação: remover item do histórico
// ------------------------------------------------------------------
$msg = '';
if (isset($_GET['remover_historico'])) {
    $id = (int)$_GET['remover_historico'];
    $stmt = db()->prepare('DELETE FROM history WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $userId]);
    $msg = 'Item removido do histórico.';
}

// ------------------------------------------------------------------
// Ação: remover favorito
// ------------------------------------------------------------------
if (isset($_GET['remover_favorito'])) {
    $contentId   = (string)$_GET['remover_favorito'];
    $contentType = (string)($_GET['tipo'] ?? 'filme');
    $stmt = db()->prepare('DELETE FROM favorites WHERE user_id = ? AND content_id = ? AND content_type = ?');
    $stmt->execute([$userId, $contentId, $contentType]);
    $msg = 'Favorito removido.';
}

// ------------------------------------------------------------------
// Dados do usuário
// ------------------------------------------------------------------
$stmt = db()->prepare('SELECT name, email, created_at FROM users WHERE id = ?');
$stmt->execute([$userId]);
$userData = $stmt->fetch();

// Estatísticas
$stmt = db()->prepare('SELECT COUNT(*) AS total FROM favorites WHERE user_id = ?');
$stmt->execute([$userId]);
$totalFavoritos = (int)$stmt->fetch()['total'];

$stmt = db()->prepare('SELECT COUNT(*) AS total FROM history WHERE user_id = ?');
$stmt->execute([$userId]);
$totalHistorico = (int)$stmt->fetch()['total'];

// ------------------------------------------------------------------
// Favoritos
// ------------------------------------------------------------------
$stmt = db()->prepare(
    'SELECT content_id, content_type, title, created_at
     FROM favorites
     WHERE user_id = ?
     ORDER BY created_at DESC, id DESC'
);
$stmt->execute([$userId]);
$favoritos = $stmt->fetchAll();

$favoritosEnriquecidos = [];
foreach ($favoritos as $fav) {
    $tipo = (string)($fav['content_type'] ?? 'filme');
    if (!in_array($tipo, ['filme', 'serie', 'anime', 'dorama'], true)) {
        $tipo = 'filme';
    }

    $item = [
        'id'    => (string)$fav['content_id'],
        'title' => (string)($fav['title'] ?? ''),
        'type'  => $tipo,
    ];

    $meta = enrich_catalog_items([$item], $tipo);
    $favoritosEnriquecidos[] = [
        'raw'  => $fav,
        'item' => $meta[0] ?? $item,
    ];
}

// ------------------------------------------------------------------
// Histórico
// ------------------------------------------------------------------
$stmt = db()->prepare(
    'SELECT id, content_id, content_type, season, episode, title, watched_at
     FROM history
     WHERE user_id = ?
     ORDER BY watched_at DESC, id DESC
     LIMIT 50'
);
$stmt->execute([$userId]);
$historico = $stmt->fetchAll();

$filmesAssistidos = get_recent_watched_movies($userId, 14);

// Inicial original para o avatar
$inicial = strtoupper(substr($user['name'], 0, 1));

include __DIR__ . '/includes/header.php';
?>

<main class="site-main">
    <div class="container">
        <?php if ($msg !== ''): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?= e($msg) ?>
            </div>
        <?php endif; ?>

        <!-- Cabeçalho do perfil -->
        <div class="profile-header">
            <div class="profile-avatar"><?= e($inicial) ?></div>
            <div class="profile-info">
                <h1><?= e($user['name']) ?></h1>
                <p><i class="fas fa-envelope"></i> <?= e($user['email']) ?></p>
                <p>
                    <i class="fas fa-calendar-check"></i>
                    Membro desde <?= date('d/m/Y', strtotime($userData['created_at'] ?? 'now')) ?>
                </p>
            </div>
            <div class="profile-stats">
                <div class="stat">
                    <strong><?= $totalFavoritos ?></strong>
                    <span>Favoritos</span>
                </div>
                <div class="stat">
                    <strong><?= $totalHistorico ?></strong>
                    <span>Histórico</span>
                </div>
            </div>
        </div>

        <!-- Favoritos -->
        <section id="favoritos" style="margin-top: 28px;">
            <h2 class="section-title">Meus Favoritos</h2>

            <?php if (empty($favoritosEnriquecidos)): ?>
                <div class="empty-state">
                    <i class="far fa-heart"></i>
                    <h3>Nenhum favorito ainda</h3>
                    <p>Explore o catálogo e toque no coração para salvar seus títulos.</p>
                    <a href="index.php" class="btn btn-accent btn-sm">
                        <i class="fas fa-compass"></i> Explorar catálogo
                    </a>
                </div>
            <?php else: ?>
                <div class="grid-content">
                    <?php foreach ($favoritosEnriquecidos as $favData): ?>
                        <?php
                        $fav = $favData['raw'];
                        $itemMeta = $favData['item'];
                        ?>
                        <div class="card" style="position: relative;">
                            <?php render_card($itemMeta, (string)$fav['content_type']); ?>
                            <a
                                href="perfil.php?remover_favorito=<?= urlencode($fav['content_id']) ?>&tipo=<?= urlencode($fav['content_type']) ?>"
                                class="icon-btn"
                                style="position: absolute; top: 8px; right: 8px; width: 34px; height: 34px; font-size: 0.8rem; background: rgba(0,0,0,0.65);"
                                title="Remover favorito"
                                aria-label="Remover favorito"
                            >
                                <i class="fas fa-trash"></i>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section id="assistidos" style="margin-top: 42px;">
            <?php render_carousel('Filmes Assistidos', $filmesAssistidos, 'filme'); ?>
        </section>

        <!-- Histórico -->
        <section id="historico" style="margin-top: 48px;">
            <h2 class="section-title">Histórico de Visualizações</h2>

            <?php if (empty($historico)): ?>
                <div class="empty-state">
                    <i class="fas fa-clock-rotate-left"></i>
                    <h3>Nada assistido ainda</h3>
                    <p>Quando você assistir a um título, ele aparecerá aqui.</p>
                    <a href="index.php" class="btn btn-accent btn-sm">
                        <i class="fas fa-play"></i> Assistir algo agora
                    </a>
                </div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table class="schedule-table">
                        <thead>
                            <tr>
                                <th>Título</th>
                                <th>Tipo</th>
                                <th>Quando</th>
                                <th>Ação</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($historico as $item): ?>
                                <tr>
                                    <td>
                                        <a
                                            href="<?= e(player_url($item['content_id'], $item['content_type'], $item['season'] ? (int)$item['season'] : null, $item['episode'] ? (int)$item['episode'] : null)) ?>"
                                            style="color: var(--accent);"
                                        >
                                            <strong><?= e($item['title'] ?? ('Conteúdo ' . $item['content_id'])) ?></strong>
                                        </a>
                                        <?php if ($item['season'] && $item['episode']): ?>
                                            <span class="form-text"> — T<?= (int)$item['season'] ?>E<?= (int)$item['episode'] ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="meta-badge"><?= e(ucfirst($item['content_type'])) ?></span>
                                    </td>
                                    <td>
                                        <i class="far fa-clock"></i>
                                        <?= date('d/m/Y H:i', strtotime($item['watched_at'] ?? 'now')) ?>
                                    </td>
                                    <td>
                                        <a
                                            href="perfil.php?remover_historico=<?= (int)$item['id'] ?>"
                                            title="Remover do histórico"
                                            style="color: var(--text-dim);"
                                        >
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
