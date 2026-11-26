<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
require_once '../config/db.php';

/*
 * Sumber data kaizen analytics — DIAMBIL DARI DB LOKAL (bukan lagi API eksternal).
 * Output JSON dijaga sama persis dengan API lama supaya frontend tak perlu diubah.
 * Data diisi lewat admin: import Excel (NIK, Nama, Dept, Category1-5, Date, Title, Score)
 * + tabel headcount per dept untuk Awareness Ratio.
 */

$db    = getDB();
$bulan = isset($_GET['bulan']) ? (int) $_GET['bulan'] : (int) date('n');
$tahun = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');

$W = "WHERE MONTH(tgl) = :b AND YEAR(tgl) = :y";
$P = [':b' => $bulan, ':y' => $tahun];

// ── RADAR: Category Tendency (jumlah kaizen per kategori, cek semua kolom cat) ──
$CATS = ['PRODUCTIVITY', 'COST DOWN', 'QUALITY', 'SAFETY', '3S3T'];
$radarValues = [];
$catStmt = $db->prepare("
    SELECT COUNT(*) FROM kaizen_submission $W AND (
        UPPER(TRIM(category1)) = :c OR UPPER(TRIM(category2)) = :c OR
        UPPER(TRIM(category3)) = :c OR UPPER(TRIM(category4)) = :c OR
        UPPER(TRIM(category5)) = :c)
");
foreach ($CATS as $c) {
    $catStmt->execute($P + [':c' => $c]);
    $radarValues[] = (int) $catStmt->fetchColumn();
}

// ── DEPT: Awareness Ratio (% = peserta / total karyawan per dept) ──
$depts = $db->query("SELECT dept, total_karyawan FROM kaizen_dept_headcount ORDER BY urutan, dept")->fetchAll();
$deptLabels = $deptValues = $deptIkut = $deptTotal = [];
$ikutStmt = $db->prepare("
    SELECT COUNT(DISTINCT COALESCE(NULLIF(TRIM(nik), ''), TRIM(nama)))
    FROM kaizen_submission $W AND UPPER(TRIM(dept)) = :d
");
foreach ($depts as $d) {
    $ikutStmt->execute($P + [':d' => strtoupper(trim($d['dept']))]);
    $ikut = (int) $ikutStmt->fetchColumn();
    $tot  = (int) $d['total_karyawan'];
    $deptLabels[] = $d['dept'];
    $deptIkut[]   = $ikut;
    $deptTotal[]  = $tot;
    $deptValues[] = $tot > 0 ? round($ikut / $tot * 100, 1) : 0;
}

// ── EMPLOYEE: total skor per karyawan (desc) ──
$empStmt = $db->prepare("
    SELECT TRIM(nama) AS nama, SUM(score) AS val
    FROM kaizen_submission $W AND TRIM(nama) <> ''
    GROUP BY TRIM(nama) ORDER BY val DESC, nama ASC
");
$empStmt->execute($P);
$empRows = $empStmt->fetchAll();

// ── TOP PERFORMANCE: total skor + jumlah submit per karyawan ──
$perfStmt = $db->prepare("
    SELECT TRIM(nama) AS nama, SUM(score) AS val, COUNT(*) AS sub
    FROM kaizen_submission $W AND TRIM(nama) <> ''
    GROUP BY TRIM(nama) ORDER BY val DESC, nama ASC
");
$perfStmt->execute($P);
$perfRows = $perfStmt->fetchAll();

// ── KAIZEN LIST: detail (kategori utama = cat pertama yang terisi) ──
$listStmt = $db->prepare("
    SELECT
        judul AS judul_kaizen,
        UPPER(TRIM(COALESCE(NULLIF(TRIM(category1), ''), NULLIF(TRIM(category2), ''),
              NULLIF(TRIM(category3), ''), NULLIF(TRIM(category4), ''), category5))) AS nama_category,
        TRIM(nama) AS nama_karyawan,
        TRIM(dept) AS nama_dept,
        score AS total_score
    FROM kaizen_submission $W
    ORDER BY score DESC, id ASC
");
$listStmt->execute($P);
$kaizenList = $listStmt->fetchAll();

echo json_encode([
    'radar' => ['labels' => $CATS, 'values' => $radarValues],
    'dept'  => [
        'labels'         => $deptLabels,
        'values'         => $deptValues,
        'karyawan_ikut'  => $deptIkut,
        'total_karyawan' => $deptTotal,
    ],
    'employee' => [
        'labels' => array_column($empRows, 'nama'),
        'values' => array_map(fn($r) => (float) $r['val'], $empRows),
    ],
    'top_performance' => [
        'labels'      => array_column($perfRows, 'nama'),
        'values'      => array_map(fn($r) => (float) $r['val'], $perfRows),
        'submissions' => array_map(fn($r) => (int) $r['sub'], $perfRows),
    ],
    'kaizen_list' => $kaizenList,
]);
