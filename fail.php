<?php
require_once __DIR__ . '/config.php';
$pageTitle = 'Payment failed';
include __DIR__ . '/partials/header.php';

$reason  = isset($_GET['reason'])  ? $_GET['reason']  : 'The payment could not be completed.';
$invoice = isset($_GET['invoice']) ? $_GET['invoice'] : '';
$order   = $invoice !== '' ? get_order_by_invoice($invoice) : null;

// If bKash told us why it failed, surface its exact wording.
$bkashDetail = null;
if ($order && !empty($order['bkash_response'])) {
    $resp = json_decode($order['bkash_response'], true);
    if (is_array($resp)) {
        $msg    = $resp['statusMessage'] ?? null;
        $code   = $resp['statusCode'] ?? null;
        $status = $resp['transactionStatus'] ?? null;
        // Only surface it if bKash reported an actual error — a clean query
        // (0000/Successful) is not a failure reason.
        $isError = ($code !== null && (string)$code !== '0000')
            || ($status !== null && stripos($status, 'fail') !== false);
        if ($isError && $msg) {
            $bkashDetail = '“' . $msg . '”'
                . ($code !== null ? ' (code ' . $code . ')' : '')
                . ($status ? ' · status: ' . $status : '');
        }
    }
}

$detail = ($reason === 'You cancelled the payment.')
    ? 'No problem — nothing was charged. You can try again whenever you\'re ready.'
    : 'For testing, these wallets (<strong>01770618575</strong>, <strong>01929918378</strong>, <strong>01619777283</strong>) always succeed — <strong>01823074817</strong> (no balance) and <strong>01823074818</strong> (locked) are made to fail on purpose.';
?>

<div class="result-wrap">
    <div class="result-card">
        <div class="result-ic no">✕</div>
        <h1>Payment not completed</h1>
        <p class="sub"><?= htmlspecialchars($reason) ?></p>

        <div class="result-details" style="font-size:.86rem;">
            <?php if ($bkashDetail): ?>
                <div class="rd-row"><span>bKash response</span><b style="text-align:left;"><?= htmlspecialchars($bkashDetail) ?></b></div>
            <?php endif; ?>
            <?php if ($order): ?>
                <div class="rd-row"><span>Invoice</span><b><?= htmlspecialchars($order['invoice_no']) ?></b></div>
                <div class="rd-row"><span>bKash paymentID</span><b style="font-size:.8rem;"><?= htmlspecialchars($order['bkash_payment_id'] ?: '—') ?></b></div>
            <?php endif; ?>
            <div class="rd-row"><span>Tip</span><b style="text-align:left;"><?= $detail ?></b></div>
            <div class="rd-row"><span>Sandbox</span><b>PIN 12121 · OTP 123456</b></div>
        </div>

        <?php if ($order): ?>
        <details class="debug-box" id="debugBox" data-invoice="<?= htmlspecialchars($order['invoice_no']) ?>">
            <summary>🐞 Debug — bKash raw response</summary>
            <pre id="debugRaw"><?= htmlspecialchars($order['bkash_response'] ?: 'No bKash response stored.') ?></pre>
            <button type="button" class="btn btn-sm btn-ghost" id="debugRecheck">↻ Re-check status with bKash</button>
            <div class="debug-result" id="debugResult"></div>
        </details>
        <?php endif; ?>

        <div class="result-actions">
            <a class="btn btn-bkash" href="javascript:history.back()">← Try again</a>
            <a class="btn btn-ghost" href="index.php">Back to shop</a>
        </div>
    </div>
</div>

<?php include __DIR__ . '/partials/footer.php'; ?>
