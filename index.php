<?php
require_once __DIR__ . '/config.php';
$activeNav = 'home';
$products = get_products();
include __DIR__ . '/partials/header.php';

$perks = [
    ['ic' => 'ic-pink',  'emoji' => '⚡', 'title' => 'Fast Checkout',       'text' => 'Pay directly with bKash from the product page — no account needed.'],
    ['ic' => 'ic-green', 'emoji' => '✅', 'title' => 'Verified Payments',   'text' => 'Every order is confirmed server-side via bKash execute & status APIs.'],
    ['ic' => 'ic-blue',  'emoji' => '🔒', 'title' => 'Sandbox Safe',        'text' => 'Uses the bKash test environment — try it with the public test wallet.'],
    ['ic' => 'ic-amber', 'emoji' => '🚚', 'title' => 'Demo Delivery',       'text' => 'Simulated shipping inside Dhaka. This is a demo, after all.'],
];
?>

<!-- ================= HERO ================= -->
<section class="hero">
    <div class="container hero-grid">
        <div>
            <span class="hero-badge">⚡ Now accepting bKash</span>
            <h1>Shop smart. Pay the <span class="accent">deshi way</span>.</h1>
            <p class="lead">
                Quality electronics and everyday gadgets at honest prices.
                Pick a product, hit <strong>Buy Now</strong>, and check out in seconds
                with bKash — this demo runs on the bKash sandbox.
            </p>
            <div class="hero-actions">
                <a href="#products" class="btn btn-bkash btn-lg">Browse Products →</a>
                <span class="bkd">Test wallets: <b>01770618575 · 01929918378 · 01619777283</b> …</span>
                <span class="bkd">PIN <b>12121</b> · OTP <b>123456</b></span>
            </div>
            <div class="hero-stats">
                <div><b>8+</b><span>Products</span></div>
                <div><b>100%</b><span>bKash sandbox</span></div>
                <div><b>1-click</b><span>Buy Now</span></div>
            </div>
        </div>
        <div class="hero-art">
            <div class="flow-panel">
                <h3>How a bKash payment runs</h3>
                <div class="flow-step">
                    <span class="flow-num">1</span>
                    <div><b>Create payment</b><p>Your order is saved and sent to bKash — you get a hosted checkout URL.</p></div>
                </div>
                <div class="flow-step">
                    <span class="flow-num">2</span>
                    <div><b>You approve</b><p>Pay on bKash's secure page with your wallet, PIN and OTP.</p></div>
                </div>
                <div class="flow-step">
                    <span class="flow-num">3</span>
                    <div><b>Execute &amp; verify</b><p>bKash redirects back; our server executes and verifies the payment.</p></div>
                </div>
                <div class="flow-step">
                    <span class="flow-num">4</span>
                    <div><b>Order confirmed</b><p>Only a server-verified transaction marks the order paid.</p></div>
                </div>
                <div class="flow-total"><span>Sandbox payment</span><b>৳0.00 — fake money only</b></div>
            </div>
        </div>
    </div>
</section>

<!-- ================= PERKS ================= -->
<section class="section" id="why" style="padding-top:40px;">
    <div class="container">
        <div class="perks">
            <?php foreach ($perks as $perk): ?>
            <div class="perk">
                <div class="ic <?= $perk['ic'] ?>"><?= $perk['emoji'] ?></div>
                <div><b><?= $perk['title'] ?></b><p><?= $perk['text'] ?></p></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ================= PRODUCTS ================= -->
<section class="section" id="products">
    <div class="container">
        <div class="section-head">
            <div>
                <h2>Featured products</h2>
                <p class="sub">Tap any card to see details, or hit <strong>Buy Now</strong> to pay instantly with bKash.</p>
            </div>
            <span class="bkd" style="display:inline-flex;align-items:center;gap:8px;background:#fff;border:1px solid var(--line);padding:8px 14px;border-radius:12px;font-size:.85rem;font-weight:600;">💗 bKash Sandbox Accepted</span>
        </div>

        <div class="grid">
            <?php foreach ($products as $product):
                $discount = null;
                if (!empty($product['old_price']) && $product['old_price'] > $product['price']) {
                    $discount = round((1 - $product['price'] / $product['old_price']) * 100);
                }
            ?>
            <article class="card">
                <a class="card-media <?= $product['gradient'] ?>" href="product.php?id=<?= urlencode($product['id']) ?>">
                    <span class="art"><?= $product['emoji'] ?></span>
                    <?php if ($discount): ?>
                        <span class="card-save">-<?= $discount ?>%</span>
                    <?php endif; ?>
                    <span class="card-badge"><?= htmlspecialchars($product['category']) ?></span>
                </a>
                <div class="card-body">
                    <span class="card-cat"><?= htmlspecialchars($product['category']) ?></span>
                    <h3><a href="product.php?id=<?= urlencode($product['id']) ?>"><?= htmlspecialchars($product['name']) ?></a></h3>
                    <p class="card-short"><?= htmlspecialchars($product['short']) ?></p>
                    <div class="card-meta">
                        <span class="stars"><?= str_repeat('★', (int)round($product['rating'])) ?><?= str_repeat('☆', 5 - (int)round($product['rating'])) ?></span>
                        <span><?= number_format($product['rating'], 1) ?> (<?= $product['reviews'] ?>)</span>
                    </div>
                    <div class="card-foot">
                        <div class="price"><?= format_price($product['price']) ?>
                            <?php if (!empty($product['old_price'])): ?><span class="was"><?= format_price($product['old_price']) ?></span><?php endif; ?>
                        </div>
                        <a href="product.php?id=<?= urlencode($product['id']) ?>" class="btn btn-bkash btn-sm">Buy Now</a>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ================= HOW BKASH WORKS ================= -->
<section class="section" id="bkash" style="background:linear-gradient(180deg,var(--bg),#fff);">
    <div class="container">
        <div class="section-head">
            <div>
                <h2>How the bKash payment works</h2>
                <p class="sub">This store integrates the <strong>bKash Tokenized Checkout API (v1.2.0-beta)</strong> the proper way — every transaction is verified server-side before an order is marked paid.</p>
            </div>
        </div>
        <div class="perks" style="grid-template-columns:repeat(auto-fit,minmax(240px,1fr));">
            <div class="perk"><div class="ic ic-pink">1</div><div><b>Create payment</b><p>Your order is registered and bKash issues a unique <code>paymentID</code> + secure checkout URL.</p></div></div>
            <div class="perk"><div class="ic ic-pink">2</div><div><b>Customer pays</b><p>You're redirected to the bKash page — enter the sandbox wallet number, PIN and OTP to approve.</p></div></div>
            <div class="perk"><div class="ic ic-pink">3</div><div><b>Execute &amp; verify</b><p>bKash calls back, our server executes the payment and stores the <code>trxID</code> against your order.</p></div></div>
            <div class="perk"><div class="ic ic-pink">4</div><div><b>Order confirmed</b><p>You land on a success page showing the invoice, amount and bKash transaction ID.</p></div></div>
        </div>
    </div>
</section>

<?php include __DIR__ . '/partials/footer.php'; ?>
