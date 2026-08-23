</main>

<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <div>
                <div class="footer-brand"><span class="logo">🛍️</span> <?= htmlspecialchars(STORE_NAME) ?></div>
                <p style="color:#94a3b8;font-size:.88rem;max-width:30ch;">
                    A demo storefront for testing the bKash Tokenized Checkout payment gateway in sandbox mode — plain PHP, no frameworks.
                </p>
            </div>
            <div>
                <h4>Shop</h4>
                <ul>
                    <li><a href="index.php#products">All Products</a></li>
                    <li><a href="index.php#products">New Arrivals</a></li>
                    <li><a href="index.php#products">Deals</a></li>
                </ul>
            </div>
            <div>
                <h4>Payments</h4>
                <ul>
                    <li><a href="index.php#bkash">Pay with bKash</a></li>
                    <li><a href="https://developer.bka.sh" target="_blank" rel="noopener">bKash Developer Portal</a></li>
                    <li><a href="README.md" target="_blank">Sandbox Testing Guide</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <span>© <?= date('Y') ?> <?= htmlspecialchars(STORE_NAME) ?>. Built for the bKash sandbox.</span>
            <span>Tokenized Checkout v1.2.0-beta · Sandbox environment</span>
        </div>
    </div>
</footer>

<div class="toast" id="toast"></div>

<script src="js/app.js"></script>
</body>
</html>
