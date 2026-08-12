<?php
/**
 * ============================================================
 * BUSCA — pesquisa global unificada
 * ============================================================
 * Usa /lista?category=pesquisa&q={termo}&format=json
 */

require_once __DIR__ . '/functions.php';

$q = trim($_GET['q'] ?? '');
$typeFilter = strtolower($_GET['tipo'] ?? ''); // filme|serie|anime|dorama|canais|eventos

$pageTitle = $q !== '' ? 'Busca: ' . $q : 'Buscar';

$resultadosGrupos = [];
if ($q !== '') {
    // Busca na API
    $data = api_get('/lista?category=pesquisa&q=' . urlencode($q) . '&format=json');
    $items = [];

    // Estrutura real observada: { success, data: { channels: [...], events: [...] }, meta }
    if (isset($data['data']) && is_array($data['data'])) {
        if (isset($data['data']['channels']) && is_array($data['data']['channels'])) {
            foreach ($data['data']['channels'] as $channel) {
                if (is_array($channel)) {
                    $channel['type'] = 'canais';
                    $items[] = $channel;
                }
            }
        }

        if (isset($data['data']['events']) && is_array($data['data']['events'])) {
            foreach ($data['data']['events'] as $event) {
                if (is_array($event)) {
                    $event['type'] = 'eventos';
                    $items[] = $event;
                }
            }
        }
    }

    // VOD: tenta catálogo local primeiro; se vazio, usa busca TMDB pública
    $vodItems = search_catalog_items($q, 20);
    if (empty($vodItems)) {
        $vodItems = search_tmdb_public($q, 20);
    }
    $items = array_merge($items, $vodItems);

    // Separa por tipo quando o campo existe
    $grupos = [
        'filme'  => [],
        'serie'  => [],
        'anime'  => [],
        'dorama' => [],
        'canais' => [],
        'eventos'=> [],
        'outros' => [],
    ];

    foreach ($items as $item) {
        $tipoItem = 'outros';

        $typeField = strtolower((string)($item['type'] ?? $item['categoria'] ?? $item['media_type'] ?? ''));
        if (in_array($typeField, ['filme', 'movie'], true)) {
            $tipoItem = 'filme';
        } elseif (in_array($typeField, ['serie', 'series', 'tv'], true)) {
            $tipoItem = 'serie';
        } elseif ($typeField === 'anime') {
            $tipoItem = 'anime';
        } elseif ($typeField === 'dorama') {
            $tipoItem = 'dorama';
        } elseif (in_array($typeField, ['canal', 'channel', 'canais'], true)) {
            $tipoItem = 'canais';
        } elseif (in_array($typeField, ['evento', 'event'], true)) {
            $tipoItem = 'eventos';
        } else {
            // Heurística: se tem temporada/episódio, é série
            if (isset($item['temporada']) || isset($item['episodio']) || isset($item['season'])) {
                $tipoItem = 'serie';
            } elseif (isset($item['canal']) || isset($item['channel'])) {
                $tipoItem = 'canais';
            }
        }

        $grupos[$tipoItem][] = $item;
    }

    // Filtra pelo tipo selecionado nas abas
    if ($typeFilter !== '' && isset($grupos[$typeFilter])) {
        $resultadosGrupos = [$typeFilter => $grupos[$typeFilter]];
    } else {
        // Remove grupos vazios para exibição
        foreach ($grupos as $tipo => $lista) {
            if (!empty($lista)) {
                $resultadosGrupos[$tipo] = $lista;
            }
        }
    }

    // Ordem de exibição preferida
    $ordemExibicao = ['filme', 'serie', 'anime', 'dorama', 'canais', 'eventos', 'outros'];
    uksort($resultadosGrupos, function ($a, $b) use ($ordemExibicao) {
        $pa = array_search($a, $ordemExibicao, true) ?: 99;
        $pb = array_search($b, $ordemExibicao, true) ?: 99;
        return $pa <=> $pb;
    });
}

// Nomes dos grupos
$nomesGrupos = [
    'filme'   => 'Filmes',
    'serie'   => 'Séries',
    'anime'   => 'Animes',
    'dorama'  => 'Doramas',
    'canais'  => 'Canais',
    'eventos' => 'Eventos',
    'outros'  => 'Outros',
];

include __DIR__ . '/includes/header.php';
?>

<main class="site-main">
    <div class="container">
        <header class="search-page-header">
            <h1 class="section-title" style="font-size: 1.6rem;">
                <?php if ($q !== ''): ?>
                    Resultados para <span class="search-term">"<?= e($q) ?>"</span>
                <?php else: ?>
                    Buscar conteúdo
                <?php endif; ?>
            </h1>

            <?php if ($q === ''): ?>
                <div class="empty-state" style="padding-top: 30px;">
                    <i class="fas fa-search"></i>
                    <h3>Digite algo para buscar</h3>
                    <p>Filmes, séries, animes, doramas, canais e eventos.</p>
                </div>
            <?php else: ?>
                <!-- Abas por tipo -->
                <?php if (!empty($resultadosGrupos)): ?>
                    <div class="search-tabs">
                        <a href="buscar.php?q=<?= urlencode($q) ?>" class="<?= $typeFilter === '' ? 'active' : '' ?>">
                            Todos (<?= array_sum(array_map('count', $resultadosGrupos)) ?>)
                        </a>
                        <?php foreach ($resultadosGrupos as $tipo => $lista): ?>
                            <a
                                href="buscar.php?q=<?= urlencode($q) ?>&tipo=<?= urlencode($tipo) ?>"
                                class="<?= $typeFilter === $tipo ? 'active' : '' ?>"
                            >
                                <?= e($nomesGrupos[$tipo] ?? ucfirst($tipo)) ?> (<?= count($lista) ?>)
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (empty($resultadosGrupos)): ?>
                    <div class="empty-state">
                        <i class="fas fa-film"></i>
                        <h3>Nenhum resultado encontrado</h3>
                        <p>Tente outro termo, como "matrix", "friends" ou "one piece".</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($resultadosGrupos as $tipo => $lista): ?>
                        <section style="margin-top: 28px;">
                            <h2 class="section-title"><?= e($nomesGrupos[$tipo] ?? ucfirst($tipo)) ?></h2>

                            <?php if ($tipo === 'canais'): ?>
                                <div class="channels-grid">
                                    <?php foreach ($lista as $item): ?>
                                        <div class="channel-card">
                                            <?php $logo = item_image($item); ?>
                                            <?php if ($logo !== ''): ?>
                                                <img class="channel-logo" src="<?= e($logo) ?>" alt="<?= e(item_title($item)) ?>">
                                            <?php else: ?>
                                                <div class="channel-logo"><i class="fas fa-tv"></i></div>
                                            <?php endif; ?>
                                            <h3><?= e(item_title($item)) ?></h3>
                                            <p>Canal</p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php elseif ($tipo === 'eventos'): ?>
                                <div class="events-list">
                                    <?php foreach ($lista as $item): ?>
                                        <div class="event-card">
                                            <span class="event-status live"></span>
                                            <div class="event-info">
                                                <h3><?= e(item_title($item)) ?></h3>
                                                <p><?= e((string)($item['status'] ?? 'Evento')) ?></p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="grid-content">
                                    <?php foreach ($lista as $item): ?>
                                        <?php render_card($item, $tipo === 'outros' ? 'filme' : $tipo); ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </section>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endif; ?>
        </header>

        <?php api_debug_render_block(); ?>
    </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
