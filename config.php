<?php
declare(strict_types=1);

/*
 * Gift voucher settings and shared helpers.
 * This file prints nothing, so opening it in a browser shows a blank page.
 * Voucher records live OUTSIDE public_html, in ../amethyst-data/vouchers.json.
 */

const SALON_EMAIL    = 'vouchers@amethystnails.co.uk';   // forwarded to Roz, Lindsay and Sorcha in cPanel
const SALON_NAME     = 'Amethyst Nails & Beauty';
const SALON_PHONE    = '01427 617211';
const SITE_URL       = 'https://amethystnails.co.uk';
const PAYPAL_ME_USER = '';                               // Roz's PayPal.Me name, e.g. 'RozMallett'
const STAFF_NAMES    = ['Roz', 'Lindsay', 'Sorcha'];

// Tests set AMETHYST_MAIL_LOG=1 to write emails to a log instead of sending them. Leave it unset on the live site.
define('MAIL_LOG_ONLY', getenv('AMETHYST_MAIL_LOG') === '1');

date_default_timezone_set('Europe/London');

/*
 * Full terms. Keep in step with the "Voucher terms & conditions" dropdown in index.html.
 * The short version printed on each voucher lives in voucher-card.js.
 */
const TERMS_FULL = [
    ['Validity', 'Vouchers are valid for 6 months from the date of issue. If you choose a special day when buying, such as Christmas Day or a birthday, the voucher is valid for 6 months from that day instead, and cannot be used before it. A voucher must be redeemed before the expiry date shown.'],
    ['Booking', 'All visits are by appointment. Please call 01427 617211 to book and quote your voucher code when arranging your visit.'],
    ['Single use and safekeeping', 'Each voucher carries a unique single-use code. Please save it carefully and treat it like cash. Lost, deleted, or forwarded vouchers cannot be replaced or reissued, and once a code has been redeemed it cannot be used again.'],
    ['Treatments and value', 'Monetary vouchers can be put towards any treatment. Treatment vouchers may be swapped for another treatment of equal or higher value (paying any difference at your appointment). No cash change is given for unused balances.'],
    ['Non-refundable', 'Gift vouchers are non-refundable and cannot be exchanged for cash.'],
    ['Patch tests', 'Eye treatments (including lashes, tinting, lifts, and brow lamination) require a patch test before your appointment. Please let us know when booking so we can arrange this in good time.'],
    ['Cancellations and rescheduling', 'If you can’t make your appointment, please give us as much notice as possible (at least 24 hours) so we can offer your slot to someone else. Missed appointments without notice may forfeit the voucher.'],
];

function terms_full_text(): string
{
    $out = [];
    foreach (TERMS_FULL as [$title, $text]) {
        $out[] = $title . ': ' . $text;
    }
    return implode("\n\n", $out);
}

/**
 * Tidy a phone number to international form with no spaces: 07700 900123 becomes +447700900123.
 * Numbers starting + or 00 are treated as foreign and kept. Returns null if it cannot be a phone number.
 */
function normalise_phone(string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    if (!preg_match('/^[0-9+()\s.-]{7,25}$/', $raw)) {
        return null;
    }
    $n = preg_replace('/[^0-9+]/', '', $raw) ?? '';
    if (str_starts_with($n, '00')) {
        $n = '+' . substr($n, 2);
    } elseif (str_starts_with($n, '+')) {
        $n = '+' . str_replace('+', '', $n);
    } elseif (str_starts_with($n, '0')) {
        $n = '+44' . substr($n, 1);
    } elseif (str_starts_with($n, '44') && strlen($n) >= 12) {
        $n = '+' . $n;
    } else {
        return null;
    }
    if (str_starts_with($n, '+440')) {        // +44 (0)7700... typed with the trunk zero
        $n = '+44' . substr($n, 4);
    }
    return preg_match('/^\+[1-9][0-9]{7,14}$/', $n) ? $n : null;
}

function gbp(float $n): string
{
    return '£' . number_format($n, floor($n) == $n ? 0 : 2);
}

function json_out(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Trim, strip control characters and cap the length. Multiline keeps newlines. */
function clean_text(mixed $v, int $max, bool $multiline = false): string
{
    if (!is_string($v)) {
        return '';
    }
    $v = str_replace("\0", '', $v);
    if ($multiline) {
        $v = preg_replace('/[^\P{C}\n]+/u', '', str_replace("\r\n", "\n", $v)) ?? '';
    } else {
        $v = preg_replace('/\p{C}+/u', ' ', $v) ?? '';
    }
    return mb_substr(trim($v), 0, $max);
}

/* ---------- Storage: one JSON file outside public_html, guarded by flock() ---------- */

/** 6 months on from a Y-m-d date, clamped to the month end (31 Aug becomes 28 Feb). */
function six_months(string $ymd): string
{
    $d = DateTime::createFromFormat('!Y-m-d', $ymd);
    if (!$d) {
        return '';
    }
    $day = (int) $d->format('j');
    $d->modify('first day of +6 months');
    $last = (int) $d->format('t');
    $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($day, $last));
    return $d->format('Y-m-d');
}

function data_dir(): string
{
    $root = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
    $base = $root !== '' ? dirname($root) : dirname(__DIR__);
    $dir  = $base . '/amethyst-data';
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Could not create the data folder.');
    }
    return $dir;
}

/** Read-modify-write under an exclusive lock. $fn receives the data by reference. If it throws, nothing is written. */
function store_update(callable $fn): mixed
{
    $file = data_dir() . '/vouchers.json';
    $fh = fopen($file, 'c+');
    if (!$fh) {
        throw new RuntimeException('Could not open the voucher file.');
    }
    try {
        if (!flock($fh, LOCK_EX)) {
            throw new RuntimeException('Could not lock the voucher file.');
        }
        $raw  = stream_get_contents($fh);
        $data = ['vouchers' => []];
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded) || !isset($decoded['vouchers']) || !is_array($decoded['vouchers'])) {
                throw new RuntimeException('The voucher file looks damaged. Nothing was changed.');
            }
            $data = $decoded;
        }
        $result = $fn($data);
        if (is_string($raw) && trim($raw) !== '') {
            @copy($file, $file . '.bak');
        }
        purge_personal_data($data);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fh);
        return $result;
    } finally {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}

/**
 * Personal details are only kept while they are needed. 30 days after a voucher is redeemed, dismissed
 * or expired, the buyer's name, email and phone, the To/From names and the message are wiped.
 * The code, value, price and dates stay, so the takings still add up.
 */
const PURGE_AFTER_DAYS = 30;

function purge_personal_data(array &$data): int
{
    $cut = time() - PURGE_AFTER_DAYS * 86400;
    $n = 0;
    foreach ($data['vouchers'] as &$v) {
        if (!empty($v['purgedAt'])) {
            continue;
        }
        $status = $v['status'] ?? '';
        $when = match ($status) {
            'redeemed'  => strtotime((string) ($v['redeemedAt'] ?? '')),
            'cancelled' => strtotime((string) ($v['cancelledAt'] ?? $v['created'] ?? '')),
            'active'    => ($v['expiry'] ?? '') !== '' ? strtotime($v['expiry'] . ' 23:59:59') : false,
            default     => false,
        };
        if ($when === false || $when > $cut) {
            continue;
        }
        $v['buyer'] = ['name' => '', 'email' => '', 'phone' => ''];
        $v['to'] = '';
        $v['from'] = '';
        $v['message'] = '';
        $v['purgedAt'] = date('c');
        $n++;
    }
    unset($v);
    return $n;
}

function store_read(): array
{
    $file = data_dir() . '/vouchers.json';
    if (!is_file($file)) {
        return [];
    }
    $fh = fopen($file, 'r');
    if (!$fh) {
        throw new RuntimeException('Could not open the voucher file.');
    }
    try {
        flock($fh, LOCK_SH);
        $raw = stream_get_contents($fh);
    } finally {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || !isset($decoded['vouchers']) || !is_array($decoded['vouchers'])) {
        throw new RuntimeException('The voucher file looks damaged.');
    }
    return $decoded['vouchers'];
}

/* ---------- Gallery: list in amethyst-data/gallery.json, photos in public_html/gallery-photos ---------- */

function gallery_photo_dir(): string
{
    $dir = __DIR__ . '/gallery-photos';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Could not create the gallery folder.');
    }
    return $dir;
}

/** Read-modify-write the gallery list under a lock. $fn gets the list of photos by reference. */
function gallery_update(callable $fn): mixed
{
    $file = data_dir() . '/gallery.json';
    $fh = fopen($file, 'c+');
    if (!$fh) {
        throw new RuntimeException('Could not open the gallery list.');
    }
    try {
        if (!flock($fh, LOCK_EX)) {
            throw new RuntimeException('Could not lock the gallery list.');
        }
        $raw = stream_get_contents($fh);
        $photos = [];
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded) || !isset($decoded['photos']) || !is_array($decoded['photos'])) {
                throw new RuntimeException('The gallery list looks damaged. Nothing was changed.');
            }
            $photos = $decoded['photos'];
            @copy($file, $file . '.bak');
        }
        $result = $fn($photos);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode(['photos' => array_values($photos)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fh);
        return $result;
    } finally {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}

function gallery_read(): array
{
    $file = data_dir() . '/gallery.json';
    if (!is_file($file)) {
        return [];
    }
    $raw = '';
    $fh = fopen($file, 'r');
    if ($fh) {
        flock($fh, LOCK_SH);
        $raw = (string) stream_get_contents($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) && isset($decoded['photos']) && is_array($decoded['photos']) ? $decoded['photos'] : [];
}

/* ---------- Email: always From the salon address so SPF and DKIM line up ---------- */

/**
 * @param array{reply_to?:string,bcc?:string,attachments?:array<int,array{name:string,type:string,data:string}>} $opt
 */
function send_mail(string $to, string $subject, string $body, array $opt = []): bool
{
    foreach ([$to, $opt['reply_to'] ?? '', $opt['bcc'] ?? ''] as $addr) {
        if (preg_match('/[\r\n]/', $addr)) {
            return false;
        }
    }
    $eol = "\r\n";
    $h = [
        'From: ' . SALON_NAME . ' <' . SALON_EMAIL . '>',
        'MIME-Version: 1.0',
        'Message-ID: <' . bin2hex(random_bytes(8)) . '@amethystnails.co.uk>',
    ];
    if (!empty($opt['reply_to'])) {
        $h[] = 'Reply-To: ' . $opt['reply_to'];
    }
    if (!empty($opt['bcc'])) {
        $h[] = 'Bcc: ' . $opt['bcc'];
    }
    $text = chunk_split(base64_encode($body), 76, $eol);
    $atts = $opt['attachments'] ?? [];
    if (!$atts) {
        $h[] = 'Content-Type: text/plain; charset=UTF-8';
        $h[] = 'Content-Transfer-Encoding: base64';
        $payload = $text;
    } else {
        $b = 'amy_' . bin2hex(random_bytes(8));
        $h[] = 'Content-Type: multipart/mixed; boundary="' . $b . '"';
        $payload = '--' . $b . $eol . 'Content-Type: text/plain; charset=UTF-8' . $eol
            . 'Content-Transfer-Encoding: base64' . $eol . $eol . $text;
        foreach ($atts as $a) {
            $name = preg_replace('/[^A-Za-z0-9._-]/', '', $a['name']) ?: 'voucher.png';
            $payload .= '--' . $b . $eol . 'Content-Type: ' . $a['type'] . '; name="' . $name . '"' . $eol
                . 'Content-Transfer-Encoding: base64' . $eol
                . 'Content-Disposition: attachment; filename="' . $name . '"' . $eol . $eol
                . chunk_split(base64_encode($a['data']), 76, $eol);
        }
        $payload .= '--' . $b . '--' . $eol;
    }
    $encodedSubject = mb_encode_mimeheader($subject, 'UTF-8', 'B', $eol);

    if (MAIL_LOG_ONLY) {
        $log = "=== " . date('c') . " ===\nTo: $to\n" . implode("\n", array_filter($h, fn($x) => str_starts_with($x, 'Reply-To') || str_starts_with($x, 'Bcc')))
            . "\nSubject: $subject\nAttachments: " . implode(', ', array_map(fn($a) => $a['name'] . ' (' . strlen($a['data']) . ' bytes)', $atts))
            . "\n\n$body\n\n";
        return file_put_contents(data_dir() . '/mail.log', $log, FILE_APPEND | LOCK_EX) !== false;
    }

    return @mail($to, $encodedSubject, $payload, implode($eol, $h), '-f' . SALON_EMAIL);
}
