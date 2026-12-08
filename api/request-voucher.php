<?php
declare(strict_types=1);

/*
 * Public gift voucher request. Saves a "pending" record and emails the salon.
 * Nothing is sent to the buyer from here, so the form cannot be used to spam other people.
 */

require __DIR__ . '/../config.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_out(['ok' => false, 'error' => 'Please use the form on the website.'], 405);
}

function bad(string $field, string $msg): never
{
    json_out(['ok' => false, 'field' => $field, 'error' => $msg], 422);
}

/** Simple per-IP limit: 5 requests an hour, 15 a day. Only a hash of the address is kept. */
function rate_limited(string $ip): bool
{
    $file = data_dir() . '/ratelimit.json';
    $fh = fopen($file, 'c+');
    if (!$fh) {
        return false;
    }
    try {
        flock($fh, LOCK_EX);
        $data = json_decode((string) stream_get_contents($fh), true);
        $data = is_array($data) ? $data : [];
        $now  = time();
        foreach ($data as $k => $times) {
            $data[$k] = array_values(array_filter((array) $times, fn($t) => is_int($t) && $t > $now - 86400));
            if (!$data[$k]) {
                unset($data[$k]);
            }
        }
        $key   = hash('sha256', $ip . '|amethyst-vouchers');
        $times = $data[$key] ?? [];
        $hour  = count(array_filter($times, fn($t) => $t > $now - 3600));
        $limited = $hour >= 5 || count($times) >= 15;
        if (!$limited) {
            $times[] = $now;
            $data[$key] = $times;
        }
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($data));
        fflush($fh);
        return $limited;
    } finally {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}

try {
    // Hidden honeypot: real visitors never see or fill this. Bots get a fake "thank you".
    if (clean_text($_POST['company_url'] ?? '', 200) !== '') {
        json_out(['ok' => true, 'ref' => 'VR-' . strtoupper(bin2hex(random_bytes(3)))]);
    }

    if (rate_limited($_SERVER['REMOTE_ADDR'] ?? 'unknown')) {
        json_out(['ok' => false, 'error' => 'That is a lot of requests from your connection. Please try again later, or call ' . SALON_PHONE . '.'], 429);
    }

    $type     = ($_POST['type'] ?? '') === 'treatments' ? 'treatments' : 'amount';
    $delivery = in_array($_POST['delivery'] ?? '', ['digital', 'printed'], true) ? $_POST['delivery'] : 'digital';
    $style    = in_array($_POST['style'] ?? '', ['cream', 'plum', 'lilac'], true) ? $_POST['style'] : 'cream';
    $payment  = in_array($_POST['payment'] ?? '', ['bank', 'paypal'], true) ? $_POST['payment'] : 'bank';

    $to      = clean_text($_POST['to'] ?? '', 60);
    $from    = clean_text($_POST['from'] ?? '', 60);
    $message = clean_text($_POST['message'] ?? '', 200, true);
    $name    = clean_text($_POST['name'] ?? '', 80);
    $email   = clean_text($_POST['email'] ?? '', 120);
    $phone   = clean_text($_POST['phone'] ?? '', 25);
    $extra   = clean_text($_POST['extra'] ?? '', 200);
    $giftDate = clean_text($_POST['giftDate'] ?? '', 10);
    $note    = clean_text($_POST['note'] ?? '', 300, true);

    if ($to === '')   bad('to', 'Please tell us who the voucher is for.');
    if ($from === '') bad('from', 'Please tell us who it is from.');
    if ($name === '') bad('name', 'Please add your name.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) bad('email', 'That email address does not look right.');
    $phoneNorm = normalise_phone($phone);
    if ($phoneNorm === null) bad('phone', 'That phone number does not look right. Add the country code if it is not a UK number, or leave it blank.');
    $phone = $phoneNorm;
    $validUntil = '';
    if ($giftDate !== '') {
        $gd = DateTime::createFromFormat('!Y-m-d', $giftDate);
        if (!$gd || $gd->format('Y-m-d') !== $giftDate || $giftDate < date('Y-m-d') || $giftDate > date('Y-m-d', strtotime('+1 year'))) {
            bad('giftDate', 'Choose the special day, between today and a year from now.');
        }
        $validUntil = six_months($giftDate);
    }

    $amount = null;
    $treatments = [];
    $estimate = null;
    $poa = false;

    if ($type === 'amount') {
        $a = $_POST['amount'] ?? '';
        if (!is_numeric($a) || (float) $a < 10 || (float) $a > 500) {
            bad('amount', 'Please choose an amount between £10 and £500.');
        }
        $amount   = round((float) $a, 2);
        $estimate = $amount;
        $poa = !in_array((int) $amount, [25, 30, 40, 50, 75, 100], true) || $amount != floor($amount);
    } else {
        $list = json_decode((string) ($_POST['treatments'] ?? '[]'), true);
        if (!is_array($list)) {
            $list = [];
        }
        $sum = 0.0;
        foreach (array_slice($list, 0, 15) as $t) {
            $n = clean_text(is_array($t) ? ($t['name'] ?? '') : '', 80);
            if ($n === '') {
                continue;
            }
            $p = (is_array($t) && isset($t['price']) && is_numeric($t['price']) && $t['price'] >= 0 && $t['price'] <= 1000)
                ? round((float) $t['price'], 2) : null;
            if ($p === null) {
                $poa = true;
            } else {
                $sum += $p;
            }
            $treatments[] = ['name' => $n, 'price' => $p];
        }
        if (!$treatments && $extra === '') {
            bad('treatments', 'Please choose at least one treatment, or tell us what you have in mind.');
        }
        if ($extra !== '') {
            $poa = true;
        }
        $estimate = $sum;
    }

    $id = 'VR-' . strtoupper(bin2hex(random_bytes(3)));
    $record = [
        'id' => $id,
        'created' => date('c'),
        'status' => 'pending',
        'source' => 'request',
        'type' => $type,
        'amount' => $amount,
        'treatments' => $treatments,
        'extra' => $extra,
        'estimatedTotal' => $estimate,
        'poa' => $poa,
        'delivery' => $delivery,
        'style' => $style,
        'to' => $to,
        'from' => $from,
        'message' => $message,
        'buyer' => ['name' => $name, 'email' => $email, 'phone' => $phone],
        'payment' => $payment,
        'confirmedPrice' => null,
        'code' => '',
        'note' => $note,
        'validFrom' => $giftDate,
        'expiry' => $validUntil,
    ];

    store_update(function (array &$data) use ($record) {
        $pending = count(array_filter($data['vouchers'], fn($v) => ($v['status'] ?? '') === 'pending'));
        if ($pending >= 300) {
            throw new RuntimeException('Too many open requests.');
        }
        $data['vouchers'][] = $record;
    });

    // Email the salon. The buyer's address is only used as Reply-To.
    $lines = [];
    $lines[] = "New gift voucher request ($id)";
    $lines[] = '';
    $lines[] = "Buyer: $name";
    $lines[] = "Email: $email";
    $lines[] = 'Phone: ' . ($phone !== '' ? $phone : '(not given)');
    $lines[] = 'Preferred payment: ' . ($payment === 'paypal' ? 'PayPal' : 'Bank transfer');
    $lines[] = '';
    $lines[] = 'Voucher: ' . ($type === 'amount' ? 'Monetary, ' . gbp((float) $amount) : 'Treatments');
    $lines[] = 'Delivery: ' . ($delivery === 'printed' ? 'Printed card (collect in salon)' : 'Digital phone voucher');
    $lines[] = 'Style: ' . ['cream' => 'Classic Cream', 'plum' => 'Midnight Plum', 'lilac' => 'Soft Lilac'][$style];
    if ($treatments) {
        $lines[] = '';
        $lines[] = 'Treatments:';
        foreach ($treatments as $t) {
            $lines[] = ' - ' . $t['name'] . ' (' . ($t['price'] === null ? 'POA' : gbp($t['price'])) . ')';
        }
    }
    if ($extra !== '') {
        $lines[] = '';
        $lines[] = "Extra / nail art (POA): $extra";
    }
    $lines[] = '';
    $lines[] = 'Estimated total: ' . gbp((float) $estimate) . ($poa ? ' (final price to be confirmed by the salon)' : '');
    $lines[] = '';
    $lines[] = "To: $to";
    $lines[] = "From: $from";
    $lines[] = 'Message: ' . ($message !== '' ? $message : '(none)');
    $lines[] = $giftDate !== ''
        ? 'Special day: ' . DateTime::createFromFormat('!Y-m-d', $giftDate)->format('j F Y') . ' (valid from then until ' . DateTime::createFromFormat('!Y-m-d', $validUntil)->format('j F Y') . ')'
        : 'Special day: none (valid 6 months from issue)';
    $lines[] = 'Note for the salon: ' . ($note !== '' ? $note : '(none)');
    $lines[] = '';
    $lines[] = 'Review, confirm the price and activate once paid:';
    $lines[] = SITE_URL . '/staff/vouchers.html';

    $subject = "Gift voucher request: $name (" . ($type === 'amount' ? gbp((float) $amount) : count($treatments) . ' treatment' . (count($treatments) === 1 ? '' : 's')) . ')';
    $sent = send_mail(SALON_EMAIL, $subject, implode("\n", $lines), ['reply_to' => $email]);
    if (!$sent) {
        error_log('Voucher request ' . $id . ' saved but the salon email failed to send.');
    }

    json_out(['ok' => true, 'ref' => $id]);
} catch (Throwable $e) {
    error_log('request-voucher: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Sorry, something went wrong. Please call ' . SALON_PHONE . ' and we will arrange your voucher.'], 500);
}
