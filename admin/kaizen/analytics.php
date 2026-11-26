<?php
session_start();
require_once '../config.php';
requireAdminLogin();
require_once __DIR__ . '/../../config/db.php';
$db = getDB();

$alert = ''; $alert_type = '';

// Parse tanggal fleksibel → Y-m-d atau null
function parseTgl(string $raw): ?string {
    $raw = trim($raw);
    if ($raw === '') return null;
    if (preg_match('#^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})#', $raw, $m)) {
        return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    }
    if (preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})#', $raw, $m)) {  // DD-MM-YYYY
        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }
    $ts = strtotime($raw);
    return $ts ? date('Y-m-d', $ts) : null;
}

// ===== IMPORT CSV =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import'])) {
    $mode = $_POST['mode'] ?? 'append';
    if (!isset($_FILES['csv']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) {
        $alert = '❌ File tidak valid atau tidak diupload.'; $alert_type = 'danger';
    } elseif (strtolower(pathinfo($_FILES['csv']['name'], PATHINFO_EXTENSION)) !== 'csv') {
        $alert = '❌ Format harus CSV. Simpan Excel sebagai CSV dulu.'; $alert_type = 'danger';
    } else {
        if ($mode === 'replace') $db->exec("DELETE FROM kaizen_submission");

        $handle = fopen($_FILES['csv']['tmp_name'], 'r');
        $header = fgetcsv($handle, 2000, ',');
        $delim  = ',';
        if ($header && count($header) === 1) { rewind($handle); fgetcsv($handle, 2000, ';'); $delim = ';'; }

        $stmt = $db->prepare("
            INSERT INTO kaizen_submission
                (nik, nama, dept, category1, category2, category3, category4, category5, tgl, judul, score)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)
        ");
        $saved = 0; $failed = 0; $first_error = '';
        while (($r = fgetcsv($handle, 2000, $delim)) !== false) {
            $nik   = trim($r[0] ?? '');
            $nama  = trim($r[1] ?? '');
            $judul = trim($r[9] ?? '');
            if ($nik === '' && $nama === '' && $judul === '') continue; // baris kosong
            $cv = fn($s) => ($s = trim($s ?? '')) !== '' ? $s : null;
            try {
                $stmt->execute([
                    $nik !== '' ? $nik : null,
                    $nama !== '' ? $nama : null,
                    $cv($r[2] ?? ''),
                    $cv($r[3] ?? ''), $cv($r[4] ?? ''), $cv($r[5] ?? ''), $cv($r[6] ?? ''), $cv($r[7] ?? ''),
                    parseTgl($r[8] ?? ''),
                    $judul !== '' ? $judul : null,
                    is_numeric(trim($r[10] ?? '')) ? (float) trim($r[10]) : null,
                ]);
                $saved++;
            } catch (Exception $e) {
                $failed++;
                if ($first_error === '') $first_error = $e->getMessage();
            }
        }
        fclose($handle);

        if ($saved === 0 && $failed === 0) {
            $alert = '⚠️ Tidak ada baris data di file.'; $alert_type = 'danger';
        } elseif ($failed > 0) {
            $alert = "⚠️ $saved baris masuk, $failed gagal" . ($first_error ? " — $first_error" : ''); $alert_type = 'danger';
        } else {
            $alert = "✓ $saved baris kaizen berhasil diimport" . ($mode === 'replace' ? ' (data lama dihapus)' : ' (ditambahkan)'); $alert_type = 'success';
        }
    }
}

// ===== SIMPAN HEADCOUNT =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_hc'])) {
    $hc = $_POST['hc'] ?? [];
    $u = $db->prepare("UPDATE kaizen_dept_headcount SET total_karyawan = ? WHERE dept = ?");
    $n = 0;
    foreach ($hc as $dept => $val) {
        $u->execute([(int) $val, $dept]);
        $n++;
    }
    $alert = "✓ Headcount $n departemen disimpan."; $alert_type = 'success';
}

// ===== HAPUS SEMUA =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_all'])) {
    $db->exec("DELETE FROM kaizen_submission");
    $alert = '✓ Semua data submission kaizen dihapus.'; $alert_type = 'success';
}

// ===== DATA UNTUK TAMPILAN =====
$total_sub = (int) $db->query("SELECT COUNT(*) FROM kaizen_submission")->fetchColumn();
$periods = $db->query("SELECT DISTINCT DATE_FORMAT(tgl,'%Y-%m') p FROM kaizen_submission WHERE tgl IS NOT NULL ORDER BY p DESC")->fetchAll(PDO::FETCH_COLUMN);
$headcounts = $db->query("SELECT dept, total_karyawan FROM kaizen_dept_headcount ORDER BY urutan, dept")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Kaizen Analytics — Admin YWK</title>
<style>
    * { box-sizing:border-box; margin:0; padding:0; }
    body { font-family:'Segoe UI',sans-serif; background:#f0f2f5; }
    .topbar { background:linear-gradient(135deg,#7B0000 0%,#D0021B 100%); padding:12px 1.5rem; display:flex; align-items:center; justify-content:space-between; }
    .topbar-left { display:flex; align-items:center; gap:12px; }
    .back-btn { font-size:12px; color:rgba(255,255,255,0.75); text-decoration:none; }
    .back-btn:hover { color:#fff; }
    .topbar-title { font-size:15px; font-weight:700; color:#fff; }
    .content { padding:1.25rem; display:flex; flex-direction:column; gap:1rem; max-width:1200px; }
    .card { background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:1.25rem; }
    .card-title { font-size:12px; font-weight:700; color:#6b7280; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:1rem; }
    .note { font-size:11px; color:#6b7280; margin-bottom:0.75rem; padding:7px 10px; background:#E8F1F5; border-left:3px solid #185FA5; border-radius:0 6px 6px 0; }
    .btn { background:#185FA5; color:#fff; border:none; border-radius:8px; padding:9px 22px; font-size:13px; font-weight:600; cursor:pointer; }
    .btn:hover { background:#1E3A5F; }
    .btn-ghost { background:#fff; color:#6b7280; border:1px solid #e5e7eb; border-radius:8px; padding:9px 18px; font-size:13px; text-decoration:none; display:inline-block; }
    .btn-ghost:hover { background:#f4f5f7; }
    .btn-danger { background:#fff; color:#D0021B; border:1px solid #D0021B; border-radius:8px; padding:7px 14px; font-size:12px; cursor:pointer; }
    .alert-success { background:#EAF3DE; color:#3B6D11; padding:10px 14px; border-radius:8px; font-size:13px; }
    .alert-danger  { background:#FCE4EC; color:#C2185B; padding:10px 14px; border-radius:8px; font-size:13px; }
    .hc-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; }
    .hc-row { display:flex; align-items:center; justify-content:space-between; gap:8px; font-size:12px; color:#374151; border:1px solid #eef0f3; border-radius:8px; padding:6px 10px; }
    .hc-row input { width:70px; padding:5px; font-size:12px; text-align:center; border:1px solid #e5e7eb; border-radius:6px; }
    .stat { display:inline-block; font-size:11px; font-weight:700; background:#FDECEA; color:#D0021B; padding:2px 10px; border-radius:20px; }
    label.radio { font-size:12px; color:#374151; margin-right:14px; cursor:pointer; }
    input[type=file] { font-size:12px; border:1px solid #e5e7eb; border-radius:8px; padding:7px; background:#fff; }
</style>
</head>
<body>
<div class="topbar">
    <div class="topbar-left">
        <a href="../index.php" class="back-btn">← Back</a>
        <div class="topbar-title">Kaizen Analytics — Input Data</div>
    </div>
    <div style="font-size:12px; color:rgba(255,255,255,0.75);"><?= $total_sub ?> submission</div>
</div>

<div class="content">
    <?php if ($alert): ?><div class="alert-<?= $alert_type ?>"><?= $alert ?></div><?php endif; ?>

    <!-- Import -->
    <div class="card">
        <div class="card-title">📤 Import Submission Kaizen (CSV)</div>
        <div class="note">
            Kolom: <strong>NIK, Nama, Dept, Category1-5, Date, Title, Score</strong>.
            Kategori valid: PRODUCTIVITY, COST DOWN, QUALITY, SAFETY, 3S3T (boleh lebih dari satu di Category1-5).
            Tanggal format <strong>YYYY-MM-DD</strong>. Simpan Excel sebagai CSV sebelum upload.
        </div>
        <form method="POST" enctype="multipart/form-data" style="display:flex; flex-wrap:wrap; align-items:center; gap:12px;">
            <input type="hidden" name="import" value="1">
            <input type="file" name="csv" accept=".csv" required>
            <span>
                <label class="radio"><input type="radio" name="mode" value="append" checked> Tambahkan</label>
                <label class="radio"><input type="radio" name="mode" value="replace"> Ganti semua</label>
            </span>
            <button type="submit" class="btn">⬆️ Import</button>
            <a href="analytics_template.php" class="btn-ghost">⬇️ Unduh Template</a>
        </form>
        <div style="margin-top:12px; font-size:12px; color:#6b7280;">
            Total tersimpan: <span class="stat"><?= $total_sub ?> baris</span>
            <?php if ($periods): ?> &nbsp;·&nbsp; Periode: <?= htmlspecialchars(implode(', ', array_slice($periods, 0, 8))) ?><?= count($periods) > 8 ? ' …' : '' ?><?php endif; ?>
            <?php if ($total_sub > 0): ?>
            <form method="POST" style="display:inline; margin-left:10px;" onsubmit="return confirm('Hapus SEMUA data submission kaizen? Tidak bisa dibatalkan.')">
                <input type="hidden" name="clear_all" value="1">
                <button class="btn-danger" type="submit">🗑 Hapus semua</button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Headcount -->
    <div class="card">
        <div class="card-title">👥 Total Karyawan per Dept (untuk Awareness Ratio %)</div>
        <div class="note">Awareness Ratio = peserta ÷ total karyawan per dept. Atur jumlah karyawan tiap departemen di sini.</div>
        <form method="POST">
            <input type="hidden" name="save_hc" value="1">
            <div class="hc-grid">
                <?php foreach ($headcounts as $h): ?>
                <div class="hc-row">
                    <span><?= htmlspecialchars($h['dept']) ?></span>
                    <input type="number" min="0" name="hc[<?= htmlspecialchars($h['dept']) ?>]" value="<?= (int)$h['total_karyawan'] ?>">
                </div>
                <?php endforeach; ?>
            </div>
            <div style="margin-top:14px;"><button type="submit" class="btn">💾 Simpan Headcount</button></div>
        </form>
    </div>
</div>
</body>
</html>
