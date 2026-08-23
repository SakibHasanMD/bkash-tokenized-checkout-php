<?php
/** Shared page header. Expects optional $pageTitle. */
$pageTitle = isset($pageTitle) ? $pageTitle . ' — ' . STORE_NAME : STORE_NAME . ' — ' . STORE_TAGLINE;
$activeNav = isset($activeNav) ? $activeNav : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <meta name="description" content="<?= htmlspecialchars(STORE_TAGLINE) ?> — shop a small selection of quality electronics and pay instantly with bKash.">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🛍️</text></svg>">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<header class="site-header">
    <div class="container nav">
        <a class="brand" href="index.php">
            <span class="logo">🛍️</span>
            <?= htmlspecialchars(STORE_NAME) ?>
        </a>
        <nav>
            <ul class="nav-links" id="navLinks">
                <li><a href="index.php">Home</a></li>
                <li><a href="index.php#products">Products</a></li>
                <li><a href="index.php#why">Why ShopDesh</a></li>
                <li><a class="nav-cta" href="index.php#products">Shop Now</a></li>
            </ul>
        </nav>
        <button class="nav-toggle" id="navToggle" aria-label="Toggle menu">☰</button>
    </div>
</header>

<main>
