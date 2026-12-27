<?php
/**
 * Ortak Üst Menü ve Sayfa Başlığı Bileşeni
 *
 * Kullanım: $pageTitle ve $activePage değişkenleri sayfalar tarafından tanımlanır.
 */

$pageTitle  = $pageTitle ?? 'Diş Kliniği Otomasyonu';
$activePage = $activePage ?? 'index';
$user       = currentUser();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | Diş Kliniği Otomasyonu</title>
    <link rel="stylesheet" href="assets/css/style.css?v=3">
</head>
<body>
    <!-- Koyu Lacivert (#0b192c) Üst Navigasyon Çubuğu -->
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-icon" aria-hidden="true">
                    <!-- Sade diş simgesi (SVG) -->
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M7 3C4.5 3 3 5 3 7.5c0 2.8 1.2 4.3 2 6.8.7 2.2 1.1 6.7 2.8 6.7 1.3 0 1.7-3.4 2.7-5 .4-.6 1-.9 1.5-.9s1.1.3 1.5.9c1 1.6 1.4 5 2.7 5 1.7 0 2.1-4.5 2.8-6.7.8-2.5 2-4 2-6.8C21 5 19.5 3 17 3c-1.8 0-3.1.9-5 .9S8.8 3 7 3z"/>
                    </svg>
                </span>
                <span class="brand-text">
                    <strong>Diş Kliniği</strong>
                    <small>Hasta &amp; Tedavi Takip</small>
                </span>
            </a>

            <!-- Mobil Menü Düğmesi -->
            <button type="button" class="nav-toggle" id="navToggle" aria-label="Menüyü Aç/Kapat" aria-expanded="false">
                <span></span>
                <span></span>
                <span></span>
            </button>

            <nav class="main-nav" id="mainNav" aria-label="Ana Menü">
                <a href="index.php" class="nav-link <?= $activePage === 'index' ? 'active' : '' ?>">
                    Hasta &amp; Randevu
                </a>
                <a href="tedavi.php" class="nav-link <?= $activePage === 'tedavi' ? 'active' : '' ?>">
                    FDI Diş Şeması &amp; Tedavi
                </a>
                <a href="sorgulama.php" class="nav-link <?= $activePage === 'sorgulama' ? 'active' : '' ?>">
                    Kayıt Sorgulama
                </a>
                <?php if ($user !== null): ?>
                    <span class="nav-user" title="<?= e($user['rol']) ?>">
                        <?= e($user['ad_soyad']) ?>
                    </span>
                    <a href="logout.php" class="nav-logout">Çıkış</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container page-content">
