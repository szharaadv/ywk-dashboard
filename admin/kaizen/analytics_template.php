<?php
session_start();
require_once '../config.php';
requireAdminLogin();

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="kaizen_analytics_template.csv"');
header('Cache-Control: max-age=0');
echo "\xEF\xBB\xBF"; // BOM utk Excel

$out = fopen('php://output', 'w');

// Header — Nama & Dept ditambahkan setelah NIK
fputcsv($out, ['NIK', 'Nama', 'Dept', 'Category1', 'Category2', 'Category3', 'Category4', 'Category5', 'Date', 'Title', 'Score']);

// Contoh — kategori valid: PRODUCTIVITY, COST DOWN, QUALITY, SAFETY, 3S3T
fputcsv($out, ['2007016', 'Suranto', 'QUALITY CONTROL', 'PRODUCTIVITY', '', '', '', '', '2026-07-26', 'Alat Bantu Kerja (Modifikasi Alat Tap)', '8']);
fputcsv($out, ['2004039', 'Angga Hardiansyah', 'QUALITY CONTROL', 'PRODUCTIVITY', 'QUALITY', '', '', '', '2026-07-26', 'Alat Bantu Kerja (Air Sabun)', '7']);
fputcsv($out, ['2008005', 'Rico Januari', 'CONROD', '3S3T', '', '', '', '', '2026-07-26', 'Tempat No Ketrik Sbango', '5']);

for ($i = 0; $i < 15; $i++) {
    fputcsv($out, array_fill(0, 11, ''));
}
fclose($out);
exit;
