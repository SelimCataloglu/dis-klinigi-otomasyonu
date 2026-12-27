<?php
/**
 * Klinik Oturum Giriş Sayfası (login.php)
 */

require_once __DIR__ . '/config/db.php';

$pdo = getDb();

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = null;
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['kullanici_adi'] ?? ''));
    $password = (string) ($_POST['sifre'] ?? '');

    if (!verifyCsrfToken()) {
        $error = 'Güvenlik doğrulaması başarısız oldu. Lütfen sayfayı yenileyip tekrar deneyin.';
    } elseif ($username === '' || $password === '') {
        $error = 'Lütfen kullanıcı adı ve şifre alanlarını doldurun.';
    } else {
        $stmt = $pdo->prepare('SELECT id, kullanici_adi, sifre_hash, ad_soyad, rol FROM kullanicilar WHERE kullanici_adi = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['sifre_hash'])) {
            session_regenerate_id(true);
            $_SESSION['clinic_user'] = [
                'id'            => (int) $user['id'],
                'kullanici_adi' => $user['kullanici_adi'],
                'ad_soyad'      => $user['ad_soyad'],
                'rol'           => $user['rol'],
            ];
            header('Location: index.php');
            exit;
        }

        $error = 'Kullanıcı adı veya şifre hatalı.';
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Klinik Girişi | Diş Kliniği Otomasyonu</title>
    <link rel="stylesheet" href="assets/css/style.css?v=3">
</head>
<body class="login-page">
    <main class="login-wrapper">
        <section class="card login-card">
            <div class="login-brand">
                <span class="brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M7 3C4.5 3 3 5 3 7.5c0 2.8 1.2 4.3 2 6.8.7 2.2 1.1 6.7 2.8 6.7 1.3 0 1.7-3.4 2.7-5 .4-.6 1-.9 1.5-.9s1.1.3 1.5.9c1 1.6 1.4 5 2.7 5 1.7 0 2.1-4.5 2.8-6.7.8-2.5 2-4 2-6.8C21 5 19.5 3 17 3c-1.8 0-3.1.9-5 .9S8.8 3 7 3z"/>
                    </svg>
                </span>
                <div>
                    <h1>Diş Kliniği Otomasyonu</h1>
                    <p>Hasta, Randevu ve FDI Tedavi Takip Sistemi</p>
                </div>
            </div>

            <div class="card-body">
                <?php if ($error !== null): ?>
                    <div class="alert alert-danger" role="alert">
                        <div>
                            <strong>Giriş Başarısız</strong>
                            <span><?= e($error) ?></span>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php" novalidate>
                    <?= csrfField() ?>

                    <div class="form-group">
                        <label for="kullanici_adi">Kullanıcı Adı</label>
                        <input
                            type="text"
                            id="kullanici_adi"
                            name="kullanici_adi"
                            class="form-control"
                            placeholder="Kullanıcı adınız"
                            value="<?= e($username) ?>"
                            required
                            autofocus
                        >
                    </div>

                    <div class="form-group">
                        <label for="sifre">Şifre</label>
                        <input
                            type="password"
                            id="sifre"
                            name="sifre"
                            class="form-control"
                            placeholder="Şifreniz"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">
                        Sisteme Giriş Yap
                    </button>
                </form>

                <div class="demo-credentials">
                    <strong>Varsayılan Klinik Girişi</strong>
                    <span>Kullanıcı Adı: <code>admin</code> &nbsp;|&nbsp; Şifre: <code>klinik123</code></span>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
