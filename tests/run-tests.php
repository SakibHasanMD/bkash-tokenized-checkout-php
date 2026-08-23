<?php
/**
 * ============================================================
 *  ShopDesh — automated payment-flow test suite
 * ============================================================
 * Usage:
 *   1) Start the server:   php -S 127.0.0.1:8133
 *   2) Run the suite:      php tests/run-tests.php http://127.0.0.1:8133
 *
 * Requires internet access (it exercises the live bKash sandbox:
 * token grant, create payment, status queries).
 * Exits 0 when every test passes, 1 otherwise.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$baseUrl = rtrim($argv[1] ?? 'http://127.0.0.1:8133', '/');
$dbFile  = __DIR__ . '/../data/shop.db';
$jar     = sys_get_temp_dir() . '/bkash-test-cookies.txt';
@unlink($jar);

$pass = 0;
$fail = 0;

function check(string $name, bool $ok, string $extra = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  $name\n";
    } else {
        $fail++;
        echo "  FAIL  $name" . ($extra !== '' ? "  -- $extra" : '') . "\n";
    }
}

/** cURL helper. Returns [httpStatus, headers[], body]. */
function http(string $method, string $url, ?array $post = null, bool $follow = false, bool $freshSession = false): array
{
    global $jar;
    $cookieJar = $freshSession ? sys_get_temp_dir() . '/bkash-test-cookies-fresh-' . uniqid() . '.txt' : $jar;
    if ($freshSession) @unlink($cookieJar);

    $ch = curl_init($url);
    $headersOut = [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_COOKIEJAR      => $cookieJar,
        CURLOPT_COOKIEFILE     => $cookieJar,
        CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$headersOut) {
            $headersOut[] = trim($line);
            return strlen($line);
        },
        CURLOPT_TIMEOUT        => 45,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        }
    }
    $body   = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($freshSession) @unlink($cookieJar);
    return [$status, $headersOut, $body === false ? '' : $body];
}

function headerValue(array $headers, string $name): ?string
{
    foreach ($headers as $h) {
        if (stripos($h, $name . ':') === 0) {
            return trim(substr($h, strlen($name) + 1));
        }
    }
    return null;
}

/** Latest order from SQLite (or null). */
function latestOrder(): ?array
{
    global $dbFile;
    if (!file_exists($dbFile)) return null;
    $pdo = new PDO('sqlite:' . $dbFile);
    $row = $pdo->query('SELECT * FROM orders ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function clearOrders(): void
{
    global $dbFile;
    if (file_exists($dbFile)) {
        (new PDO('sqlite:' . $dbFile))->exec('DELETE FROM orders');
    }
}

$products = ['aurora-headphones', 'pulse-smartwatch', 'keychron-keeb'];

echo "Target: $baseUrl\n";
echo "Checking server is up...\n";
[$st] = http('GET', "$baseUrl/");
if ($st !== 200) {
    echo "ERROR: server not reachable (HTTP $st). Start it first:\n  php -S 127.0.0.1:8133\n";
    exit(2);
}

/* ============ 1. UI / navigation ============ */
echo "\n--- 1. Pages ---\n";

[$st, , $body] = http('GET', "$baseUrl/");
check('homepage returns 200', $st === 200, "got $st");
check('homepage lists products', substr_count($body, 'class="card"') >= 8, 'product cards');

[$st, , $body] = http('GET', "$baseUrl/product.php?id={$products[0]}");
check('product page returns 200', $st === 200, "got $st");
check('product page has Buy Now', strpos($body, 'Buy Now — Pay with bKash') !== false);

[$st, , $body] = http('GET', "$baseUrl/checkout.php?id={$products[0]}&qty=1");
check('checkout page returns 200', $st === 200, "got $st");
check('checkout shows order summary', strpos($body, 'Order summary') !== false);

[$st] = http('GET', "$baseUrl/product.php?id=does-not-exist");
check('unknown product returns 404', $st === 404, "got $st");

[$st, , $body] = http('GET', "$baseUrl/checkout.php?id={$products[0]}&qty=0");
check('qty=0 clamps to 1', strpos($body, 'Qty: 1') !== false);
[$st, , $body] = http('GET', "$baseUrl/checkout.php?id={$products[0]}&qty=150");
check('qty=150 clamps to 99', strpos($body, 'Qty: 99') !== false);

/* ============ 2. Server-side validation ============ */
echo "\n--- 2. Validation ---\n";

[$st, , $body] = http('POST', "$baseUrl/bkash-payment.php?action=create",
    ['id' => $products[0], 'qty' => 1, 'name' => 'Tester', 'phone' => '123']);
check('invalid phone rejected', $st === 400 && strpos($body, 'Invalid number') !== false, "HTTP $st");

[$st, , $body] = http('POST', "$baseUrl/bkash-payment.php?action=create",
    ['id' => $products[0], 'qty' => 1, 'name' => '', 'phone' => '01619777283']);
check('empty name rejected', $st === 400 && strpos($body, 'Missing details') !== false, "HTTP $st");

[$st, , $body] = http('POST', "$baseUrl/bkash-payment.php?action=create",
    ['id' => 'ghost-product', 'qty' => 1, 'name' => 'Tester', 'phone' => '01619777283']);
check('unknown product rejected', $st === 400 && strpos($body, 'Product not found') !== false, "HTTP $st");

[$st, , $body] = http('GET', "$baseUrl/bkash-payment.php");
check('direct hit (no action) rejected', $st === 400 && strpos($body, 'Invalid request') !== false, "HTTP $st");

/* ============ 3. Live create + order persistence ============ */
echo "\n--- 3. Create payment (live bKash sandbox) ---\n";
clearOrders();

[$st, $headers, $body] = http('POST', "$baseUrl/bkash-payment.php?action=create",
    ['id' => $products[0], 'qty' => 2, 'name' => 'Test User', 'phone' => '01619777283', 'amount' => '0.01']);
$loc = headerValue($headers, 'Location') ?? '';
check('create redirects (302)', $st === 302, "HTTP $st");
check('redirect goes to bKash sandbox', stripos($loc, 'sandbox.payment.bkash.com') !== false, $loc);
check('no error page on success path', stripos($body, 'Could not start') === false);

$order = latestOrder();
check('order persisted', $order !== null);
if ($order) {
    check('order is pending', $order['payment_status'] === 'pending', $order['payment_status']);
    check('paymentID stored', !empty($order['bkash_payment_id']), (string)($order['bkash_payment_id'] ?? ''));
    $productsData = require __DIR__ . '/../data/products.php';
    $expectedAmount = 0;
    foreach ($productsData as $p) {
        if ($p['id'] === $products[0]) { $expectedAmount = $p['price'] * 2; break; }
    }
    check('amount server-computed (tamper ignored)', abs((float)$order['amount'] - $expectedAmount) < 0.01,
        'amount=' . ($order['amount'] ?? '') . ' expected=' . $expectedAmount);
    check('trxID empty while pending', empty($order['bkash_trx_id']));
    $invoice = $order['invoice_no'];
} else {
    $invoice = '';
}

/* ============ 4. Callback handling ============ */
echo "\n--- 4. Callbacks ---\n";

// 4a. cancel
clearOrders();
http('POST', "$baseUrl/bkash-payment.php?action=create",
    ['id' => $products[1], 'qty' => 1, 'name' => 'Test User', 'phone' => '01619777283']);
$o = latestOrder();
[$st, $headers] = http('GET', "$baseUrl/bkash-payment.php?status=cancel&paymentID={$o['bkash_payment_id']}");
$loc = headerValue($headers, 'Location') ?? '';
check('cancel callback → fail.php', $st === 302 && stripos($loc, 'fail.php') !== false, "HTTP $st / $loc");
check('cancel marks order cancelled', latestOrder()['payment_status'] === 'cancelled');

// 4b. failure (live status query)
clearOrders();
http('POST', "$baseUrl/bkash-payment.php?action=create",
    ['id' => $products[1], 'qty' => 1, 'name' => 'Test User', 'phone' => '01619777283']);
$o = latestOrder();
[$st, $headers] = http('GET', "$baseUrl/bkash-payment.php?status=failure&paymentID={$o['bkash_payment_id']}");
$loc = headerValue($headers, 'Location') ?? '';
check('failure callback → fail.php', $st === 302 && stripos($loc, 'fail.php') !== false, "HTTP $st / $loc");
check('failure marks order failed', latestOrder()['payment_status'] === 'failed');

// 4c. success callback on a payment that was never completed
clearOrders();
http('POST', "$baseUrl/bkash-payment.php?action=create",
    ['id' => $products[2], 'qty' => 1, 'name' => 'Test User', 'phone' => '01619777283']);
$o = latestOrder();
[$st, , $body] = http('GET', "$baseUrl/bkash-payment.php?status=success&paymentID={$o['bkash_payment_id']}");
check('unpaid success callback handled gracefully (400)', $st === 400, "HTTP $st");
check('error page explains not completed', strpos($body, 'Payment not completed') !== false);
check('order stays pending (not falsely failed)', latestOrder()['payment_status'] === 'pending');

// 4d. callback with unknown paymentID (fresh session → no pending order, no DB match)
[$st, , $body] = http('GET', "$baseUrl/bkash-payment.php?status=success&paymentID=FAKE-PAYMENT-ID", null, false, true);
check('unknown paymentID → order not found', $st === 400 && strpos($body, 'Order not found') !== false, "HTTP $st");

// 4e. status endpoint is session-gated (fresh session must be rejected)
[$st, , $body] = http('GET', "$baseUrl/bkash-payment.php?action=status&invoice=$invoice", null, false, true);
$json = json_decode($body, true);
check('status endpoint rejects foreign session', is_array($json) && ($json['ok'] ?? true) === false, substr($body, 0, 100));

/* ============ 5. Debug status endpoint ============ */
echo "\n--- 5. Debug status endpoint ---\n";

// Use the order from test 4c (still present, has a live paymentID).
$orderForDebug = latestOrder();
$invoice = $orderForDebug['invoice_no'] ?? '';

if ($invoice !== '') {
    [$st, , $body] = http('GET', "$baseUrl/bkash-payment.php?action=status&invoice=$invoice");
    $json = json_decode($body, true);
    check('status endpoint returns 200', $st === 200, "HTTP $st");
    check('status endpoint ok=true', is_array($json) && ($json['ok'] ?? false) === true, 'bad JSON: ' . substr($body, 0, 120));
    check('status endpoint includes bkash data', is_array($json) && isset($json['bkash']));
    check('status endpoint shows our order status', is_array($json) && isset($json['order']['payment_status']));
} else {
    echo "  SKIP  status endpoint (no invoice from earlier test)\n";
}

[$st, , $body] = http('GET', "$baseUrl/bkash-payment.php?action=status&invoice=NOT-AN-INVOICE");
$json = json_decode($body, true);
check('status endpoint handles unknown invoice', is_array($json) && ($json['ok'] ?? true) === false);

clearOrders();
@unlink($jar);

/* ============ Summary ============ */
echo "\n==========================================\n";
echo "  PASSED: $pass   FAILED: $fail\n";
echo "==========================================\n";
echo "Note: the true completed-payment path (execute returning 'Completed')";
echo "\nrequires a human on the bKash page — see TESTING.md §3.1 (wallet 01619777283).\n";
exit($fail === 0 ? 0 : 1);
