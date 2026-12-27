<?php
/**
 * Veritabanı Bağlantısı, Şema Kurulumu ve Yardımcı Fonksiyonlar
 * 
 * SQLite (PDO) kullanarak sıfır yapılandırmayla çalışan yerel veritabanı.
 * İlk çalıştırmada tabloları otomatik oluşturur ve örnek klinik verileri yükler.
 */

declare(strict_types=1);

// Oturumu başlat (uyarı/bildirim mesajları için)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Veritabanı dosya yolu (data/klinik.db)
define('DB_DIR', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data');
define('DB_PATH', DB_DIR . DIRECTORY_SEPARATOR . 'klinik.db');

/**
 * PDO SQLite veritabanı bağlantısını döndürür.
 * Bağlantı ilk açıldığında tabloları ve örnek verileri hazırlar.
 */
function getDb(): PDO
{
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    // data klasörü yoksa oluştur
    if (!is_dir(DB_DIR)) {
        mkdir(DB_DIR, 0775, true);
    }

    $isNewDb = !file_exists(DB_PATH);

    $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    // İlişkisel bütünlük için yabancı anahtarları etkinleştir
    $pdo->exec('PRAGMA foreign_keys = ON;');

    // Tabloları oluştur (yoksa)
    initializeSchema($pdo);

    // Yeni veritabanı ise başlangıç test verilerini ekle
    if ($isNewDb) {
        seedSampleData($pdo);
    }

    return $pdo;
}

/**
 * Veritabanı tablolarını (hastalar, randevular, tedaviler) oluşturur.
 */
function initializeSchema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS hastalar (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tc_no TEXT NOT NULL UNIQUE,
            ad_soyad TEXT NOT NULL,
            telefon TEXT NOT NULL,
            olusturma_tarihi TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        );

        CREATE TABLE IF NOT EXISTS randevular (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            hasta_id INTEGER NOT NULL,
            randevu_tarihi TEXT NOT NULL,
            notlar TEXT DEFAULT '',
            durum TEXT NOT NULL DEFAULT 'Bekliyor',
            olusturma_tarihi TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            FOREIGN KEY (hasta_id) REFERENCES hastalar(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS tedaviler (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            hasta_id INTEGER NOT NULL,
            dis_no INTEGER NOT NULL,
            islem_turu TEXT NOT NULL,
            ucret REAL NOT NULL DEFAULT 0,
            aciklama TEXT DEFAULT '',
            islem_tarihi TEXT NOT NULL,
            olusturma_tarihi TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            FOREIGN KEY (hasta_id) REFERENCES hastalar(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS kullanicilar (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kullanici_adi TEXT NOT NULL UNIQUE,
            sifre_hash TEXT NOT NULL,
            ad_soyad TEXT NOT NULL,
            rol TEXT NOT NULL DEFAULT 'Klinik Personeli',
            olusturma_tarihi TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        );
    ");

    seedDefaultUsers($pdo);
}

/**
 * Varsayılan klinik kullanıcısı yoksa başlangıç hesabını oluşturur.
 */
function seedDefaultUsers(PDO $pdo): void
{
    $count = (int) $pdo->query('SELECT COUNT(*) FROM kullanicilar')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO kullanicilar (kullanici_adi, sifre_hash, ad_soyad, rol) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([
        'admin',
        password_hash('klinik123', PASSWORD_DEFAULT),
        'Dt. Klinik Yöneticisi',
        'Hekim / Yönetici',
    ]);
}

/**
 * İlk açılışta ekranların dolu ve test edilebilir görünmesi için örnek veriler ekler.
 */
function seedSampleData(PDO $pdo): void
{
    $count = (int) $pdo->query('SELECT COUNT(*) FROM hastalar')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $today = date('Y-m-d');
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $yesterday = date('Y-m-d', strtotime('-1 day'));

    // Örnek hastalar
    $patients = [
        ['10000000101', 'Ahmet Yılmaz', '0532 111 22 33'],
        ['10000000102', 'Elif Kaya', '0543 222 33 44'],
        ['10000000103', 'Mehmet Demir', '0555 333 44 55'],
    ];

    $stmtPatient = $pdo->prepare('INSERT INTO hastalar (tc_no, ad_soyad, telefon) VALUES (?, ?, ?)');
    foreach ($patients as $p) {
        $stmtPatient->execute($p);
    }

    // Örnek randevular
    $appointments = [
        [1, $today . ' 10:00', 'Sağ üst azı dişinde soğuk hassasiyeti', 'Bekliyor'],
        [2, $today . ' 14:30', 'Diş taşı temizliği ve genel kontrol', 'Tamamlandı'],
        [3, $tomorrow . ' 11:00', 'Alt çene kanal tedavisi devam seansı', 'Bekliyor'],
    ];

    $stmtApp = $pdo->prepare('INSERT INTO randevular (hasta_id, randevu_tarihi, notlar, durum) VALUES (?, ?, ?, ?)');
    foreach ($appointments as $a) {
        $stmtApp->execute($a);
    }

    // Örnek tedaviler
    $treatments = [
        [1, 16, 'Dolgu (Kompozit)', 1850.00, 'Derin çürük temizlendi, kompozit dolgu uygulandı.', $yesterday],
        [2, 11, 'Diş Taşı Temizliği (Detartraj)', 1200.00, 'Üst ön bölge ve genel detartraj + polisaj.', $today],
        [3, 46, 'Kanal Tedavisi', 4500.00, '3 kanallı molar diş endodontik tedavi.', $yesterday],
        [1, 36, 'Muayene ve Panoramik Röntgen', 650.00, 'İlk muayene ve röntgen değerlendirmesi.', $yesterday],
    ];

    $stmtTreat = $pdo->prepare(
        'INSERT INTO tedaviler (hasta_id, dis_no, islem_turu, ucret, aciklama, islem_tarihi) VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($treatments as $t) {
        $stmtTreat->execute($t);
    }
}

/**
 * Standart diş kliniği işlem türleri ve önerilen varsayılan ücretleri (TL)
 *
 * @return array<string, float>
 */
function getTreatmentCatalog(): array
{
    return [
        'Muayene ve Panoramik Röntgen'    => 650.00,
        'Dolgu (Kompozit)'                => 1850.00,
        'Kanal Tedavisi'                  => 4500.00,
        'Diş Çekimi'                      => 1400.00,
        'Gömülü 20 Yaş Çekimi'            => 3200.00,
        'Diş Taşı Temizliği (Detartraj)'  => 1200.00,
        'Protez / Zirkonyum Kron'         => 6500.00,
        'İmplant Uygulaması'              => 14500.00,
        'Diş Beyazlatma (Bleaching)'      => 5500.00,
    ];
}

/**
 * FDI diş şeması çene düzenini döndürür.
 * Üst çene: 18-11 (Sağ) | 21-28 (Sol)
 * Alt çene: 48-41 (Sağ) | 31-38 (Sol)
 *
 * @return array<string, array<int>>
 */
function getFdiQuadrants(): array
{
    return [
        'upper_right' => [18, 17, 16, 15, 14, 13, 12, 11],
        'upper_left'  => [21, 22, 23, 24, 25, 26, 27, 28],
        'lower_right' => [48, 47, 46, 45, 44, 43, 42, 41],
        'lower_left'  => [31, 32, 33, 34, 35, 36, 37, 38],
    ];
}

/**
 * Tüm geçerli 32 kalıcı FDI diş numarasını döndürür.
 *
 * @return array<int>
 */
function getAllFdiTeeth(): array
{
    $q = getFdiQuadrants();
    return array_merge($q['upper_right'], $q['upper_left'], $q['lower_right'], $q['lower_left']);
}

/**
 * Verilen FDI diş numarasının Türkçe anatomik adını döndürür.
 */
function getFdiToothName(int $toothNo): string
{
    $quadrantNames = [
        1 => 'Üst Sağ',
        2 => 'Üst Sol',
        3 => 'Alt Sol',
        4 => 'Alt Sağ',
    ];

    $toothTypes = [
        1 => 'Orta Kesici',
        2 => 'Yan Kesici',
        3 => 'Köpek Dişi (Kanin)',
        4 => '1. Küçük Azı',
        5 => '2. Küçük Azı',
        6 => '1. Büyük Azı',
        7 => '2. Büyük Azı',
        8 => '3. Büyük Azı (20 Yaş)',
    ];

    $quadrant = intdiv($toothNo, 10);
    $position = $toothNo % 10;

    if (!isset($quadrantNames[$quadrant], $toothTypes[$position])) {
        return 'Bilinmeyen Diş';
    }

    return $quadrantNames[$quadrant] . ' ' . $toothTypes[$position];
}

/**
 * Diş numarasına göre diş tipini döndürür (SVG silüeti için: molar, premolar, canine, incisor).
 */
function getFdiToothCategory(int $toothNo): string
{
    $position = $toothNo % 10;
    if ($position >= 6) {
        return 'molar';
    }
    if ($position >= 4) {
        return 'premolar';
    }
    if ($position === 3) {
        return 'canine';
    }
    return 'incisor';
}

/**
 * HTML çıktılarında XSS koruması için güvenli kaçış.
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Para birimini Türkçe formatta (₺) biçimlendirir.
 */
function formatTl(float $amount): string
{
    return number_format($amount, 2, ',', '.') . ' ₺';
}

/**
 * Tarih / tarih-saat değerini okunaklı Türkçe formata çevirir.
 */
function formatDateTr(string $dateStr, bool $withTime = false): string
{
    $timestamp = strtotime($dateStr);
    if ($timestamp === false) {
        return $dateStr;
    }
    return date($withTime ? 'd.m.Y H:i' : 'd.m.Y', $timestamp);
}

/**
 * Oturum için CSRF belirteci (token) üretir veya mevcut olanı döndürür.
 */
function getCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Formlar için gizli CSRF input alanı döndürür.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(getCsrfToken()) . '">';
}

/**
 * Gönderilen POST isteğindeki CSRF belirtecini doğrular.
 */
function verifyCsrfToken(): bool
{
    $submitted = (string) ($_POST['csrf_token'] ?? '');
    $expected  = (string) ($_SESSION['csrf_token'] ?? '');
    return $expected !== '' && hash_equals($expected, $submitted);
}

/**
 * Kullanıcının oturum açıp açmadığını döndürür.
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['clinic_user']['id']);
}

/**
 * Oturum açmış kullanıcı bilgisini döndürür.
 *
 * @return array<string, mixed>|null
 */
function currentUser(): ?array
{
    return $_SESSION['clinic_user'] ?? null;
}

/**
 * Korumalı sayfalarda oturum kontrolü yapar; giriş yapılmamışsa login.php'ye yönlendirir.
 */
function requireAuth(): void
{
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}
