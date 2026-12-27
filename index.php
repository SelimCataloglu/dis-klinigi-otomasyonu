<?php
/**
 * 1. Modül: Hasta Kayıt ve Randevu Yönetimi (index.php)
 *
 * - Yeni hasta ve randevu kaydı oluşturma
 * - Mükerrer T.C./Test Kimlik No kontrolü ve mevcut hastaya randevu bağlama
 * - 30 dakikalık randevu saat çakışması kontrolü
 * - Güncel hasta ve randevu listesi, durum güncelleme ve silme
 */

require_once __DIR__ . '/config/db.php';

$pdo = getDb();
requireAuth();

// Form alanları için varsayılan değerler (hata durumunda girilen veriler korunur)
$formData = [
    'tc_no'             => '',
    'ad_soyad'          => '',
    'telefon'           => '',
    'randevu_tarih'     => date('Y-m-d'),
    'randevu_saat'      => '10:00',
    'notlar'            => '',
    'mevcut_hasta_ekle' => false,
];

$alert = null;

// Oturumdan gelen tek seferlik bildirim mesajını al
if (isset($_SESSION['flash_alert'])) {
    $alert = $_SESSION['flash_alert'];
    unset($_SESSION['flash_alert']);
}

// POST İşlemleri: Kayıt Ekleme, Hasta Güncelleme, Durum Güncelleme, Silme
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'create';

    // Tüm POST isteklerinde CSRF doğrulaması
    if (!verifyCsrfToken()) {
        $alert = [
            'type'  => 'danger',
            'title' => 'Güvenlik Doğrulaması Başarısız',
            'text'  => 'Oturum güvenlik belirteci doğrulanamadı. Lütfen formu yeniden gönderin.',
        ];
    } elseif ($action === 'update_patient') {
        // --- Hasta Bilgilerini Güncelleme ---
        $editHastaId = (int) ($_POST['hasta_id'] ?? 0);
        $editTcNo    = trim((string) ($_POST['tc_no'] ?? ''));
        $editAdSoyad = trim((string) ($_POST['ad_soyad'] ?? ''));
        $editTelefon = trim((string) ($_POST['telefon'] ?? ''));

        if ($editHastaId <= 0 || $editTcNo === '' || $editAdSoyad === '' || $editTelefon === '') {
            $alert = [
                'type'  => 'danger',
                'title' => 'Eksik Bilgi',
                'text'  => 'Hasta bilgilerini güncellemek için T.C./Test No, Ad Soyad ve Telefon alanları boş bırakılamaz.',
            ];
        } elseif (!preg_match('/^[A-Za-z0-9]{4,11}$/', $editTcNo)) {
            $alert = [
                'type'  => 'danger',
                'title' => 'Geçersiz Kimlik / Test Numarası',
                'text'  => 'T.C. Kimlik No veya test numarası 4 ile 11 karakter arasında harf/rakamdan oluşmalıdır.',
            ];
        } else {
            // Başka bir hastada aynı tc_no var mı?
            $stmtDupTc = $pdo->prepare('SELECT id FROM hastalar WHERE tc_no = ? AND id != ? LIMIT 1');
            $stmtDupTc->execute([$editTcNo, $editHastaId]);
            if ($stmtDupTc->fetch()) {
                $alert = [
                    'type'  => 'warning',
                    'title' => 'Mükerrer Kimlik Numarası',
                    'text'  => e($editTcNo) . ' numarası başka bir hasta tarafından kullanılıyor.',
                ];
            } else {
                $stmtUpd = $pdo->prepare('UPDATE hastalar SET tc_no = ?, ad_soyad = ?, telefon = ? WHERE id = ?');
                $stmtUpd->execute([$editTcNo, $editAdSoyad, $editTelefon, $editHastaId]);

                $_SESSION['flash_alert'] = [
                    'type'  => 'success',
                    'title' => 'Hasta Bilgileri Güncellendi',
                    'text'  => e($editAdSoyad) . ' hastasının iletişim ve kimlik bilgileri kaydedildi.',
                ];
                header('Location: index.php');
                exit;
            }
        }
    } elseif ($action === 'update_status') {
        $randevuId = (int) ($_POST['randevu_id'] ?? 0);
        $yeniDurum = $_POST['durum'] ?? 'Bekliyor';
        $gecerliDurumlar = ['Bekliyor', 'Tamamlandı', 'İptal'];

        if ($randevuId > 0 && in_array($yeniDurum, $gecerliDurumlar, true)) {
            $stmt = $pdo->prepare('UPDATE randevular SET durum = ? WHERE id = ?');
            $stmt->execute([$yeniDurum, $randevuId]);

            $_SESSION['flash_alert'] = [
                'type'  => 'success',
                'title' => 'Durum Güncellendi',
                'text'  => 'Randevu durumu "' . $yeniDurum . '" olarak kaydedildi.',
            ];
        }
        header('Location: index.php');
        exit;
    // --- Randevu Kaydı Silme ---
    } elseif ($action === 'delete_appointment') {
        $randevuId = (int) ($_POST['randevu_id'] ?? 0);
        if ($randevuId > 0) {
            $stmt = $pdo->prepare('DELETE FROM randevular WHERE id = ?');
            $stmt->execute([$randevuId]);

            $_SESSION['flash_alert'] = [
                'type'  => 'info',
                'title' => 'Kayıt Silindi',
                'text'  => 'Seçili randevu kaydı sistemden kaldırıldı.',
            ];
        }
        header('Location: index.php');
        exit;
    // --- Yeni Hasta ve Randevu Oluşturma ---
    } elseif ($action === 'create') {
        $formData['tc_no']             = trim((string) ($_POST['tc_no'] ?? ''));
        $formData['ad_soyad']          = trim((string) ($_POST['ad_soyad'] ?? ''));
        $formData['telefon']           = trim((string) ($_POST['telefon'] ?? ''));
        $formData['randevu_tarih']     = trim((string) ($_POST['randevu_tarih'] ?? ''));
        $formData['randevu_saat']      = trim((string) ($_POST['randevu_saat'] ?? ''));
        $formData['notlar']            = trim((string) ($_POST['notlar'] ?? ''));
        $formData['mevcut_hasta_ekle'] = isset($_POST['mevcut_hasta_ekle']);

        $randevuTamTarih = $formData['randevu_tarih'] . ' ' . $formData['randevu_saat'];

        // 1. Temel Alan Doğrulaması
        if ($formData['tc_no'] === '' || $formData['ad_soyad'] === '' || $formData['telefon'] === '' ||
            $formData['randevu_tarih'] === '' || $formData['randevu_saat'] === '') {
            $alert = [
                'type'  => 'danger',
                'title' => 'Eksik Bilgi',
                'text'  => 'Lütfen T.C./Test Kimlik No, Ad Soyad, Telefon ve Randevu Tarih/Saat alanlarını eksiksiz doldurun.',
            ];
        } elseif (!preg_match('/^[A-Za-z0-9]{4,11}$/', $formData['tc_no'])) {
            $alert = [
                'type'  => 'danger',
                'title' => 'Geçersiz Kimlik / Test Numarası',
                'text'  => 'T.C. Kimlik No veya test numarası 4 ile 11 karakter arasında harf/rakamdan oluşmalıdır.',
            ];
        } elseif (strtotime($randevuTamTarih) === false) {
            $alert = [
                'type'  => 'danger',
                'title' => 'Geçersiz Tarih veya Saat',
                'text'  => 'Lütfen geçerli bir randevu tarihi ve saati seçin.',
            ];
        } else {
            // 2. Mükerrer Hasta Kaydı Kontrolü (Aynı T.C./Test No var mı?)
            $stmtExisting = $pdo->prepare('SELECT id, ad_soyad, telefon FROM hastalar WHERE tc_no = ? LIMIT 1');
            $stmtExisting->execute([$formData['tc_no']]);
            $existingPatient = $stmtExisting->fetch();

            // 3. Randevu Çakışması Kontrolü (30 dakikalık zaman diliminde aktif başka randevu var mı?)
            $stmtConflict = $pdo->prepare("
                SELECT r.id, r.randevu_tarihi, h.ad_soyad
                FROM randevular r
                INNER JOIN hastalar h ON h.id = r.hasta_id
                WHERE r.durum != 'İptal'
                  AND ABS(strftime('%s', r.randevu_tarihi) - strftime('%s', ?)) < 1800
                LIMIT 1
            ");
            $stmtConflict->execute([$randevuTamTarih]);
            $conflictAppointment = $stmtConflict->fetch();

            if ($existingPatient && !$formData['mevcut_hasta_ekle']) {
                // Mükerrer kayıt uyarısı
                $alert = [
                    'type'  => 'warning',
                    'title' => 'Mükerrer Kayıt Uyarısı',
                    'text'  => e($formData['tc_no']) . ' numaralı kimlik kaydı sistemde "' .
                               e($existingPatient['ad_soyad']) . '" adına zaten kayıtlı. ' .
                               'Aynı hasta için yeni randevu oluşturmak istiyorsanız aşağıdaki onay kutusunu işaretleyip tekrar kaydedin.',
                ];
            } elseif ($conflictAppointment) {
                // Randevu çakışması uyarısı
                $alert = [
                    'type'  => 'danger',
                    'title' => 'Randevu Çakışması Tespit Edildi',
                    'text'  => formatDateTr($conflictAppointment['randevu_tarihi'], true) . ' saatinde "' .
                               e($conflictAppointment['ad_soyad']) . '" adına aktif bir randevu bulunuyor. ' .
                               'Lütfen en az 30 dakika farklı bir saat dilimi seçin.',
                ];
            } else {
                // Her şey uygunsa veritabanına kaydet
                $pdo->beginTransaction();
                try {
                    if ($existingPatient) {
                        $hastaId = (int) $existingPatient['id'];
                    } else {
                        $stmtInsertPatient = $pdo->prepare(
                            'INSERT INTO hastalar (tc_no, ad_soyad, telefon) VALUES (?, ?, ?)'
                        );
                        $stmtInsertPatient->execute([
                            $formData['tc_no'],
                            $formData['ad_soyad'],
                            $formData['telefon'],
                        ]);
                        $hastaId = (int) $pdo->lastInsertId();
                    }

                    $stmtInsertApp = $pdo->prepare(
                        'INSERT INTO randevular (hasta_id, randevu_tarihi, notlar, durum) VALUES (?, ?, ?, ?)'
                    );
                    $stmtInsertApp->execute([
                        $hastaId,
                        $randevuTamTarih,
                        $formData['notlar'],
                        'Bekliyor',
                    ]);

                    $pdo->commit();

                    $_SESSION['flash_alert'] = [
                        'type'  => 'success',
                        'title' => 'Kayıt Başarılı',
                        'text'  => ($existingPatient ? 'Mevcut hasta (' . e($existingPatient['ad_soyad']) . ')' : e($formData['ad_soyad'])) .
                                   ' için ' . formatDateTr($randevuTamTarih, true) . ' tarihli randevu oluşturuldu.',
                    ];

                    header('Location: index.php');
                    exit;
                } catch (Throwable $ex) {
                    $pdo->rollBack();
                    $alert = [
                        'type'  => 'danger',
                        'title' => 'Kayıt Hatası',
                        'text'  => 'İşlem sırasında beklenmeyen bir hata oluştu: ' . e($ex->getMessage()),
                    ];
                }
            }
        }
    }
}

// Liste filtresi (isteğe bağlı arama)
$searchTerm = trim((string) ($_GET['ara'] ?? ''));

$sqlAppointments = "
    SELECT
        r.id AS randevu_id,
        r.randevu_tarihi,
        r.notlar,
        r.durum,
        h.id AS hasta_id,
        h.tc_no,
        h.ad_soyad,
        h.telefon
    FROM randevular r
    INNER JOIN hastalar h ON h.id = r.hasta_id
";

$params = [];
if ($searchTerm !== '') {
    $sqlAppointments .= " WHERE h.ad_soyad LIKE ? OR h.tc_no LIKE ? OR h.telefon LIKE ? ";
    $like = '%' . $searchTerm . '%';
    $params = [$like, $like, $like];
}

$sqlAppointments .= " ORDER BY r.randevu_tarihi DESC, r.id DESC ";

$stmtList = $pdo->prepare($sqlAppointments);
$stmtList->execute($params);
$appointments = $stmtList->fetchAll();

// Kısa istatistikler
$totalPatients = (int) $pdo->query('SELECT COUNT(*) FROM hastalar')->fetchColumn();
$waitingCount  = (int) $pdo->query("SELECT COUNT(*) FROM randevular WHERE durum = 'Bekliyor'")->fetchColumn();
$todayCount    = (int) $pdo->query("SELECT COUNT(*) FROM randevular WHERE date(randevu_tarihi) = date('now', 'localtime') AND durum != 'İptal'")->fetchColumn();

// Mevcut hastalar listesi (Hızlı doldurma seçicisi için)
$allPatients = $pdo->query('SELECT id, tc_no, ad_soyad, telefon FROM hastalar ORDER BY ad_soyad ASC')->fetchAll();

// Düzenleme modu kontrolü (?duzenle_hasta=ID)
$editPatient = null;
$editPatientId = (int) ($_GET['duzenle_hasta'] ?? ((($_POST['action'] ?? '') === 'update_patient') ? ($_POST['hasta_id'] ?? 0) : 0));
if ($editPatientId > 0) {
    $stmtEditP = $pdo->prepare('SELECT id, tc_no, ad_soyad, telefon FROM hastalar WHERE id = ? LIMIT 1');
    $stmtEditP->execute([$editPatientId]);
    $editPatient = $stmtEditP->fetch() ?: null;
}

// Aktif randevuları tarihe göre grupla (seçilen gündeki dolu saatleri anlık göstermek için)
$busySlotsByDate = [];
$stmtBusy = $pdo->query("
    SELECT r.randevu_tarihi, h.ad_soyad
    FROM randevular r
    INNER JOIN hastalar h ON h.id = r.hasta_id
    WHERE r.durum != 'İptal'
    ORDER BY r.randevu_tarihi ASC
");
foreach ($stmtBusy->fetchAll() as $bRow) {
    $ts = strtotime($bRow['randevu_tarihi']);
    if ($ts !== false) {
        $dKey = date('Y-m-d', $ts);
        $busySlotsByDate[$dKey][] = [
            'time'    => date('H:i', $ts),
            'patient' => $bRow['ad_soyad'],
        ];
    }
}

$pageTitle  = 'Hasta Kayıt ve Randevu Yönetimi';
$activePage = 'index';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Hasta Kayıt ve Randevu Yönetimi</h1>
        <p>Yeni hasta kaydı oluşturun, randevu çakışmalarını önleyin ve günlük akışı takip edin.</p>
    </div>
    <a href="tedavi.php" class="btn btn-primary">FDI Diş Şemasına Geç &rarr;</a>
</div>

<!-- Özet İstatistik Kartları -->
<section class="summary-grid summary-grid-3">
    <div class="stat-card">
        <div>
            <div class="stat-label">Kayıtlı Toplam Hasta</div>
            <div class="stat-value"><?= $totalPatients ?></div>
        </div>
        <span class="stat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
            </svg>
        </span>
    </div>
    <div class="stat-card stat-primary">
        <div>
            <div class="stat-label">Bugünkü Aktif Randevu</div>
            <div class="stat-value"><?= $todayCount ?></div>
        </div>
        <span class="stat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
            </svg>
        </span>
    </div>
    <div class="stat-card">
        <div>
            <div class="stat-label">Bekleyen Randevu</div>
            <div class="stat-value"><?= $waitingCount ?></div>
        </div>
        <span class="stat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
            </svg>
        </span>
    </div>
</section>

<!-- Uyarı / Bilgilendirme Alanı -->
<?php if ($alert !== null): ?>
    <div class="alert alert-<?= e($alert['type']) ?>" role="alert">
        <div>
            <strong><?= e($alert['title']) ?></strong>
            <span><?= $alert['text'] ?></span>
        </div>
    </div>
<?php endif; ?>

<div class="grid-two-col">
    <!-- Sol Sütun: Hasta Düzenleme veya Yeni Kayıt Formu -->
    <section class="card">
        <?php if ($editPatient !== null): ?>
            <div class="card-header">
                <div>
                    <h2>Hasta Bilgilerini Güncelle</h2>
                    <span class="card-subtitle"><?= e($editPatient['ad_soyad']) ?></span>
                </div>
                <a href="index.php" class="btn btn-secondary btn-sm">İptal</a>
            </div>
            <div class="card-body">
                <form method="POST" action="index.php" novalidate>
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="update_patient">
                    <input type="hidden" name="hasta_id" value="<?= (int) $editPatient['id'] ?>">

                    <div class="form-group">
                        <label for="edit_tc_no">T.C. Kimlik No (veya Test No) <span class="required-mark">*</span></label>
                        <input
                            type="text"
                            id="edit_tc_no"
                            name="tc_no"
                            class="form-control"
                            maxlength="11"
                            value="<?= e($_POST['tc_no'] ?? $editPatient['tc_no']) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="edit_ad_soyad">Ad Soyad <span class="required-mark">*</span></label>
                        <input
                            type="text"
                            id="edit_ad_soyad"
                            name="ad_soyad"
                            class="form-control"
                            value="<?= e($_POST['ad_soyad'] ?? $editPatient['ad_soyad']) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="edit_telefon">Telefon <span class="required-mark">*</span></label>
                        <input
                            type="tel"
                            id="edit_telefon"
                            name="telefon"
                            class="form-control"
                            value="<?= e($_POST['telefon'] ?? $editPatient['telefon']) ?>"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">
                        Değişiklikleri Kaydet
                    </button>
                </form>
            </div>
        <?php else: ?>
            <div class="card-header">
                <h2>Yeni Hasta / Randevu Kaydı</h2>
                <span class="card-subtitle">Zorunlu alanlar * ile işaretlidir</span>
            </div>
            <div class="card-body">
                <form method="POST" action="index.php" id="appointmentCreateForm" novalidate>
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="create">

                    <?php if (count($allPatients) > 0): ?>
                        <div class="form-group">
                            <label for="existingPatientSelect">Kayıtlı Hastadan Hızlı Doldur (İsteğe Bağlı)</label>
                            <select id="existingPatientSelect" class="form-control">
                                <option value="">-- Yeni Hasta Girişi --</option>
                                <?php foreach ($allPatients as $p): ?>
                                    <option
                                        value="<?= (int) $p['id'] ?>"
                                        data-tc="<?= e($p['tc_no']) ?>"
                                        data-name="<?= e($p['ad_soyad']) ?>"
                                        data-phone="<?= e($p['telefon']) ?>"
                                        <?= $formData['tc_no'] === $p['tc_no'] ? 'selected' : '' ?>
                                    >
                                        <?= e($p['ad_soyad']) ?> (<?= e($p['tc_no']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="tc_no">T.C. Kimlik No (veya Test No) <span class="required-mark">*</span></label>
                        <input
                            type="text"
                            id="tc_no"
                            name="tc_no"
                            class="form-control"
                            maxlength="11"
                            placeholder="Örn: 12345678901 veya TEST101"
                            value="<?= e($formData['tc_no']) ?>"
                            required
                        >
                        <small class="form-hint">Mükerrer kayıt kontrolü bu numara üzerinden yapılır.</small>
                    </div>

                    <div class="form-group">
                        <label for="ad_soyad">Ad Soyad <span class="required-mark">*</span></label>
                        <input
                            type="text"
                            id="ad_soyad"
                            name="ad_soyad"
                            class="form-control"
                            placeholder="Örn: Ayşe Yıldız"
                            value="<?= e($formData['ad_soyad']) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="telefon">Telefon <span class="required-mark">*</span></label>
                        <input
                            type="tel"
                            id="telefon"
                            name="telefon"
                            class="form-control"
                            placeholder="Örn: 0532 000 00 00"
                            value="<?= e($formData['telefon']) ?>"
                            required
                        >
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="randevu_tarih">Randevu Tarihi <span class="required-mark">*</span></label>
                            <input
                                type="date"
                                id="randevu_tarih"
                                name="randevu_tarih"
                                class="form-control"
                                value="<?= e($formData['randevu_tarih']) ?>"
                                required
                            >
                        </div>
                        <div class="form-group">
                            <label for="randevu_saat">Randevu Saati <span class="required-mark">*</span></label>
                            <input
                                type="time"
                                id="randevu_saat"
                                name="randevu_saat"
                                class="form-control"
                                value="<?= e($formData['randevu_saat']) ?>"
                                required
                            >
                        </div>
                    </div>

                    <!-- Seçilen Gündeki Dolu Randevu Saatleri (JS ile anlık güncellenir) -->
                    <div
                        id="busySlotsBox"
                        class="busy-slots-box"
                        data-busy-slots="<?= e(json_encode($busySlotsByDate, JSON_UNESCAPED_UNICODE)) ?>"
                    ></div>
                    <div id="slotConflictWarning" class="slot-conflict-hint" style="display:none;"></div>

                    <div class="form-group">
                        <label for="notlar">Klinik / Randevu Notu</label>
                        <textarea
                            id="notlar"
                            name="notlar"
                            class="form-control"
                            placeholder="Şikayet, işlem beklentisi veya hatırlatma notu..."
                        ><?= e($formData['notlar']) ?></textarea>
                    </div>

                    <label class="checkbox-card">
                        <input
                            type="checkbox"
                            id="mevcutHastaEkle"
                            name="mevcut_hasta_ekle"
                            value="1"
                            <?= $formData['mevcut_hasta_ekle'] ? 'checked' : '' ?>
                        >
                        <span>
                            Bu T.C./Test numarası sistemde kayıtlıysa mevcut hastaya yeni randevu olarak ekle.
                        </span>
                    </label>

                    <button type="submit" class="btn btn-primary btn-block">
                        Hasta ve Randevuyu Kaydet
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </section>

    <!-- Sağ Sütun: Güncel Hasta ve Randevu Listesi -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2>Güncel Hasta ve Randevu Listesi</h2>
                <span class="card-subtitle">Toplam <?= count($appointments) ?> randevu listeleniyor</span>
            </div>

            <form method="GET" action="index.php" class="inline-search-form">
                <input
                    type="text"
                    name="ara"
                    class="form-control inline-search-input"
                    placeholder="Ad, T.C. veya telefon ara..."
                    value="<?= e($searchTerm) ?>"
                >
                <button type="submit" class="btn btn-secondary btn-sm">Ara</button>
                <?php if ($searchTerm !== ''): ?>
                    <a href="index.php" class="btn btn-secondary btn-sm">Temizle</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="table-responsive">
            <?php if (count($appointments) === 0): ?>
                <div class="empty-state">
                    Aradığınız kriterlere uygun hasta veya randevu kaydı bulunamadı.
                </div>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Hasta Bilgisi</th>
                            <th>Telefon</th>
                            <th>Tarih / Saat</th>
                            <th>Not</th>
                            <th>Durum</th>
                            <th class="text-right">İşlemler</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($appointments as $row): ?>
                            <?php
                            $statusClass = match ($row['durum']) {
                                'Tamamlandı' => 'status-done',
                                'İptal'      => 'status-cancel',
                                default      => 'status-waiting',
                            };
                            ?>
                            <tr>
                                <td>
                                    <strong><?= e($row['ad_soyad']) ?></strong>
                                    <span class="patient-meta">
                                        No: <?= e($row['tc_no']) ?> &middot;
                                        <a href="index.php?duzenle_hasta=<?= (int) $row['hasta_id'] ?>" class="inline-edit-link">Düzenle</a>
                                    </span>
                                </td>
                                <td class="nowrap"><?= e($row['telefon']) ?></td>
                                <td class="nowrap"><?= e(formatDateTr($row['randevu_tarihi'], true)) ?></td>
                                <td class="note-cell"><?= $row['notlar'] !== '' ? e($row['notlar']) : '<span style="color:var(--text-muted);">-</span>' ?></td>
                                <td>
                                    <form method="POST" action="index.php" style="display:inline-block;">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="randevu_id" value="<?= (int) $row['randevu_id'] ?>">
                                        <select name="durum" class="status-select <?= $statusClass ?>" onchange="this.form.submit()" aria-label="Randevu Durumu">
                                            <option value="Bekliyor" <?= $row['durum'] === 'Bekliyor' ? 'selected' : '' ?>>Bekliyor</option>
                                            <option value="Tamamlandı" <?= $row['durum'] === 'Tamamlandı' ? 'selected' : '' ?>>Tamamlandı</option>
                                            <option value="İptal" <?= $row['durum'] === 'İptal' ? 'selected' : '' ?>>İptal</option>
                                        </select>
                                    </form>
                                </td>
                                <td class="text-right">
                                    <div class="action-group">
                                        <a href="tedavi.php?hasta_id=<?= (int) $row['hasta_id'] ?>" class="btn btn-secondary btn-sm" title="Diş Şeması ve Tedavi Kaydı">
                                            Tedavi
                                        </a>
                                        <form method="POST" action="index.php" style="display:inline;">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete_appointment">
                                            <input type="hidden" name="randevu_id" value="<?= (int) $row['randevu_id'] ?>">
                                            <button
                                                type="submit"
                                                class="btn btn-outline-danger btn-sm"
                                                data-confirm="Bu randevu kaydını silmek istediğinize emin misiniz?"
                                            >
                                                Sil
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
