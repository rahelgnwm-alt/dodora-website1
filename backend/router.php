<?php
declare(strict_types=1);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (str_starts_with($uri, '/api')) {
    require __DIR__ . '/api.php';
    return true;
}

http_response_code(404);
header('Content-Type: application/json');
echo json_encode(['ok' => false, 'message' => 'Not found']);
return true;
