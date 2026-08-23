<?php
require_once __DIR__ . '/config.php';

$id  = isset($_GET['id'])  ? $_GET['id']  : '';
$qty = isset($_GET['qty']) ? max(1, min(99, (int)$_GET['qty'])) : 1;

$product = get_product($id);
if (!$product) {
    header('Location: index.php');
    exit;
}

$subtotal = $product['price'] * $qty;
$pageTitle = 'Checkout — ' . $product['name'];
include __DIR__ . '/partials/header.php';
?>

<div class="container" style="padding-top:30px;">
    <nav class="crumbs">
        <a href="index.php">Home</a> <span style="margin:0 6px;">/</span>
        <a href="product.php?id=<?= urlencode($product['id']) ?>"><?= htmlspecialchars($product['name']) ?></a> <span style="margin:0 6px;">/</span>
        Checkout
    </nav>

    <div class="checkout">
        <section>
            <div class="panel">
                <h2>👤 Delivery details</h2>
                <form id="checkoutForm" action="bkash-payment.php?action=create" method="POST" novalidate>
                    <input type="hidden" name="id" value="<?= htmlspecialchars($product['id']) ?>">
                    <input type="hidden" name="qty" value="<?= $qty ?>">
                    <input type="hidden" name="amount" value="<?= number_format($subtotal, 2, '.', '') ?>">

                    <div class="field" id="f-name">
                        <label for="name">Full name</label>
                        <input type="text" id="name" name="name" placeholder="e.g. Rahim Uddin" autocomplete="name">
                        <div class="err-msg">Please enter your full name.</div>
                    </div>

                    <div class="field" id="f-phone">
                        <label for="phone">bKash number (11-digit)</label>
                        <input type="tel" id="phone" name="phone" placeholder="01XXXXXXXXX" maxlength="11" autocomplete="tel">
                        <div class="err-msg">Enter a valid 11-digit Bangladeshi number, e.g. 01619777283.</div>
                        <div class="hint">For sandbox testing use any active test wallet, e.g. <strong>01770618575</strong> or <strong>01619777283</strong>. Full test credentials are listed below.</div>
                    </div>

                    <div class="field">
                        <label for="address">Delivery address</label>
                        <textarea id="address" name="address" rows="2" placeholder="House, road, area, city"></textarea>
                    </div>

                <div class="sandbox-box">
                    <h3>🧪 Sandbox test credentials</h3>
                    <p class="sb-note">This is the bKash sandbox — no real money moves. On the bKash payment page, enter any wallet below with <strong>PIN <code class="copyable" data-copy="12121">12121</code></strong> and <strong>OTP <code class="copyable" data-copy="123456">123456</code></strong>. Click any number to copy it.</p>
                    <table class="sb-table">
                        <thead>
                            <tr><th>Wallet number (click to copy)</th><th>Simulates</th><th>Result</th></tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    <code class="copyable" data-copy="01770618575">01770618575</code> <code class="copyable" data-copy="01929918378">01929918378</code>
                                    <code class="copyable" data-copy="01770618576">01770618576</code> <code class="copyable" data-copy="01877722345">01877722345</code>
                                    <code class="copyable" data-copy="01619777282">01619777282</code> <code class="copyable" data-copy="01619777283">01619777283</code>
                                </td>
                                <td>Active customer wallets</td>
                                <td class="ok">✅ Payment completes</td>
                            </tr>
                            <tr>
                                <td><code class="copyable" data-copy="01823074817">01823074817</code></td>
                                <td>Not enough balance</td>
                                <td class="bad">❌ Payment fails</td>
                            </tr>
                            <tr>
                                <td><code class="copyable" data-copy="01823074818">01823074818</code></td>
                                <td>Wallet is locked</td>
                                <td class="bad">❌ Payment fails</td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="sb-note small">PIN: <code class="copyable" data-copy="12121">12121</code> · OTP: <code class="copyable" data-copy="123456">123456</code> — same for every sandbox wallet. If an active wallet fails by chance, just try a different one.</p>
                </div>

                <button type="submit" class="btn btn-bkash btn-lg btn-block">
                    💗 Pay <?= format_price($subtotal) ?> with bKash
                </button>
                <div class="secure-line" style="margin-top:12px;">🔒 You'll be redirected to the bKash secure payment page</div>
            </form>
            </div>
        </section>

        <aside>
            <div class="panel">
                <h2>🧾 Order summary</h2>
                <ul class="order-items">
                    <li>
                        <span class="oi-art <?= $product['gradient'] ?>"><?= $product['emoji'] ?></span>
                        <div>
                            <div class="oi-name"><?= htmlspecialchars($product['name']) ?></div>
                            <div class="oi-meta">Qty: <?= $qty ?> × <?= format_price($product['price']) ?></div>
                        </div>
                        <span class="oi-price"><?= format_price($subtotal) ?></span>
                    </li>
                </ul>
                <div class="sum-row"><span>Subtotal</span><span><?= format_price($subtotal) ?></span></div>
                <div class="sum-row"><span>Delivery</span><span class="free">FREE</span></div>
                <div class="sum-row grand"><span>Total (BDT)</span><span><?= format_price($subtotal) ?></span></div>
            </div>
        </aside>
    </div>
</div>

<?php include __DIR__ . '/partials/footer.php'; ?>
