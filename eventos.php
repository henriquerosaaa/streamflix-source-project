<?php
/**
 * ============================================================
 * EVENTOS — eventos esportivos ao vivo e próximos
 * ============================================================
 */

require_once __DIR__ . '/functions.php';

$pageTitle = 'Eventos Esportivos';

// Busca eventos ao vivo
$dataLive = api_get('/lista?category=eventos&status=live&format=json');
$eventosLive = api_items($dataLive ?? []);

// Busca eventos próximos
$dataUpcoming = api_get('/lista?category=eventos&status=upcoming&format=json');
$eventosUpcoming = api_items($dataUpcoming ?? []);

// Busca eventos finalizados
$dataFinished = api_get('/lista?category=eventos&status=finished&format=json');
$eventosFinished = api_items($dataFinished ?? []);

/**
 * Normaliza um evento para o formato da view.
 */
function normalize_event(array $item): array
{
    $statusRaw = strtolower((string)($item['status'] ?? $item['estado'] ?? ''));
    $status = 'upcoming';
    if (in_array($statusRaw, ['live', 'ao_vivo', 'ao vivo', 'playing', 'now'], true)) {
        $status = 'live';
    } elseif (in_array($statusRaw, ['finished', 'finalizado', 'ended', 'done'], true)) {
        $status = 'finished';
    } elseif ($statusRaw !== '') {
        $status = 'upcoming';
    }

    return [
        'titulo'    => (string)($item['titulo'] ?? $item['title'] ?? $item['nome'] ?? $item['evento'] ?? 'Evento'),
        'liga'      => (string)($item['liga'] ?? $item['league'] ?? $item['campeonato'] ?? $item['competicao'] ?? ''),
        'esporte'   => (string)($item['esporte'] ?? $item['sport'] ?? ''),
        'status'    => $status,
        'hora'      => (string)($item['hora'] ?? $item['time'] ?? $item['inicio'] ?? ''),
        'placar'    => (string)($item['placar'] ?? $item['score'] ?? ''),
        'canal'     => (string)($item['canal'] ?? $item['channel'] ?? ''),
        'image'     => normalize_image_url((string)($item['image'] ?? $item['logo'] ?? $item['thumb'] ?? '')),
        'id'        => (string)($item['id'] ?? ''),
    ];
}

$liveList      = array_map('normalize_event', $eventosLive);
$upcomingList  = array_map('normalize_event', $eventosUpcoming);
$finishedList  = array_map('normalize_event', $eventosFinished);

include __DIR__ . '/includes/header.php';
?>

<main class="site-main">
    <div class="container">
        <header class="search-page-header">
            <h1 class="section-title" style="font-size: 1.8rem;">Eventos Esportivos</h1>
            <p class="form-text" style="font-size: 0.95rem;">
                <i class="fas fa-futbol" style="color: var(--accent);"></i>
                Acompanhe jogos ao vivo e próximas partidas
            </p>
        </header>

        <?php if (empty($liveList) && empty($upcomingList) && empty($finishedList)): ?>
            <div class="empty-state">
                <i class="fas fa-futbol"></i>
                <h3>Nenhum evento no momento</h3>
                <p>A API não retornou eventos. Tente novamente mais tarde.</p>
            </div>
        <?php endif; ?>

        <?php if (!empty($liveList)): ?>
            <h2 class="section-title"><i class="fas fa-circle" style="color: var(--danger); font-size: 0.8rem;"></i> Ao Vivo Agora</h2>
            <div class="events-list">
                <?php foreach ($liveList as $evento): ?>
                    <div class="event-card">
                        <span class="event-status live"></span>
                        <div class="event-info">
                            <?php if ($evento['image'] !== ''): ?>
                                <img src="<?= e($evento['image']) ?>" alt="<?= e($evento['titulo']) ?>" style="width: 100%; max-width: 240px; border-radius: 8px; margin-bottom: 10px;">
                            <?php endif; ?>
                            <?php if ($evento['liga'] !== ''): ?>
                                <p class="event-league"><?= e($evento['liga']) ?></p>
                            <?php endif; ?>
                            <h3><?= e($evento['titulo']) ?></h3>
                            <p>
                                <?php if ($evento['placar'] !== ''): ?>
                                    <strong style="color: var(--accent);"><?= e($evento['placar']) ?></strong> &middot;
                                <?php endif; ?>
                                <?= e($evento['esporte'] !== '' ? $evento['esporte'] : 'Esporte') ?>
                            </p>
                        </div>
                        <?php if ($evento['canal'] !== ''): ?>
                            <span class="meta-badge"><i class="fas fa-tv"></i> <?= e($evento['canal']) ?></span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($upcomingList)): ?>
            <h2 class="section-title" style="margin-top: 40px;">Próximos Eventos</h2>
            <div class="events-list">
                <?php foreach (array_slice($upcomingList, 0, 20) as $evento): ?>
                    <div class="event-card">
                        <span class="event-status upcoming"></span>
                        <div class="event-info">
                            <?php if ($evento['image'] !== ''): ?>
                                <img src="<?= e($evento['image']) ?>" alt="<?= e($evento['titulo']) ?>" style="width: 100%; max-width: 240px; border-radius: 8px; margin-bottom: 10px;">
                            <?php endif; ?>
                            <?php if ($evento['liga'] !== ''): ?>
                                <p class="event-league"><?= e($evento['liga']) ?></p>
                            <?php endif; ?>
                            <h3><?= e($evento['titulo']) ?></h3>
                            <p>
                                <?php if ($evento['hora'] !== ''): ?>
                                    <i class="fas fa-clock"></i> <?= e($evento['hora']) ?> &middot;
                                <?php endif; ?>
                                <?= e($evento['esporte'] !== '' ? $evento['esporte'] : 'Esporte') ?>
                            </p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($finishedList)): ?>
            <h2 class="section-title" style="margin-top: 40px;">Resultados Recentes</h2>
            <div class="events-list">
                <?php foreach (array_slice($finishedList, 0, 12) as $evento): ?>
                    <div class="event-card">
                        <span class="event-status finished"></span>
                        <div class="event-info">
                            <?php if ($evento['image'] !== ''): ?>
                                <img src="<?= e($evento['image']) ?>" alt="<?= e($evento['titulo']) ?>" style="width: 100%; max-width: 240px; border-radius: 8px; margin-bottom: 10px;">
                            <?php endif; ?>
                            <?php if ($evento['liga'] !== ''): ?>
                                <p class="event-league"><?= e($evento['liga']) ?></p>
                            <?php endif; ?>
                            <h3><?= e($evento['titulo']) ?></h3>
                            <p>
                                <?php if ($evento['placar'] !== ''): ?>
                                    <strong style="color: var(--text-muted);"><?= e($evento['placar']) ?></strong> &middot;
                                <?php endif; ?>
                                Finalizado
                            </p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php api_debug_render_block(); ?>
    </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
