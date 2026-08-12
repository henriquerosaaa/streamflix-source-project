<?php
/**
 * ============================================================
 * CANAIS — lista de canais ao vivo e grade de programação
 * ============================================================
 */

require_once __DIR__ . '/functions.php';

/**
 * Formata um horário no formato XMLTV (YYYYMMDDHHMMSS +ZZZZ) para HH:MM.
 */
function format_xmltv_time(?string $raw): string
{
    if (!$raw) return '--:--';
    if (preg_match('/^(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})/', $raw, $m)) {
        return sprintf('%02d:%02d', (int)$m[4], (int)$m[5]);
    }
    return '--:--';
}

$pageTitle = 'Canais ao Vivo';

// Lista de canais
$data = api_get('/lista?category=canais&format=json');
$canais = [];
if (isset($data['data']) && is_array($data['data'])) {
    $canais = normalize_items($data['data']);
} else {
    $canais = api_items($data ?? []);
}

// Converte para formato padronizado
$canaisList = [];
foreach ($canais as $canal) {
    if (is_string($canal)) {
        $canaisList[] = [
            'nome' => $canal,
            'logo' => '',
            'id'   => $canal,
        ];
        continue;
    }

    $canaisList[] = [
        'nome'  => (string)($canal['nome'] ?? $canal['name'] ?? $canal['title'] ?? $canal['channel'] ?? 'Canal'),
        'logo'  => normalize_image_url((string)($canal['logo_url'] ?? $canal['logo'] ?? $canal['image'] ?? $canal['img'] ?? '')),
        'embed' => (string)($canal['embed_url'] ?? $canal['url'] ?? ''),
        'id'    => (string)($canal['id'] ?? $canal['canais'] ?? $canal['channel_id'] ?? ''),
        'categoria' => (string)($canal['categoria'] ?? $canal['category'] ?? ''),
    ];
}

// Tenta carregar a grade XMLTV (best-effort; converte para dados simples)
$schedule = null;
$xmlData  = null;
if (function_exists('simplexml_load_string')) {
    $url = API_URL . '/lista?category=guia';
    $xmlString = @file_get_contents($url);
    if ($xmlString !== false && trim($xmlString) !== '') {
        $parsed = @simplexml_load_string($xmlString);
        if ($parsed !== false) {
            $schedule = $parsed;
        }
    }
}

include __DIR__ . '/includes/header.php';
?>

<main class="site-main">
    <div class="container">
        <header class="search-page-header">
            <h1 class="section-title" style="font-size: 1.8rem;">Canais ao Vivo</h1>
            <p class="form-text" style="font-size: 0.95rem;">
                <i class="fas fa-satellite-dish" style="color: var(--accent);"></i>
                <?= count($canaisList) ?> canais disponíveis na grade
            </p>
        </header>

        <?php if (empty($canaisList)): ?>
            <div class="empty-state">
                <i class="fas fa-tv"></i>
                <h3>Nenhum canal encontrado</h3>
                <p>A API não retornou canais no momento. Tente novamente mais tarde.</p>
            </div>
        <?php else: ?>
            <div class="channels-grid">
                <?php foreach ($canaisList as $canal): ?>
                    <div class="channel-card" title="<?= e($canal['nome']) ?>">
                        <?php if ($canal['logo'] !== ''): ?>
                            <img
                                class="channel-logo"
                                src="<?= e($canal['logo']) ?>"
                                alt="<?= e($canal['nome']) ?>"
                                onerror="this.replaceWith(Object.assign(document.createElement('div'), {className: 'channel-logo', innerHTML: '<i class=\'fas fa-tv\'></i>'}))"
                            >
                        <?php else: ?>
                            <div class="channel-logo"><i class="fas fa-tv"></i></div>
                        <?php endif; ?>

                        <h3><?= e($canal['nome']) ?></h3>
                        <?php if ($canal['categoria'] !== ''): ?>
                            <p><?= e($canal['categoria']) ?></p>
                        <?php else: ?>
                            <p>Canal ao vivo</p>
                        <?php endif; ?>

                        <span class="status-live"><span class="dot"></span> Ao vivo</span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($schedule !== null): ?>
            <div style="margin-top: 48px;">
                <h2 class="section-title">Grade de Programação</h2>

                <?php
                // Converte o XMLTV em uma tabela simples (best-effort)
                $rows = [];
                if (isset($schedule->programme)) {
                    foreach ($schedule->programme as $prog) {
                        $channelAttr = (string)($prog['channel'] ?? '');
                        $startAttr   = (string)($prog['start'] ?? '');
                        $stopAttr    = (string)($prog['stop'] ?? '');
                        $titleNode   = $prog->title ?? null;
                        $title       = $titleNode !== null ? trim((string)$titleNode) : 'Programação';

                        // Formata horário (formato XMLTV: 20260101080000 +0000)
                        $horaIni = format_xmltv_time($startAttr);
                        $horaFim = format_xmltv_time($stopAttr);

                        $rows[] = [
                            'canal' => $channelAttr,
                            'inicio' => $horaIni,
                            'fim'    => $horaFim,
                            'titulo' => $title,
                        ];
                    }
                }
                ?>

                <?php if (!empty($rows)): ?>
                    <div style="overflow-x: auto;">
                        <table class="schedule-table">
                            <thead>
                                <tr>
                                    <th>Canal</th>
                                    <th>Início</th>
                                    <th>Término</th>
                                    <th>Programa</th>
                                    <th>Progresso</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($rows, 0, 30) as $row): ?>
                                    <tr>
                                        <td><strong><?= e($row['canal']) ?></strong></td>
                                        <td><?= e($row['inicio']) ?></td>
                                        <td><?= e($row['fim']) ?></td>
                                        <td><?= e($row['titulo']) ?></td>
                                        <td style="min-width: 140px;">
                                            <div class="progress-bar"><span style="width: 45%"></span></div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="form-text">Grade indisponível no momento.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php api_debug_render_block(); ?>
    </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
