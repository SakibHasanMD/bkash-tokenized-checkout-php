# 🧪 Payment Testing Guide

Manual + automated test cases for the bKash sandbox payment flow.
If you think a payment "misbehaves", run these in order — each test tells you
exactly what should happen, what to check, and where to look.

---

## 0. Before you start

- Start the server: `php -S localhost:8123` (in this folder) and open
  `http://localhost:8123`.
- Keep a **fresh browser profile / private window** for each test so sessions
  don't leak between scenarios.
- After each test, verify the order row in the SQLite DB:

  ```bash
  php -r '$pdo = new PDO("sqlite:data/shop.db");
          foreach ($pdo->query("SELECT invoice_no, product_name, amount, payment_status, bkash_payment_id, bkash_trx_id FROM orders ORDER BY id DESC LIMIT 5") as $r)
              echo json_encode($r) . PHP_EOL;'
  ```

- **Test wallets** (PIN `12121`, OTP `123456`):
  | Wallet | Simulates | Result |
  |---|---|---|
  | `01770618575` · `01929918378` · `01770618576` · `01877722345` · `01619777282` · `01619777283` | **Active customer wallets** | Payment completes |
  | `01823074817` | Insufficient balance | Payment fails |
  | `01823074818` | Debit block / wallet locked | Payment fails |

  > If an active wallet randomly fails, the bKash sandbox itself is probably
  > flaky (rate limit / simulator hiccup) — just retry with another active
  > wallet. Use the 🐞 debug block to confirm the failure came from bKash.

---

## 1. UI / navigation (no payment)

| # | Test | Steps | Expected |
|---|------|-------|----------|
| 1.1 | Homepage loads | Open `http://localhost:8123/` | 8 product cards, hero, footer. No console errors. |
| 1.2 | Product detail | Click any product card | Detail page shows price, rating, stock, features, Buy Now. |
| 1.3 | Quantity stepper | On product page press `+` then `−` | Qty changes 1→2→1; total updates to match (e.g. ৳3,490.00 → ৳6,980.00 → back). |
| 1.4 | Qty limits | Press `+` to 99 then once more | Stays at 99. |
| 1.5 | Mobile nav | Narrow the window (<900px) and tap ☰ | Menu opens/closes. |

## 2. Checkout validation (no bKash call)

| # | Test | Steps | Expected |
|---|------|-------|----------|
| 2.1 | Empty name | Product → Buy Now → checkout → submit with blank name | Red error on the name field, no redirect. |
| 2.2 | Invalid phone | Submit phone `123` | Error on phone field. |
| 2.3 | Phone not 01[3-9]… | Submit `01123456789` | Error (not a valid bKash number format). |
| 2.4 | Valid form | Fill name + any active wallet (e.g. `01770618575`) → Pay | Redirects to the bKash sandbox page. |
| 2.5 | Amount tampering (API) | POST `bkash-payment.php?action=create` with `amount=1.00` but real product price 3490 | Order still recorded at **3490.00** (server recomputes — tampering ignored). |

## 3. Payment flows (the bKash page)

| # | Test | Steps | Expected |
|---|------|-------|----------|
| 3.1 | **Happy path** | Checkout with any active wallet (e.g. `01770618575` or `01619777283`) → PIN `12121` → OTP `123456` | Back on `success.php` with invoice, amount, **trxID**. DB: `payment_status=completed`, `bkash_trx_id` set. |
| 3.2 | Insufficient balance | Same flow, wallet `01823074817` | `fail.php` shows a bKash error (insufficient balance). DB: `failed`. |
| 3.3 | Debit block / locked | Wallet `01823074818` | `fail.php` shows the block error. DB: `failed`. |
| 3.4 | Cancel mid-payment | On bKash page tap **Cancel** | `fail.php` — "You cancelled the payment." DB: `cancelled`. |
| 3.5 | Wrong PIN | Any active wallet, wrong PIN | bKash page shows PIN error; you can retry. |
| 3.7 | **Random failure with a valid wallet** | Use an active wallet, payment fails for no apparent reason | Almost certainly the bKash **sandbox** hiccuping (rate limit / simulator). Retry with another active wallet; check the debug block — bKash's `statusMessage` will name the reason if it's real. |
| 3.6 | **Refresh on success page** | On `success.php`, press F5 | Stays on `success.php` (idempotent guard) — order NOT marked failed. |

## 4. Debug tools (new)

| # | Test | Steps | Expected |
|---|------|-------|----------|
| 4.1 | Raw response visible | Open the **"🐞 Debug — bKash raw response"** block on success/fail | Shows the stored raw JSON from bKash (paymentID, statusCode, transactionStatus, trxID…). |
| 4.2 | **Live re-check** | On success/fail page click **"↻ Re-check status with bKash"** | Shows bKash's *current* transaction status + code + message, and our order status side by side. |
| 4.3 | Re-check API directly | `curl "http://localhost:8123/bkash-payment.php?action=status&invoice=SHOP-…"` | JSON with `ok: true` and full `bkash` response. |
| 4.4 | Unknown invoice | `curl "…?action=status&invoice=XXX"` | JSON `ok: false` with a clear error. |

## 5. Security / robustness (curl)

Start the server, then run each — all use `-i` to see headers:

| # | Test | Command | Expected |
|---|------|---------|----------|
| 5.1 | Unknown product | `curl -i "http://localhost:8123/product.php?id=nope"` | `HTTP 404`. |
| 5.2 | Direct hit, no action | `curl -i http://localhost:8123/bkash-payment.php` | `HTTP 400` "Invalid request". |
| 5.3 | Callback, unknown payment | `curl -i "http://localhost:8123/bkash-payment.php?status=success&paymentID=FAKE"` | `HTTP 400` "Order not found". |
| 5.4 | Success callback, unpaid payment | After a 3.1-style create (never paid), call `…?status=success&paymentID=<real>` | `HTTP 400` "Payment not completed"; DB order stays **pending** (not failed). |
| 5.5 | Forged amount | `curl -i -X POST "…?action=create" -d "id=aurora-headphones&qty=1&name=T&phone=01619777283&amount=0.01"` | Order amount = **3490.00**, redirect to bKash. |
| 5.6 | Callback replay | Run the success callback twice for the same paymentID | Second call follows the same idempotent path — no double-charge, no error page spam. |

> Automated version of §1–§5 (except browser-only steps) lives in
> **`tests/run-tests.php`** — see below.

---

## 6. If a test "misbehaves" — diagnosis checklist

| Symptom | Likely cause | Check |
|---------|--------------|-------|
| Stuck on bKash page / never comes back | Callback URL wrong. The store's detected base URL (`BASE_URL`) must be reachable from your browser | Open the debug block on `fail.php`, or check `config.php`'s `BASE_URL`. |
| Landed on fail page after paying | The execute step failed; bKash's real message is in the debug block / `bkash_response` | Run 4.2 re-check; read the `statusMessage` + `statusCode`. |
| "Order not found" on callback | Session cookie lost (private mode, cookie cleared) between create and callback | We fall back to DB lookup by `paymentID` — should be rare; confirm the same browser tab is used. |
| Order stuck `pending` | Payment initiated but never completed (user left the bKash page) | Normal. Use the re-check tool to see bKash's side. |
| Random failure even with an active wallet | The **bKash sandbox** is flaky (rate limit / simulator glitch) — not your code | Retry with another active wallet (`01770618575`, `01929918378`, …). Open the debug block: if bKash returned an error message, that's the real cause; if `0000/Successful`, bKash accepted the query fine and the failure was transient. |
| `bkash_response` has `0000/Successful` on a fail page | The status *query* succeeded but the payment never happened — not a bug | The debug box only shows messages for actual errors; re-check shows truth. |

### Reading the DB after any test

```bash
php -r '$pdo = new PDO("sqlite:data/shop.db");
        $r = $pdo->query("SELECT * FROM orders ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        print_r($r);'
```

Key fields: `payment_status` (`pending`/`completed`/`failed`/`cancelled`),
`bkash_payment_id` (must be set after create), `bkash_trx_id` (set only when
bKash confirms), `bkash_response` (raw bKash JSON — the ground truth).

---

## 7. Automated tests

```bash
# terminal 1 — start the server
php -S localhost:8133

# terminal 2 — run the suite
php tests/run-tests.php http://127.0.0.1:8133
```

The suite reports `PASS/FAIL` per case and covers validation, order persistence,
callback handling (cancel/failure/success-unpaid), idempotency and the debug
status endpoint. It needs internet access for the bKash sandbox calls.
