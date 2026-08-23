/* ============================================================
   ShopDesh — frontend behaviour
   ============================================================ */
(function () {
    'use strict';

    /* ---------- Toast helper ---------- */
    var toastEl = document.getElementById('toast');
    var toastTimer = null;

    window.showToast = function (msg) {
        if (!toastEl) return;
        toastEl.textContent = msg;
        toastEl.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            toastEl.classList.remove('show');
        }, 2600);
    };

    /* ---------- Mobile nav ---------- */
    var navToggle = document.getElementById('navToggle');
    var navLinks = document.getElementById('navLinks');
    if (navToggle && navLinks) {
        navToggle.addEventListener('click', function () {
            navLinks.classList.toggle('open');
        });
    }

    /* ---------- Product page: quantity stepper + live total ---------- */
    var qtyInput = document.getElementById('qtyInput');
    if (qtyInput && typeof window.PRODUCT_PRICE !== 'undefined') {
        var qtyMinus = document.getElementById('qtyMinus');
        var qtyPlus = document.getElementById('qtyPlus');
        var totalEl = document.getElementById('totalAmount');
        var formatter = new Intl.NumberFormat('en-IN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });

        function refreshTotal() {
            var qty = Math.max(1, Math.min(99, parseInt(qtyInput.value, 10) || 1));
            qtyInput.value = qty;
            totalEl.textContent = '\u09F3' + formatter.format(window.PRODUCT_PRICE * qty);
        }

        qtyMinus.addEventListener('click', function () {
            qtyInput.value = Math.max(1, (parseInt(qtyInput.value, 10) || 1) - 1);
            refreshTotal();
        });
        qtyPlus.addEventListener('click', function () {
            qtyInput.value = Math.min(99, (parseInt(qtyInput.value, 10) || 1) + 1);
            refreshTotal();
        });
        qtyInput.addEventListener('change', refreshTotal);
    }

    /* ---------- Debug: re-check payment status with bKash ---------- */
    var debugBox = document.getElementById('debugBox');
    var debugRecheck = document.getElementById('debugRecheck');
    if (debugBox && debugRecheck) {
        var debugResult = document.getElementById('debugResult');
        var debugRaw = document.getElementById('debugRaw');

        debugRecheck.addEventListener('click', function () {
            var invoice = debugBox.getAttribute('data-invoice');
            debugResult.textContent = 'Querying bKash…';
            debugRecheck.disabled = true;

            fetch('bkash-payment.php?action=status&invoice=' + encodeURIComponent(invoice))
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    debugResult.textContent = '';
                    if (data.ok) {
                        if (debugRaw) {
                            debugRaw.textContent = JSON.stringify(data.bkash, null, 2);
                        }
                        var line = document.createElement('div');
                        line.className = 'debug-line';
                        line.innerHTML = '✅ bKash reports <strong>' +
                            (data.bkash.transactionStatus ? escapeHtml(data.bkash.transactionStatus) : 'unknown status') +
                            '</strong> (statusCode ' + escapeHtml(data.bkash.statusCode || '—') +
                            ', message: ' + escapeHtml(data.bkash.statusMessage || '—') + ')' +
                            ' · our order status: ' + escapeHtml(data.order.payment_status) +
                            (data.order.bkash_trx_id ? ' · trxID: ' + escapeHtml(data.order.bkash_trx_id) : '');
                        debugResult.appendChild(line);
                    } else {
                        var err = document.createElement('div');
                        err.className = 'debug-line err';
                        err.textContent = '⚠️ ' + (data.error || 'Unknown error');
                        debugResult.appendChild(err);
                    }
                    debugRecheck.disabled = false;
                })
                .catch(function () {
                    debugResult.textContent = '⚠️ Could not reach the server. Is the PHP server running?';
                    debugRecheck.disabled = false;
                });
        });
    }

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.textContent = String(str);
        return div.innerHTML;
    }

    /* ---------- Click-to-copy sandbox credentials (checkout) ---------- */
    document.addEventListener('click', function (e) {
        var el = e.target.closest ? e.target.closest('.copyable') : null;
        if (!el) return;
        var value = el.getAttribute('data-copy') || el.textContent;

        function done() {
            showToast('Copied ' + value);
            el.classList.add('copied');
            setTimeout(function () { el.classList.remove('copied'); }, 900);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(value).then(done, function () { fallbackCopy(value, done); });
        } else {
            fallbackCopy(value, done);
        }
    });

    function fallbackCopy(text, onDone) {
        var tmp = document.createElement('textarea');
        tmp.value = text;
        tmp.style.position = 'fixed';
        tmp.style.opacity = '0';
        document.body.appendChild(tmp);
        tmp.select();
        try { document.execCommand('copy'); onDone(); } catch (e) { /* ignore */ }
        document.body.removeChild(tmp);
    }

    /* ---------- Checkout form validation ---------- */
    var checkoutForm = document.getElementById('checkoutForm');
    if (checkoutForm) {
        checkoutForm.addEventListener('submit', function (e) {
            var name = document.getElementById('name');
            var phone = document.getElementById('phone');
            var valid = true;

            function mark(fieldEl, ok) {
                var wrapper = fieldEl.closest('.field');
                wrapper.classList.toggle('error', !ok);
                return ok;
            }

            valid = mark(name, name.value.trim().length >= 2) && valid;
            valid = mark(phone, /^01[3-9]\d{8}$/.test(phone.value.trim())) && valid;

            if (!valid) {
                e.preventDefault();
                showToast('Please fix the highlighted fields.');
            } else {
                e.currentTarget.querySelector('button[type="submit"]').disabled = true;
                showToast('Connecting to bKash sandbox…');
            }
        });
    }
})();
