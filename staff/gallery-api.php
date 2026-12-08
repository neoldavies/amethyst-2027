<?php
declare(strict_types=1);

/*
 * Staff gallery API. Lives in /staff/ so the same folder password covers it.
 * The phone shrinks each photo before upload, which also drops its location data.
 * The server checks it is a real JPEG and strips any metadata that got through anyway.
 */

require __DIR__ . '/../config.php';

$staffUser = $_SERVER['REMOTE_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? '';
header('X-Robots-Tag: noindex');
if ($staffUser === '') {
    json_out(['ok' => false, 'error' => 'The staff folder is not password protected, so this is switched off. Turn on Directory Privacy for /staff in cPanel.'], 401);
}
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'amethyst-staff') {
    json_out(['ok' => false, 'error' => 'Open this from the staff gallery page.'], 400);
}

function fail(string $msg, int $status = 400): never
{
    json_out(['ok' => false, 'error' => $msg], $status);
}

/** Decode a data:image/jpeg URL, check it really is a sensible JPEG, and return it without metadata. */
function decode_jpeg(mixed $dataUrl, int $maxBytes, int $maxEdge): array
{
    $prefix = 'data:image/jpeg;base64,';
    if (!is_string($dataUrl) || !str_starts_with($dataUrl, $prefix)) {
        fail('The photo did not arrive. Try again.');
    }
    $bin = base64_decode(substr($dataUrl, strlen($prefix)), true);
    if ($bin === false || strlen($bin) < 500 || strlen($bin) > $maxBytes) {
        fail('That photo is the wrong size. Try again.');
    }
    $info = @getimagesizefromstring($bin);
    if (!$info || $info[2] !== IMAGETYPE_JPEG || $info[0] < 50 || $info[1] < 50 || $info[0] > $maxEdge || $info[1] > $maxEdge) {
        fail('That does not look like a photo. Try again.');
    }
    return [strip_jpeg_metadata($bin), (int) $info[0], (int) $info[1]];
}

/** Drop EXIF, XMP, comments and other APPn blocks. Keeps APP0 (JFIF) and everything from the image data on. */
function strip_jpeg_metadata(string $bin): string
{
    $out = "\xFF\xD8";
    $i = 2;
    $n = strlen($bin);
    while ($i + 4 <= $n && $bin[$i] === "\xFF") {
        $marker = ord($bin[$i + 1]);
        if ($marker === 0xDA) { // start of scan: the rest is image data
            return $out . substr($bin, $i);
        }
        $len = (ord($bin[$i + 2]) << 8) | ord($bin[$i + 3]);
        if ($len < 2 || $i + 2 + $len > $n) {
            fail('That photo looks damaged. Try another.');
        }
        $keep = !(($marker >= 0xE1 && $marker <= 0xEF) || $marker === 0xFE);
        if ($keep) {
            $out .= substr($bin, $i, 2 + $len);
        }
        $i += 2 + $len;
    }
    fail('That photo looks damaged. Try another.');
}

function photo_id(mixed $v): string
{
    $id = is_string($v) ? $v : '';
    if (!preg_match('/^[a-f0-9]{16}$/', $id)) {
        fail('That photo was not found.');
    }
    return $id;
}

function public_list(array $photos): array
{
    return array_map(fn($p) => [
        'id' => $p['id'],
        'caption' => $p['caption'] ?? '',
        'colour' => $p['colour'] ?? '',
        'added' => $p['added'] ?? '',
        'w' => $p['w'] ?? 0,
        'h' => $p['h'] ?? 0,
    ], array_values($photos));
}

try {
    $action = $_GET['action'] ?? '';
    $in = [];
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw = (string) file_get_contents('php://input');
        if (strlen($raw) > 8_000_000) {
            fail('That photo is too big.', 413);
        }
        $in = json_decode($raw, true);
        $in = is_array($in) ? $in : [];
    } elseif ($action !== 'list') {
        fail('Use the buttons on the page.', 405);
    }

    switch ($action) {
        case 'list':
            json_out(['ok' => true, 'photos' => public_list(gallery_read())]);

        case 'add': {
            if (($in['consent'] ?? false) !== true) {
                fail('Tick the box to say the client is happy for the photo to go online.');
            }
            [$full, $w, $h] = decode_jpeg($in['photo'] ?? null, 3_000_000, 2000);
            [$thumb] = decode_jpeg($in['thumb'] ?? null, 600_000, 800);
            $caption = clean_text($in['caption'] ?? '', 120);
            $colour = clean_text($in['colour'] ?? '', 60);

            $dir = gallery_photo_dir();
            $id = bin2hex(random_bytes(8));
            if (file_put_contents("$dir/$id.jpg", $full, LOCK_EX) === false
                || file_put_contents("$dir/$id-t.jpg", $thumb, LOCK_EX) === false) {
                @unlink("$dir/$id.jpg");
                throw new RuntimeException('Could not save the photo.');
            }
            $photos = gallery_update(function (array &$photos) use ($id, $caption, $colour, $w, $h) {
                array_unshift($photos, [
                    'id' => $id,
                    'caption' => $caption,
                    'colour' => $colour,
                    'w' => $w,
                    'h' => $h,
                    'added' => date('c'),
                ]);
                return $photos;
            });
            json_out(['ok' => true, 'photos' => public_list($photos)]);
        }

        case 'update': {
            $id = photo_id($in['id'] ?? null);
            $caption = clean_text($in['caption'] ?? '', 120);
            $colour = clean_text($in['colour'] ?? '', 60);
            $photos = gallery_update(function (array &$photos) use ($id, $caption, $colour) {
                foreach ($photos as &$p) {
                    if ($p['id'] === $id) {
                        $p['caption'] = $caption;
                        $p['colour'] = $colour;
                        return $photos;
                    }
                }
                fail('That photo was not found.');
            });
            json_out(['ok' => true, 'photos' => public_list($photos)]);
        }

        case 'move': {
            $id = photo_id($in['id'] ?? null);
            $dir = ($in['dir'] ?? '') === 'up' ? -1 : 1;
            $photos = gallery_update(function (array &$photos) use ($id, $dir) {
                $photos = array_values($photos);
                foreach ($photos as $i => $p) {
                    if ($p['id'] === $id) {
                        $j = $i + $dir;
                        if ($j >= 0 && $j < count($photos)) {
                            [$photos[$i], $photos[$j]] = [$photos[$j], $photos[$i]];
                        }
                        return $photos;
                    }
                }
                fail('That photo was not found.');
            });
            json_out(['ok' => true, 'photos' => public_list($photos)]);
        }

        case 'delete': {
            $id = photo_id($in['id'] ?? null);
            $photos = gallery_update(function (array &$photos) use ($id) {
                $before = count($photos);
                $photos = array_values(array_filter($photos, fn($p) => $p['id'] !== $id));
                if (count($photos) === $before) {
                    fail('That photo was not found.');
                }
                return $photos;
            });
            $dir = gallery_photo_dir();
            @unlink("$dir/$id.jpg");
            @unlink("$dir/$id-t.jpg");
            json_out(['ok' => true, 'photos' => public_list($photos)]);
        }

        default:
            fail('Unknown action.');
    }
} catch (Throwable $e) {
    error_log('Amethyst gallery: ' . $e->getMessage());
    fail('Something went wrong on the server. Try again, or ask Neil.', 500);
}
