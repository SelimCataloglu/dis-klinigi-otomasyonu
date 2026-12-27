<?php
/**
 * 3. Modül: Kayıt Sorgulama ve İlişkisel Listeleme (sorgulama.php)
 *
 * - hastalar ve tedaviler tablolarını JOIN ile birleştiren ilişkisel sorgulama
 * - Hasta adı, T.C./Test No, diş numarası veya işlem türüne göre arama ve filtreleme
 * - Toplam kayıt, farklı hasta sayısı ve toplam ücret özet kutuları
 */

require_once __DIR__ . '/config/db.php';

$pdo = getDb();
requireAuth();
$treatmentCatalog = getTreatmentCatalog();

// Arama ve filtre parametrelerini al
$queryText     = trim((string) ($_GET['q'] ?? ''));
$selectedIslem = trim((string) ($_GET['islem'] ?? ''));
$startDate     = trim((string) ($_GET['baslangic'] ?? ''));
$endDate       = trim((string) ($_GET['bitis'] ?? ''));

// İlişkisel SQL sorgusu (tedaviler + hastalar)
$sql = "
    SELECT
        t.id AS tedavi_id,
        t.dis_no,
        t.islem_turu,
        t.ucret,
        t.aciklama,
        t.islem_tarihi,
        h.id AS hasta_id,
        h.tc_no,
        h.ad_soyad,
        h.telefon
    FROM tedaviler t
    INNER JOIN hastalar h ON h.id = t.hasta_id
    WHERE 1=1
";

$params = [];

if ($queryText !== '') {
    $sql .= " AND (
        h.ad_soyad LIKE ?
        OR h.tc_no LIKE ?
        OR t.islem_turu LIKE ?
        OR CAST(t.dis_no AS TEXT) LIKE ?
        OR t.aciklama LIKE ?
    )";
    $like = '%' . $queryText . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

if ($selectedIslem !== '') {
    $sql .= " AND t.islem_turu = ? ";
    $params[] = $selectedIslem;
}

if ($startDate !== '') {
    $sql .= " AND t.islem_tarihi >= ? ";
    $params[] = $startDate;
}

if ($endDate !== '') {
    $sql .= " AND t.islem_tarihi <= ? ";
    $params[] = $endDate;
}

$sql .= " ORDER BY t.islem_tarihi DESC, t.id DESC ";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

// CSV (Excel) Dışa Aktarma İsteği
if (($_GET['export'] ?? '') === 'csv') {
    $filename = 'klinik_tedavi_kayitlari_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');
    // Türkçe Excel uyumu için UTF-8 BOM
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [
        'Hasta Adı Soyadı',
        'T.C. / Test No',
        'Telefon',
        'Diş No (FDI)',
        'Diş Adı',
        'Yapılan İşlem',
        'Açıklama',
        'Tarih',
        'Ücret (TL)',
    ], ';');

    foreach ($records as $row) {
        fputcsv($out, [
            $row['ad_soyad'],
            $row['tc_no'],
            $row['telefon'],
            '#' . $row['dis_no'],
            getFdiToothName((int) $row['dis_no']),
            $row['islem_turu'],
            $row['aciklama'],
            formatDateTr($row['islem_tarihi']),
            number_format((float) $row['ucret'], 2, ',', ''),
        ], ';');
    }

    fclose($out);
    exit;
}

// Özet metrikleri hesapla
$totalRecords  = count($records);
$totalAmount   = 0.0;
$uniquePatients = [];

foreach ($records as $rec) {
    $totalAmount += (float) $rec['ucret'];
    $uniquePatients[(int) $rec['hasta_id']] = true;
}

$uniquePatientCount = count($uniquePatients);
$averageAmount      = $totalRecords > 0 ? ($totalAmount / $totalRecords) : 0.0;
$hasActiveFilter    = ($queryText !== '' || $selectedIslem !== '' || $startDate !== '' || $endDate !== '');

// Mevcut filtrelerle CSV indirme bağlantısı
$csvQuery = http_build_query(array_filter([
    'q'         => $queryText,
    'islem'     => $selectedIslem,
    'baslangic' => $startDate,
    'bitis'     => $endDate,
    'export'    => 'csv',
], static fn($v) => $v !== ''));

$pageTitle  = 'Kayıt Sorgulama ve İlişkisel Listeleme';
$activePage = 'sorgulama';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Kayıt Sorgulama ve İlişkisel Listeleme</h1>
        <p>Hasta, FDI diş numarası, işlem türü, ücret ve tarih kayıtlarını bir arada sorgulayın.</p>
    </div>
    <a href="tedavi.php" class="btn btn-primary">+ Yeni Tedavi Ekle</a>
</div>

<!-- Özet Kutuları -->
<section class="summary-grid">
    <div class="stat-card">
        <div>
            <div class="stat-label">Listelenen Tedavi Kaydı</div>
            <div class="stat-value"><?= $totalRecords ?></div>
        </div>
        <span class="stat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>
            </svg>
        </span>
    </div>
    <div class="stat-card stat-primary">
        <div>
            <div class="stat-label">Toplam İşlem Ücreti</div>
            <div class="stat-value"><?= e(formatTl($totalAmount)) ?></div>
        </div>
        <span class="stat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>
            </svg>
        </span>
    </div>
    <div class="stat-card">
        <div>
            <div class="stat-label">Tekil Hasta Sayısı</div>
            <div class="stat-value"><?= $uniquePatientCount ?></div>
        </div>
        <span class="stat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>
            </svg>
        </span>
    </div>
    <div class="stat-card stat-primary">
        <div>
            <div class="stat-label">Ortalama İşlem Ücreti</div>
            <div class="stat-value"><?= e(formatTl($averageAmount)) ?></div>
        </div>
        <span class="stat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>
            </svg>
        </span>
    </div>
</section>

<!-- Arama ve Filtreleme Kartı -->
<section class="card no-print" style="margin-bottom: 22px;">
    <div class="card-header">
        <h2>Kayıt Arama ve Filtreleme</h2>
        <span class="card-subtitle">Hasta adı, T.C./Test numarası, diş no, işlem türü veya tarih aralığına göre arayın</span>
    </div>
    <div class="card-body">
        <form method="GET" action="sorgulama.php" class="filter-bar filter-bar-dates">
            <div>
                <label for="searchInput">Arama (Ad / T.C. No / Diş No / İşlem)</label>
                <input
                    type="text"
                    id="searchInput"
                    name="q"
                    class="form-control"
                    placeholder="Örn: Ahmet, 10000000101, 16 veya Dolgu..."
                    value="<?= e($queryText) ?>"
                >
            </div>

            <div>
                <label for="islemFilter">İşlem Türü</label>
                <select id="islemFilter" name="islem" class="form-control">
                    <option value="">Tüm İşlemler</option>
                    <?php foreach (array_keys($treatmentCatalog) as $procName): ?>
                        <option value="<?= e($procName) ?>" <?= $selectedIslem === $procName ? 'selected' : '' ?>>
                            <?= e($procName) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="startDateInput">Başlangıç Tarihi</label>
                <input
                    type="date"
                    id="startDateInput"
                    name="baslangic"
                    class="form-control"
                    value="<?= e($startDate) ?>"
                >
            </div>

            <div>
                <label for="endDateInput">Bitiş Tarihi</label>
                <input
                    type="date"
                    id="endDateInput"
                    name="bitis"
                    class="form-control"
                    value="<?= e($endDate) ?>"
                >
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Sorgula</button>
                <?php if ($hasActiveFilter): ?>
                    <a href="sorgulama.php" class="btn btn-secondary">Sıfırla</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</section>

<!-- İlişkisel Kayıt Tablosu -->
<section class="card">
    <div class="card-header">
        <div>
            <h2>İlişkisel Hasta &amp; Tedavi Kayıtları</h2>
            <span class="card-subtitle">
                <?= $hasActiveFilter ? 'Filtreye uygun ' . $totalRecords . ' kayıt gösteriliyor' : 'Tüm kayıtlar tarih sırasına göre listeleniyor' ?>
            </span>
        </div>

        <?php if ($totalRecords > 0): ?>
            <div class="action-group no-print">
                <a href="sorgulama.php?<?= e($csvQuery) ?>" class="btn btn-secondary btn-sm">
                    Excel / CSV İndir
                </a>
                <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
                    Yazdır
                </button>
            </div>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <?php if ($totalRecords === 0): ?>
            <div class="empty-state">
                Arama veya filtre kriterlerinize uyan tedavi kaydı bulunamadı.
            </div>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Hasta Adı Soyadı</th>
                        <th>T.C. / Test No</th>
                        <th>Diş No (FDI)</th>
                        <th>Yapılan İşlem</th>
                        <th>Açıklama</th>
                        <th>Tarih</th>
                        <th class="text-right">Ücret</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $row): ?>
                        <tr>
                            <td>
                                <a
                                    href="tedavi.php?hasta_id=<?= (int) $row['hasta_id'] ?>"
                                    style="color: var(--navy); font-weight: 600; text-decoration: none;"
                                    title="Hastanın FDI diş şemasını aç"
                                >
                                    <?= e($row['ad_soyad']) ?>
                                </a>
                                <br>
                                <small style="color:var(--text-muted);"><?= e($row['telefon']) ?></small>
                            </td>
                            <td class="nowrap"><?= e($row['tc_no']) ?></td>
                            <td class="nowrap">
                                <span class="badge badge-tooth">#<?= (int) $row['dis_no'] ?></span>
                                <small style="display:block; color:var(--text-muted); margin-top:3px;">
                                    <?= e(getFdiToothName((int) $row['dis_no'])) ?>
                                </small>
                            </td>
                            <td>
                                <span class="badge badge-procedure"><?= e($row['islem_turu']) ?></span>
                            </td>
                            <td>
                                <?= $row['aciklama'] !== '' ? e($row['aciklama']) : '<span style="color:var(--text-muted);">-</span>' ?>
                            </td>
                            <td class="nowrap"><?= e(formatDateTr($row['islem_tarihi'])) ?></td>
                            <td class="text-right nowrap">
                                <strong><?= e(formatTl((float) $row['ucret'])) ?></strong>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr style="background-color: #f4f9fe; font-weight: 700;">
                        <td colspan="6" class="text-right" style="color: var(--navy);">
                            Listelenen <?= $totalRecords ?> Kaydın Genel Toplamı:
                        </td>
                        <td class="text-right nowrap" style="color: var(--primary-hover); font-size: 1rem;">
                            <?= e(formatTl($totalAmount)) ?>
                        </td>
                    </tr>
                </tfoot>
            </table>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
