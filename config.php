<?php
/**
 * ============================================================
 * CONFIGURAÇÃO GERAL DO SITE
 * ============================================================
 * Centraliza constantes, sessão e conexão com o banco SQLite.
 */

declare(strict_types=1);

// ------------------------------------------------------------------
// Constantes da aplicação
// ------------------------------------------------------------------
define('SITE_NAME', 'StreamFlix');
define('SITE_TAGLINE', 'Filmes, séries, animes e doramas sem limites');

// URL base da API (sem barra final)
define('API_URL', 'https://superflixapi.pro');

// Caminho absoluto do diretório raiz do projeto
define('BASE_PATH', __DIR__);

// Caminho do banco SQLite
define('DB_PATH', BASE_PATH . '/database/database.sqlite');

// Cache das respostas da API (segundos)
define('CACHE_TTL', 600); // 10 minutos

// ------------------------------------------------------------------
// Tratamento de erros (em produção, desligar exibição de erros)
// ------------------------------------------------------------------
error_reporting(E_ALL);
ini_set('display_errors', '0'); // altere para '1' durante o desenvolvimento
ini_set('log_errors', '1');
ini_set('error_log', BASE_PATH . '/logs/php-error.log');

// ------------------------------------------------------------------
// Sessão
// ------------------------------------------------------------------
session_cache_limiter('private_no_expire');
session_name('streamflix_session');
session_start();

// ------------------------------------------------------------------
// Fuso horário
// ------------------------------------------------------------------
date_default_timezone_set('America/Sao_Paulo');

// ------------------------------------------------------------------
// Conexão com o banco de dados
// ------------------------------------------------------------------
// Usa SQLite via PDO quando disponível. Caso a extensão pdo_sqlite
// não esteja carregada no PHP, usa um armazenamento JSON em arquivo
// com a mesma interface (includes/jsondb.php) — o site funciona em
// qualquer instalação PHP mínima.
function db()
{
    static $db = null;

    if ($db !== null) {
        return $db;
    }

    // 1) Tenta SQLite via PDO (ideal)
    if (class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        $dir = dirname(DB_PATH);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        try {
            $pdo = new PDO('sqlite:' . DB_PATH);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $pdo->exec('PRAGMA foreign_keys = ON');
            try {
                $pdo->exec('PRAGMA journal_mode = WAL');
            } catch (Throwable $ignored) {
                // WAL é opcional — falha silenciosa
            }
            $db = $pdo;
            return $db;
        } catch (Throwable $e) {
            error_log('Erro ao conectar ao SQLite: ' . $e->getMessage());
            // Segue para o fallback JSON
        }
    }

    // 2) Fallback: banco JSON em arquivo (database/store/)
    require_once __DIR__ . '/includes/jsondb.php';
    error_log('AVISO: pdo_sqlite indisponível — usando armazenamento JSON em database/store/');
    $db = new JsonDb(dirname(DB_PATH) . '/store');
    return $db;
}

/**
 * Cria as tabelas do banco caso ainda não existam.
 * Chamada automática na primeira inclusão do config.php.
 */
function init_database(): void
{
    $pdo = db();

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            name       TEXT    NOT NULL,
            email      TEXT    NOT NULL UNIQUE,
            password   TEXT    NOT NULL,
            created_at TEXT    NOT NULL DEFAULT (datetime('now'))
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS history (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id    INTEGER NOT NULL,
            content_id TEXT    NOT NULL,
            content_type TEXT  NOT NULL DEFAULT 'filme',
            season     INTEGER DEFAULT NULL,
            episode    INTEGER DEFAULT NULL,
            title      TEXT    DEFAULT NULL,
            watched_at TEXT    NOT NULL DEFAULT (datetime('now')),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS favorites (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id    INTEGER NOT NULL,
            content_id TEXT    NOT NULL,
            content_type TEXT  NOT NULL DEFAULT 'filme',
            title      TEXT    DEFAULT NULL,
            created_at TEXT    NOT NULL DEFAULT (datetime('now')),
            UNIQUE(user_id, content_id, content_type),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");

    // Índices para consultas rápidas
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_history_user ON history(user_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_favorites_user ON favorites(user_id)');
}

// Inicializa o banco ao carregar a configuração
init_database();

// ------------------------------------------------------------------
// Usuário logado (helper global)
// ------------------------------------------------------------------
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return isset($_SESSION['user']['id']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
}
