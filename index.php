<?php
/**
 * ============================================================
 * HOME — página principal com carrosséis de conteúdo
 * ============================================================
 */

require_once __DIR__ . '/functions.php';

// Categoria selecionada no menu (filme|serie|anime|dorama)
$categoria = strtolower($_GET['categoria'] ?? '');
if (!in_array($categoria, ['filme', 'serie', 'anime', 'dorama'], true)) {
    $categoria = '';
}

// Gênero selecionado (ex.: ?categoria=filme&genero=acao)
$genero = strtolower(trim($_GET['genero'] ?? ''));

$pageTitle = $categoria !== ''
    ? ucfirst($categoria) . 's'
    : 'Início';

// ------------------------------------------------------------------
// Busca dados da API (com cache de 10 min)
// ------------------------------------------------------------------
$filmes  = [];
$series  = [];
$animes  = [];
$doramas = [];

// Busca por gênero tem prioridade sobre a home padrão
$porGenero = [];
if ($categoria !== '' && $genero !== '') {
    $data = api_get(
        '/lista?category=' . urlencode($categoria)
        . '&type=tmdb&genero=' . urlencode($genero) . '&format=json'
    );
    $porGeneroBase = array_slice(api_items($data ?? []), 0, 48);
    $porGenero = enrich_catalog_items($porGeneroBase, $categoria);
}

// Quantos itens por carrossel (a API retorna milhares de IDs)
const CAROUSEL_LIMIT = 24;

// Quando uma categoria é escolhida, destaca ela com 2 seções; senão, uma de cada
if ($categoria === '') {
    $data = api_get('/lista?category=filme&format=json');
    $filmesBase = array_slice(api_items($data ?? []), 0, CAROUSEL_LIMIT);
    $filmes = enrich_catalog_items($filmesBase, 'filme');

    $data = api_get('/lista?category=serie&format=json');
    $seriesBase = array_slice(api_items($data ?? []), 0, CAROUSEL_LIMIT);
    $series = enrich_catalog_items($seriesBase, 'serie');

    $data = api_get('/lista?category=anime&format=json');
    $animesBase = array_slice(api_items($data ?? []), 0, CAROUSEL_LIMIT);
    $animes = enrich_catalog_items($animesBase, 'anime');

    $data = api_get('/lista?category=dorama&format=json');
    $doramasBase = array_slice(api_items($data ?? []), 0, CAROUSEL_LIMIT);
    $doramas = enrich_catalog_items($doramasBase, 'dorama');
} else {
    $data = api_get('/lista?category=' . urlencode($categoria) . '&format=json');
    $primeiraBase = array_slice(api_items($data ?? []), 0, CAROUSEL_LIMIT);
    $primeira = enrich_catalog_items($primeiraBase, $categoria);

    // Segunda seção: ordem inversa (asc)
    $data2 = api_get('/lista?category=' . urlencode($categoria) . '&format=json&order=asc');
    $segundaBase = array_slice(api_items($data2 ?? []), 0, CAROUSEL_LIMIT);
    $segunda = enrich_catalog_items($segundaBase, $categoria);

    switch ($categoria) {
        case 'filme':
            $filmes = $primeira;
            $series = $segunda; // reutiliza slot para "ordem alternada"
            break;
        case 'serie':
            $series = $primeira;
            $filmes = $segunda;
            break;
        case 'anime':
            $animes = $primeira;
            $filmes = $segunda;
            break;
        case 'dorama':
            $doramas = $primeira;
            $series = $segunda;
            break;
    }
}

// Título das seções
$titulosPorCategoria = [
    'filme'  => 'Filmes em Destaque',
    'serie'  => 'Séries em Destaque',
    'anime'  => 'Animes em Destaque',
    'dorama' => 'Doramas em Destaque',
];
$tituloPrincipal = $titulosPorCategoria[$categoria] ?? 'Filmes em Destaque';

$tituloSecundario = $categoria !== '' ? 'Mais Títulos' : 'Séries Populares';

// Dados personalizados do usuário
$user = current_user();
$favIds = [];
$continuar = [];
$populares = [];
if ($user) {
    $stmtFav = db()->prepare('SELECT content_id, content_type FROM favorites WHERE user_id = ?');
    $stmtFav->execute([$user['id']]);
    while ($row = $stmtFav->fetch()) {
        $favIds[$row['content_type'] . ':' . $row['content_id']] = true;
    }

    $continuar = get_recent_watched_all((int)$user['id'], 12);
}

if ($categoria === '') {
    $populares = array_slice($filmes, 0, 24);
}

// Escolhe o primeiro filme com poster real para o hero
$heroItem = null;
foreach ($filmes as $_hf) {
    $_hi = item_image($_hf);
    $_ht = item_title($_hf);
    if (strpos($_hi, 'placehold.co') === false && $_hi !== ''
        && strpos($_ht, 'Conteudo') === false && $_ht !== 'Sem título') {
        $heroItem = $_hf;
        break;
    }
}

include __DIR__ . '/includes/header.php';
?>

<main class="site-main">
    <!-- Hero -->
    <?php if ($heroItem): ?>
    <section class="hero hero-featured">
        <div class="hero-bg" style="background-image:url('<?= e(item_image($heroItem)) ?>')"></div>
        <div class="hero-bg-overlay"></div>
        <div class="hero-content container">
            <div class="hero-info">
                <span class="hero-badge"><i class="fas fa-fire"></i> Em Destaque</span>
                <h1 class="hero-movie-title"><?= e(item_title($heroItem)) ?></h1>
                <?php if (($heroYear = item_year($heroItem)) !== ''): ?>
                    <div class="hero-movie-meta">
                        <span><i class="fas fa-calendar-alt"></i> <?= e($heroYear) ?></span>
                        <span class="hero-type-pill">Filme</span>
                    </div>
                <?php endif; ?>
                <div class="hero-actions">
                    <a href="<?= e(player_url(item_id($heroItem), 'filme')) ?>" class="btn btn-accent btn-lg">
                        <i class="fas fa-play"></i> Assistir agora
                    </a>
                    <a href="detalhes.php?id=<?= urlencode(item_id($heroItem)) ?>&amp;type=filme" class="btn btn-outline btn-lg">
                        <i class="fas fa-info-circle"></i> Detalhes
                    </a>
                </div>
            </div>
            <div class="hero-poster">
                <img src="<?= e(item_image($heroItem)) ?>" alt="<?= e(item_title($heroItem)) ?>">
            </div>
        </div>
    </section>
    <?php else: ?>
    <section class="hero">
        <div class="hero-content">
            <span class="hero-badge"><i class="fas fa-bolt"></i> Streaming ilimitado</span>
            <h1>Assista o que quiser, <span>onde quiser.</span></h1>
            <p>Filmes, séries, animes e doramas em um só lugar. Sem cadastro para assistir.</p>
            <div class="hero-actions">
                <a href="#destaques" class="btn btn-accent"><i class="fas fa-play"></i> Explorar agora</a>
                <a href="cadastro.php" class="btn btn-outline"><i class="fas fa-user-plus"></i> Criar conta grátis</a>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <div class="container" id="destaques">
        <?php if (!empty($populares)): ?>
            <section class="popular-strip" aria-label="Em alta agora">
                <h2 class="section-title"><i class="fas fa-fire" style="color:var(--accent);margin-right:6px"></i>Em Alta Agora</h2>
                <div class="poster-marquee-viewport">
                    <div class="poster-marquee-track">
                        <?php foreach (array_merge($populares, $populares) as $_pm): ?>
                            <a href="<?= e(item_link($_pm, 'filme')) ?>" class="poster-marquee-item" title="<?= e(item_title($_pm)) ?>">
                                <img src="<?= e(item_image($_pm)) ?>" alt="<?= e(item_title($_pm)) ?>" loading="lazy">
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($continuar)): ?>
            <section class="carousel-section">
                <h2 class="section-title"><i class="fas fa-clock-rotate-left" style="color:var(--accent);margin-right:6px"></i>Continuar Assistindo</h2>
                <div class="carousel" data-carousel>
                    <button class="carousel-nav carousel-prev" data-carousel-prev aria-label="Anterior"><i class="fas fa-chevron-left"></i></button>
                    <div class="carousel-track">
                        <?php foreach ($continuar as $_cw): ?>
                            <?php
                            $_cwS    = $_cw['_season'] ?? null;
                            $_cwE    = $_cw['_episode'] ?? null;
                            $_cwType = (string)($_cw['type'] ?? 'filme');
                            $_cwLink = ($_cwS && $_cwE)
                                ? player_url(item_id($_cw), $_cwType, (int)$_cwS, (int)$_cwE)
                                : item_link($_cw, $_cwType);
                            ?>
                            <a href="<?= e($_cwLink) ?>" class="card" title="<?= e(item_title($_cw)) ?>">
                                <div class="card-poster">
                                    <img src="<?= e(item_image($_cw)) ?>" alt="<?= e(item_title($_cw)) ?>" loading="lazy">
                                    <?php if ($_cwS && $_cwE): ?>
                                        <span class="card-rating" style="color:var(--accent)">T<?= (int)$_cwS ?> E<?= (int)$_cwE ?></span>
                                    <?php endif; ?>
                                    <div class="card-play"><i class="fas fa-play"></i></div>
                                </div>
                                <div class="card-body">
                                    <h3 class="card-title"><?= e(item_title($_cw)) ?></h3>
                                    <span class="card-year" style="color:var(--accent)"><i class="fas fa-play-circle"></i> Continuar</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <button class="carousel-nav carousel-next" data-carousel-next aria-label="Próximo"><i class="fas fa-chevron-right"></i></button>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($porGenero)): ?>
            <!-- Resultados filtrados por gênero -->
            <?php render_carousel(
                'Gênero: ' . ucfirst($genero) . ' (' . ucfirst($categoria) . ')',
                $porGenero,
                $categoria
            ); ?>
        <?php elseif ($categoria === ''): ?>
            <?php render_carousel($tituloPrincipal, $filmes, 'filme'); ?>
            <?php render_carousel($tituloSecundario, $series, 'serie'); ?>
            <?php render_carousel('Animes em Alta', $animes, 'anime'); ?>
            <?php render_carousel('Doramas em Alta', $doramas, 'dorama'); ?>
        <?php else: ?>
            <?php render_carousel($tituloPrincipal, $primeira, $categoria); ?>
            <?php render_carousel('Outros Títulos', $segunda, $categoria); ?>
        <?php endif; ?>
    </div>

    <!-- Seletor de gêneros (quando uma categoria está selecionada) -->
    <?php if ($categoria !== ''): ?>
        <div class="container" style="margin-top: 40px;">
            <?php
            $listaGeneros = get_genres($categoria);
            if (!empty($listaGeneros)):
            ?>
                <h2 class="section-title">Explorar por Gênero</h2>
                <div class="genre-chips">
                    <?php foreach ($listaGeneros as $gen): ?>
                        <a
                            href="index.php?categoria=<?= urlencode($categoria) ?>&genero=<?= urlencode($gen['slug']) ?>"
                            class="genre-chip <?= $genero === $gen['slug'] ? 'active' : '' ?>"
                        >
                            <?= e($gen['nome']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php api_debug_render_block(); ?>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
