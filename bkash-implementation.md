# bKash Payment Integration — Plain PHP Quick Start

> This is the **short, practical** version. For the complete mental model,
> API reference, error codes and troubleshooting, read
> **[`How-to-implement-Bkash-Payment.md`](How-to-implement-Bkash-Payment.md)**.
>
> All API details below are verified against the official docs at
> [developer.bka.sh](https://developer.bka.sh/docs).

This repository **is** a working plain-PHP implementation. The fastest way to
learn is to run it and read the four files listed below — every step of the
guide maps 1:1 to real code here.

---

## 1. Run this project

Requires PHP 7.4+ with `curl`, `pdo_sqlite` and `json` (bundled by default).

```bash
php -S localhost:8000
# open http://localhost:8000
```

Pay with any sandbox test wallet (e.g. `01770618575`), PIN `12121`, OTP `123456`.

---

## 2. The whole integration in four calls

| Step | Endpoint | Where in this repo |
|---|---|---|
| Grant token | `POST {base}/checkout/token/grant` | `get_bkash_token()` in `bkash-payment.php` |
| Create payment | `POST {base}/checkout/create` | `bkash-payment.php` → Route 1 (`action=create`) |
| Callback redirect | customer's browser hits your `callbackURL` | Route 2 (`?status=success\|failure\|cancel`) |
| Execute payment | `POST {base}/checkout/execute` | Route 2 success branch |

Base URLs:

```text
Sandbox:     https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized
Production:  https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized
```

---

## 3. Credentials & headers (the part everyone gets wrong)

Public sandbox test keys live in [`config.php`](config.php). For production,
replace them with your own from [developer.bka.sh](https://developer.bka.sh).

- **Token grant** requires **four headers** *and* credentials in the body:
  `Content-Type: application/json`, `x-app-key`, `x-app-secret`,
  `username`, `password`.
- **Every other call** requires: `Authorization: <id_token>` (raw token, no
  "Bearer" prefix) and `x-app-key`. See `call_bkash_api()` in
  `bkash-payment.php`.

⚠️ **Cache the token.** It lives ~3600s, and bKash rate-limits grants to about
**2 calls per hour** (exceeding that blocks your app for an hour). This repo
caches it in the PHP session and auto-retries once on rejection.

---

## 4. Create-payment payload (checkout mode)

```json
{
  "mode": "0011",
  "payerReference": "01770618575",
  "callbackURL": "https://your-domain.com/bkash-payment.php",
  "amount": "3490.00",
  "currency": "BDT",
  "intent": "sale",
  "merchantInvoiceNumber": "SHOP-20260823-ABC123"
}
```

Notes:
- `mode` **must** be `"0011"` for Tokenized Checkout.
- `amount` is a **string** with 2 decimals, computed **server-side** — never
  trust an amount from the browser.
- `callbackURL` is a **base URL**: bKash appends `paymentID`, `status`
  (`success` / `failure` / `cancel`) and a `signature` param and sends the
  **customer's browser** there. It must be reachable from their browser
  (public HTTPS in production).
- Save the returned `paymentID` against your order — you need it to execute.

---

## 5. In the callback: execute before you celebrate

A callback `status=success` means the customer *approved* — not that money
moved. Your server must call `/checkout/execute` with the `paymentID` and only
accept the order as paid when the response says
`"transactionStatus": "Completed"` (which comes with the `trxID`).

Rules implemented in this repo (copy them):

1. **Idempotency** — if the order is already `completed`, redirect to the
   receipt instead of executing again.
2. **Ambiguity safety** — if execute doesn't return `Completed`, re-query
   `/checkout/payment/status` before failing; keep genuinely unsettled orders
   `pending` so they can be reconciled later.
3. **Session-independent lookup** — match the order by the stored
   `paymentID`, not only by session (sessions can expire mid-payment).

---

## 6. Sandbox test matrix

PIN `12121`, OTP `123456`.

| Wallet | Simulates | Result |
|---|---|---|
| `01770618575` · `01929918378` · `01770618576` · `01877722345` · `01619777282` · `01619777283` | Active customer wallet | Payment completes |
| `01823074817` | Insufficient balance | Fails |
| `01823074818` | Debit block / locked wallet | Fails |

The sandbox itself is occasionally flaky — if an active wallet fails randomly,
retry with another one before debugging your code. Error meanings are in the
[official error-code table](https://developer.bka.sh/docs/error-codes)
(e.g. `2001` = Invalid App Key, `2023` = Insufficient Balance,
`2117` = payment already executed).

