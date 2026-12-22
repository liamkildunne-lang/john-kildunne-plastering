<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';
$biz = get_setting('business_name', 'John Kildunne Plastering');
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#04321b">
    <title>Admin Portal | <?= h($biz) ?></title>
    <link rel="icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/admin.css?v=1">
</head>
<body>
    <div id="app">
        <div class="boot-screen">Loading John Kildunne Plastering Admin...</div>
    </div>
    <div id="modal-root"></div>
    <div id="toast" class="toast" role="status" aria-live="polite"></div>
    <script src="/admin/admin.js?v=1" defer></script>
</body>
</html>
