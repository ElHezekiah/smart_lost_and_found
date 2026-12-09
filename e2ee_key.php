<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/include.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed']);
    exit;
}

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);

$token     = $data['csrf_token'] ?? '';
$publicKey = trim((string) ($data['public_key'] ?? ''));

if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'CSRF token tidak valid']);
    exit;
}

$decodedKey = json_decode($publicKey, true);
if (!is_array($decodedKey) || ($decodedKey['kty'] ?? '') !== 'EC' || ($decodedKey['crv'] ?? '') !== 'P-256') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Format public key tidak valid']);
    exit;
}

try {
    $userId = (int) $_SESSION['user_id'];
    $stmt = $pdo->prepare("UPDATE users SET public_key = :pk WHERE id_user = :uid");
    $stmt->execute([
        ':pk'  => $publicKey,
        ':uid' => $userId,
    ]);

    echo json_encode(['ok' => true]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Gagal menyimpan public key']);
}