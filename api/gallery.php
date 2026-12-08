<?php
declare(strict_types=1);

// Public list of gallery photos for gallery.html. Read only.

require __DIR__ . '/../config.php';

try {
    $photos = array_map(fn($p) => [
        'id' => $p['id'],
        'caption' => $p['caption'] ?? '',
        'colour' => $p['colour'] ?? '',
        'added' => substr((string) ($p['added'] ?? ''), 0, 10),
        'w' => $p['w'] ?? 0,
        'h' => $p['h'] ?? 0,
    ], array_values(gallery_read()));
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=60');
    echo json_encode(['ok' => true, 'photos' => $photos], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('Amethyst gallery list: ' . $e->getMessage());
    json_out(['ok' => false, 'photos' => []], 500);
}
