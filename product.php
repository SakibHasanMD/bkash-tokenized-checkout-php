<?php
require_once __DIR__ . '/config.php';

$id = isset($_GET['id']) ? $_GET['id'] : '';
$product = get_product($id);

if (!$product) {
    http_response_code(404);
    include __DIR__ . '/partials/header.php';
    echo '<div class="container" style="text-align:center;padding:80px 0;">
            <div style="font-size:4rem;">🔍</div>
            <h1 style="margin:10px 0 6px;">Product not found</h1>
            <p style="color:var(--muted);margin-bottom:22px;">The product you\'re looking for doesn\'t exist.</p>
            <a class="btn btn-bkash" href="index.php">← Back to shop</a>
          </div>';
    include __DIR__ . '/partials/footer.php';
    exit;
}

$activeNav = 'home';
$pageTitle = $product['name'];
$discount = null;
if (!empty($product['old_price']) && $product['old_price'] > $product['price']) {
    $discount = round((1 - $product['price'] / $product['old_price']) * 100);
}
include __DIR__ . '/partials/header.php';
?>

<div class="container">
    <nav class="crumbs">
        <a href="index.php">Home</a> <span style="margin:0 6px;">/</span>
        <a href="index.php#products"><?= htmlspecialchars($product['category']) ?></a> <span style="margin:0 6px;">/</span>
        <?= htmlspecialchars($product['name']) ?>
    </nav>

    <div class="detail">
        <div class="detail-media <?= $product['gradient'] ?>">
            <span class="art"><?= $product['emoji'] ?></span>
        </div>

        <div class="detail-info">
            <span class="card-cat"><?= htmlspecialchars($product['category']) ?></span>
            <h1><?= htmlspecialchars($product['name']) ?></h1>

            <div class="detail-meta">
                <span class="stars" style="color:#f59e0b;"><?= str_repeat('★', (int)round($product['rating'])) ?><?= str_repeat('☆', 5 - (int)round($product['rating'])) ?></span>
                <span style="font-size:.85rem;color:var(--muted);"><?= number_format($product['rating'], 1) ?> · <?= $product['reviews'] ?> reviews</span>
                <?php if ($product['stock'] > 10): ?>
                    <span class="stock-in">● In stock</span>
                <?php else: ?>
                    <span class="stock-low">● Only <?= $product['stock'] ?> left</span>
                <?php endif; ?>
            </div>

            <div class="detail-price"><?= format_price($product['price']) ?>
                <?php if (!empty($product['old_price'])): ?><span class="was"><?= format_price($product['old_price']) ?></span><?php endif; ?>
            </div>
            <?php if ($discount): ?>
                <span class="detail-save">You save <?= $discount ?>% today</span>
            <?php endif; ?>

            <p class="detail-desc"><?= htmlspecialchars($product['description']) ?></p>

            <ul class="feat-list">
                <?php foreach ($product['features'] as $feature): ?>
                    <li><span class="tick">✓</span> <?= htmlspecialchars($feature) ?></li>
                <?php endforeach; ?>
            </ul>

            <form class="buybox" action="checkout.php" method="GET">
                <input type="hidden" name="id" value="<?= htmlspecialchars($product['id']) ?>">
                <div class="qty-row">
                    <span class="qty-label">Quantity</span>
                    <div class="qty">
                        <button type="button" id="qtyMinus" aria-label="Decrease quantity">−</button>
                        <input type="number" name="qty" id="qtyInput" value="1" min="1" max="99" readonly>
                        <button type="button" id="qtyPlus" aria-label="Increase quantity">+</button>
                    </div>
                </div>
                <div class="total-line">
                    <span>Total</span>
                    <span class="total" id="totalAmount"><?= format_price($product['price']) ?></span>
                </div>
                <button type="submit" class="btn btn-bkash btn-lg btn-block">⚡ Buy Now — Pay with bKash</button>
                <div class="bkash-note">
                    <span>💗</span>
                    <span>Checkout is powered by the <strong>bKash sandbox</strong>. Confirm with any active test wallet (e.g. <strong>01770618575</strong> or <strong>01619777283</strong>), PIN <strong>12121</strong>, OTP <strong>123456</strong>.</span>
                </div>
                <div class="secure-line">🔒 Secure payment · 256-bit encrypted · Sandbox testing only</div>
            </form>
        </div>
    </div>
</div>

<script>
    window.PRODUCT_PRICE = <?= $product['price'] ?>;
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>
