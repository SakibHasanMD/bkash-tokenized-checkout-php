<?php
/**
 * ============================================================
 *  bKash Tokenized Checkout processor (v1.2.0-beta, sandbox)
 * ============================================================
 * Routes:
 *   POST bkash-payment.php?action=create   → start a payment, redirect to bKash
 *   GET  bkash-payment.php?status=...      → bKash callback (success/failure/cancel)
 *
 * The callback URL (BASE_URL/bkash-payment.php) is registered in the
 * create-payment request, so bKash returns the user's browser here
 * after they approve (or decline) the payment on the bKash page.
 */
require_once __DIR__ . '/config.php';
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

$action = isset($_GET['action']) ? $_GET['action'] : '';

/* ------------------------------------------------------------------
 * Route 1 — Start payment (form posts from checkout.php)
 * ------------------------------------------------------------------ */
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id       = isset($_POST['id'])       ? $_POST['id']                        : '';
    $qty      = isset($_POST['qty'])      ? max(1, min(99, (int)$_POST['qty'])) : 1;
    $name     = trim(isset($_POST['name']) ? $_POST['name'] : '');
    $phone    = trim(isset($_POST['phone']) ? $_POST['phone'] : '');
    $address  = trim(isset($_POST['address']) ? $_POST['address'] : '');

    $product = get_product($id);

    // Server-side validation — never trust the client.
    if (!$product) {
        render_error('Product not found', 'The product you selected no longer exists. Go back and pick another item.');
    }
    if ($name === '') {
        render_error('Missing details', 'Please enter your full name before paying.');
    }
    if (!preg_match('/^01[3-9]\d{8}$/', $phone)) {
        render_error('Invalid number', 'Please enter a valid 11-digit Bangladeshi mobile number (e.g. 01619777283).');
    }

    $amount = $product['price'] * $qty;

    // Persist a pending order before touching bKash, and remember which
    // order the callback will arrive for. Also remember it in the customer's
    // own session so only they can query its debug status later.
    $order = create_order($product, $qty, $name, $phone);
    $_SESSION['pending_invoice'] = $order['invoice_no'];
    $_SESSION['my_invoices'][]   = $order['invoice_no'];

    try {
        $payload = [
            'mode'                  => '0011',
            'payerReference'        => $phone,
            'callbackURL'           => BASE_URL . '/bkash-payment.php',
            'amount'                => number_format($amount, 2, '.', ''),
            'currency'              => 'BDT',
            'intent'                => 'sale',
            'merchantInvoiceNumber' => $order['invoice_no'],
        ];

        $response = bkash_post('/checkout/create', $payload);

        if (isset($response['bkashURL'])) {
            // Remember the paymentID for the callback, then hand off to bKash.
            update_order($order['invoice_no'], [
                'bkash_payment_id' => $response['paymentID'] ?? null,
            ]);
            header('Location: ' . $response['bkashURL']);
            exit;
        }

        update_order($order['invoice_no'], ['payment_status' => 'failed']);
        render_error('Could not start payment', bkash_error_message($response));
    } catch (Exception $e) {
        update_order($order['invoice_no'], ['payment_status' => 'failed']);
        render_error('bKash unavailable', 'We couldn\'t reach the bKash sandbox. Check your internet connection and try again.<br><small style="color:#64748b;">' . htmlspecialchars($e->getMessage()) . '</small>');
    }
}

/* ------------------------------------------------------------------
 * Route 1b — Debug: re-query a payment's live status from bKash.
 * GET bkash-payment.php?action=status&invoice=SHOP-... → JSON
 * ------------------------------------------------------------------ */
if ($action === 'status') {
    header('Content-Type: application/json; charset=utf-8');

    $invoice = isset($_GET['invoice']) ? $_GET['invoice'] : '';
    $order   = $invoice !== '' ? get_order_by_invoice($invoice) : null;

    // Only the customer's own session may query a payment's status — the raw
    // bKash response contains their phone number (payerReference).
    if ($invoice === '' || !in_array($invoice, $_SESSION['my_invoices'] ?? [], true)) {
        echo json_encode(['ok' => false, 'error' => 'Not authorized. Open this from your own order confirmation page.']);
        exit;
    }

    if (!$order || empty($order['bkash_payment_id'])) {
        echo json_encode(['ok' => false, 'error' => 'No order or bKash payment ID found for that invoice.']);
        exit;
    }

    try {
        $query = bkash_post('/checkout/payment/status', ['paymentID' => $order['bkash_payment_id']]);
        echo json_encode([
            'ok'     => true,
            'order'  => [
                'invoice'        => $order['invoice_no'],
                'payment_status' => $order['payment_status'],
                'bkash_trx_id'   => $order['bkash_trx_id'],
            ],
            'bkash'  => $query,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

/* ------------------------------------------------------------------
 * Route 2 — bKash callback (?status=success|failure|cancel)
 * ------------------------------------------------------------------ */
if (isset($_GET['status'])) {
    $status    = $_GET['status'];
    $paymentId = isset($_GET['paymentID']) ? $_GET['paymentID'] : '';

    // Which order does this payment belong to?
    $order = null;
    if (isset($_SESSION['pending_invoice'])) {
        $order = get_order_by_invoice($_SESSION['pending_invoice']);
    }
    if (!$order && $paymentId !== '') {
        $stmt = db()->prepare('SELECT * FROM orders WHERE bkash_payment_id = :pid LIMIT 1');
        $stmt->execute([':pid' => $paymentId]);
        $order = $stmt->fetch() ?: null;
    }

    if ($order && $status === 'success') {
        // Already settled (e.g. bKash re-fired the callback or a refresh) —
        // just show the confirmation instead of re-executing.
        if ($order['payment_status'] === 'completed') {
            header('Location: success.php?invoice=' . urlencode($order['invoice_no']));
            exit;
        }

        try {
            $paymentIdToUse = $paymentId ?: $order['bkash_payment_id'];

            // Step C — execute the payment server-side to settle it.
            $execution = bkash_post('/checkout/execute', ['paymentID' => $paymentIdToUse]);

            if (isset($execution['transactionStatus']) && $execution['transactionStatus'] === 'Completed') {
                finalize_payment($order['invoice_no'], $paymentIdToUse, $execution);
                exit;
            }

            // Execute didn't settle it — ask bKash for the authoritative status
            // before concluding anything (a payment may already be Completed).
            $query = bkash_post('/checkout/payment/status', ['paymentID' => $paymentIdToUse]);
            if (isset($query['transactionStatus']) && $query['transactionStatus'] === 'Completed') {
                finalize_payment($order['invoice_no'], $paymentIdToUse, $query);
                exit;
            }

            // Genuinely not completed yet. Keep the order pending so the
            // customer can retry, rather than recording a false failure.
            update_order($order['invoice_no'], ['bkash_response' => json_encode($execution)]);
            render_error('Payment not completed', bkash_error_message($execution) . ' Your order stays pending — you can retry from the shop.');
        } catch (Exception $e) {
            // Ambiguous state (network blip etc.) — keep the order pending.
            update_order($order['invoice_no'], ['bkash_response' => $e->getMessage()]);
            render_error('Verification failed', 'Something went wrong while confirming your payment with bKash. Your order stays pending — please contact support with invoice ' . htmlspecialchars($order['invoice_no']) . '.');
        }
    }

    // Any other outcome — failure or cancellation.
    if ($order) {
        $fields        = ['payment_status' => ($status === 'cancel') ? 'cancelled' : 'failed'];
        $message       = ($status === 'cancel') ? 'You cancelled the payment.' : 'The payment could not be completed.';
        $paymentIdToUse = $paymentId ?: $order['bkash_payment_id'];

        // For a genuine failure, ask bKash for the authoritative reason so the
        // customer sees the real wording (e.g. insufficient balance). Only
        // adopt it when bKash reports an actual error, not a clean query.
        if ($status === 'failure' && $paymentIdToUse) {
            try {
                $query = bkash_post('/checkout/payment/status', ['paymentID' => $paymentIdToUse]);
                $queryIsError = (isset($query['statusCode']) && (string)$query['statusCode'] !== '0000')
                    || (isset($query['transactionStatus']) && stripos($query['transactionStatus'], 'fail') !== false);
                if ($queryIsError && !empty($query['statusMessage'])) {
                    $message = $query['statusMessage'];
                }
                $fields['bkash_response'] = json_encode($query);
            } catch (Exception $e) {
                // bKash unreachable — fall back to the generic message.
            }
        }

        update_order($order['invoice_no'], $fields);
        unset($_SESSION['pending_invoice']);
        header('Location: fail.php?reason=' . urlencode($message) . '&invoice=' . urlencode($order['invoice_no']));
        exit;
    }

    render_error('Order not found', 'We couldn\'t match this payment to an order. Please try again.');
}

/* Fallback — hit this file directly with no action. */
render_error('Invalid request', 'No payment action was specified.');

/* ==================================================================
 *  bKash API helpers
 * ================================================================== */

/**
 * Returns a valid id_token, reusing a cached one when it's still fresh.
 */
function get_bkash_token(): string
{
    $now = time();

    if (isset($_SESSION['bkash_token'], $_SESSION['bkash_token_expires_at'])
        && $_SESSION['bkash_token_expires_at'] > $now + 120) {
        return $_SESSION['bkash_token'];
    }

    $response = call_bkash_api(BKASH_BASE_URL . '/checkout/token/grant', [
        'app_key'    => BKASH_APP_KEY,
        'app_secret' => BKASH_APP_SECRET,
    ]);

    if (!isset($response['id_token'])) {
        throw new RuntimeException('bKash token grant failed: ' . bkash_error_message($response));
    }

    $ttl = isset($response['expires_in']) ? (int)$response['expires_in'] : 3600;
    $_SESSION['bkash_token']            = $response['id_token'];
    $_SESSION['bkash_token_expires_at'] = $now + $ttl;

    return $response['id_token'];
}

/**
 * Posts to a bKash endpoint with a valid token, re-granting once if the
 * cached token is rejected as expired/invalid (statusCode 2001).
 */
function bkash_post(string $endpoint, array $payload): array
{
    $response = call_bkash_api(BKASH_BASE_URL . $endpoint, $payload, get_bkash_token());

    if (isset($response['statusCode']) && $response['statusCode'] === '2001') {
        unset($_SESSION['bkash_token'], $_SESSION['bkash_token_expires_at']);
        $response = call_bkash_api(BKASH_BASE_URL . $endpoint, $payload, get_bkash_token());
    }

    return $response;
}

/**
 * Marks an order as completed with the bKash transaction details and
 * redirects the customer to the confirmation page.
 */
function finalize_payment(string $invoice, string $paymentId, array $result): void
{
    update_order($invoice, [
        'payment_status'   => 'completed',
        'bkash_payment_id' => $result['paymentID'] ?? $paymentId,
        'bkash_trx_id'     => $result['trxID'] ?? null,
        'bkash_response'   => json_encode($result),
    ]);
    unset($_SESSION['pending_invoice']);
    header('Location: success.php?invoice=' . urlencode($invoice));
    exit;
}

/**
 * Unified cURL executor for the bKash Tokenized API.
 */
function call_bkash_api(string $url, array $data, ?string $token = null): array
{
    // The sandbox gateway authenticates via these headers on every call;
    // token-grant additionally checks x-app-secret + username/password.
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json',
        'x-app-key: '    . BKASH_APP_KEY,
        'x-app-secret: ' . BKASH_APP_SECRET,
        'username: '     . BKASH_USERNAME,
        'password: '     . BKASH_PASSWORD,
    ];

    if ($token) {
        $headers[] = 'Authorization: ' . $token;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($data),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $raw     = curl_exec($ch);
    $errno   = curl_errno($ch);
    $error   = curl_error($ch);
    $http    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        throw new RuntimeException("cURL error $errno: $error");
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException("Unexpected response (HTTP $http): " . substr($raw, 0, 200));
    }

    return $decoded;
}

/**
 * Extracts a human-friendly message from a bKash error response.
 * Code meanings verified against the official table:
 * https://developer.bka.sh/docs/error-codes
 */
function bkash_error_message(array $response): string
{
    $msg  = $response['statusMessage'] ?? null;
    $code = $response['statusCode'] ?? null;

    $known = [
        '2001' => 'Invalid App Key — check your bKash credentials (also returned when a cached token has expired; we retry once with a fresh token).',
        '2002' => 'Invalid payment ID — the payment could not be found or has expired (payment IDs live for 24 hours).',
        '2006' => 'Invalid amount — the payment amount was rejected. Please try again.',
        '2007' => 'Invalid currency — only BDT is accepted.',
        '2014' => 'Wrong bKash PIN entered.',
        '2023' => 'Insufficient balance in the bKash wallet.',
        '2049' => 'Invalid merchant callback URL — check the callbackURL sent with the payment.',
        '2062' => 'This payment has already been completed.',
        '2068' => 'This transaction has already been completed.',
        '2117' => 'This payment was already executed. If you already paid, check your order.',
        '503'  => 'bKash service temporarily unavailable. Try again shortly.',
    ];

    if ($code !== null && isset($known[(string)$code])) {
        return $known[(string)$code];
    }
    if ($msg) {
        return htmlspecialchars($msg);
    }
    return 'Unknown bKash error. Please try again.';
}

/**
 * Renders a clean styled error page and stops execution.
 */
function render_error(string $title, string $message): void
{
    http_response_code(400);
    include __DIR__ . '/partials/header.php';
    echo '<div class="result-wrap">
            <div class="result-card">
                <div class="result-ic no">⚠️</div>
                <h1>' . htmlspecialchars($title) . '</h1>
                <p class="sub">' . $message . '</p>
                <div class="result-actions">
                    <a class="btn btn-bkash" href="index.php">← Back to shop</a>
                </div>
            </div>
          </div>';
    include __DIR__ . '/partials/footer.php';
    exit;
}
