<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
require_once '../config/db.php';

/*
 * Kaizen Analytics — sumber data: tabel kaizen_sheet (data kaizen monitoring asli).
 * Tidak lagi dari API eksternal, dan tidak lagi dari kaizen_submission.
 * Data bersifat kumulatif (satu FY), jadi parameter bulan/tahun diabaikan.
 *
 * Mapping:
 *   - Category Tendency  <- kolom `category` (comma-separated, dinormalisasi ke 5 kategori)
 *   - Awareness Ratio    <- per `section` (peserta unik = DISTINCT purposed) / headcount section
 *   - Top Performance    <- SUM(score) & COUNT per `purposed`
 *   - Kaizen list        <- judul, kategori utama, purposed, section, score
 */

$db = getDB();

// ── ambil semua baris kaizen ──
$rows = $db->query("
    SELECT TRIM(judul) AS judul, category, TRIM(section) AS section,
           TRIM(purposed) AS purposed, score
    FROM kaizen_sheet
")->fetchAll(PDO::FETCH_ASSOC);

// ── normalisasi token kategori ──
$CAT_LABELS = ['Productivity', 'Cost Down', 'Quality', 'Safety', '3S-3T'];
$normToLabel = function (string $tok): ?string {
    $n = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $tok)); // buang spasi/strip/koma
    if ($n === '') return null;
    if (strpos($n, 'PRODUCTIV') !== false) return 'Productivity';
    if (strpos($n, 'COSTDOWN')  !== false) return 'Cost Down';
    if (strpos($n, 'QUALITY')   !== false) return 'Quality';
    if (strpos($n, 'SAFETY')    !== false) return 'Safety';
    if (strpos($n, '3S3T')      !== false) return '3S-3T';
    return null;
};

// ── agregasi PHP-side ──
$catCount  = array_fill_keys($CAT_LABELS, 0);
$empScore  = [];   // purposed => total score
$empSub    = [];   // purposed => jumlah submit
$secPeople = [];   // section  => [purposed => true]
$kaizenList = [];

foreach ($rows as $r) {
    $name = $r['purposed'] ?? '';
    $sec  = $r['section'] ?? '';
    $sc   = is_numeric($r['score']) ? (float) $r['score'] : 0;

    // kategori (bisa lebih dari satu, dipisah koma)
    $mainCat = '';
    foreach (explode(',', (string) $r['category']) as $tok) {
        $lab = $normToLabel($tok);
        if ($lab !== null) {
            $catCount[$lab]++;
            if ($mainCat === '') $mainCat = $lab;
        }
    }

    // skor & submit per karyawan
    if ($name !== '') {
        $empScore[$name] = ($empScore[$name] ?? 0) + $sc;
        $empSub[$name]   = ($empSub[$name] ?? 0) + 1;
        // peserta unik per section
        if ($sec !== '') $secPeople[$sec][$name] = true;
    }

    $kaizenList[] = [
        'judul_kaizen'  => $r['judul'] ?: '-',
        'nama_category' => $mainCat ?: '-',
        'nama_karyawan' => $name ?: '-',
        'nama_dept'     => $sec ?: '-',
        'total_score'   => $sc,
    ];
}

// ── RADAR kategori ──
$radarValues = array_map(fn($c) => $catCount[$c], $CAT_LABELS);

// ── AWARENESS per section (dari tabel headcount) ──
$secs = $db->query("SELECT section, total_karyawan FROM kaizen_section_headcount ORDER BY urutan DESC, section ASC")->fetchAll(PDO::FETCH_ASSOC);
$secLabels = $secValues = $secIkut = $secTotal = [];
foreach ($secs as $s) {
    $label = $s['section'];
    $ikut  = isset($secPeople[$label]) ? count($secPeople[$label]) : 0;
    $tot   = (int) $s['total_karyawan'];
    $secLabels[] = $label;
    $secIkut[]   = $ikut;
    $secTotal[]  = $tot;
    $secValues[] = $tot > 0 ? round($ikut / $tot * 100, 1) : 0;
}

// ── EMPLOYEE / TOP PERFORMANCE (urut skor desc) ──
arsort($empScore);
$empLabels = array_keys($empScore);
$empVals   = array_map(fn($n) => (float) $empScore[$n], $empLabels);
$empSubs   = array_map(fn($n) => (int) ($empSub[$n] ?? 0), $empLabels);

// ── KAIZEN LIST (urut skor desc) ──
usort($kaizenList, fn($a, $b) => $b['total_score'] <=> $a['total_score']);

echo json_encode([
    'radar' => ['labels' => $CAT_LABELS, 'values' => $radarValues],
    'dept'  => [
        'labels'         => $secLabels,
        'values'         => $secValues,
        'karyawan_ikut'  => $secIkut,
        'total_karyawan' => $secTotal,
    ],
    'employee' => [
        'labels' => $empLabels,
        'values' => $empVals,
    ],
    'top_performance' => [
        'labels'      => $empLabels,
        'values'      => $empVals,
        'submissions' => $empSubs,
    ],
    'kaizen_list' => $kaizenList,
]);
