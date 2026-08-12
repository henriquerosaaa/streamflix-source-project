<?php
/**
 * ============================================================
 * DETALHES — sinopse, capa, ações (assistir / favoritar)
 * ============================================================
 */

require_once __DIR__ . '/functions.php';

$id   = trim($_GET['id'] ?? '');
$type = strtolower($_GET['type'] ?? 'filme');

if (!in_array($type, ['filme', 'serie', 'anime', 'dorama'], true)) {
    $type = 'filme';
}

if ($id === '') {
    header('Location: index.php');
    exit;
}

// ------------------------------------------------------------------
// Carrega metadados do conteudo a partir da propria Superflix
// ------------------------------------------------------------------
$detailItem = [
    'id'   => $id,
    'type' => $type,
];

// Endpoint de lista continua sendo a base para depuracao dos IDs.
$listData = api_get('/lista?category=' . urlencode($type) . '&format=json');
foreach (api_items($listData ?? []) as $item) {
    if (item_id($item) === $id) {
        $detailItem = array_merge($detailItem, $item);
        break;
    }
}

// Enriquecimento com os metadados do catalogo publico da propria API.
$catalogItem = get_catalog_item_by_id($id, $type);
if (is_array($catalogItem)) {
    $detailItem = array_merge($catalogItem, $detailItem);
}

// Fallback robusto: tenta extrair metadados da pagina individual da API.
$fallbackMeta = get_item_metadata_fallback($id, $type);
if (is_array($fallbackMeta)) {
    $detailItem = merge_missing_item_fields($detailItem, $fallbackMeta);
}

$titulo = item_title($detailItem);
$capa   = item_image($detailItem);
$sinopse = '';
foreach (['sinopse', 'synopsis', 'overview', 'description', 'plot'] as $key) {
    if (!empty($detailItem[$key]) && is_string($detailItem[$key])) {
        $sinopse = trim((string)$detailItem[$key]);
        break;
    }
}

if ($titulo === 'Sem título') {
    $titulo = 'Título indisponível';
}

// ------------------------------------------------------------------
// Favoritos do usuário
// ------------------------------------------------------------------
$user = current_user();
$fav  = false;

if ($user) {
    $fav = is_favorite($user['id'], $id, $type);
}

// Nome amigável do tipo
$typeLabels = [
    'filme'  => 'Filme',
    'serie'  => 'Série',
    'anime'  => 'Anime',
    'dorama' => 'Dorama',
];
$typeLabel = $typeLabels[$type] ?? 'Filme';

$pageTitle = $titulo;
include __DIR__ . '/includes/header.php';

// URL do backup para o CSS (imagem de fundo do hero)
// Remove aspas/apóstrofos da URL para não quebrar o CSS inline
$capaBg = str_replace(["'", '"'], '', $capa);
$bgStyle = $capaBg !== '' ? ' style="background-image: linear-gradient(180deg, transparent 25%, var(--bg-primary) 100%), linear-gradient(90deg, rgba(15,15,18,0.92) 0%, rgba(15,15,18,0.4) 60%, transparent 100%), url(\'' . e($capaBg) . '\')"' : '';
?>

<main class="site-main">
    <section class="detail-hero"<?= $bgStyle ?>>
        <div class="detail-content container">
            <div class="detail-poster">
                <?php if ($capa !== ''): ?>
                    <img src="<?= e($capa) ?>" alt="<?= e($titulo) ?>">
                <?php else: ?>
                    <div class="card-no-image" style="width: 260px; height: 390px; display: flex; align-items: center; justify-content: center; padding: 16px; text-align: center; border-radius: 12px;">
                        <span><?= e($titulo) ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="detail-info">
                <h1><?= e($titulo) ?></h1>

                <div class="detail-meta">
                    <span class="meta-badge accent">
                        <i class="fas fa-tag"></i> <?= e($typeLabel) ?>
                    </span>
                    <span class="meta-badge">
                        <i class="fas fa-hashtag"></i> <?= e($id) ?>
                    </span>
                    <span class="meta-badge">
                        <i class="fas fa-calendar"></i> <?= date('Y') ?>
                    </span>
                </div>

                <?php if ($sinopse !== ''): ?>
                    <p class="detail-sinopse"><?= e($sinopse) ?></p>
                <?php endif; ?>

                <div class="detail-actions">
                    <a href="<?= e(player_url($id, $type)) ?>" class="btn btn-accent btn-lg">
                        <i class="fas fa-play"></i> Assistir agora
                    </a>

                    <button
                        class="icon-btn <?= $fav ? 'active' : '' ?>"
                        data-favorite-toggle
                        data-content-id="<?= e($id) ?>"
                        data-content-type="<?= e($type) ?>"
                        data-title="<?= e($titulo) ?>"
                        data-href="<?= $user ? 'ajax' : 'login' ?>"
                        title="<?= $fav ? 'Remover dos favoritos' : 'Adicionar aos favoritos' ?>"
                        aria-label="Favoritar"
                    >
                        <i class="<?= $fav ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i>
                    </button>
                </div>
            </div>
        </div>
    </section>

    <div class="container detail-extra">
        <?php if (in_array($type, ['serie', 'anime', 'dorama'], true)): ?>
            <!-- Seletor de episódios para séries/animes/doramas -->
            <h2 class="section-title">Episódios — Temporada 1</h2>
            <p class="form-text" style="margin-bottom: 12px;">
                A API não fornece a lista de episódios; exibimos um intervalo padrão.
            </p>
            <div class="episodes-grid">
                <?php for ($ep = 1; $ep <= 12; $ep++): ?>
                    <a
                        href="<?= e(player_url($id, $type, 1, $ep)) ?>"
                        class="episode-card"
                    >
                        <strong>Episódio <?= $ep ?></strong>
                        <span><i class="fas fa-play-circle"></i> Assistir T1E<?= $ep ?></span>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>

        <!-- Conteúdos relacionados (mesma categoria) -->
        <?php
        $related     = api_get('/lista?category=' . urlencode($type) . '&format=json');
        // Fatia ANTES de enriquecer — nunca passar todos os 22k IDs para enrich
        $relatedBase = array_slice(
            array_values(array_filter(api_items($related ?? []), fn($i) => item_id($i) !== $id)),
            0, 12
        );
        $relatedItems = enrich_catalog_items($relatedBase, $type);
        render_carousel('Você também pode gostar', $relatedItems, $type);
        ?>

        <?php
        $hiddenFields = [
            'id', 'type', 'title', 'titulo', 'name', 'nome', 'image', 'cover', 'poster',
            'img', 'logo', 'logo_url', 'url', 'link', 'embed_url', 'tmdb_id', 'imdb_id',
        ];
        $extra = [];
        foreach ($detailItem as $k => $v) {
            if (in_array((string)$k, $hiddenFields, true)) {
                continue;
            }
            if (is_scalar($v) && trim((string)$v) !== '') {
                $extra[(string)$k] = (string)$v;
            }
        }
        ?>
        <?php if (!empty($extra)): ?>
            <section style="margin-top: 28px;">
                <h2 class="section-title">Campos retornados pela API</h2>
                <div class="detail-meta-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px;">
                    <?php foreach ($extra as $k => $v): ?>
                        <div style="padding: 10px; border-radius: 8px; background: rgba(255,255,255,0.04);">
                            <strong style="display: block; opacity: 0.8;"><?= e($k) ?></strong>
                            <span><?= e($v) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php api_debug_render_block(); ?>
    </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
