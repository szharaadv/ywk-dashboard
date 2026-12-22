<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
require_once '../config/kaizen_api.php';

// Detail peserta kaizen per dept, kumulatif FY berjalan (sumber sama dengan kaizen_proxy.php)
$dept = strtoupper(trim($_GET['dept'] ?? ''));
$data = getKaizenAnalyticsFromRequest();
if ($data === null) {
    echo json_encode(['error' => 'Failed to fetch data']);
    exit;
}

$rekap = ['total_karyawan' => 0, 'karyawan_ikut' => 0, 'persentase' => 0];
foreach ($data['dept']['labels'] as $i => $label) {
    if (strtoupper(trim($label)) !== $dept) continue;
    $rekap = [
        'total_karyawan' => $data['dept']['total_karyawan'][$i],
        'karyawan_ikut'  => $data['dept']['karyawan_ikut'][$i],
        'persentase'     => $data['dept']['values'][$i],
    ];
}

$people = [];
foreach ($data['dept_people'] as $label => $names) {
    if (strtoupper(trim($label)) === $dept) $people = $names;
}
arsort($people);

echo json_encode([
    'rekap'    => $rekap,
    'karyawan' => array_map(
        fn($nama, $n) => ['nama_karyawan' => (string) $nama, 'total_kaizen' => $n],
        array_keys($people), $people
    ),
]);
