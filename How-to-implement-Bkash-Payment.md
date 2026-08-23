# 💗 How to Implement bKash Payment (Tokenized Checkout)

A **language- and framework-agnostic** guide to integrating the **bKash Tokenized Checkout API v1.2.0-beta**.

Just **HTTP, JSON, and a clear mental model** that you can map onto
whatever stack you use (Node, Laravel, Django, Spring, Flutter, React Native, Go, .NET, …).

> **Read this top-to-bottom once.** The single most common integration mistake is treating the
> callback like a webhook when it is actually a **browser redirect**, and skipping the **execute**
> step. Both are covered in detail below.

---

## Table of contents

1. [How Tokenized Checkout works (the mental model)](#1-how-tokenized-checkout-works)
2. [Prerequisites](#2-prerequisites)
3. [Sandbox vs. production](#3-sandbox-vs-production)
4. [The complete flow — one diagram](#4-the-complete-flow)
5. [Step-by-step implementation](#5-step-by-step-implementation)
6. [API reference](#6-api-reference)
7. [Field reference](#7-field-reference)
8. [Error handling](#8-error-handling)
9. [Sandbox test wallets & scenarios](#9-sandbox-test-wallets--scenarios)
10. [Security checklist](#10-security-checklist)
11. [Going live checklist](#11-going-live-checklist)
12. [Troubleshooting & common pitfalls](#12-troubleshooting--common-pitfalls)
13. [Appendix: verify the API with curl before writing any code](#13-appendix-verify-the-api-with-curl-before-writing-any-code)

---

## 1. How Tokenized Checkout works

bKash Tokenized Checkout is a **server-to-server REST API** that lets *your* server do the following:

1. Ask bKash for a short-lived **access token** (`id_token`).
2. Register a payment with bKash and get back a **`bkashURL`** — a hosted bKash payment page.
3. Redirect the **customer's browser** to that page, where they log in with a bKash wallet, PIN and OTP.
4. bKash **redirects the customer's browser back** to your `callbackURL` with the result.
5. **Your server** then calls the **execute** endpoint to actually settle the payment, and checks the result.
6. Only a transaction bKash reports as **`Completed`** is a real, successful payment.

Four rules that make or break every integration:

| Rule | Why |
|---|---|
| **The callback is a browser redirect, not a webhook.** bKash sends the *customer's browser* back to your `callbackURL`. That URL must be reachable from the customer's browser. | If your callback URL is a private localhost, or a URL the customer can't load, the flow dies even though your API calls were perfect. |
| **Never trust the callback alone.** Anybody can hit your callback URL with a forged `status=success`. | You must *execute* the payment server-side and only accept `transactionStatus === "Completed"`. |
| **Compute the amount on your server.** Never use an amount sent from the client. | Otherwise a user can pay 1 ৳ for a 50,000 ৳ product. |
| **Keep the callback idempotent.** bKash may fire it more than once (retries, user refreshing the page). | Your code must handle the second call gracefully — no double charging, no error pages. |

---

## 2. Prerequisites

- A **bKash Merchant Account** — you get this by onboarding with bKash as a merchant.
- **App credentials** from the bKash developer portal (**developer.bka.sh**):
  - `app_key`
  - `app_secret`
  - `username`
  - `password`
  - `base_url` (sandbox or production — see below)
- A **publicly reachable HTTPS endpoint** to receive the payment callback (sandbox also allows `http://localhost` for local testing).
- Any language/framework with an HTTP client (cURL, fetch, HttpClient, Dio, …) — that's literally it.

> **Nothing runs in the customer's app/browser except the redirect to bKash's page.**
> Your secret credentials must *never* appear in client-side code.

---

## 3. Sandbox vs. production

| | Sandbox (testing) | Production (live) |
|---|---|---|
| Base URL | `https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized` | `https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized` |
| Credentials | Well-known public test keys | Your real merchant credentials |
| Callback URL | `http://localhost:...` works | Must be **public HTTPS** |
| Money | Fake | Real |

The base URL is the prefix for **every** endpoint. All paths below are relative to it.

---

## 4. The complete flow

```
 CUSTOMER'S BROWSER                     YOUR SERVER                        BKASH API
      │                                      │                                  │
      │  1. user clicks "Pay with bKash"     │                                  │
      │─────────────────────────────────────>│                                  │
      │                                      │  2. POST /checkout/token/grant   │
      │                                      │─────────────────────────────────>│
      │                                      │<────────────── id_token ────────│
      │                                      │  3. POST /checkout/create        │
      │                                      │─────────────────────────────────>│
      │                                      │<────── paymentID + bkashURL ─────│
      │  4. 302 Redirect to bkashURL         │                                  │
      │<─────────────────────────────────────│                                  │
      │  5. customer enters wallet/PIN/OTP   │                                  │
      │     on bKash's hosted page           │                                  │
      │                                      │                                  │
      │  6. bKash redirects browser back to  │                                  │
      │     callbackURL?paymentID=…&status=… │                                  │
      │─────────────────────────────────────>│                                  │
      │                                      │  7. POST /checkout/execute       │
      │                                      │─────────────────────────────────>│
      │                                      │<────── trxID + status=Completed ─│
      │  8. show success page                │                                  │
```

**Summary:** your server never touches the customer's wallet. bKash handles the wallet UI; you handle
order creation, token management, the redirect, and the final server-side settlement + verification.

---

## 5. Step-by-step implementation

### Step 0 — Create the order in *your* system FIRST

Before calling bKash at all:

1. Validate the incoming request **server-side** (product exists, quantity valid, customer details valid).
2. **Compute the total amount on the server** — ignore any amount from the client.
3. Persist a new order in your database with status `pending`, and generate a **unique `merchantInvoiceNumber`**
   (your own invoice/order ID — bKash will echo it back to you).
4. Keep a way to match the payment to the order later (you'll need it in the callback step).

> Why first? Because the payment may fail at *any* point after this, and you need a record of the
> attempt so you can reconcile later (order exists but payment never happened, etc.).

### Step 1 — Get an `id_token` (token grant)

- **Endpoint:** `POST {base_url}/checkout/token/grant`
- **Headers:**
  - `Content-Type: application/json`
  - `x-app-key: <app_key>`
  - `x-app-secret: <app_secret>`
  - `username: <username>`
  - `password: <password>`
- **Body:**
  ```json
  {
    "app_key": "<app_key>",
    "app_secret": "<app_secret>"
  }
  ```
- **Response (success):**
  ```json
  {
    "id_token": "eyJhbGciOiJIUzI1NiJ9...",
    "token_type": "Bearer",
    "refresh_token": "...",
    "expires_in": 3600,
    "statusCode": "0000",
    "statusMessage": "Successful"
  }
  ```

**What you do with it:**

- Keep the `id_token` and use it as the `Authorization: <id_token>` header on the next calls.
- **Cache it.** `expires_in` is typically **3600 seconds (1 hour)**. Don't re-grant on every payment.
- ⚠️ bKash **rate-limits the grant endpoint to ~2 calls per hour** — exceeding it returns an error
  and blocks your app for an hour. Caching the token is not optional; it's required.
- When a subsequent call rejects the token (e.g. an auth error), **discard the cached token, re-grant,
  and retry the failed call once**. (Note: `2001` officially means "Invalid App Key" — a credentials
  problem, not an expired token. An expired/invalid token typically surfaces as an auth failure on the
  call itself.)

> ⚠️ **Known trap (verified against the live sandbox):** older bKash guides/documentation show the path as
> `/grantToken` and omit the `x-app-secret` header. The **live API requires `/checkout/token/grant`** with all
> four headers above. Use exactly what's shown here.

### Step 2 — Create the payment

- **Endpoint:** `POST {base_url}/checkout/create`
- **Headers:** same auth headers as above **plus**
  - `Authorization: <id_token>` (no "Bearer" prefix — the raw token, exactly as returned)
- **Body:**
  ```json
  {
    "mode": "0011",
    "payerReference": "<customer's mobile number>",
    "callbackURL": "https://your-domain.com/bkash/callback",
    "amount": "3490.00",
    "currency": "BDT",
    "intent": "sale",
    "merchantInvoiceNumber": "SHOP20260101-ABC123"
  }
  ```

> `mode` must be `"0011"` for Tokenized Checkout (URL-based). `"0001"` is for
> other (agreement-based) flows and will be rejected here. `intent` is the
> lowercase `"sale"` per the official docs.

> **`callbackURL` is a base URL, not a single callback.** bKash uses it to generate **three separate**
> callback URLs — `successCallbackURL`, `failureCallbackURL`, `cancelledCallbackURL` — each with its own
> `signature` param. The create response echoes these back to you. Your handler should be reachable at
> the base URL with the `status`/`paymentID`/`signature` query params appended.
- **Response (success):**
  ```json
  {
    "paymentID": "TR0011...",
    "createTime": "...",
    "orgLogo": "https://...",
    "orgName": "...",
    "transactionStatus": "Initiated",
    "amount": "3490.00",
    "currency": "BDT",
    "intent": "Sale",
    "merchantInvoiceNumber": "SHOP20260101-ABC123",
    "bkashURL": "https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/payment/...",
    "callbackURL": "https://your-domain.com/bkash/callback",
    "statusCode": "0000",
    "statusMessage": "Successful"
  }
  ```

**What you do with it:**

- **Save `paymentID`** against your order — you will need it to execute and to reconcile.
- **Note:** a `paymentID` is valid for **one execution only** and **expires after 24 hours** if not
  executed. After it's used (success or failure), it can only be used for query/search, not re-execution.
- If `bkashURL` is present, **redirect the customer's browser to it** (`302`/`303` server redirect,
  or `window.location` from a client that called your API).
- If `bkashURL` is missing, the response is an error — surface the `statusMessage` to the user and mark
  the order `failed`.

### Step 3 — Handle the callback (bKash returns the customer)

After the customer pays (or cancels / fails), bKash redirects the **browser** to your `callbackURL` with
query parameters appended, e.g.:

```
https://your-domain.com/bkash/callback?paymentID=TR0011...&status=success&signature=...
```

- `status` is one of: `success`, `failure`, `cancel`.
- **Do not** mark the order paid here. This is only *"the browser came back."*
- The callback may arrive **more than once** (bKash retries, user hits refresh). Your handler must be idempotent.

**Your callback handler should:**

1. Look up the order using the `paymentID` (or the pending order you stashed at Step 0).
2. If `status === "success"` → go to **Step 4** (execute).
3. If `status === "failure"` or `"cancel"` → mark the order `failed`/`cancelled`, show a friendly page.
   (Optionally query the status endpoint to show the customer bKash's exact failure reason, e.g.
   *"insufficient balance"* — this is what we do in the reference implementation.)
4. Never throw a 500 — the customer's browser is sitting on this URL.

### Step 4 — Execute the payment (the ONLY thing that settles it)

- **Endpoint:** `POST {base_url}/checkout/execute`
- **Headers:** same as create.
- **Body:**
  ```json
  { "paymentID": "<paymentID from step 2>" }
  ```
- **Response:**
  ```json
  {
    "paymentID": "TR0011...",
    "trxID": "BKT20260101...",
    "transactionStatus": "Completed",
    "amount": "3490.00",
    "currency": "BDT",
    "merchantInvoiceNumber": "SHOP20260101-ABC123",
    "payerReference": "...",
    "customerMsisdn": "01XXXXXXXXX",
    "statusCode": "0000",
    "statusMessage": "Successful"
  }
  ```

**Success condition:** `transactionStatus === "Completed"`. **Only then:**
- Mark the order `completed` in your database.
- Save the `trxID` against the order (this is the customer-facing transaction reference).
- Redirect the customer to your success/confirmation page (pass your invoice number, not bKash's paymentID).

**If execute doesn't report `Completed`:** do **not** mark the order failed immediately. The payment may
already be settled (e.g. callback re-fired). Reconcile with the status endpoint (Step 5). If it genuinely
isn't settled, keep the order `pending` so the customer can retry — a false "failed" on an actually-paid
order is the worst possible bug in a payment integration.

### Step 5 — Reconcile ambiguity (status query)

- **Endpoint:** `POST {base_url}/checkout/payment/status`
- **Headers:** same as create.
- **Body:**
  ```json
  { "paymentID": "<paymentID>" }
  ```
- **Response:** the full payment state, including `transactionStatus`, `trxID`, `statusCode`, `statusMessage`.

Use it:
- When `execute` returns something other than `Completed`, to ask bKash what actually happened.
- On a `failure` callback, to fetch bKash's authoritative failure message for the user.
- Any time you or the customer is unsure about a payment's state (a "re-check" feature).

---

## 6. API reference

Everything below is relative to the base URL:

| # | Purpose | Method & path | Key headers | Key body fields | Returns |
|---|---|---|---|---|---|
| 1 | Grant token | `POST /checkout/token/grant` | `x-app-key`, `x-app-secret`, `username`, `password` | `app_key`, `app_secret` | `id_token`, `expires_in` |
| 2 | Create payment | `POST /checkout/create` | above + `Authorization: <id_token>` | `mode`, `payerReference`, `callbackURL`, `amount`, `currency`, `intent`, `merchantInvoiceNumber` | `paymentID`, `bkashURL` |
| 3 | Execute payment | `POST /checkout/execute` | above | `paymentID` | `trxID`, `transactionStatus` |
| 4 | Query status | `POST /checkout/payment/status` | above | `paymentID` | full payment state |

**Universal response envelope** — every call returns JSON with these fields:
- `statusCode`: `"0000"` means successful; anything else is an error (see §8).
- `statusMessage`: human-readable result message.
- Business data (`id_token`, `paymentID`, `bkashURL`, `trxID`, `transactionStatus`, …) — only when successful.

> bKash returns **HTTP 200 with JSON** even for business errors — you must inspect `statusCode`, not just
> the HTTP status. (Network-level failures will give you non-200 / connection errors.)

---

## 7. Field reference

### `create` request fields

| Field | Type | Required | Meaning |
|---|---|---|---|
| `mode` | string | ✅ | Always `"0001"` for Tokenized Checkout. |
| `payerReference` | string | ✅ | A reference for the payer — commonly the customer's bKash mobile number. |
| `callbackURL` | string | ✅ | A **base URL** from which bKash generates separate success/failure/cancel callback URLs. Public HTTPS in production. |
| `amount` | string | ✅ | Amount as a **string with 2 decimals**, e.g. `"3490.00"`. Compute it server-side. |
| `currency` | string | ✅ | `"BDT"`. |
| `intent` | string | ✅ | `"Sale"` (capital S — the official spec value for checkout). |
| `merchantInvoiceNumber` | string | ✅ | **Your** unique order/invoice ID — echoed back so you can match payments to orders. |

### Key response fields

| Field | Meaning |
|---|---|
| `id_token` | Bearer token for authenticated calls. Cache until `expires_in` (≈1 h). |
| `paymentID` | bKash's ID for this payment attempt. Save it; you'll execute/query with it. |
| `bkashURL` | The hosted bKash payment page — redirect the customer here. |
| `trxID` | bKash **transaction ID** — the proof of payment. Save it only after `Completed`. |
| `transactionStatus` | `Initiated` → `Completed` (paid) — check this, not just the callback `status`. |

---

## 8. Error handling

### Error codes (commonly seen)

| `statusCode` | Official meaning | What to do |
|---|---|---|
| `0000` | Success | Proceed. |
| `2001` | **Invalid App Key** | Your `app_key`/`x-app-key` is wrong. Check credentials, not the token. |
| `2002` | Invalid Payment ID | The `paymentID` is malformed or unknown — re-create the payment. |
| `2005` | Invalid frequency | A field (e.g. `frequency`) is invalid — fix the payload. |
| `2006` | Invalid amount | The `amount` is malformed — send a 2-decimal string. |
| `2007` | Invalid currency | `currency` must be `"BDT"`. |
| `2008` | Invalid intent | `intent` must be `"Sale"` for checkout. |
| `2009` | Invalid Wallet | The payer wallet number is invalid. |
| `2010` / `2011` | Invalid OTP / Invalid PIN | Customer entered a wrong OTP/PIN. |
| `2023` | Insufficient Balance | Payer's wallet has insufficient funds. |
| `2026` | Reversal amount > original transaction | Only relevant to refunds — check the refund amount. |
| `2050` | Agreement already exists between payer and merchant | Only relevant to the agreement flow. |
| `2056` | **Invalid Payment State** | The payment isn't in a state that allows the action (e.g. executing before the customer paid). Reconcile via the status endpoint. |
| `2117` | Payment execution has already been completed | The payment was already executed — reconcile via the status endpoint; don't re-charge. |
| `503` | System is undergoing maintenance | Transient — retry after a short delay, with backoff. |

> The exact code list evolves; always read `statusMessage` and log it — it contains the real explanation.
> Treat any code you don't recognize as an error, and keep the order `pending` rather than guessing.

### Retry strategy

1. Cache `id_token`; refresh when the token is rejected (one retry is enough — it's a fresh-token problem).
2. On `503`/network errors: retry with short exponential backoff (e.g. 1s, 2s, 4s), max ~3 tries.
3. Never silently retry `execute` on an ambiguous result — **reconcile via the status endpoint first**.

---

## 9. Sandbox test wallets & scenarios

On the bKash sandbox payment page, log in with one of these wallets (all use PIN `12121`, OTP `123456`):

| Wallet | Simulates | Result |
|---|---|---|
| `01770618575` · `01929918378` · `01770618576` · `01877722345` · `01619777282` · `01619777283` | **Active customer wallets** | ✅ Payment completes |
| `01823074817` | Insufficient balance | ❌ Payment fails |
| `01823074818` | Debit block / wallet locked | ❌ Payment fails |

**Test every path at least once:**

1. ✅ **Happy path** — active wallet → PIN → OTP → back on your success page with a `trxID`.
2. ❌ **Insufficient balance** — `01823074817` → failure callback → your fail page shows bKash's reason.
3. 🚫 **Debit block** — `01823074818` → failure callback.
4. ↩️ **Cancel** — press Cancel on the bKash page → `status=cancel` → your cancel/fail page, order `cancelled`.
5. 🔄 **Refresh on the result page** — must not double-charge or error (idempotency).
6. 🐛 **Wrong PIN** — bKash page shows the error; you can retry without breaking your flow.

> The sandbox itself is occasionally flaky — a valid wallet can randomly fail (rate limiting, simulator
> hiccups). Retry with another active wallet; your code is identical either way.

---

## 10. Security checklist

- [ ] **Credentials server-side only** — app key/secret/username/password never in client code, logs, or repos (use environment variables / secret manager).
- [ ] **HTTPS everywhere** in production, and verify TLS certificates (don't disable verification in your HTTP client).
- [ ] **Amount computed server-side** — never accept the amount from the client.
- [ ] **Validate inputs server-side** — product IDs, quantities, customer details.
- [ ] **Execute + verify before marking paid** — only `transactionStatus === "Completed"` counts; never trust the callback `status` param alone.
- [ ] **Treat the callback as untrusted** — bKash appends a `signature` query param to callbacks, but it is a **bKash-generated opaque token** (a short string, e.g. `signature=d42YptX4Cn`), **not** an HMAC you compute with your `app_secret`. There is no documented merchant-side HMAC-SHA256 verification. The authoritative check is always the server-side **execute** + **status** calls: only `transactionStatus === "Completed"` counts. Never trust the callback `status` param alone.
- [ ] **Idempotency** — the callback can fire more than once; your handler must be safe to run twice.
- [ ] **Don't leak data** — if you build a "payment status" debug endpoint, gate it behind the customer's own session; the raw bKash response contains their phone number (`payerReference`).
- [ ] **Rate-limit** your payment-creation endpoint to prevent abuse/carding attempts.

---

## 11. Going live checklist

1. ✅ Get **production** credentials from developer.bka.sh.
2. ✅ Switch `base_url` to `https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized`.
3. ✅ Set your callback URL to a **public HTTPS** endpoint (must be reachable from the customer's browser).
4. ✅ Rely on server-side **execute + status** verification (not the callback `status`/`signature` params) before marking an order paid.
5. ✅ Move credentials to a secret manager / environment variables.
6. ✅ Run the full test matrix (§9) against the sandbox *first* with your production code paths.
7. ✅ Add **reconciliation**: a cron/job that re-queries the status endpoint for stuck `pending` orders.
8. ✅ Add monitoring/alerting on payment-API failures and unusual failure rates.
9. ✅ Add a customer-support flow to look up orders by invoice and re-check payment status.

---

## 12. Troubleshooting & common pitfalls

| Symptom | Likely cause | Fix |
|---|---|---|
| Token grant fails (even with public sandbox keys) | Wrong path or missing headers | Use `POST /checkout/token/grant` with `x-app-key`, `x-app-secret`, `username`, `password` headers **and** `app_key`/`app_secret` in the body. |
| `bkashURL` never comes back | `statusCode != "0000"` in create response | Read `statusMessage`; check `amount` is a 2-decimal string and `callbackURL` is well-formed. |
| User pays but never returns to your site | Callback URL unreachable | `callbackURL` is hit **by the customer's browser** — it must be publicly reachable (HTTPS in production). |
| User returns with `status=success` but order still `pending` | You skipped `execute`, or execute returned non-`Completed` | Always call `/checkout/execute` and reconcile via `/checkout/payment/status`. |
| "Order not found" in callback | Order lookup failed | Match by `paymentID` (saved at create), not only by session. Sessions can be lost between create & callback. |
| Payment failed but customer insists they paid | Ambiguous state | Query `/checkout/payment/status`; if `Completed`, mark the order paid anyway (this is why we never hard-fail on ambiguity). |
| Random failures in sandbox | bKash sandbox flakiness | Retry with another active test wallet; check the `statusMessage` in the debug output. |
| Double charge on refresh | Non-idempotent callback | Make the callback handler idempotent: if order already `completed`, just show the confirmation. |

---

## 13. Appendix: verify the API with curl before writing any code

These curl commands work from any OS (macOS/Linux/WSL/Git Bash) and prove your credentials and the
endpoints work **before** you write a single line of app code. Substitute the sandbox credentials below
(public test keys) or your own.

```bash
# 1. Grant a token
curl -X POST 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/token/grant' \
  -H 'Content-Type: application/json' \
  -H 'x-app-key: 4f6o0cjiki2rfm34kfdadl1eqq' \
  -H 'x-app-secret: 2is7hdktrekvrbljjh44ll3d9l1dtjo4pasmjvs5vl5qr3fug4b' \
  -H 'username: sandboxTokenizedUser02' \
  -H 'password: sandboxTokenizedUser02@12345' \
  -d '{"app_key":"4f6o0cjiki2rfm34kfdadl1eqq","app_secret":"2is7hdktrekvrbljjh44ll3d9l1dtjo4pasmjvs5vl5qr3fug4b"}'
```

Copy the `id_token` from the response, then:

```bash
# 2. Create a payment (put your id_token in place of <ID_TOKEN>)
curl -X POST 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/create' \
  -H 'Content-Type: application/json' \
  -H 'x-app-key: 4f6o0cjiki2rfm34kfdadl1eqq' \
  -H 'Authorization: <ID_TOKEN>' \
  -d '{"mode":"0011","payerReference":"01619777283","callbackURL":"http://localhost:8080/callback","amount":"10.00","currency":"BDT","intent":"sale","merchantInvoiceNumber":"TEST-001"}'
```

Take the `paymentID` and the `bkashURL` from the response — open `bkashURL` in a browser and pay with an
active test wallet (see §9). Then:

```bash
# 3. Execute the payment (after the customer pays, from your callback handler)
curl -X POST 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/execute' \
  -H 'Content-Type: application/json' \
  -H 'x-app-key: 4f6o0cjiki2rfm34kfdadl1eqq' \
  -H 'Authorization: <ID_TOKEN>' \
  -d '{"paymentID":"<PAYMENT_ID>"}'

# 4. Query status (reconciliation / debugging)
curl -X POST 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/payment/status' \
  -H 'Content-Type: application/json' \
  -H 'x-app-key: 4f6o0cjiki2rfm34kfdadl1eqq' \
  -H 'Authorization: <ID_TOKEN>' \
  -d '{"paymentID":"<PAYMENT_ID>"}'
```

> **Note:** the sandbox `id_token` expires after ~1 hour. If a call rejects the token (an auth error),
> re-run step 1 to get a fresh token. (Remember `2001` officially means "Invalid App Key", not an
> expired token — see §8.)

---

### Reference implementation

This repository contains a complete, working reference implementation in **plain PHP**
(`bkash-payment.php`, `config.php`, `checkout.php`) — verified live against the bKash sandbox.
Use it as a concrete example of *this* guide: every step above maps 1:1 to a function in that file.
Your job in your own stack is to re-implement the same four API calls and the same state machine
(pending → completed / failed / cancelled) using this guide — the HTTP and JSON are identical everywhere.
