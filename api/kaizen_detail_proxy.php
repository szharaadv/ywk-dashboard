<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
require_once '../config/db.php';

/* Detail karyawan per departemen — dari DB lokal (output sama spt API lama). */

$db    = getDB();
$dept  = isset($_GET['dept'])  ? trim($_GET['dept']) : '';
$bulan = isset($_GET['bulan']) ? (int) $_GET['bulan'] : (int) date('n');
$tahun = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');

$P = [':b' => $bulan, ':y' => $tahun, ':d' => strtoupper($dept)];

// total karyawan dept (headcount)
$hc = $db->prepare("SELECT total_karyawan FROM kaizen_dept_headcount WHERE UPPER(TRIM(dept)) = :d");
$hc->execute([':d' => strtoupper($dept)]);
$total = (int) ($hc->fetchColumn() ?: 0);

// peserta (distinct) + daftar karyawan + jumlah kaizen
$stmt = $db->prepare("
    SELECT TRIM(nama) AS nama_karyawan, COUNT(*) AS total_kaizen
    FROM kaizen_submission
    WHERE MONTH(tgl) = :b AND YEAR(tgl) = :y AND UPPER(TRIM(dept)) = :d AND TRIM(nama) <> ''
    GROUP BY TRIM(nama)
    ORDER BY total_kaizen DESC, nama_karyawan ASC
");
$stmt->execute($P);
$karyawan = $stmt->fetchAll();

$ikut = count($karyawan);
$pct  = $total > 0 ? round($ikut / $total * 100, 1) : 0;

echo json_encode([
    'rekap' => [
        'total_karyawan' => $total,
        'karyawan_ikut'  => $ikut,
        'persentase'     => $pct,
    ],
    'karyawan' => array_map(fn($r) => [
        'nama_karyawan' => $r['nama_karyawan'],
        'total_kaizen'  => (int) $r['total_kaizen'],
    ], $karyawan),
]);
