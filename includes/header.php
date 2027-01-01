<?php
/**
 * Master Header Layout Partial
 * HomeServices Booking Marketplace
 */

if (!defined('ROOT_PATH')) {
    require_once __DIR__ . '/../config/config.php';
}

$pageTitle = $pageTitle ?? APP_NAME . ' - ' . APP_TAGLINE;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(getCsrfToken()) ?>">
    <title><?= e($pageTitle) ?></title>
    <?php if (basename($_SERVER['PHP_SELF'] ?? '') === 'index.php'): ?>
    <script>
    (function(){try{if(!sessionStorage.getItem('hs_intro_seen')&&(!window.matchMedia||!window.matchMedia('(prefers-reduced-motion: reduce)').matches)){document.documentElement.classList.add('hs-intro-pending');}}catch(e){}})();
    </script>
    <?php endif; ?>
    <!-- Google Fonts: Playfair Display, Inter & Caveat -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Caveat:wght@600;700&family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700;1,600&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Leaflet Interactive Maps CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    <!-- Application Custom CSS -->
    <link rel="stylesheet" href="<?= asset('css/style.css') ?>">
</head>
<body class="d-flex flex-column min-vh-100">

<!-- Reusable Navbar Component -->
<?php require_once __DIR__ . '/navbar.php'; ?>

<!-- Flash Messages Container -->
<?php $flashHtml = renderFlashes(); ?>
<?php if (!empty($flashHtml)): ?>
    <div class="container mt-3">
        <?= $flashHtml ?>
    </div>
<?php endif; ?>

<main class="flex-grow-1">
