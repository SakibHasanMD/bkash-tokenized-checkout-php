<?php
require_once __DIR__ . '/config.php';
session_start();

$invoice = isset($_GET['invoice']) ? $_GET['invoice'] : '';
$order   = $invoice !== '' ? get_order_by_invoice($invoice) : null;

// Only a genuinely completed order may see this page.
if (!$order || $order['payment_status'] !== 'completed') {
    header('Location: index.php');
    exit;
}

$product = get_product($order['product_id']);
$pageTitle = 'Order confirmed';
include __DIR__ . '/partials/header.php';
?>

<div class="result-wrap">
    <div class="result-card">
        <div class="result-ic ok">✓</div>
        <h1>Payment Successful! 🎉</h1>
        <p class="sub">Thanks <?= htmlspecialchars($order['customer_name'] ?: 'friend') ?>! Your order has been confirmed and paid via bKash.</p>

        <div class="result-details">
            <div class="rd-row"><span>Invoice</span><b><?= htmlspecialchars($order['invoice_no']) ?></b></div>
            <div class="rd-row"><span>Product</span><b><?= htmlspecialchars($order['product_name']) ?> × <?= (int)$order['quantity'] ?></b></div>
            <div class="rd-row"><span>Amount</span><b><?= format_price((float)$order['amount']) ?></b></div>
            <div class="rd-row"><span>bKash paymentID</span><b style="font-size:.8rem;"><?= htmlspecialchars($order['bkash_payment_id'] ?: '—') ?></b></div>
            <div class="rd-row"><span>bKash trxID</span><b><?= htmlspecialchars($order['bkash_trx_id'] ?: '—') ?></b></div>
            <div class="rd-row"><span>Status</span><span class="pill pill-completed"><?= strtoupper(order_status_label($order['payment_status'])) ?></span></div>
            <div class="rd-row"><span>Date</span><b><?= htmlspecialchars($order['created_at']) ?></b></div>
        </div>

        <details class="debug-box" id="debugBox" data-invoice="<?= htmlspecialchars($order['invoice_no']) ?>">
            <summary>🐞 Debug — bKash raw response</summary>
            <pre id="debugRaw"><?= htmlspecialchars($order['bkash_response'] ?: 'No bKash response stored.') ?></pre>
            <button type="button" class="btn btn-sm btn-ghost" id="debugRecheck">↻ Re-check status with bKash</button>
            <div class="debug-result" id="debugResult"></div>
        </details>

        <div class="result-actions">
            <a class="btn btn-ghost" href="index.php">Continue shopping</a>
            <a class="btn btn-bkash" href="product.php?id=<?= urlencode($order['product_id']) ?>">Buy again</a>
        </div>
    </div>
</div>

<?php include __DIR__ . '/partials/footer.php'; ?>
