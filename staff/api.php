<?php
declare(strict_types=1);

/*
 * Staff voucher API. Lives in /staff/ so cPanel Directory Privacy covers it.
 * Browsers send saved Basic Auth automatically, so every call also needs a custom
 * header that other websites cannot add. That blocks cross-site request forgery.
 */

require __DIR__ . '/../config.php';

// The password on the /staff folder is the only thing standing between the public and the voucher list.
// If that password is ever missing, refuse to run rather than hand the data out.
$staffUser = $_SERVER['REMOTE_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? '';
if ($staffUser === '') {
    header('X-Robots-Tag: noindex');
    json_out(['ok' => false, 'error' => 'The staff folder is not password protected, so this is switched off. Turn on Directory Privacy for /staff in cPanel.'], 401);
}
header('X-Robots-Tag: noindex');

if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'amethyst-staff') {
    json_out(['ok' => false, 'error' => 'Open this from the staff voucher page.'], 400);
}

const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0, O, 1 or I

function fail(string $msg, int $status = 400): never
{
    json_out(['ok' => false, 'error' => $msg], $status);
}

function staff_name(mixed $v): string
{
    $v = is_string($v) ? $v : '';
    if (!in_array($v, STAFF_NAMES, true)) {
        throw new RuntimeException('Choose who you are in the "Issued by" box first.');
    }
    return $v;
}

function valid_date(string $s): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $s);
    return $d && $d->format('Y-m-d') === $s;
}

function new_code(array $vouchers): string
{
    $taken = array_column($vouchers, 'code');
    for ($i = 0; $i < 200; $i++) {
        $c = 'AMY-';
        for ($j = 0; $j < 6; $j++) {
            if ($j === 3) {
                $c .= '-';   // AMY-K7P-M3Q: six characters, read out in two threes
            }
            $c .= CODE_ALPHABET[random_int(0, strlen(CODE_ALPHABET) - 1)];
        }
        if (!in_array($c, $taken, true)) {
            return $c;
        }
    }
    throw new RuntimeException('Could not make a unique code. Please try again.');
}

/** Validate what staff typed into the studio. */
function studio_fields(array $in): array
{
    $type = ($in['type'] ?? '') === 'treatments' ? 'treatments' : 'amount';
    $amount = null;
    if ($type === 'amount') {
        $a = $in['amount'] ?? null;
        if (!is_numeric($a) || (float) $a < 1 || (float) $a > 1000) {
            throw new RuntimeException('Enter the voucher amount (£1 to £1,000).');
        }
        $amount = round((float) $a, 2);
    }
    $names = [];
    foreach ((array) ($in['treatments'] ?? []) as $t) {
        $n = clean_text(is_array($t) ? ($t['name'] ?? '') : $t, 80);
        if ($n !== '') {
            $names[] = $n;
        }
    }
    $names = array_slice($names, 0, 12);
    $extra = clean_text($in['extra'] ?? '', 200);
    if ($type === 'treatments' && !$names && $extra === '') {
        throw new RuntimeException('Add at least one treatment, or switch to a monetary amount.');
    }
    $price = $in['confirmedPrice'] ?? null;
    if (!is_numeric($price) || (float) $price <= 0 || (float) $price > 2000) {
        throw new RuntimeException('Enter the confirmed price in £.');
    }
    $expiry = clean_text($in['expiry'] ?? '', 10);
    $today = date('Y-m-d');
    if (!valid_date($expiry) || $expiry < $today || $expiry > date('Y-m-d', strtotime('+3 years'))) {
        throw new RuntimeException('Check the expiry date. It must be a real date from today onwards.');
    }
    $validFrom = clean_text($in['validFrom'] ?? '', 10);
    if ($validFrom !== '' && (!valid_date($validFrom) || $validFrom > $expiry || $validFrom > date('Y-m-d', strtotime('+2 years')))) {
        throw new RuntimeException('Check the "valid from" date. It must be a real date before the expiry date.');
    }
    $email = clean_text($in['buyer']['email'] ?? '', 120);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('The buyer email address does not look right.');
    }
    $phone = normalise_phone(clean_text($in['buyer']['phone'] ?? '', 25));
    if ($phone === null) {
        throw new RuntimeException('The buyer phone number does not look right. Add the country code if it is not a UK number.');
    }
    return [
        'type' => $type,
        'amount' => $amount,
        'names' => $names,
        'extra' => $extra,
        'delivery' => in_array($in['delivery'] ?? '', ['digital', 'printed'], true) ? $in['delivery'] : 'digital',
        'style' => in_array($in['style'] ?? '', ['cream', 'plum', 'lilac'], true) ? $in['style'] : 'cream',
        'payment' => in_array($in['payment'] ?? '', ['bank', 'paypal'], true) ? $in['payment'] : 'bank',
        'to' => clean_text($in['to'] ?? '', 60),
        'from' => clean_text($in['from'] ?? '', 60),
        'message' => clean_text($in['message'] ?? '', 200, true),
        'buyer' => ['name' => clean_text($in['buyer']['name'] ?? '', 80), 'email' => $email, 'phone' => $phone],
        'confirmedPrice' => round((float) $price, 2),
        'validFrom' => $validFrom,
        'expiry' => $expiry,
    ];
}

function find_index(array $vouchers, string $id): ?int
{
    foreach ($vouchers as $i => $v) {
        if (($v['id'] ?? '') === $id) {
            return $i;
        }
    }
    return null;
}

function decode_png(mixed $dataUrl): string
{
    if (!is_string($dataUrl) || !str_starts_with($dataUrl, 'data:image/png;base64,')) {
        throw new RuntimeException('The voucher image was not received. Try again.');
    }
    $bin = base64_decode(substr($dataUrl, 22), true);
    if ($bin === false || strlen($bin) < 1000 || strlen($bin) > 4_000_000 || !str_starts_with($bin, "\x89PNG\r\n\x1a\n")) {
        throw new RuntimeException('The voucher image looks wrong. Try again.');
    }
    return $bin;
}

function long_date(string $ymd): string
{
    return DateTime::createFromFormat('!Y-m-d', $ymd)->format('j F Y');
}

function value_text(array $v): string
{
    if (($v['type'] ?? '') === 'amount') {
        return gbp((float) $v['amount']) . ' towards your choice of treatment';
    }
    $names = array_map(fn($t) => $t['name'], $v['treatments'] ?? []);
    if (!empty($v['extra'])) {
        $names[] = $v['extra'];
    }
    return implode(', ', $names);
}

function csv_cell(mixed $v): string
{
    $s = is_scalar($v) || $v === null ? (string) $v : json_encode($v);
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        $s = "'" . $s; // stops spreadsheets running a typed-in formula
    }
    return '"' . str_replace('"', '""', $s) . '"';
}

try {
    $action = $_GET['action'] ?? '';
    $in = [];
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw = (string) file_get_contents('php://input');
        if (strlen($raw) > 6_000_000) {
            fail('That is too big.', 413);
        }
        $in = json_decode($raw, true);
        $in = is_array($in) ? $in : [];
    }

    switch ($action) {
        case 'config':
            json_out([
                'ok' => true,
                'paypal' => PAYPAL_ME_USER,
                'email' => SALON_EMAIL,
                'staff' => STAFF_NAMES,
            ]);

        case 'list':
            $all = store_update(function (array &$data) {
                purge_personal_data($data);
                return $data['vouchers'];
            });
            usort($all, fn($a, $b) => strcmp((string) ($b['created'] ?? ''), (string) ($a['created'] ?? '')));
            json_out(['ok' => true, 'vouchers' => array_values($all), 'now' => date('c')]);

        case 'reserve': {
            // Saves the studio details and gives the voucher its single-use code (the same code if called again).
            $f = studio_fields($in);
            $id = clean_text($in['id'] ?? '', 20);
            $rec = store_update(function (array &$data) use ($id, $f) {
                $idx = null;
                if ($id !== '') {
                    $idx = find_index($data['vouchers'], $id);
                    if ($idx === null) {
                        throw new RuntimeException('That request could not be found. Refresh the page.');
                    }
                    if (($data['vouchers'][$idx]['status'] ?? '') !== 'pending') {
                        throw new RuntimeException('This voucher is already ' . ($data['vouchers'][$idx]['status'] ?? 'closed') . '.');
                    }
                }
                $v = $idx !== null ? $data['vouchers'][$idx] : [
                    'id' => 'WI-' . strtoupper(bin2hex(random_bytes(3))),
                    'created' => date('c'),
                    'status' => 'pending',
                    'source' => 'walkin',
                    'estimatedTotal' => null,
                    'poa' => false,
                    'code' => '',
                ];
                $oldPrices = [];
                foreach ($v['treatments'] ?? [] as $t) {
                    $oldPrices[mb_strtolower($t['name'])] = $t['price'] ?? null;
                }
                $v['type'] = $f['type'];
                $v['amount'] = $f['amount'];
                $v['treatments'] = array_map(fn($n) => ['name' => $n, 'price' => $oldPrices[mb_strtolower($n)] ?? null], $f['names']);
                foreach (['extra', 'delivery', 'style', 'payment', 'to', 'from', 'message', 'buyer', 'confirmedPrice', 'validFrom', 'expiry'] as $k) {
                    $v[$k] = $f[$k];
                }
                if (($v['code'] ?? '') === '') {
                    $v['code'] = new_code($data['vouchers']);
                }
                if ($idx !== null) {
                    $data['vouchers'][$idx] = $v;
                } else {
                    $data['vouchers'][] = $v;
                }
                return $v;
            });
            json_out(['ok' => true, 'voucher' => $rec]);
        }

        case 'deliver': {
            $by = staff_name($in['by'] ?? '');
            $method = ($in['method'] ?? '') === 'email' ? 'email' : 'share';
            $png = decode_png($in['png'] ?? '');
            $id = clean_text($in['id'] ?? '', 20);

            $all = store_read();
            $idx = find_index($all, $id);
            if ($idx === null) {
                fail('Voucher not found. Refresh the page.', 404);
            }
            $v = $all[$idx];
            if (($v['code'] ?? '') === '') {
                fail('Press "Activate & issue" first so the voucher has its code.');
            }
            if (!in_array($v['status'] ?? '', ['pending', 'active'], true)) {
                fail('This voucher is ' . $v['status'] . ' and cannot be sent again.');
            }

            $att = [['name' => 'Amethyst-gift-voucher-' . $v['code'] . '.png', 'type' => 'image/png', 'data' => $png]];
            $buyer = $v['buyer'] ?? [];
            $summary = [
                'Code: ' . $v['code'],
                'Value: ' . value_text($v),
                'Confirmed price: ' . gbp((float) $v['confirmedPrice']),
                (!empty($v['validFrom']) ? 'Valid from: ' . long_date($v['validFrom']) . ' (not before)' : 'Valid from: date of issue'),
                'Valid until: ' . long_date($v['expiry']),
                'For: ' . ($v['to'] ?: '(not named)') . ($v['from'] ? ', from ' . $v['from'] : ''),
            ];

            if ($method === 'email') {
                $to = $buyer['email'] ?? '';
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    fail('There is no valid buyer email address on this voucher. Add one, or use Share / Save PNG.');
                }
                $first = trim(explode(' ', (string) ($buyer['name'] ?? ''))[0]);
                $body = 'Hi' . ($first !== '' ? " $first" : '') . ",\n\n"
                    . "Thank you for your payment. Your Amethyst Nails & Beauty gift voucher is attached and ready to give.\n\n"
                    . implode("\n", $summary) . "\n\n"
                    . 'To book, call ' . SALON_PHONE . " and quote the code. We're at 98 Trinity Street, Gainsborough, DN21 1HS.\n\n"
                    . "Voucher terms and conditions\n\n" . terms_full_text() . "\n\n"
                    . "With best wishes,\n$by\n" . SALON_NAME . "\n" . SITE_URL . "\n";
                if (!send_mail($to, 'Your Amethyst gift voucher (' . $v['code'] . ')', $body, ['bcc' => SALON_EMAIL, 'attachments' => $att])) {
                    fail('The email could not be sent, so the voucher has not been marked active. Try again or use Share / Save PNG.', 502);
                }
                $emailed = true;
            } else {
                $body = "A voucher was issued by $by and shared from the staff page.\n\n" . implode("\n", $summary)
                    . "\nBuyer: " . ($buyer['name'] ?? '') . ' ' . ($buyer['email'] ?? '') . ' ' . ($buyer['phone'] ?? '')
                    . "\nIssued by: $by\n";
                $emailed = send_mail(SALON_EMAIL, 'Voucher issued: ' . $v['code'] . ' (' . gbp((float) $v['confirmedPrice']) . ')', $body, ['attachments' => $att]);
            }

            $rec = store_update(function (array &$data) use ($id, $by, $method) {
                $i = find_index($data['vouchers'], $id);
                if ($i === null) {
                    throw new RuntimeException('Voucher not found.');
                }
                $v = $data['vouchers'][$i];
                if ($v['status'] === 'pending') {
                    $v['status'] = 'active';
                    $v['issuedBy'] = $by;
                    $v['issuedAt'] = date('c');
                    $v['issueMethod'] = $method;
                }
                $v['deliveries'] = array_merge($v['deliveries'] ?? [], [['method' => $method, 'by' => $by, 'at' => date('c')]]);
                $data['vouchers'][$i] = $v;
                return $v;
            });
            json_out(['ok' => true, 'voucher' => $rec, 'emailed' => $emailed]);
        }

        case 'redeem': {
            $by = staff_name($in['by'] ?? '');
            $id = clean_text($in['id'] ?? '', 20);
            $rec = store_update(function (array &$data) use ($id, $by) {
                $i = find_index($data['vouchers'], $id);
                if ($i === null) {
                    throw new RuntimeException('Voucher not found. Refresh the page.');
                }
                $v = $data['vouchers'][$i];
                if (($v['status'] ?? '') === 'redeemed') {
                    throw new RuntimeException('Already redeemed on ' . date('j M Y', strtotime($v['redeemedAt'])) . ' by ' . ($v['redeemedBy'] ?? 'staff') . '.');
                }
                if (($v['status'] ?? '') !== 'active') {
                    throw new RuntimeException('Only active vouchers can be redeemed.');
                }
                $v['status'] = 'redeemed';
                $v['redeemedAt'] = date('c');
                $v['redeemedBy'] = $by;
                $data['vouchers'][$i] = $v;
                return $v;
            });
            json_out(['ok' => true, 'voucher' => $rec]);
        }

        case 'dismiss': {
            $id = clean_text($in['id'] ?? '', 20);
            store_update(function (array &$data) use ($id) {
                $i = find_index($data['vouchers'], $id);
                if ($i === null || ($data['vouchers'][$i]['status'] ?? '') !== 'pending') {
                    throw new RuntimeException('Only open requests can be dismissed.');
                }
                $data['vouchers'][$i]['status'] = 'cancelled';
                $data['vouchers'][$i]['cancelledAt'] = date('c');
            });
            json_out(['ok' => true]);
        }

        case 'csv': {
            $rows = array_filter(store_read(), fn($v) => in_array($v['status'] ?? '', ['active', 'redeemed'], true));
            usort($rows, fn($a, $b) => strcmp((string) ($a['issuedAt'] ?? ''), (string) ($b['issuedAt'] ?? '')));
            $head = ['Code', 'Status', 'Issued', 'Issued by', 'Valid from', 'Expiry', 'Type', 'Confirmed price', 'Treatments', 'To', 'From', 'Buyer', 'Buyer email', 'Buyer phone', 'Delivery', 'Style', 'Redeemed', 'Redeemed by', 'Ref'];
            $out = "\xEF\xBB\xBF" . implode(',', array_map('csv_cell', $head)) . "\r\n";
            foreach ($rows as $v) {
                $out .= implode(',', array_map('csv_cell', [
                    $v['code'] ?? '', $v['status'] ?? '', $v['issuedAt'] ?? '', $v['issuedBy'] ?? '', $v['validFrom'] ?? '', $v['expiry'] ?? '',
                    $v['type'] ?? '', $v['confirmedPrice'] ?? '', value_text($v), $v['to'] ?? '', $v['from'] ?? '',
                    $v['buyer']['name'] ?? '', $v['buyer']['email'] ?? '', $v['buyer']['phone'] ?? '',
                    $v['delivery'] ?? '', $v['style'] ?? '', $v['redeemedAt'] ?? '', $v['redeemedBy'] ?? '', $v['id'] ?? '',
                ])) . "\r\n";
            }
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="amethyst-vouchers-' . date('Y-m-d') . '.csv"');
            header('Cache-Control: no-store');
            echo $out;
            exit;
        }

        default:
            fail('Unknown action.', 404);
    }
} catch (RuntimeException $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('staff/api: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Something went wrong on the server.'], 500);
}
