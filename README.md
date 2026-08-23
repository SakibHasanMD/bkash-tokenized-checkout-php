# 🛍️ ShopDesh — bKash Sandbox E-commerce Demo

A small e-commerce homepage with product details and a **Buy Now → bKash checkout** flow,
built in **plain PHP (no framework)** using the **bKash Tokenized Checkout API v1.2.0-beta (sandbox)**.

Every payment is a *real* gateway transaction:

1. The order is created and stored (SQLite).
2. A bKash `paymentID` is created server-side and you're redirected to the bKash page.
3. After you approve, bKash calls back and our server **executes** the payment.
4. Only a server-verified `Completed` transaction marks the order paid, and the bKash `trxID` is saved.

---

## 🚀 Quick start

Requires **PHP 7.4+** with `curl`, `PDO` + `pdo_sqlite`, `session` and `json` (all bundled by default).

### Option A — PHP built-in server (simplest)

```bash
git clone https://github.com/SakibHasanMD/bkash-tokenized-checkout-php.git
cd bkash-tokenized-checkout-php
php -S localhost:8000
```

Then open **http://localhost:8000** in your browser.

### Option B — XAMPP / Laragon

Copy this folder into the web root (e.g. `htdocs/bkash-sandbox-payment-test`),
then open **http://localhost/bkash-sandbox-payment-test**.

> The bKash callback URL is auto-detected from the current URL, so it works in both setups
> without editing anything. (Override it in `config.php` if your server needs a fixed value.)

---

## 💳 Test the payment (sandbox)

1. Open the homepage, click any product, then **Buy Now**.
2. Fill in the delivery form (any name; any **active test wallet**, e.g. `01770618575` or `01619777283`).
3. Click **Pay with bKash** — you'll be taken to the bKash sandbox checkout page.
4. On the bKash page enter the sandbox wallet and confirm:

| Scenario | Wallet number | PIN | OTP | Result |
|---|---|---|---|---|
| ✅ Successful payment | Any **active customer wallet** below | `12121` | `123456` | Order paid, `trxID` saved |
| ✅ Active customer wallets | `01770618575` · `01929918378` · `01770618576` · `01877722345` · `01619777282` · `01619777283` | `12121` | `123456` | All complete payments |
| ⚠️ Insufficient balance | `01823074817` | `12121` | `123456` | Payment fails |
| 🚫 Debit block (wallet locked) | `01823074818` | `12121` | `123456` | Payment fails |

> **Note:** the bKash *sandbox* itself is occasionally flaky — even an active
> wallet can randomly fail or time out for no reason (rate limiting, the
> simulator hiccuping, etc.). If one wallet misbehaves, try another active
> wallet — your app code is identical either way. The 🐞 debug block on the
> result pages shows exactly what bKash said, so you can tell a bKash-side
> failure from an app-side one.

On a failed payment you're taken to `fail.php`, which now shows the **actual
error message bKash returned** (queried via `POST /checkout/payment/status`)
alongside your invoice number.

Order history lives in `data/shop.db` (SQLite) — invoice, amount, status and bKash `trxID`.

## 🧪 Testing & debugging

- **Manual test cases** — see [`TESTING.md`](TESTING.md) (happy path, failure
  wallets, cancel, tampering, callback replays, and a diagnosis checklist).
- **Automated test suite** — exercises the HTTP API + order DB end-to-end:

  ```bash
  php -S 127.0.0.1:8133   # terminal 1
  php tests/run-tests.php http://127.0.0.1:8133   # terminal 2
  ```

- **Debug info on payment pages** — success/fail pages include a 🐞 *Debug*
  block showing the raw bKash JSON (`paymentID`, `statusCode`, `transactionStatus`,
  `trxID`…) and a **“↻ Re-check status with bKash”** button that queries
  `POST /checkout/payment/status` live. The same data is available via
  `bkash-payment.php?action=status&invoice=SHOP-…` (JSON).

---

## 🗂️ Project structure

```
├── config.php          # bKash credentials, base URL, DB bootstrap, helpers
├── index.php           # Homepage — hero + product grid
├── product.php         # Product detail page with Buy Now
├── checkout.php        # Delivery form + order summary
├── bkash-payment.php   # bKash token grant, create, callback & execute
├── success.php         # Paid order confirmation (invoice + trxID)
├── fail.php            # Payment failure/cancel page
├── data/
│   ├── products.php    # Product catalog (8 items)
│   └── shop.db         # SQLite orders table (auto-created)
├── partials/           # Shared header / footer
├── css/style.css       # All styling (no frameworks)
└── js/app.js           # Qty stepper, validation, nav
```

---

## 🔐 Going to production

Replace the constants in `config.php` with your live merchant credentials
from the bKash developer portal (**developer.bka.sh**):

```php
define('BKASH_BASE_URL', 'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized'); // production
define('BKASH_USERNAME', '<your_live_username>');
define('BKASH_PASSWORD', '<your_live_password>');
define('BKASH_APP_KEY', '<your_live_app_key>');
define('BKASH_APP_SECRET', '<your_live_app_secret>');
```

Also set `BASE_URL` to your **public HTTPS** callback domain —
the callback must be reachable over the internet in production.

> ⚠️ Never commit real credentials. This demo ships with the well-known
> **public sandbox** keys for testing only.

### Production hardening to add before going live

- **Don't trust the callback `signature` parameter** — bKash appends a `signature`
  query parameter to callbacks. Per the [official docs](https://developer.bka.sh/docs/create-payment-2)
  it is a **bKash-generated opaque token** you can use to verify the response —
  it is *not* an HMAC you compute with your app secret, and there is no documented
  merchant-side HMAC verification. The authoritative check is always the
  server-side **execute** + **status** calls: only `transactionStatus === "Completed"`
  counts. Never trust the callback `status` parameter alone.
- **Reconciliation** — if `execute` returns an ambiguous status, this demo
  already re-checks via `POST /checkout/payment/status` before marking an
  order failed, and keeps genuinely-unsettled orders `pending` so a retry
  is always possible.
- **Token handling** — tokens are cached in the PHP session and re-granted
  automatically on expiry; `2001` responses trigger a single auto-retry.
  ⚠️ bKash **rate-limits token grants to 2 calls per hour** per app (exceeding
  it blocks you for an hour), so always cache the token — never grant a new one
  per request. Move this to a shared cache (e.g. Redis) if you run multiple
  PHP processes.

---

## 🔁 Payment flow summary

```
User clicks Buy Now
   → checkout.php persists a pending order (invoice SHOP-XXXXXX)
   → bkash-payment.php?action=create
        → POST /token/grant          (app_key + app_secret → id_token, cached in session)
        → POST /checkout/create      (amount, invoice, callbackURL → paymentID + bkashURL)
        → redirect user to bkashURL
   → user pays on bKash page (sandbox: any active wallet e.g. 01770618575 or 01619777283 / PIN 12121 / OTP 123456)
   → bKash redirects back to bkash-payment.php?status=success&paymentID=...
        → POST /checkout/execute     (paymentID → trxID, transactionStatus=Completed)
        → if not completed, POST /checkout/payment/status to double-check
        → order marked completed, trxID stored → success.php?invoice=...
   → status=failure|cancel → fail.php?reason=... (order marked failed/cancelled)
```

Tokens are cached in the PHP session and refreshed automatically when they expire (1 hour),
so the sandbox won't rate-limit you during testing.
