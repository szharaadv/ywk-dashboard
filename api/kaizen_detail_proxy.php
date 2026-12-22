<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
require_once '../config/db.php';

/*
 * Detail peserta kaizen per SECTION — dari kaizen_sheet.
 * Parameter `dept` = nama section (mis. "CR3", "QC - PRODUCT"). bulan/tahun diabaikan (data kumulatif).
 */

$db      = getDB();
$section = isset($_GET['dept']) ? trim($_GET['dept']) : '';

// total headcount section
$hc = $db->prepare("SELECT total_karyawan FROM kaizen_section_headcount WHERE UPPER(TRIM(section)) = :s");
$hc->execute([':s' => strtoupper($section)]);
$total = (int) ($hc->fetchColumn() ?: 0);

// daftar karyawan + jumlah kaizen di section ini
$stmt = $db->prepare("
    SELECT TRIM(purposed) AS nama_karyawan, COUNT(*) AS total_kaizen
    FROM kaizen_sheet
    WHERE UPPER(TRIM(section)) = :s AND TRIM(COALESCE(purposed,'')) <> ''
    GROUP BY TRIM(purposed)
    ORDER BY total_kaizen DESC, nama_karyawan ASC
");
$stmt->execute([':s' => strtoupper($section)]);
$karyawan = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
