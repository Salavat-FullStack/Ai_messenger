<?php
$allowed_origins = [
    'https://localhost.akuprof.ru',
    'https://akuprof.ru',
    'https://zvukoizolyatsiya.com',
    'https://izomaxx.ru',
    'https://stroytovary.com',
];

if (isset($_SERVER['HTTP_ORIGIN']) && in_array($_SERVER['HTTP_ORIGIN'], $allowed_origins, true)) {
    header('Access-Control-Allow-Origin: ' . $_SERVER['HTTP_ORIGIN']);
    header('Vary: Origin');
}

header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../../');
$dotenv->load();

define('COOKIE_GENERATE_KEY', $_ENV['COOKIE_GENERATE_KEY']);

function generateUserToken(string $secret): string
{
    $id = bin2hex(random_bytes(16));
    $signature = hash_hmac('sha256', $id, $secret);
    return $id . ':' . $signature;
}

function sendNewToken(string $comment): void
{
    $newToken = generateUserToken(COOKIE_GENERATE_KEY);
    echo json_encode([
        'status'  => 'authorized',
        'comment' => $comment,
        'token'   => $newToken,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$headers = getallheaders();
$authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';

// 1. Заголовка нет или он не Bearer — выдаём новый токен
if ($authHeader === '' || strpos($authHeader, 'Bearer ') !== 0) {
    sendNewToken('Токен создан!');
}

$cleanToken = substr($authHeader, 7);

// 2. Битый формат — вместо 400 выдаём новый токен
if (strpos($cleanToken, ':') === false) {
    sendNewToken('Токен был повреждён и пересоздан!');
}

// 3. Подпись не совпала (например, после смены ключа) — вместо 403 выдаём новый токен
[$userId, $token] = explode(':', $cleanToken, 2);
$expected = hash_hmac('sha256', $userId, COOKIE_GENERATE_KEY);

if (!hash_equals($expected, $token)) {
    sendNewToken('Старый токен недействителен, выдан новый!');
}

// 4. Токен валиден
echo json_encode([
    'status'  => 'authorized',
    'comment' => 'Токен ранее был создан и он валиден!',
], JSON_UNESCAPED_UNICODE);
