<?php
/**
 * ============================================================
 * FUNÇÕES AUXILIARES
 * ============================================================
 * Consumo da API, cache, normalização de dados e helpers de UI.
 */

require_once __DIR__ . '/config.php';

// ------------------------------------------------------------------
// Contas (JSON)
// ------------------------------------------------------------------

/**
 * Caminho do arquivo JSON de contas.
 */
function accounts_file_path(): string
{
    $dir = BASE_PATH . '/database/store';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    return $dir . '/accounts.json';
}

/**
 * Le o arquivo de contas.
 */
function accounts_read_all(): array
{
    $file = accounts_file_path();
    if (!file_exists($file)) {
        return [];
    }

    $raw = json_decode((string)file_get_contents($file), true);
    if (!is_array($raw)) {
        return [];
    }

    // Compatibilidade com formato { users: [...] }.
    if (isset($raw['users']) && is_array($raw['users'])) {
        $raw = $raw['users'];
    }

    return array_values(array_filter($raw, 'is_array'));
}

/**
 * Persiste a lista completa de contas.
 */
function accounts_write_all(array $accounts): void
{
    $file = accounts_file_path();
    file_put_contents(
        $file,
        json_encode(array_values($accounts), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
}

/**
 * Busca conta por e-mail.
 */
function account_find_by_email(string $email): ?array
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return null;
    }

    foreach (accounts_read_all() as $account) {
        if (strtolower((string)($account['email'] ?? '')) === $email) {
            return $account;
        }
    }

    return null;
}

/**
 * Busca conta por ID.
 */
function account_find_by_id(int $id): ?array
{
    foreach (accounts_read_all() as $account) {
        if ((int)($account['id'] ?? 0) === $id) {
            return $account;
        }
    }

    return null;
}

/**
 * Sincroniza usuario no banco SQL para manter compatibilidade de favoritos/historico.
 */
function account_sync_to_sql(array $account): void
{
    try {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ?');
        $stmt->execute([(int)$account['id']]);
        $exists = $stmt->fetch();

        if ($exists) {
            $upd = $pdo->prepare('UPDATE users SET name = ?, email = ?, password = ? WHERE id = ?');
            $upd->execute([
                (string)$account['name'],
                (string)$account['email'],
                (string)$account['password'],
                (int)$account['id'],
            ]);
            return;
        }

        $ins = $pdo->prepare('INSERT INTO users (id, name, email, password, created_at) VALUES (?, ?, ?, ?, ?)');
        $ins->execute([
            (int)$account['id'],
            (string)$account['name'],
            (string)$account['email'],
            (string)$account['password'],
            (string)($account['created_at'] ?? date('Y-m-d H:i:s')),
        ]);
    } catch (Throwable $e) {
        error_log('Falha ao sincronizar conta no SQL: ' . $e->getMessage());
    }
}

/**
 * Cria uma conta em JSON e retorna o registro criado.
 */
function account_create(string $name, string $email, string $passwordHash): array
{
    $accounts = accounts_read_all();
    $maxId = 0;
    foreach ($accounts as $acc) {
        $maxId = max($maxId, (int)($acc['id'] ?? 0));
    }

    $account = [
        'id'         => $maxId + 1,
        'name'       => trim(preg_replace('/\s+/', ' ', $name)) ?: 'Usuario',
        'email'      => strtolower(trim($email)),
        'password'   => $passwordHash,
        'created_at' => date('Y-m-d H:i:s'),
    ];

    $accounts[] = $account;
    accounts_write_all($accounts);
    account_sync_to_sql($account);

    return $account;
}

/**
 * Migra usuario legado do SQL para JSON quando necessario.
 */
function account_migrate_legacy_from_sql(string $email): ?array
{
    try {
        $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([strtolower(trim($email))]);
        $user = $stmt->fetch();

        if (!$user) {
            return null;
        }

        $account = [
            'id'         => (int)$user['id'],
            'name'       => (string)$user['name'],
            'email'      => (string)$user['email'],
            'password'   => (string)$user['password'],
            'created_at' => (string)($user['created_at'] ?? date('Y-m-d H:i:s')),
        ];

        $accounts = accounts_read_all();
        $accounts[] = $account;
        accounts_write_all($accounts);

        return $account;
    } catch (Throwable $e) {
        return null;
    }
}

// ------------------------------------------------------------------
// Depuracao da API
// ------------------------------------------------------------------

/**
 * Armazena snapshots das respostas da API para exibicao opcional na view.
 */
$GLOBALS['api_debug_payloads'] = [];

/**
 * Habilita depuracao quando ?debug_api=1 estiver presente na URL.
 */
function api_debug_enabled(): bool
{
    return isset($_GET['debug_api']) && $_GET['debug_api'] === '1';
}

/**
 * Guarda um dump resumido da resposta recebida para inspecao no navegador.
 */
function api_debug_capture(string $endpoint, $payload): void
{
    if (!api_debug_enabled()) {
        return;
    }

    $GLOBALS['api_debug_payloads'][] = [
        'endpoint' => $endpoint,
        'payload'  => $payload,
    ];
}

/**
 * Renderiza os dumps de depuracao de API capturados durante a request.
 */
function api_debug_render_block(): void
{
    if (!api_debug_enabled() || empty($GLOBALS['api_debug_payloads'])) {
        return;
    }
    ?>
    <section class="container" style="margin-top: 24px; margin-bottom: 24px;">
        <h2 class="section-title">Depuracao da API (JSON)</h2>
        <?php foreach ($GLOBALS['api_debug_payloads'] as $entry): ?>
            <details style="margin-top: 12px; border: 1px solid rgba(255,255,255,0.1); border-radius: 8px;">
                <summary style="cursor: pointer; padding: 10px 12px; font-weight: 600;">
                    <?= e($entry['endpoint']) ?>
                </summary>
                <pre style="white-space: pre-wrap; padding: 12px; margin: 0; max-height: 360px; overflow: auto;"><?= e(print_r($entry['payload'], true)) ?></pre>
            </details>
        <?php endforeach; ?>
    </section>
    <?php
}

// ------------------------------------------------------------------
// Consumo da API com cache
// ------------------------------------------------------------------

/**
 * Busca um endpoint da API com cache em arquivo.
 *
 * @param string $path   Caminho do endpoint (ex.: "/lista?category=filme")
 * @param int    $ttl    Tempo de vida do cache em segundos
 * @return array|null    Dados decodificados ou null em caso de falha
 */
function api_get(string $path, int $ttl = CACHE_TTL): ?array
{
    $cacheDir = BASE_PATH . '/cache';
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0775, true);
    }

    // Chave de cache baseada no endpoint
    $key = md5($path);
    $cacheFile = $cacheDir . '/api_' . $key . '.json';

    // Usa o cache se ainda for válido
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
        $cached = file_get_contents($cacheFile);
        $data = json_decode($cached, true);
        if (is_array($data)) {
            api_debug_capture($path . ' [cache]', $data);
            return $data;
        }
    }

    $url = API_URL . $path;

    // Tenta com cURL primeiro; se não disponível, usa file_get_contents
    $json = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT      => 'StreamFlix/1.0 (+' . SITE_NAME . ')',
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $json = curl_exec($ch);
        if ($json === false) {
            error_log('cURL erro em ' . $url . ': ' . curl_error($ch));
        }
        curl_close($ch);
    } elseif (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 8,
                'header'  => "Accept: application/json\r\nUser-Agent: " . SITE_NAME . "/1.0\r\n",
            ],
            'ssl' => [
                'verify_peer'      => false,
                'verify_peer_name' => false,
            ],
        ]);
        $json = @file_get_contents($url, false, $ctx);
        if ($json === false) {
            error_log('file_get_contents falhou em ' . $url);
        }
    }

    if ($json === null || $json === false || trim($json) === '') {
        // Fallback: cache expirado pode salvar a página
        if (file_exists($cacheFile)) {
            $stale = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($stale)) {
                api_debug_capture($path . ' [stale-cache]', $stale);
                return $stale;
            }
        }
        return null;
    }

    $data = json_decode($json, true);
    if (!is_array($data)) {
        error_log('JSON inválido de ' . $url . ': ' . substr($json, 0, 200));
        return null;
    }

    file_put_contents($cacheFile, $json, LOCK_EX);
    api_debug_capture($path, $data);
    return $data;
}

/**
 * Detecta se um array eh associativo.
 */
function is_assoc_array(array $arr): bool
{
    return array_keys($arr) !== range(0, count($arr) - 1);
}

/**
 * Wrapper para lowercase com fallback sem mbstring.
 */
function sf_lower(string $value): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($value) : strtolower($value);
}

/**
 * Wrapper para strpos multibyte-safe com fallback.
 */
function sf_strpos(string $haystack, string $needle)
{
    return function_exists('mb_strpos') ? mb_strpos($haystack, $needle) : strpos($haystack, $needle);
}

/**
 * Identifica titulos invalidos para exibicao (ID puro, verificacao anti-bot etc.).
 */
function is_unusable_title(string $value, string $id = ''): bool
{
    $title = trim($value);
    if ($title === '') {
        return true;
    }

    $lower = sf_lower($title);
    if (in_array($lower, ['verificacao', 'verificação', 'checking your browser', 'just a moment'], true)) {
        return true;
    }

    if (preg_match('/^\d+$/', $title)) {
        return true;
    }

    if ($id !== '' && $title === $id) {
        return true;
    }

    return false;
}

/**
 * Merge de campos sem sobrescrever valores ja preenchidos no item atual.
 */
function merge_missing_item_fields(array $current, array $fallback): array
{
    foreach ($fallback as $key => $value) {
        if (!array_key_exists($key, $current) || $current[$key] === '' || $current[$key] === null) {
            $current[$key] = $value;
        }
    }

    return $current;
}

// ------------------------------------------------------------------
// Normalização dos dados da API
// ------------------------------------------------------------------

/**
 * Extrai uma lista de itens de uma resposta da API.
 * A API pode retornar os dados em formatos diferentes conforme o endpoint.
 */
function api_items(array $data): array
{
    // Caso comum: a API responde com { success: true, data: [...] }
    if (isset($data['data']) && is_array($data['data'])) {
        if (!is_assoc_array($data['data'])) {
            return normalize_items($data['data']);
        }

        // Ex.: pesquisa pode trazer data.channels e data.events
        $merged = [];
        foreach ($data['data'] as $chunk) {
            if (is_array($chunk)) {
                $merged = array_merge($merged, normalize_items($chunk));
            }
        }
        if (!empty($merged)) {
            return $merged;
        }
    }

    foreach (['itens', 'items', 'results', 'data', 'lista', 'conteudos', 'filmes'] as $key) {
        if (isset($data[$key]) && is_array($data[$key])) {
            return normalize_items($data[$key]);
        }
    }

    if ($data === []) {
        return [];
    }

    // Array já é uma lista (chaves numéricas)
    $isList = true;
    foreach (array_keys($data) as $k) {
        if (!is_int($k)) {
            $isList = false;
            break;
        }
    }
    if ($isList) {
        return normalize_items($data);
    }

    return [];
}

/**
 * Normaliza os itens retornados pela API.
 * A API de liste retorna, em geral, uma lista de strings (IDs).
 * Converte cada string em array ['id' => ...] para as views.
 */
function normalize_items(array $items): array
{
    $result = [];
    foreach ($items as $item) {
        if (is_string($item) || is_int($item)) {
            $result[] = ['id' => (string)$item];
        } elseif (is_array($item)) {
            $result[] = $item;
        }
    }
    return $result;
}

/**
 * Obtém o ID (TMDB ou IMDb) de um item retornado pela API.
 */
function item_id(array $item): string
{
    foreach (['id', 'tmdb_id', 'imdb_id', 'codigo', 'slug'] as $key) {
        if (isset($item[$key]) && $item[$key] !== '' && $item[$key] !== null) {
            return (string)$item[$key];
        }
    }
    return '';
}

/**
 * Obtém o título de um item.
 */
function item_title(array $item): string
{
    $id = item_id($item);
    foreach (['title', 'titulo', 'nome', 'name', 'original_title'] as $key) {
        if (isset($item[$key]) && $item[$key] !== '') {
            $candidate = trim((string)$item[$key]);
            if (!is_unusable_title($candidate, $id)) {
                return $candidate;
            }
        }
    }
    if ($id !== '') {
        return 'Conteudo ' . $id;
    }

    return 'Conteudo indisponivel';
}

/**
 * Gera URL de placeholder quando a API nao retorna poster.
 */
function item_placeholder_image(array $item): string
{
    $title = '';
    foreach (['title', 'titulo', 'nome', 'name'] as $key) {
        if (!empty($item[$key]) && is_string($item[$key])) {
            $title = trim((string)$item[$key]);
            break;
        }
    }

    if ($title === '') {
        $id = item_id($item);
        $title = $id !== '' ? ('Conteudo ' . $id) : 'StreamFlix';
    }

    return 'https://placehold.co/342x513/1a1e27/f3f5f9?text=' . rawurlencode($title);
}

/**
 * Normaliza URL de imagem retornada pela API.
 */
function normalize_image_url(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    if (preg_match('~^https?://~i', $value)) {
        return $value;
    }

    return API_URL . '/' . ltrim($value, '/');
}

/**
 * Obtém a URL de imagem (pôster/capa) de um item.
 * A API entrega links apontando para o próprio domínio — usa-os direto.
 * Caso contrário, tenta construir a partir do TMDB/IMDb.
 */
function item_image(array $item): string
{
    foreach (['cover', 'poster', 'image', 'img', 'poster_path', 'capa', 'thumb', 'thumbnail', 'logo', 'logo_url'] as $key) {
        if (isset($item[$key]) && is_string($item[$key]) && $item[$key] !== '') {
            return normalize_image_url((string)$item[$key]);
        }
    }

    return item_placeholder_image($item);
}

/**
 * Obtém o ano de um item, se houver.
 */
function item_year(array $item): string
{
    foreach (['year', 'ano', 'release_date', 'first_air_date', 'data'] as $key) {
        if (isset($item[$key]) && $item[$key] !== '') {
            $val = (string)$item[$key];
            if (preg_match('/\d{4}/', $val, $m)) {
                return $m[0];
            }
        }
    }
    return '';
}

/**
 * Obtém a nota/avaliação de um item.
 */
function item_rating(array $item): string
{
    foreach (['rating', 'vote_average', 'nota', 'score'] as $key) {
        if (isset($item[$key]) && $item[$key] !== '') {
            $val = (float)$item[$key];
            if ($val > 0 && $val <= 10) {
                return number_format($val, 1, '.', '');
            }
            if ($val > 10) {
                return number_format($val / 10, 1, '.', '');
            }
        }
    }
    return '';
}

/**
 * Monta o link de detalhes de um item.
 */
function item_link(array $item, string $fallbackType = 'filme'): string
{
    // URLs da própria API (player externo) não devem ser usadas como link de card
    foreach (['link', 'url', 'embed_url'] as $urlKey) {
        if (!empty($item[$urlKey]) && is_string($item[$urlKey])) {
            $candidate = (string)$item[$urlKey];
            if (strpos($candidate, 'superflixapi') === false) {
                return $candidate;
            }
        }
    }

    $id = item_id($item);
    $type = 'filme';

    // Detecta o tipo a partir de campos comuns
    foreach (['type', 'categoria', 'media_type'] as $key) {
        if (isset($item[$key]) && is_string($item[$key])) {
            $t = strtolower($item[$key]);
            if (in_array($t, ['filme', 'movie', 'serie', 'tv', 'anime', 'dorama'], true)) {
                $type = $t;
                break;
            }
        }
    }

    if ($type === 'movie') {
        $type = 'filme';
    }
    if ($type === 'tv' || $type === 'series') {
        $type = 'serie';
    }

    return 'detalhes.php?id=' . urlencode($id) . '&type=' . urlencode($type);
}

/**
 * Parser de catalogo via regex para ambientes sem ext-dom.
 */
function parse_catalog_html_regex(string $html, string $fallbackType): array
{
    $html = trim($html);
    if ($html === '') {
        return [];
    }

    $map = [];

    if (!preg_match_all('~https://superflixapi\.pro/(filme|serie)/([^"\'\s<>]+)~i', $html, $routeMatches, PREG_SET_ORDER)) {
        return [];
    }

    foreach ($routeMatches as $route) {
        $routeType = strtolower((string)$route[1]) === 'serie' ? 'serie' : 'filme';
        $fallbackId = trim((string)$route[2]);
        if ($fallbackId === '') {
            continue;
        }

        $type = in_array($fallbackType, ['filme', 'serie', 'anime', 'dorama'], true) ? $fallbackType : $routeType;

        $pos = strpos($html, $route[0]);
        $window = '';
        if ($pos !== false) {
            $start = max(0, $pos - 2500);
            $window = substr($html, $start, 5000);
        }
        if ($window === '') {
            $window = $html;
        }

        $title = '';
        $image = '';
        $tmdbId = '';
        $imdbId = '';
        $year = '';

        if (preg_match('~<img[^>]+alt=["\']([^"\']+)["\'][^>]*>~iu', $window, $mTitleAlt)) {
            $title = html_entity_decode(trim((string)$mTitleAlt[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if (preg_match('~<img[^>]+src=["\']([^"\']+)["\'][^>]*>~iu', $window, $mImage)) {
            $image = normalize_image_url((string)$mImage[1]);
        }

        if (preg_match('~data-msg=["\'][^"\']*tmdb[^"\']*["\'][^>]*data-copy=["\']([^"\']+)["\']~iu', $window, $mTmdb)) {
            $tmdbId = trim((string)$mTmdb[1]);
        }

        if (preg_match('~data-msg=["\'][^"\']*imdb[^"\']*["\'][^>]*data-copy=["\']([^"\']+)["\']~iu', $window, $mImdb)) {
            $imdbId = trim((string)$mImdb[1]);
        }

        if (preg_match('/\b(19|20)\d{2}\b/', $window, $mYear)) {
            $year = $mYear[0];
        }

        $id = $tmdbId !== '' ? $tmdbId : ($imdbId !== '' ? $imdbId : $fallbackId);
        if ($id === '') {
            continue;
        }

        $normalized = [
            'id'       => $id,
            'title'    => $title,
            'name'     => $title,
            'image'    => $image,
            'cover'    => $image,
            'link'     => $route[0],
            'url'      => $route[0],
            'tmdb_id'  => $tmdbId,
            'imdb_id'  => $imdbId,
            'year'     => $year,
            'type'     => $type,
            'category' => $type,
        ];

        foreach ([$id, $tmdbId, $imdbId, $fallbackId] as $indexId) {
            if ($indexId !== '') {
                $map[$indexId] = $normalized;
            }
        }
    }

    return array_values($map);
}

/**
 * Parseia o HTML de catalogo publico da Superflix para extrair metadados.
 */
function parse_catalog_html(string $html, string $fallbackType): array
{
    if (trim($html) === '') {
        return [];
    }

    // Ambiente sem extensão DOM/XML: evita HTTP 500.
    if (!class_exists('DOMDocument') || !class_exists('DOMXPath')) {
        return parse_catalog_html_regex($html, $fallbackType);
    }

    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $loaded = $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    libxml_clear_errors();

    if (!$loaded) {
        return [];
    }

    $xpath = new DOMXPath($dom);
    $nodes = $xpath->query("//button[starts-with(@data-copy, 'https://superflixapi.pro/filme/') or starts-with(@data-copy, 'https://superflixapi.pro/serie/')]");
    if (!$nodes || $nodes->length === 0) {
        return [];
    }

    $map = [];

    foreach ($nodes as $btn) {
        $publicLink = trim((string)$btn->getAttribute('data-copy'));
        if (!preg_match('~https://superflixapi\.pro/(filme|serie)/([^/?#]+)~i', $publicLink, $m)) {
            continue;
        }

        $routeType = strtolower($m[1]) === 'serie' ? 'serie' : 'filme';
        $type = in_array($fallbackType, ['filme', 'serie', 'anime', 'dorama'], true) ? $fallbackType : $routeType;

        $cardNodeList = $xpath->query("ancestor::div[contains(@class, 'group/card')][1]", $btn);
        $card = ($cardNodeList && $cardNodeList->length > 0) ? $cardNodeList->item(0) : null;
        if (!$card) {
            continue;
        }

        $imgNode = $xpath->query('.//img[@src][1]', $card);
        $img = ($imgNode && $imgNode->length > 0) ? $imgNode->item(0) : null;

        $image = $img ? normalize_image_url((string)$img->getAttribute('src')) : '';
        $title = $img ? trim((string)$img->getAttribute('alt')) : '';

        $buttonNodes = $xpath->query('.//button[@data-copy]', $card);
        $tmdbId = '';
        $imdbId = '';

        if ($buttonNodes) {
            foreach ($buttonNodes as $metaBtn) {
                $msg = sf_lower((string)$metaBtn->getAttribute('data-msg'));
                $copy = trim((string)$metaBtn->getAttribute('data-copy'));

                if ($copy === '') {
                    continue;
                }

                if (strpos($msg, 'titulo') !== false && $title === '') {
                    $title = $copy;
                } elseif (strpos($msg, 'tmdb') !== false) {
                    $tmdbId = $copy;
                } elseif (strpos($msg, 'imdb') !== false) {
                    $imdbId = $copy;
                }
            }
        }

        $fallbackId = trim((string)$m[2]);
        $id = $tmdbId !== '' ? $tmdbId : ($imdbId !== '' ? $imdbId : $fallbackId);
        if ($id === '') {
            continue;
        }

        $year = '';
        $text = trim(preg_replace('/\s+/', ' ', (string)$card->textContent));
        if (preg_match('/\b(19|20)\d{2}\b/', $text, $yearMatch)) {
            $year = $yearMatch[0];
        }

        $normalized = [
            'id'       => $id,
            'title'    => $title,
            'name'     => $title,
            'image'    => $image,
            'cover'    => $image,
            'link'     => $publicLink,
            'url'      => $publicLink,
            'tmdb_id'  => $tmdbId,
            'imdb_id'  => $imdbId,
            'year'     => $year,
            'type'     => $type,
            'category' => $type,
        ];

        foreach ([$id, $tmdbId, $imdbId, $fallbackId] as $indexId) {
            if ($indexId !== '') {
                $map[$indexId] = $normalized;
            }
        }
    }

    return array_values($map);
}

/**
 * Retorna a lista de metadados de uma categoria usando apenas o dominio da API.
 */
function get_category_catalog(string $category, int $ttl = CACHE_TTL): array
{
    static $memory = [];

    $category = strtolower($category);
    if (isset($memory[$category])) {
        return $memory[$category];
    }

    $routes = [
        'filme'  => '/filmes',
        'serie'  => '/series',
        'anime'  => '/animes',
        'dorama' => '/doramas',
    ];

    if (!isset($routes[$category])) {
        $memory[$category] = [];
        return [];
    }

    $cacheDir = BASE_PATH . '/cache';
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0775, true);
    }

    $cacheFile = $cacheDir . '/catalog_' . $category . '.json';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
        $cached = json_decode((string)file_get_contents($cacheFile), true);
        if (is_array($cached)) {
            $memory[$category] = $cached;
            return $cached;
        }
    }

    $url = API_URL . $routes[$category];
    $html = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT      => 'StreamFlix/1.0 (catalog-parser)',
        ]);
        $html = curl_exec($ch);
        curl_close($ch);
    }

    if (($html === null || $html === false || trim($html) === '') && ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 8,
                'header'  => "User-Agent: StreamFlix/1.0\r\n",
            ],
            'ssl' => [
                'verify_peer'      => false,
                'verify_peer_name' => false,
            ],
        ]);
        $html = @file_get_contents($url, false, $ctx);
    }

    $items = is_string($html) ? parse_catalog_html($html, $category) : [];
    file_put_contents($cacheFile, json_encode($items, JSON_UNESCAPED_UNICODE), LOCK_EX);
    $memory[$category] = $items;

    return $items;
}

/**
 * Localiza um item por ID em uma categoria de catalogo.
 */
function get_catalog_item_by_id(string $id, string $category): ?array
{
    $id = trim($id);
    if ($id === '') {
        return null;
    }

    $items = get_category_catalog($category);
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        foreach (['id', 'tmdb_id', 'imdb_id'] as $key) {
            if (!empty($item[$key]) && (string)$item[$key] === $id) {
                return $item;
            }
        }
    }

    return null;
}

/**
 * Busca HTML remoto com cURL ou allow_url_fopen.
 */
function fetch_remote_html(string $url, int $timeout = 8): string
{
    $html = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT      => 'StreamFlix/1.0 (metadata-fallback)',
        ]);
        $html = curl_exec($ch);
        curl_close($ch);
    }

    if (($html === null || $html === false || trim((string)$html) === '') && ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => $timeout,
                'header'  => "User-Agent: StreamFlix/1.0\r\n",
            ],
            'ssl' => [
                'verify_peer'      => false,
                'verify_peer_name' => false,
            ],
        ]);
        $html = @file_get_contents($url, false, $ctx);
    }

    return is_string($html) ? $html : '';
}

/**
 * Extrai o valor do atributo content de uma meta tag por property/name.
 */
function extract_meta_content(string $html, string $key): string
{
    $quotedKey = preg_quote($key, '~');

    $patterns = [
        '~<meta[^>]+(?:property|name)=["\']' . $quotedKey . '["\'][^>]+content=["\']([^"\']+)["\'][^>]*>~iu',
        '~<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name)=["\']' . $quotedKey . '["\'][^>]*>~iu',
    ];

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $html, $m) && !empty($m[1])) {
            return html_entity_decode(trim((string)$m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
    }

    return '';
}

/**
 * Fallback de metadados para item individual quando /lista retornar apenas IDs.
 */
function get_item_metadata_fallback(string $id, string $type, int $ttl = CACHE_TTL): ?array
{
    $id = trim($id);
    if ($id === '') {
        return null;
    }

    $type = strtolower($type);
    if (!in_array($type, ['filme', 'serie', 'anime', 'dorama'], true)) {
        $type = 'filme';
    }

    $cacheDir = BASE_PATH . '/cache';
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0775, true);
    }

    $cacheFile = $cacheDir . '/item_meta_' . $type . '_' . md5($id) . '.json';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
        $cached = json_decode((string)file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }
    }

    $route = $type === 'filme' ? 'filme' : 'serie';
    $url = API_URL . '/' . $route . '/' . rawurlencode($id);
    $html = fetch_remote_html($url);

    $title = '';
    $image = '';
    $year = '';

    if (trim($html) !== '') {
        $title = extract_meta_content($html, 'og:title');
        if ($title === '') {
            $title = extract_meta_content($html, 'twitter:title');
        }
        if ($title === '' && preg_match('~<title[^>]*>(.*?)</title>~isu', $html, $m) && !empty($m[1])) {
            $title = html_entity_decode(trim(strip_tags((string)$m[1])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $title = preg_replace('~\s*[-|]\s*SuperFlixAPI.*$~iu', '', (string)$title);
        }

        $image = extract_meta_content($html, 'og:image');
        if ($image === '') {
            $image = extract_meta_content($html, 'twitter:image');
        }
        $image = $image !== '' ? normalize_image_url($image) : '';

        if (preg_match('/\b(19|20)\d{2}\b/', $html, $mYear)) {
            $year = $mYear[0];
        }
    }

    // Quando a Superflix nao retorna metadados (ou retorna tela de verificacao),
    // usa o proprio ID numerico para consultar a pagina publica do TMDB.
    if ((is_unusable_title($title, $id) || $image === '') && preg_match('/^\d+$/', $id)) {
        $tmdb = get_tmdb_public_metadata($id, $type);
        if (is_array($tmdb)) {
            if (!empty($tmdb['title'])) {
                $title = (string)$tmdb['title'];
            }
            if (!empty($tmdb['image'])) {
                $image = (string)$tmdb['image'];
            }
            if (!empty($tmdb['year'])) {
                $year = (string)$tmdb['year'];
            }
        }
    }

    if (is_unusable_title($title, $id)) {
        $title = '';
    }

    $metadata = [
        'id'    => $id,
        'type'  => $type,
        'title' => $title,
        'name'  => $title,
        'image' => $image,
        'cover' => $image,
        'year'  => $year,
    ];

    $hasUsefulData = trim((string)$metadata['title']) !== '' || trim((string)$metadata['image']) !== '';
    if ($hasUsefulData) {
        file_put_contents($cacheFile, json_encode($metadata, JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $metadata;
    }

    return null;
}

/**
 * Busca metadados publicos no TMDB para IDs numericos.
 */
function get_tmdb_public_metadata(string $id, string $type): ?array
{
    static $memory = [];
    $cacheKey = $type . ':' . $id;
    if (array_key_exists($cacheKey, $memory)) {
        return $memory[$cacheKey];
    }

    $resource = $type === 'filme' ? 'movie' : 'tv';
    $url = 'https://www.themoviedb.org/' . $resource . '/' . rawurlencode($id) . '?language=pt-BR';
    $html = fetch_remote_html($url, 12);

    if (trim($html) === '') {
        $memory[$cacheKey] = null;
        return null;
    }

    $title = extract_meta_content($html, 'og:title');
    if ($title === '') {
        $title = extract_meta_content($html, 'twitter:title');
    }
    if ($title !== '') {
        $title = preg_replace('~\s*\(.*TMDB.*\)\s*$~iu', '', $title) ?? $title;
    }

    $image = extract_meta_content($html, 'og:image');
    if ($image === '') {
        $image = extract_meta_content($html, 'twitter:image');
    }

    $year = '';
    if (preg_match('/\b(19|20)\d{2}\b/', $html, $mYear)) {
        $year = $mYear[0];
    }

    $result = [
        'title' => trim((string)$title),
        'image' => trim((string)$image),
        'year'  => $year,
    ];

    if ($result['title'] === '' && $result['image'] === '') {
        $memory[$cacheKey] = null;
        return null;
    }

    $memory[$cacheKey] = $result;
    return $result;
}

/**
 * Enriquecimento de itens de /lista (IDs) com metadados de catalogo.
 */
function enrich_catalog_items(array $items, string $category): array
{
    $catalog = get_category_catalog($category);
    if (empty($catalog)) {
        return $items;
    }

    $index = [];
    foreach ($catalog as $meta) {
        if (!is_array($meta)) {
            continue;
        }
        foreach (['id', 'tmdb_id', 'imdb_id'] as $k) {
            if (!empty($meta[$k])) {
                $index[(string)$meta[$k]] = $meta;
            }
        }
    }

    $enriched = [];
    $maxFallbackLookups = min(count($items), 24);
    $fallbackLookups = 0;

    foreach ($items as $item) {
        $normalized = is_array($item) ? $item : ['id' => (string)$item];
        $id = item_id($normalized);

        if ($id !== '' && isset($index[$id])) {
            // Prioriza campos já vindos do endpoint JSON quando existirem.
            $normalized = array_merge($index[$id], $normalized);
        }

        $rawTitle = '';
        foreach (['title', 'titulo', 'nome', 'name', 'original_title'] as $titleKey) {
            if (isset($normalized[$titleKey]) && $normalized[$titleKey] !== '') {
                $candidate = trim((string)$normalized[$titleKey]);
                if (!is_unusable_title($candidate, $id)) {
                    $rawTitle = $candidate;
                    break;
                }
            }
        }

        $rawImage = '';
        foreach (['cover', 'poster', 'image', 'img', 'poster_path', 'capa', 'thumb', 'thumbnail', 'logo', 'logo_url'] as $imageKey) {
            if (isset($normalized[$imageKey]) && is_string($normalized[$imageKey]) && trim((string)$normalized[$imageKey]) !== '') {
                $rawImage = normalize_image_url((string)$normalized[$imageKey]);
                break;
            }
        }

        $missingVisualData = $rawTitle === '' || $rawImage === '';
        if ($id !== '' && $missingVisualData && $fallbackLookups < $maxFallbackLookups) {
            $fallbackMeta = get_item_metadata_fallback($id, $category);
            $fallbackLookups++;
            if (is_array($fallbackMeta)) {
                $normalized = merge_missing_item_fields($normalized, $fallbackMeta);
            }
        }

        $enriched[] = $normalized;
    }

    return $enriched;
}

/**
 * Pesquisa local no catalogo da Superflix quando /pesquisa vier vazio.
 */
function search_catalog_items(string $query, int $limitPerCategory = 30): array
{
    $query = trim(sf_lower($query));
    if ($query === '') {
        return [];
    }

    $categories = ['filme', 'serie', 'anime', 'dorama'];
    $result = [];

    foreach ($categories as $category) {
        $hits = 0;
        foreach (get_category_catalog($category) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $haystack = sf_lower((string)($item['title'] ?? $item['name'] ?? ''));
            if ($haystack === '' || sf_strpos($haystack, $query) === false) {
                continue;
            }

            $item['type'] = $category;
            $result[] = $item;
            $hits++;

            if ($hits >= $limitPerCategory) {
                break;
            }
        }
    }

    return $result;
}

// ------------------------------------------------------------------
// Gêneros
// ------------------------------------------------------------------

/**
 * Lista os gêneros disponíveis para uma categoria.
 */
function get_genres(string $category = 'filme'): array
{
    $data = api_get('/lista?category=' . urlencode($category) . '&type=generos&format=json');
    if (!$data) {
        return [];
    }

    $genres = api_items($data);
    $result = [];

    foreach ($genres as $g) {
        if (is_string($g)) {
            $result[] = ['slug' => $g, 'nome' => ucfirst($g)];
        } elseif (is_array($g)) {
            $slug = $g['slug'] ?? $g['genero'] ?? $g['id'] ?? (string)($g[0] ?? '');
            $nome = $g['nome'] ?? $g['name'] ?? $g['genero'] ?? ucfirst((string)$slug);
            if ($slug !== '') {
                $result[] = ['slug' => (string)$slug, 'nome' => (string)$nome];
            }
        }
    }

    return $result;
}

// ------------------------------------------------------------------
// Histórico e favoritos
// ------------------------------------------------------------------

/**
 * Registra a visualização de um conteúdo no histórico do usuário.
 */
function save_history(int $userId, string $contentId, string $contentType, ?int $season = null, ?int $episode = null, ?string $title = null): void
{
    $pdo = db();

    // Evita duplicar registros consecutivos do mesmo conteúdo
    $stmt = $pdo->prepare(
        'SELECT id FROM history
         WHERE user_id = ? AND content_id = ? AND content_type = ?
           AND season IS ? AND episode IS ?
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$userId, $contentId, $contentType, $season, $episode]);
    $exists = $stmt->fetch();

    if ($exists) {
        $upd = $pdo->prepare('UPDATE history SET watched_at = datetime(\'now\') WHERE id = ?');
        $upd->execute([$exists['id']]);
    } else {
        $ins = $pdo->prepare(
            'INSERT INTO history (user_id, content_id, content_type, season, episode, title)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([$userId, $contentId, $contentType, $season, $episode, $title]);
    }

    // Mantém histórico com no máximo 100 entradas por usuário
    $del = $pdo->prepare(
        'DELETE FROM history WHERE id NOT IN (
            SELECT id FROM history WHERE user_id = ? ORDER BY watched_at DESC, id DESC LIMIT 100
        ) AND user_id = ?'
    );
    $del->execute([$userId, $userId]);
}

/**
 * Verifica se um conteúdo está nos favoritos do usuário.
 */
function is_favorite(int $userId, string $contentId, string $contentType): bool
{
    $stmt = db()->prepare('SELECT 1 FROM favorites WHERE user_id = ? AND content_id = ? AND content_type = ?');
    $stmt->execute([$userId, $contentId, $contentType]);
    return (bool)$stmt->fetch();
}

/**
 * Adiciona ou remove um favorito (toggle). Retorna o novo estado.
 */
function toggle_favorite(int $userId, string $contentId, string $contentType, ?string $title = null): bool
{
    $pdo = db();

    if (is_favorite($userId, $contentId, $contentType)) {
        $stmt = $pdo->prepare('DELETE FROM favorites WHERE user_id = ? AND content_id = ? AND content_type = ?');
        $stmt->execute([$userId, $contentId, $contentType]);
        return false;
    }

    $stmt = $pdo->prepare('INSERT INTO favorites (user_id, content_id, content_type, title) VALUES (?, ?, ?, ?)');
    $stmt->execute([$userId, $contentId, $contentType, $title]);
    return true;
}

/**
 * Lista filmes assistidos recentemente pelo usuario (sem duplicar ID).
 */
function get_recent_watched_movies(int $userId, int $limit = 12): array
{
    $stmt = db()->prepare(
        'SELECT content_id, content_type, title, watched_at
         FROM history
         WHERE user_id = ? AND content_type = ?
         ORDER BY watched_at DESC, id DESC
         LIMIT 120'
    );
    $stmt->execute([$userId, 'filme']);

    $seen = [];
    $items = [];
    while ($row = $stmt->fetch()) {
        $contentId = (string)($row['content_id'] ?? '');
        if ($contentId === '' || isset($seen[$contentId])) {
            continue;
        }

        $seen[$contentId] = true;
        $items[] = [
            'id'    => $contentId,
            'title' => (string)($row['title'] ?? ''),
            'type'  => 'filme',
        ];

        if (count($items) >= $limit) {
            break;
        }
    }

    return enrich_catalog_items($items, 'filme');
}

/**
 * Lista itens assistidos recentemente de todos os tipos (filmes, séries, animes, doramas).
 */
function get_recent_watched_all(int $userId, int $limit = 12): array
{
    $stmt = db()->prepare(
        'SELECT content_id, content_type, title, season, episode, watched_at
         FROM history
         WHERE user_id = ?
         ORDER BY watched_at DESC, id DESC
         LIMIT ?'
    );
    $stmt->execute([$userId, $limit * 3]);

    $seen  = [];
    $items = [];

    while ($row = $stmt->fetch()) {
        $key = ($row['content_type'] ?? '') . ':' . ($row['content_id'] ?? '');
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;

        $type = in_array((string)($row['content_type'] ?? ''), ['filme', 'serie', 'anime', 'dorama'], true)
            ? (string)$row['content_type']
            : 'filme';

        $base = [
            'id'    => (string)($row['content_id'] ?? ''),
            'title' => (string)($row['title'] ?? ''),
            'type'  => $type,
        ];

        $enriched           = enrich_catalog_items([$base], $type);
        $item               = $enriched[0] ?? $base;
        $item['_season']    = isset($row['season']) && $row['season'] !== null ? (int)$row['season'] : null;
        $item['_episode']   = isset($row['episode']) && $row['episode'] !== null ? (int)$row['episode'] : null;
        $items[]            = $item;

        if (count($items) >= $limit) {
            break;
        }
    }

    return $items;
}

/**
 * Busca filmes e séries via página pública do TMDB, retornando itens prontos para render.
 */
function search_tmdb_public(string $query, int $limit = 20): array
{
    $query = trim($query);
    if ($query === '') {
        return [];
    }

    $cacheKey  = 'srch_' . md5(strtolower($query) . $limit);
    $cacheFile = BASE_PATH . '/cache/' . $cacheKey . '.json';

    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 900) {
        $cached = json_decode((string)file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }
    }

    $results        = [];
    $networkLookups = 0;
    $maxNetwork     = 8;

    foreach (['movie' => 'filme', 'tv' => 'serie'] as $resource => $sfType) {
        if (count($results) >= $limit) {
            break;
        }

        $url  = 'https://www.themoviedb.org/search/' . $resource . '?language=pt-BR&query=' . rawurlencode($query);
        $html = fetch_remote_html($url, 12);

        if (trim($html) === '') {
            continue;
        }

        preg_match_all('~href="/' . $resource . '/(\d+)~', $html, $matches);
        $ids = array_values(array_unique($matches[1] ?? []));

        foreach ($ids as $tmdbId) {
            if (count($results) >= $limit) {
                break;
            }

            $metaFile = BASE_PATH . '/cache/item_meta_' . $sfType . '_' . md5($tmdbId) . '.json';
            $meta     = null;

            if (file_exists($metaFile)) {
                $raw = json_decode((string)file_get_contents($metaFile), true);
                if (is_array($raw) && trim((string)($raw['title'] ?? '')) !== '') {
                    $meta = $raw;
                }
            }

            if (!$meta) {
                if ($networkLookups >= $maxNetwork) {
                    continue;
                }
                $networkLookups++;
                $meta = get_item_metadata_fallback($tmdbId, $sfType);
            }

            if (!$meta || trim((string)($meta['title'] ?? '')) === '') {
                continue;
            }

            $results[] = [
                'id'    => $tmdbId,
                'title' => (string)$meta['title'],
                'name'  => (string)$meta['title'],
                'image' => (string)($meta['image'] ?? ''),
                'cover' => (string)($meta['image'] ?? ''),
                'year'  => (string)($meta['year'] ?? ''),
                'type'  => $sfType,
            ];
        }
    }

    if (!empty($results)) {
        file_put_contents($cacheFile, json_encode($results, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    return $results;
}

// ------------------------------------------------------------------
// Escaping / Segurança
// ------------------------------------------------------------------

/**
 * Escapa um valor para uso seguro em HTML.
 */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// ------------------------------------------------------------------
// Montagem de URLs da API de player
// ------------------------------------------------------------------

/**
 * Monta a URL do iframe do player.
 *
 * @param string $id      ID do conteúdo (TMDB ou IMDb)
 * @param string $type    filme | serie | anime | dorama
 * @param int|null $season   Temporada (séries)
 * @param int|null $episode  Episódio (séries)
 * @return string URL do iframe com hashes de personalização
 */
function build_player_url(string $id, string $type = 'filme', ?int $season = null, ?int $episode = null): string
{
    $type = strtolower($type);

    // Hash de personalização: cor verde + sem lista de episódios
    $hash = '#color:00e676';
    if (in_array($type, ['serie', 'anime', 'dorama'], true)) {
        $hash .= '#noEpList';
    }

    if (in_array($type, ['serie', 'anime', 'dorama'], true)) {
        $s = max(1, (int)($season ?? 1));
        $ep = max(1, (int)($episode ?? 1));
        return sprintf('%s/%s/%d/%d%s', 'serie', urlencode($id), $s, $ep, $hash);
    }

    return sprintf('%s/%s%s', 'filme', urlencode($id), $hash);
}

/**
 * Monta a URL absoluta do player.
 */
function player_url(string $id, string $type = 'filme', ?int $season = null, ?int $episode = null): string
{
    $query = http_build_query([
        'id'   => $id,
        'type' => $type,
        't'    => $season,
        'e'    => $episode,
    ]);
    return 'player.php?' . $query;
}

// ------------------------------------------------------------------
// UI helpers
// ------------------------------------------------------------------

/**
 * Renderiza um card de conteúdo reutilizável.
 */
function render_card(array $item, string $fallbackType = 'filme'): void
{
    $id       = item_id($item);
    $title    = item_title($item);
    $image    = item_image($item);
    $link     = item_link($item, $fallbackType);
    $year     = item_year($item);
    $rating   = item_rating($item);
    ?>
    <a href="<?= e($link) ?>" class="card" title="<?= e($title) ?>">
        <div class="card-poster">
            <?php if ($image !== ''): ?>
                <img src="<?= e($image) ?>" alt="<?= e($title) ?>" loading="lazy">
            <?php else: ?>
                <div class="card-no-image" style="height: 100%; display: flex; align-items: center; justify-content: center; padding: 16px; text-align: center;">
                    <span><?= e($title) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($rating !== ''): ?>
                <span class="card-rating"><i class="fas fa-star"></i> <?= e($rating) ?></span>
            <?php endif; ?>
            <div class="card-play"><i class="fas fa-play"></i></div>
        </div>
        <div class="card-body">
            <h3 class="card-title"><?= e($title) ?></h3>
            <?php if ($year !== ''): ?>
                <span class="card-year"><?= e($year) ?></span>
            <?php endif; ?>
        </div>
    </a>
    <?php
}

/**
 * Renderiza um carrossel de conteúdo.
 */
function render_carousel(string $title, array $items, string $fallbackType = 'filme'): void
{
    if (empty($items)) {
        return;
    }
    ?>
    <section class="carousel-section">
        <h2 class="section-title"><?= e($title) ?></h2>
        <div class="carousel" data-carousel>
            <button class="carousel-nav carousel-prev" data-carousel-prev aria-label="Anterior">
                <i class="fas fa-chevron-left"></i>
            </button>
            <div class="carousel-track">
                <?php foreach ($items as $item): ?>
                    <?php render_card($item, $fallbackType); ?>
                <?php endforeach; ?>
            </div>
            <button class="carousel-nav carousel-next" data-carousel-next aria-label="Próximo">
                <i class="fas fa-chevron-right"></i>
            </button>
        </div>
    </section>
    <?php
}
