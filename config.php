<?php
/**
 * ============================================================
 *  ShopDesh — bKash Tokenized Checkout (Sandbox) — config.php
 * ============================================================
 * Central configuration: bKash credentials, callback base URL,
 * SQLite database bootstrap and shared helper functions.
 */

// ---------- bKash Sandbox Credentials (public test keys) ----------
// For production, replace these with your live App Key / App Secret
// from the bKash merchant developer portal (developer.bka.sh).
define('BKASH_BASE_URL', 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized');
define('BKASH_USERNAME', 'sandboxTokenizedUser02');
define('BKASH_PASSWORD', 'sandboxTokenizedUser02@12345');
define('BKASH_APP_KEY', '4f6o0cjiki2rfm34kfdadl1eqq');
define('BKASH_APP_SECRET', '2is7hdktrekvrbljjh44ll3d9l1dtjo4pasmjvs5vl5qr3fug4b');

// ---------- Store base URL (used for the bKash callback) ----------
// Automatically detected so it works with `php -S` (http://localhost:8000)
// and under XAMPP/Laragon sub-folders. Override here if needed, e.g.:
//   define('BASE_URL', 'https://myshop.example.com');
if (!defined('BASE_URL')) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    define('BASE_URL', $protocol . '://' . $_SERVER['HTTP_HOST'] . $basePath);
}

// ---------- Store meta ----------
define('STORE_NAME', 'ShopDesh');
define('STORE_TAGLINE', 'Deshi goods, delivered with love');

// ---------- Database (SQLite — zero setup) ----------
define('DB_FILE', __DIR__ . '/data/shop.db');
define('CURRENCY', 'BDT');

/**
 * Returns a shared PDO (SQLite) connection, creating the DB + schema
 * on first use.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        if (!is_dir(dirname(DB_FILE))) {
            mkdir(dirname(DB_FILE), 0777, true);
        }
        $pdo = new PDO('sqlite:' . DB_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec("CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            invoice_no TEXT UNIQUE NOT NULL,
            product_id TEXT NOT NULL,
            product_name TEXT NOT NULL,
            quantity INTEGER NOT NULL DEFAULT 1,
            amount REAL NOT NULL,
            customer_name TEXT,
            customer_phone TEXT,
            payment_status TEXT NOT NULL DEFAULT 'pending',
            bkash_payment_id TEXT,
            bkash_trx_id TEXT,
            bkash_response TEXT,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )");
    }
    return $pdo;
}

/**
 * Loads the product catalog.
 */
function get_products(): array
{
    return require __DIR__ . '/data/products.php';
}

/**
 * Finds a single product by id, or null.
 */
function get_product(string $id): ?array
{
    foreach (get_products() as $product) {
        if ((string)$product['id'] === (string)$id) {
            return $product;
        }
    }
    return null;
}

/**
 * Formats a number as BDT currency, e.g. 1250.5 -> "৳1,250.50".
 */
function format_price(float $amount): string
{
    return '৳' . number_format($amount, 2);
}

/**
 * Creates a new pending order and returns the inserted order row.
 */
function create_order(array $product, int $qty, string $name, string $phone): array
{
    $invoice = 'SHOP' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
    $amount = $product['price'] * $qty;

    $stmt = db()->prepare(
        'INSERT INTO orders (invoice_no, product_id, product_name, quantity, amount, customer_name, customer_phone, payment_status)
         VALUES (:invoice, :pid, :pname, :qty, :amount, :name, :phone, \'pending\')'
    );
    $stmt->execute([
        ':invoice' => $invoice,
        ':pid'     => (string)$product['id'],
        ':pname'   => $product['name'],
        ':qty'     => $qty,
        ':amount'  => $amount,
        ':name'    => $name,
        ':phone'   => $phone,
    ]);

    return get_order_by_invoice($invoice);
}

/**
 * Looks up an order by invoice number.
 */
function get_order_by_invoice(string $invoice): ?array
{
    $stmt = db()->prepare('SELECT * FROM orders WHERE invoice_no = :invoice LIMIT 1');
    $stmt->execute([':invoice' => $invoice]);
    $order = $stmt->fetch();
    return $order ?: null;
}

/**
 * Updates a subset of order fields.
 */
function update_order(string $invoice, array $fields): void
{
    if (empty($fields)) {
        return;
    }
    $sets = [];
    $params = [':invoice' => $invoice];
    foreach ($fields as $key => $value) {
        $sets[] = "$key = :f_$key";
        $params[":f_$key"] = $value;
    }
    $stmt = db()->prepare("UPDATE orders SET " . implode(', ', $sets) . " WHERE invoice_no = :invoice");
    $stmt->execute($params);
}

/**
 * Returns a friendly order-status label.
 */
function order_status_label(string $status): string
{
    return [
        'pending'   => 'Pending',
        'completed' => 'Completed',
        'failed'    => 'Failed',
        'cancelled' => 'Cancelled',
    ][$status] ?? ucfirst($status);
}
