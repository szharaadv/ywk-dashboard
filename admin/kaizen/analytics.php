<?php
session_start();
require_once '../config.php';
requireAdminLogin();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/kaizen_headcount.php';
$db = getDB();
ensureKaizenHeadcountTable($db);

$alert = ''; $alert_type = '';

// ===== SYNC SECTION dari kaizen_sheet (tambahkan section baru) =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sync'])) {
    $ins = $db->exec("
        INSERT INTO kaizen_section_headcount (section, total_karyawan, urutan)
        SELECT TRIM(section), COUNT(DISTINCT TRIM(purposed)), COUNT(*)
        FROM kaizen_sheet
        WHERE TRIM(COALESCE(section,'')) <> ''
          AND TRIM(section) NOT IN (SELECT section FROM kaizen_section_headcount)
        GROUP BY TRIM(section)
    ");
    $alert = $ins > 0 ? "✓ $ins new section(s) added (default headcount = number of participants, please adjust)." : '✓ No new sections. All are already registered.';
    $alert_type = 'success';
}

// ===== SIMPAN HEADCOUNT =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_hc'])) {
    $hc = $_POST['hc'] ?? [];
    $u = $db->prepare("UPDATE kaizen_section_headcount SET total_karyawan = ? WHERE section = ?");
    $n = 0;
    foreach ($hc as $section => $val) { $u->execute([(int) $val, $section]); $n++; }
    $alert = "✓ Headcount saved for $n sections."; $alert_type = 'success';
}

// ===== DATA TAMPILAN =====
$total_kaizen = (int) $db->query("SELECT COUNT(*) FROM kaizen_sheet")->fetchColumn();
$headcounts   = $db->query("SELECT section, total_karyawan FROM kaizen_section_headcount ORDER BY urutan DESC, section ASC")->fetchAll(PDO::FETCH_ASSOC);
// peserta unik per section (untuk preview ratio)
$peserta = [];
foreach ($db->query("SELECT TRIM(section) s, COUNT(DISTINCT TRIM(purposed)) p FROM kaizen_sheet GROUP BY TRIM(section)") as $r) {
    $peserta[$r['s']] = (int) $r['p'];
}
?>
<!DOCTYPE html>
<html lang="en">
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
    .content { padding:1.25rem; display:flex; flex-direction:column; gap:1rem; max-width:1100px; }
    .card { background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:1.25rem; }
    .card-title { font-size:12px; font-weight:700; color:#6b7280; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:1rem; }
    .note { font-size:11px; color:#6b7280; margin-bottom:0.75rem; padding:7px 10px; background:#E8F1F5; border-left:3px solid #185FA5; border-radius:0 6px 6px 0; line-height:1.5; }
    .btn { background:#185FA5; color:#fff; border:none; border-radius:8px; padding:9px 22px; font-size:13px; font-weight:600; cursor:pointer; }
    .btn:hover { background:#1E3A5F; }
    .btn-ghost { background:#fff; color:#374151; border:1px solid #e5e7eb; border-radius:8px; padding:9px 18px; font-size:13px; font-weight:600; cursor:pointer; }
    .btn-ghost:hover { background:#f4f5f7; }
    .alert-success { background:#EAF3DE; color:#3B6D11; padding:10px 14px; border-radius:8px; font-size:13px; }
    .alert-danger  { background:#FCE4EC; color:#C2185B; padding:10px 14px; border-radius:8px; font-size:13px; }
    .hc-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; }
    .hc-row { display:flex; align-items:center; justify-content:space-between; gap:8px; font-size:12px; color:#374151; border:1px solid #eef0f3; border-radius:8px; padding:6px 10px; }
    .hc-row .sec { font-weight:600; }
    .hc-row .ikut { font-size:10px; color:#9ca3af; }
    .hc-row input { width:62px; padding:5px; font-size:12px; text-align:center; border:1px solid #e5e7eb; border-radius:6px; }
    .stat { display:inline-block; font-size:11px; font-weight:700; background:#FDECEA; color:#D0021B; padding:2px 10px; border-radius:20px; }
</style>
</head>
<body>
<div class="topbar">
    <div class="topbar-left">
        <a href="../index.php" class="back-btn">← Back</a>
        <div class="topbar-title">Kaizen Analytics — Headcount per Section</div>
    </div>
    <div style="font-size:12px; color:rgba(255,255,255,0.75);"><?= $total_kaizen ?> kaizen</div>
</div>

<div class="content">
    <?php if ($alert): ?><div class="alert-<?= $alert_type ?>"><?= $alert ?></div><?php endif; ?>

    <div class="card">
        <div class="card-title">ℹ️ Analytics Data Source</div>
        <div class="note">
            The Kaizen Analytics charts (Category Tendency, Awareness Ratio, Top Performance) are taken from
            <strong>kaizen-dashboard.yadin.com</strong>, including the number of employees per dept.
            To add or change data, enter it on that website.<br>
            <strong>The numbers on this page are no longer used by the charts.</strong> The kaizen list on the dashboard still comes from the menu
            <a href="index.php" style="color:#185FA5; font-weight:600;">Kaizen Sheet</a>.
        </div>
        <form method="POST">
            <input type="hidden" name="sync" value="1">
            <button type="submit" class="btn-ghost">🔄 Sync sections from Kaizen Sheet</button>
        </form>
    </div>

    <div class="card">
        <div class="card-title">👥 Total Employees per Section (Awareness Ratio)</div>
        <div class="note">Small grey number = current number of unique kaizen participants. Enter the actual total employees of each section.</div>
        <form method="POST">
            <input type="hidden" name="save_hc" value="1">
            <div class="hc-grid">
                <?php foreach ($headcounts as $h): $sec = $h['section']; ?>
                <div class="hc-row">
                    <span class="sec"><?= htmlspecialchars($sec) ?>
                        <span class="ikut">· <?= $peserta[$sec] ?? 0 ?> participants</span>
                    </span>
                    <input type="number" min="0" name="hc[<?= htmlspecialchars($sec) ?>]" value="<?= (int)$h['total_karyawan'] ?>">
                </div>
                <?php endforeach; ?>
            </div>
            <div style="margin-top:14px;"><button type="submit" class="btn">💾 Save Headcount</button></div>
        </form>
    </div>
</div>
</body>
</html>
