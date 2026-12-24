<?php
session_start();
require_once '../config.php';
requireAdminLogin();
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$mode = $_POST['mode'] ?? 'append';

if (!isset($_FILES['excel']) || $_FILES['excel']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'The file is invalid or was not uploaded']);
    exit;
}

$ext = strtolower(pathinfo($_FILES['excel']['name'], PATHINFO_EXTENSION));
if ($ext !== 'csv') {
    echo json_encode(['success' => false, 'message' => 'The file must be a CSV. Please save the Excel file as CSV first.']);
    exit;
}

// Baca CSV
$rows   = [];
$handle = fopen($_FILES['excel']['tmp_name'], 'r');

if (!$handle) {
    echo json_encode(['success' => false, 'message' => 'Failed to read the file']);
    exit;
}

// Skip header row
$header = fgetcsv($handle, 1000, ',');

// Coba deteksi delimiter — kadang Excel export pakai semicolon
if ($header && count($header) === 1) {
    rewind($handle);
    $header = fgetcsv($handle, 1000, ';');
    $delimiter = ';';
} else {
    $delimiter = ',';
}

while (($data = fgetcsv($handle, 1000, $delimiter)) !== false) {
    // Simpan baris jika kolom "IDE YANG DIUSULKAN" (index 3) terisi
    if (!empty(trim($data[3] ?? ''))) {
        $rows[] = $data;
    }
}
fclose($handle);

if (empty($rows)) {
    echo json_encode(['success' => false, 'message' => 'No valid data. Make sure the CSV format is correct and there is data below the header.']);
    exit;
}

$db = getDB();

// Replace: hapus semua data lama
if ($mode === 'replace') {
    $db->exec("DELETE FROM kaizen_sheet");
}

$stmt = $db->prepare("
    INSERT INTO kaizen_sheet (judul, category, section, purposed, no_ip, score, status)
    VALUES (?, ?, ?, ?, ?, ?, ?)
");

$inserted = 0;
$errors   = [];

// Kolom kategori (index → nama) yang diisi tanda "V"
$catCols = [
    4 => 'Productivity',
    5 => 'Cost Down',
    6 => 'Quality',
    7 => 'Safety',
    8 => '3S-3T',
];

foreach ($rows as $i => $row) {
    $no_ip    = trim($row[1] ?? '');   // NO IP
    $purposed = trim($row[2] ?? '');   // NAMA PEMBUAT (tampil sebagai "pic")
    $judul    = trim($row[3] ?? '');   // IDE YANG DIUSULKAN

    // Gabungkan kategori yang ditandai (V / v / ✓ / 1 / x) → "Cost Down, Quality"
    $cats = [];
    foreach ($catCols as $idx => $name) {
        $mark = strtolower(trim($row[$idx] ?? ''));
        if ($mark !== '' && $mark !== '0' && $mark !== '-') {
            $cats[] = $name;
        }
    }
    $category = implode(', ', $cats);

    $section  = trim($row[9] ?? '');    // DEPT
    $status   = trim($row[10] ?? '');   // Realisasi → status

    // Normalkan status ke 3 nilai baku (tahan typo mis. "Impelemented")
    $sl = strtolower(str_replace(' ', '', $status));
    if ($sl === '' || str_contains($sl, 'impl') || str_contains($sl, 'impel')) {
        $status = 'Implemented';
    } elseif (str_contains($sl, 'approv')) {
        $status = 'Approved';
    } elseif (str_contains($sl, 'open')) {
        $status = 'Open';
    }
    $score    = is_numeric(trim($row[11] ?? '')) ? (float) trim($row[11]) : null;

    if (empty($judul)) continue;

    try {
        $stmt->execute([$judul, $category, $section, $purposed, $no_ip, $score, $status]);
        $inserted++;
    } catch (Exception $e) {
        $errors[] = "Row " . ($i + 2) . ": " . $e->getMessage();
    }
}

echo json_encode([
    'success'  => true,
    'inserted' => $inserted,
    'errors'   => $errors,
    'message'  => "$inserted kaizen records saved"
        . ($mode === 'replace' ? ' (existing data deleted)' : ' (added)')
]);