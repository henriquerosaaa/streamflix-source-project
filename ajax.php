<?php
/**
 * ============================================================
 * AJAX — endpoints auxiliares para o frontend
 * ============================================================
 * Ações:
 *   POST toggle_favorite → adiciona/remove favoritos
 *   POST save_history    → registra visualização no histórico
 *
 * Todas respondem em JSON.
 */

require_once __DIR__ . '/functions.php';

header('Content-Type: application/json; charset=utf-8');

// Somente POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}

$action = $_POST['action'] ?? '';

// ------------------------------------------------------------------
// TOGGLE FAVORITE
// ------------------------------------------------------------------
if ($action === 'toggle_favorite') {
    if (!is_logged_in()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Faça login para favoritar.']);
        exit;
    }

    $contentId   = trim($_POST['content_id'] ?? '');
    $contentType = trim($_POST['content_type'] ?? 'filme');
    $title       = trim($_POST['title'] ?? '');

    if (!in_array($contentType, ['filme', 'serie', 'anime', 'dorama'], true)) {
        $contentType = 'filme';
    }

    if ($contentId === '') {
        echo json_encode(['success' => false, 'message' => 'Conteúdo inválido.']);
        exit;
    }

    $user = current_user();
    $isFav = toggle_favorite((int)$user['id'], $contentId, $contentType, $title !== '' ? $title : null);

    echo json_encode([
        'success'    => true,
        'isFavorite' => $isFav,
        'message'    => $isFav ? 'Adicionado aos favoritos' : 'Removido dos favoritos',
    ]);
    exit;
}

// ------------------------------------------------------------------
// SAVE HISTORY
// ------------------------------------------------------------------
if ($action === 'save_history') {
    if (!is_logged_in()) {
        // Silencioso: histórico requer login
        echo json_encode(['success' => false, 'message' => 'Requer login.']);
        exit;
    }

    $contentId   = trim($_POST['content_id'] ?? '');
    $contentType = trim($_POST['content_type'] ?? 'filme');
    $season      = isset($_POST['season']) && $_POST['season'] !== '' ? (int)$_POST['season'] : null;
    $episode     = isset($_POST['episode']) && $_POST['episode'] !== '' ? (int)$_POST['episode'] : null;
    $title       = trim($_POST['title'] ?? '');

    if ($contentId === '') {
        echo json_encode(['success' => false, 'message' => 'Conteúdo inválido.']);
        exit;
    }

    if (!in_array($contentType, ['filme', 'serie', 'anime', 'dorama'], true)) {
        $contentType = 'filme';
    }

    $user = current_user();
    save_history(
        (int)$user['id'],
        $contentId,
        $contentType,
        $season,
        $episode,
        $title !== '' ? $title : null
    );

    echo json_encode(['success' => true]);
    exit;
}

// ------------------------------------------------------------------
// AÇÃO DESCONHECIDA
// ------------------------------------------------------------------
http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Ação inválida.']);
exit;
