<?php
/**
 * 2. Modül: FDI Diş Şeması ve Tedavi Kaydı (tedavi.php)
 *
 * - Üst çene (18–11 ve 21–28) ve alt çene (48–41 ve 31–38) 32 dişlik etkileşimli FDI şeması
 * - Seçilen diş numarasını görsel olarak vurgulama ve anatomik adını gösterme
 * - Seçili hastaya işlem türü, ücret, tarih ve açıklama atama
 * - Seçili hastanın mevcut diş tedavilerini listeleme
 */

require_once __DIR__ . '/config/db.php';

$pdo = getDb();
requireAuth();
$treatmentCatalog = getTreatmentCatalog();
$quadrants        = getFdiQuadrants();
$validTeeth       = getAllFdiTeeth();

$alert = null;
if (isset($_SESSION['flash_alert'])) {
    $alert = $_SESSION['flash_alert'];
    unset($_SESSION['flash_alert']);
}

// Tüm hastaları alfabetik sırayla al
$patients = $pdo->query('SELECT id, tc_no, ad_soyad, telefon FROM hastalar ORDER BY ad_soyad ASC')->fetchAll();

// Aktif seçili hastayı belirle (GET veya POST üzerinden, yoksa ilk hasta)
$selectedPatientId = (int) ($_REQUEST['hasta_id'] ?? ($patients[0]['id'] ?? 0));
$selectedPatient   = null;

foreach ($patients as $p) {
    if ((int) $p['id'] === $selectedPatientId) {
        $selectedPatient = $p;
        break;
    }
}

if ($selectedPatient === null && count($patients) > 0) {
    $selectedPatient   = $patients[0];
    $selectedPatientId = (int) $selectedPatient['id'];
}

// Varsayılan seçili diş (16 veya formdan gelen)
$selectedTooth = (int) ($_REQUEST['dis_no'] ?? 16);
if (!in_array($selectedTooth, $validTeeth, true)) {
    $selectedTooth = 16;
}

// Form varsayılan değerleri
$firstProcedure = array_key_first($treatmentCatalog);
$formData = [
    'islem_turu'   => $firstProcedure,
    'ucret'        => (string) $treatmentCatalog[$firstProcedure],
    'islem_tarihi' => date('Y-m-d'),
    'aciklama'     => '',
];

// POST İşlemleri: Tedavi Kaydet veya Tedavi Sil
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add_treatment';

    if (!verifyCsrfToken()) {
        $alert = [
            'type'  => 'danger',
            'title' => 'Güvenlik Doğrulaması Başarısız',
            'text'  => 'Oturum güvenlik belirteci doğrulanamadı. Lütfen sayfayı yenileyip tekrar deneyin.',
        ];
    } elseif ($action === 'delete_treatment') {
        $tedaviId = (int) ($_POST['tedavi_id'] ?? 0);
        if ($tedaviId > 0) {
            $stmt = $pdo->prepare('DELETE FROM tedaviler WHERE id = ?');
            $stmt->execute([$tedaviId]);

            $_SESSION['flash_alert'] = [
                'type'  => 'info',
                'title' => 'Tedavi Silindi',
                'text'  => 'Seçili tedavi kaydı hastanın dosyasından kaldırıldı.',
            ];
        }
        header('Location: tedavi.php?hasta_id=' . $selectedPatientId);
        exit;
    } elseif ($action === 'add_treatment') {
        $selectedTooth            = (int) ($_POST['dis_no'] ?? 0);
        $formData['islem_turu']   = trim((string) ($_POST['islem_turu'] ?? ''));
        $rawFee                   = str_replace(',', '.', trim((string) ($_POST['ucret'] ?? '0')));
        $formData['ucret']        = $rawFee;
        $formData['islem_tarihi'] = trim((string) ($_POST['islem_tarihi'] ?? date('Y-m-d')));
        $formData['aciklama']     = trim((string) ($_POST['aciklama'] ?? ''));

        if ($selectedPatient === null) {
            $alert = [
                'type'  => 'danger',
                'title' => 'Hasta Bulunamadı',
                'text'  => 'Tedavi ekleyebilmek için önce Hasta Kayıt sayfasından bir hasta oluşturmalısınız.',
            ];
        } elseif (!in_array($selectedTooth, $validTeeth, true)) {
            $alert = [
                'type'  => 'danger',
                'title' => 'Geçersiz Diş Numarası',
                'text'  => 'Lütfen FDI diş şemasından geçerli bir diş seçin (11-18, 21-28, 31-38, 41-48).',
            ];
        } elseif ($formData['islem_turu'] === '') {
            $alert = [
                'type'  => 'danger',
                'title' => 'İşlem Türü Eksik',
                'text'  => 'Lütfen uygulanacak tedavi veya işlem türünü seçin.',
            ];
        } elseif (!is_numeric($rawFee) || (float) $rawFee < 0) {
            $alert = [
                'type'  => 'danger',
                'title' => 'Geçersiz Ücret',
                'text'  => 'Ücret alanı sıfır veya pozitif bir sayısal değer olmalıdır.',
            ];
        } else {
            $stmtInsert = $pdo->prepare(
                'INSERT INTO tedaviler (hasta_id, dis_no, islem_turu, ucret, aciklama, islem_tarihi) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmtInsert->execute([
                $selectedPatientId,
                $selectedTooth,
                $formData['islem_turu'],
                (float) $rawFee,
                $formData['aciklama'],
                $formData['islem_tarihi'] !== '' ? $formData['islem_tarihi'] : date('Y-m-d'),
            ]);

            $_SESSION['flash_alert'] = [
                'type'  => 'success',
                'title' => 'Tedavi Kaydedildi',
                'text'  => e($selectedPatient['ad_soyad']) . ' hastasının #' . $selectedTooth . ' (' .
                           e(getFdiToothName($selectedTooth)) . ') numaralı dişine "' .
                           e($formData['islem_turu']) . '" işlemi eklendi.',
            ];

            header('Location: tedavi.php?hasta_id=' . $selectedPatientId . '&dis_no=' . $selectedTooth);
            exit;
        }
    }
}

// Seçili hastanın tedavi geçmişini çek
$patientTreatments = [];
$treatedToothCounts = [];
$patientTotalFee = 0.0;

if ($selectedPatient !== null) {
    $stmtTreatments = $pdo->prepare('
        SELECT id, dis_no, islem_turu, ucret, aciklama, islem_tarihi
        FROM tedaviler
        WHERE hasta_id = ?
        ORDER BY islem_tarihi DESC, id DESC
    ');
    $stmtTreatments->execute([$selectedPatientId]);
    $patientTreatments = $stmtTreatments->fetchAll();

    foreach ($patientTreatments as $t) {
        $dNo = (int) $t['dis_no'];
        $treatedToothCounts[$dNo] = ($treatedToothCounts[$dNo] ?? 0) + 1;
        $patientTotalFee += (float) $t['ucret'];
    }
}

/**
 * Tek bir FDI diş düğmesini SVG ikonuyla oluşturur.
 */
function renderToothButton(int $toothNo, int $selectedTooth, array $treatedToothCounts, bool $isLower = false): string
{
    $toothName    = getFdiToothName($toothNo);
    $category     = getFdiToothCategory($toothNo);
    $count        = $treatedToothCounts[$toothNo] ?? 0;
    $isSelected   = ($toothNo === $selectedTooth);

    $classes = ['tooth-btn'];
    if ($count > 0) {
        $classes[] = 'has-treatment';
    }
    if ($isSelected) {
        $classes[] = 'is-selected';
    }

    // Diş kategorisine göre sade SVG silüet yolu
    $svgPath = match ($category) {
        'molar'    => 'M6 4C4.2 4 3 5.5 3 8c0 2.7 1.1 5 1.8 8 .5 2.1 1 5 2.4 5 1.1 0 1.4-2.8 2.4-4.2.7-1 2.1-1 2.8 0 1 1.4 1.3 4.2 2.4 4.2 1.4 0 1.9-2.9 2.4-5 .7-3 1.8-5.3 1.8-8 0-2.5-1.2-4-3-4-1.5 0-2.6.8-4 .8S7.5 4 6 4z',
        'premolar' => 'M7.5 4C5.5 4 4.5 5.6 4.5 8c0 2.8 1.2 4.8 2 7.8.6 2.1 1.1 5.2 2.5 5.2 1 0 1.3-2.6 2.2-4 .4-.7 1.2-.7 1.6 0 .9 1.4 1.2 4 2.2 4 1.4 0 1.9-3.1 2.5-5.2.8-3 2-5 2-7.8 0-2.4-1-4-3-4-1.4 0-2.4.7-4.5.7S8.9 4 7.5 4z',
        'canine'   => 'M12 3c-2.5 0-5 2.2-5 5.2 0 3.2 1.6 5.8 2.5 9 .7 2.3 1.3 4.3 2.5 4.3s1.8-2 2.5-4.3c.9-3.2 2.5-5.8 2.5-9C17 5.2 14.5 3 12 3z',
        default    => 'M8 4C6.2 4 5.5 5.4 5.5 7.8c0 3 1.1 5.5 2 8.7.6 2.2 1.2 4.5 2.5 4.5h4c1.3 0 1.9-2.3 2.5-4.5.9-3.2 2-5.7 2-8.7C18.5 5.4 17.8 4 16 4c-1.5 0-2.5.6-4 .6S9.5 4 8 4z',
    };

    $rotateStyle = $isLower ? ' style="transform: rotate(180deg);"' : '';
    $titleAttr   = $toothNo . ' - ' . $toothName . ($count > 0 ? " ({$count} işlem)" : '');

    $html  = '<button type="button" class="' . implode(' ', $classes) . '" ';
    $html .= 'data-tooth="' . $toothNo . '" ';
    $html .= 'data-tooth-name="' . e($toothName) . '" ';
    $html .= 'title="' . e($titleAttr) . '">';
    if ($count > 0) {
        $html .= '<span class="tooth-dot" aria-hidden="true"></span>';
    }
    if ($isLower) {
        $html .= '<span class="tooth-num">' . $toothNo . '</span>';
    }
    $html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"' . $rotateStyle . ' aria-hidden="true">';
    $html .= '<path d="' . $svgPath . '"/>';
    $html .= '</svg>';
    if (!$isLower) {
        $html .= '<span class="tooth-num">' . $toothNo . '</span>';
    }
    $html .= '</button>';

    return $html;
}

$pageTitle  = 'FDI Diş Şeması ve Tedavi Kaydı';
$activePage = 'tedavi';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>FDI Diş Şeması ve Tedavi Kaydı</h1>
        <p>32 dişlik etkileşimli FDI şemasından diş seçin ve seçili hastaya tedavi ile ücret atayın.</p>
    </div>
    <a href="sorgulama.php" class="btn btn-primary">Kayıt Sorgulamaya Geç &rarr;</a>
</div>

<?php if ($alert !== null): ?>
    <div class="alert alert-<?= e($alert['type']) ?>" role="alert">
        <div>
            <strong><?= e($alert['title']) ?></strong>
            <span><?= $alert['text'] ?></span>
        </div>
    </div>
<?php endif; ?>

<?php if (count($patients) === 0): ?>
    <div class="alert alert-warning">
        <div>
            <strong>Kayıtlı Hasta Bulunamadı</strong>
            <span>Tedavi kaydı oluşturabilmek için önce <a href="index.php">Hasta Kayıt ve Randevu</a> sayfasından bir hasta ekleyin.</span>
        </div>
    </div>
<?php else: ?>
    <!-- Üst Bölüm: Hasta Seçimi ve 32 Dişlik Etkileşimli FDI Şeması -->
    <section class="card" style="margin-bottom: 22px;">
        <div class="card-header">
            <div>
                <h2>Etkileşimli 32 Dişlik FDI Diş Şeması</h2>
                <span class="card-subtitle">
                    Aktif Hasta: <strong><?= e($selectedPatient['ad_soyad']) ?></strong> (No: <?= e($selectedPatient['tc_no']) ?>)
                </span>
            </div>

            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <label for="patientSwitcher" style="margin:0; font-size:0.86rem;">Hasta Değiştir:</label>
                <select id="patientSwitcher" class="form-control" style="width:auto; min-width:250px; padding:8px 12px;">
                    <?php foreach ($patients as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === $selectedPatientId ? 'selected' : '' ?>>
                            <?= e($p['ad_soyad']) ?> (<?= e($p['tc_no']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="card-body fdi-wrapper">
            <div class="fdi-legend">
                <span class="legend-item">
                    <span class="legend-swatch swatch-default"></span> İşlem Yok
                </span>
                <span class="legend-item">
                    <span class="legend-swatch swatch-treated"></span> Hastada Kayıtlı Tedavi Var
                </span>
                <span class="legend-item">
                    <span class="legend-swatch swatch-selected"></span> Seçili Diş
                </span>
            </div>

            <div class="fdi-chart-scroll">
                <div class="fdi-chart" role="group" aria-label="FDI 32 Diş Numaralandırma Şeması">
                    <!-- Üst Çene: 18–11 (Sağ) | 21–28 (Sol) -->
                    <div>
                        <div class="jaw-header">
                            <span>Üst Sağ (18–11)</span>
                            <span>Üst Sol (21–28)</span>
                        </div>
                        <div class="jaw-row">
                            <?php foreach ($quadrants['upper_right'] as $toothNo): ?>
                                <?= renderToothButton($toothNo, $selectedTooth, $treatedToothCounts, false) ?>
                            <?php endforeach; ?>

                            <div class="jaw-midline" aria-hidden="true"></div>

                            <?php foreach ($quadrants['upper_left'] as $toothNo): ?>
                                <?= renderToothButton($toothNo, $selectedTooth, $treatedToothCounts, false) ?>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="jaw-divider"><span>Çene Orta Hattı</span></div>

                    <!-- Alt Çene: 48–41 (Sağ) | 31–38 (Sol) -->
                    <div>
                        <div class="jaw-row">
                            <?php foreach ($quadrants['lower_right'] as $toothNo): ?>
                                <?= renderToothButton($toothNo, $selectedTooth, $treatedToothCounts, true) ?>
                            <?php endforeach; ?>

                            <div class="jaw-midline" aria-hidden="true"></div>

                            <?php foreach ($quadrants['lower_left'] as $toothNo): ?>
                                <?= renderToothButton($toothNo, $selectedTooth, $treatedToothCounts, true) ?>
                            <?php endforeach; ?>
                        </div>
                        <div class="jaw-header" style="margin-top:8px; margin-bottom:0;">
                            <span>Alt Sağ (48–41)</span>
                            <span>Alt Sol (31–38)</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Alt Bölüm: Tedavi Atama Formu ve Seçili Hastanın Tedavi Geçmişi -->
    <div class="grid-equal-two">
        <!-- Sol Kart: Seçili Dişe Tedavi ve Ücret Ekleme Formu -->
        <section class="card">
            <div class="card-header">
                <h2>Tedavi ve Ücret Atama</h2>
                <span class="card-subtitle">Seçili dişe işlem kaydı ekleyin</span>
            </div>
            <div class="card-body">
                <div class="selected-tooth-banner" id="selectedToothBanner">
                    <div>
                        <small style="display:block; color:var(--text-muted); font-weight:600;">SEÇİLİ DİŞ (FDI)</small>
                        <strong id="disAdiDisplay"><?= e(getFdiToothName($selectedTooth)) ?></strong>
                    </div>
                    <span class="badge badge-tooth" id="disNoDisplay" style="font-size:1rem; padding:6px 12px;">
                        #<?= $selectedTooth ?>
                    </span>
                </div>

                <form method="POST" action="tedavi.php">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_treatment">
                    <input type="hidden" name="hasta_id" value="<?= $selectedPatientId ?>">
                    <input type="hidden" id="disNoInput" name="dis_no" value="<?= $selectedTooth ?>">

                    <div class="form-group">
                        <label for="hastaAdReadonly">Seçili Hasta</label>
                        <input
                            type="text"
                            id="hastaAdReadonly"
                            class="form-control"
                            value="<?= e($selectedPatient['ad_soyad']) ?> (<?= e($selectedPatient['tc_no']) ?>)"
                            readonly
                        >
                    </div>

                    <div class="form-group">
                        <label for="islemTuruSelect">İşlem Türü <span class="required-mark">*</span></label>
                        <select id="islemTuruSelect" name="islem_turu" class="form-control" required>
                            <?php foreach ($treatmentCatalog as $procName => $defaultPrice): ?>
                                <option
                                    value="<?= e($procName) ?>"
                                    data-price="<?= e((string) $defaultPrice) ?>"
                                    <?= $formData['islem_turu'] === $procName ? 'selected' : '' ?>
                                >
                                    <?= e($procName) ?> (Önerilen: <?= e(formatTl($defaultPrice)) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="ucretInput">Ücret (₺) <span class="required-mark">*</span></label>
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                id="ucretInput"
                                name="ucret"
                                class="form-control"
                                value="<?= e($formData['ucret']) ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="islemTarihiInput">İşlem Tarihi <span class="required-mark">*</span></label>
                            <input
                                type="date"
                                id="islemTarihiInput"
                                name="islem_tarihi"
                                class="form-control"
                                value="<?= e($formData['islem_tarihi']) ?>"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="aciklamaInput">Tedavi Notu / Açıklama</label>
                        <textarea
                            id="aciklamaInput"
                            name="aciklama"
                            class="form-control"
                            placeholder="Örn: Mesio-okluzal kompozit dolgu uygulandı, anestezi yapıldı..."
                        ><?= e($formData['aciklama']) ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">
                        Tedaviyi Kaydet
                    </button>
                </form>
            </div>
        </section>

        <!-- Sağ Kart: Seçili Hastanın Tedavi Geçmişi -->
        <section class="card">
            <div class="card-header">
                <div>
                    <h2>Hastanın Uygulanan Tedavileri</h2>
                    <span class="card-subtitle"><?= e($selectedPatient['ad_soyad']) ?> için kayıtlı işlemler</span>
                </div>
                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                    <label class="tooth-filter-toggle" for="filterByToothToggle">
                        <input type="checkbox" id="filterByToothToggle">
                        <span>Sadece <strong id="filterToothLabel">#<?= $selectedTooth ?></strong> dişini göster</span>
                    </label>
                    <span class="badge badge-procedure" style="font-size:0.86rem; padding:6px 11px;">
                        Toplam: <?= e(formatTl($patientTotalFee)) ?>
                    </span>
                </div>
            </div>

            <div class="table-responsive">
                <?php if (count($patientTreatments) === 0): ?>
                    <div class="empty-state">
                        Bu hasta için henüz kayıtlı diş tedavisi bulunmuyor. Soldaki formdan ilk işlemi ekleyebilirsiniz.
                    </div>
                <?php else: ?>
                    <table class="data-table" id="patientTreatmentsTable">
                        <thead>
                            <tr>
                                <th>Diş No</th>
                                <th>İşlem ve Not</th>
                                <th>Tarih</th>
                                <th class="text-right">Ücret</th>
                                <th class="text-right">Sil</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($patientTreatments as $t): ?>
                                <?php $isSelectedToothRow = ((int) $t['dis_no'] === $selectedTooth); ?>
                                <tr data-tooth-row="<?= (int) $t['dis_no'] ?>" class="<?= $isSelectedToothRow ? 'is-tooth-highlighted' : '' ?>">
                                    <td class="nowrap">
                                        <span class="badge badge-tooth" title="<?= e(getFdiToothName((int) $t['dis_no'])) ?>">
                                            #<?= (int) $t['dis_no'] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <strong><?= e($t['islem_turu']) ?></strong>
                                        <?php if ($t['aciklama'] !== ''): ?>
                                            <br><small style="color:var(--text-muted);"><?= e($t['aciklama']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="nowrap"><?= e(formatDateTr($t['islem_tarihi'])) ?></td>
                                    <td class="text-right nowrap"><strong><?= e(formatTl((float) $t['ucret'])) ?></strong></td>
                                    <td class="text-right">
                                        <form method="POST" action="tedavi.php" style="display:inline;">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete_treatment">
                                            <input type="hidden" name="hasta_id" value="<?= $selectedPatientId ?>">
                                            <input type="hidden" name="tedavi_id" value="<?= (int) $t['id'] ?>">
                                            <button
                                                type="submit"
                                                class="btn btn-outline-danger btn-sm"
                                                data-confirm="Bu tedavi kaydını silmek istediğinize emin misiniz?"
                                            >
                                                Sil
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr id="toothFilterEmptyRow" style="display:none;">
                                <td colspan="5" class="empty-state" style="padding:24px;">
                                    Seçili diş için henüz kayıtlı tedavi bulunmuyor.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </section>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
