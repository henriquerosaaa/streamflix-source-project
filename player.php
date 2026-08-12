<?php
/**
 * ============================================================
 * PLAYER — reprodução de filmes, séries, animes e doramas
 * ============================================================
 * Monta o iframe da API, adiciona hashes de personalização e
 * carrega o mini player flutuante.
 */

require_once __DIR__ . '/functions.php';

$id      = trim($_GET['id'] ?? '');
$type    = strtolower($_GET['type'] ?? 'filme');
$season  = isset($_GET['t']) ? max(1, (int)$_GET['t']) : null;
$episode = isset($_GET['e']) ? max(1, (int)$_GET['e']) : null;

if (!in_array($type, ['filme', 'serie', 'anime', 'dorama'], true)) {
    $type = 'filme';
}

if ($id === '') {
    header('Location: index.php');
    exit;
}

// URL do iframe com hashes #color:00e676 e #noEpList (para séries)
$iframeUrl = API_URL . '/' . build_player_url($id, $type, $season, $episode);

// Tenta obter o título real (mesma lógica do detalhes.php, sem repetição pesada)
$titulo = 'Título indisponível';
$searchData = api_get('/lista?category=pesquisa&q=' . urlencode($id) . '&format=json');
foreach (api_items($searchData ?? []) as $item) {
    if (item_id($item) === $id) {
        $titulo = item_title($item);
        break;
    }
}

if ($searchData === null) {
    $listData = api_get('/lista?category=' . urlencode($type) . '&format=json');
    foreach (enrich_catalog_items(api_items($listData ?? []), $type) as $item) {
        if (item_id($item) === $id) {
            $titulo = item_title($item);
            break;
        }
    }
}

if ($titulo === 'Sem título' || $titulo === 'Título indisponível') {
    $fallbackMeta = get_item_metadata_fallback($id, $type);
    if (is_array($fallbackMeta) && item_title($fallbackMeta) !== 'Sem título') {
        $titulo = item_title($fallbackMeta);
    }
}

// Título do navegador
$pageTitle = 'Assistindo: ' . $titulo;
$bodyClass = 'player-page';

$user = current_user();

// URL de permissões permitidas no iframe
$iframeAllow = 'autoplay; fullscreen; encrypted-media; picture-in-picture; clipboard-write';

// Botão de voltar (link para detalhes)
$backUrl = 'detalhes.php?id=' . urlencode($id) . '&type=' . urlencode($type);

include __DIR__ . '/includes/header.php';

// Script específico do player
$extraScripts = '<script src="assets/js/player.js"></script>';
?>

<main class="player-wrap">
    <div class="player-topbar">
        <a href="<?= e($backUrl) ?>" class="player-back-btn" title="Voltar">
            <i class="fas fa-arrow-left"></i>
        </a>
        <span class="player-topbar-title">
            <?= e($titulo) ?>
            <?php if ($type !== 'filme' && $season && $episode): ?>
                &nbsp;· T<?= (int)$season ?> E<?= (int)$episode ?>
            <?php endif; ?>
        </span>
    </div>

    <div class="player-container" data-player>
        <iframe
            class="player-iframe"
            src="<?= e($iframeUrl) ?>"
            allow="autoplay *; fullscreen *; encrypted-media *; picture-in-picture *; clipboard-write *; accelerometer *; gyroscope *; web-share *"
            allowfullscreen
            frameborder="0"
            title="<?= e($titulo) ?>"
            data-content-id="<?= e($id) ?>"
            data-content-type="<?= e($type) ?>"
            data-user-id="<?= $user['id'] ?? '' ?>"
            data-season="<?= $season ?? '' ?>"
            data-episode="<?= $episode ?? '' ?>"
            data-title="<?= e($titulo) ?>"
            referrerpolicy="no-referrer-when-downgrade"
        ></iframe>
    </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
