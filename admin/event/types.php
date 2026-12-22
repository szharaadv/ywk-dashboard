<?php
session_start();
require_once '../config.php';
requireAdminLogin();
require_once __DIR__ . '/../../config/db.php';
$db = getDB();

$alert = ''; $alert_type = '';

// ===== TAMBAH / UPDATE TIPE =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
    $id    = (int) ($_POST['id'] ?? 0);
    $kode  = strtoupper(trim($_POST['kode'] ?? ''));
    $label = trim($_POST['label'] ?? '');

    // kode: huruf/angka/strip saja, tanpa spasi
    $kode = preg_replace('/[^A-Z0-9\-]/', '', $kode);

    if ($kode === '' || $label === '') {
        $alert = '❌ Kode dan Label wajib diisi.'; $alert_type = 'danger';
    } else {
        try {
            if ($id > 0) {
                // update label & urutan saja (kode dikunci agar data event lama tetap valid)
                $db->prepare("UPDATE ywk_event_type SET label=?, urutan=? WHERE id=?")
                   ->execute([$label, (int)($_POST['urutan'] ?? 0), $id]);
                $alert = "✓ Tipe diperbarui."; $alert_type = 'success';
            } else {
                $db->prepare("INSERT INTO ywk_event_type (kode, label, urutan) VALUES (?,?,?)")
                   ->execute([$kode, $label, (int)($_POST['urutan'] ?? 0)]);
                $alert = "✓ Tipe \"$label\" ($kode) ditambahkan."; $alert_type = 'success';
            }
        } catch (PDOException $e) {
            $alert = (strpos($e->getMessage(), 'Duplicate') !== false)
                ? "❌ Kode \"$kode\" sudah ada. Pakai kode lain."
                : '❌ Gagal menyimpan: ' . $e->getMessage();
            $alert_type = 'danger';
        }
    }
}

// ===== HAPUS TIPE =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $id = (int) $_POST['delete_id'];
    $row = $db->prepare("SELECT kode, label FROM ywk_event_type WHERE id=?");
    $row->execute([$id]); $t = $row->fetch();
    if ($t) {
        $cnt = $db->prepare("SELECT COUNT(*) FROM ywk_event WHERE jenis_event = ?");
        $cnt->execute([$t['kode']]);
        $used = (int) $cnt->fetchColumn();
        if ($used > 0) {
            $alert = "❌ Tidak bisa hapus \"{$t['label']}\" — masih dipakai $used event. Pindahkan/hapus event-nya dulu.";
            $alert_type = 'danger';
        } else {
            $db->prepare("DELETE FROM ywk_event_type WHERE id=?")->execute([$id]);
            $alert = "✓ Tipe \"{$t['label']}\" dihapus."; $alert_type = 'success';
        }
    }
}

// ===== DATA =====
$types = $db->query("
    SELECT t.*,
           (SELECT COUNT(*) FROM ywk_event e WHERE e.jenis_event = t.kode) AS dipakai
    FROM ywk_event_type t
    ORDER BY t.urutan, t.id
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Event Type — Admin YWK</title>
<style>
    * { box-sizing:border-box; margin:0; padding:0; }
    body { font-family:'Segoe UI',sans-serif; background:#f0f2f5; }
    .topbar { background:linear-gradient(135deg,#7B0000 0%,#D0021B 100%); padding:12px 1.5rem; display:flex; align-items:center; justify-content:space-between; }
    .topbar-left { display:flex; align-items:center; gap:12px; }
    .back-btn { font-size:12px; color:rgba(255,255,255,0.75); text-decoration:none; }
    .back-btn:hover { color:#fff; }
    .topbar-title { font-size:15px; font-weight:700; color:#fff; }
    .content { padding:1.25rem; display:flex; flex-direction:column; gap:1rem; max-width:860px; }
    .card { background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:1.25rem; }
    .card-title { font-size:12px; font-weight:700; color:#6b7280; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:1rem; }
    .note { font-size:11px; color:#6b7280; margin-bottom:0.9rem; padding:7px 10px; background:#E8F1F5; border-left:3px solid #185FA5; border-radius:0 6px 6px 0; line-height:1.5; }
    .form-label { display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:4px; }
    .form-control { width:100%; padding:8px 10px; font-size:13px; border:1px solid #e5e7eb; border-radius:8px; outline:none; }
    .form-control:focus { border-color:#185FA5; }
    .btn { background:#185FA5; color:#fff; border:none; border-radius:8px; padding:9px 22px; font-size:13px; font-weight:600; cursor:pointer; }
    .btn:hover { background:#1E3A5F; }
    .btn-sm { font-size:11px; padding:5px 11px; border-radius:6px; cursor:pointer; border:1px solid #e5e7eb; background:#fff; text-decoration:none; color:#374151; font-weight:600; }
    .btn-danger { color:#D0021B; border-color:#f3c6cd; background:#fff; }
    .btn-danger:hover { background:#FDECEA; }
    .alert-success { background:#EAF3DE; color:#3B6D11; padding:10px 14px; border-radius:8px; font-size:13px; }
    .alert-danger  { background:#FCE4EC; color:#C2185B; padding:10px 14px; border-radius:8px; font-size:13px; }
    table { width:100%; border-collapse:collapse; }
    th { text-align:left; font-size:11px; color:#6b7280; text-transform:uppercase; letter-spacing:.04em; padding:8px 10px; border-bottom:2px solid #eef0f3; }
    td { font-size:13px; color:#374151; padding:9px 10px; border-bottom:1px solid #f0f0f0; vertical-align:middle; }
    .kode-badge { display:inline-block; font-size:11px; font-weight:700; background:#FDECEA; color:#D0021B; padding:2px 9px; border-radius:20px; }
    .used-badge { font-size:11px; color:#6b7280; }
    .row-actions { display:flex; gap:6px; justify-content:flex-end; }
    .grid-form { display:grid; grid-template-columns:140px 1fr 90px auto; gap:10px; align-items:end; }
    @media (max-width:640px){ .grid-form{ grid-template-columns:1fr 1fr; } }
</style>
</head>
<body>
<div class="topbar">
    <div class="topbar-left">
        <a href="index.php" class="back-btn">← Back</a>
        <div class="topbar-title">Kelola Event Type</div>
    </div>
</div>

<div class="content">
    <?php if ($alert): ?><div class="alert-<?= $alert_type ?>"><?= $alert ?></div><?php endif; ?>

    <!-- Tambah -->
    <div class="card">
        <div class="card-title">➕ Tambah Event Type</div>
        <div class="note">
            <strong>Kode</strong> = nilai tersimpan di data event (huruf/angka tanpa spasi, mis. <code>YWKS</code>, <code>SGA</code>).
            <strong>Label</strong> = teks yang tampil di dropdown (mis. <code>Small Group Activity</code>).<br>
            Catatan: dashboard TV & galeri Event Detail tetap fokus menampilkan <strong>YWKS</strong> dan <strong>YGP</strong>. Tipe baru akan tersimpan & bisa dipilih, tapi belum punya panel khusus di layar TV.
        </div>
        <form method="POST">
            <input type="hidden" name="save" value="1">
            <div class="grid-form">
                <div>
                    <label class="form-label">Kode *</label>
                    <input type="text" name="kode" class="form-control" placeholder="SGA" required
                           style="text-transform:uppercase;" maxlength="20">
                </div>
                <div>
                    <label class="form-label">Label *</label>
                    <input type="text" name="label" class="form-control" placeholder="Small Group Activity" required maxlength="60">
                </div>
                <div>
                    <label class="form-label">Urutan</label>
                    <input type="number" name="urutan" class="form-control" value="<?= count($types) + 1 ?>" min="0">
                </div>
                <div><button type="submit" class="btn">Simpan</button></div>
            </div>
        </form>
    </div>

    <!-- Daftar -->
    <div class="card">
        <div class="card-title">📋 Daftar Event Type (<?= count($types) ?>)</div>
        <table>
            <thead>
                <tr><th style="width:120px;">Kode</th><th>Label</th><th style="width:70px;text-align:center;">Urutan</th><th style="width:90px;">Dipakai</th><th style="width:150px;"></th></tr>
            </thead>
            <tbody>
                <?php foreach ($types as $t): ?>
                <tr>
                    <td><span class="kode-badge"><?= htmlspecialchars($t['kode']) ?></span></td>
                    <td>
                        <form method="POST" style="display:flex;gap:8px;align-items:center;">
                            <input type="hidden" name="save" value="1">
                            <input type="hidden" name="id" value="<?= $t['id'] ?>">
                            <input type="text" name="label" value="<?= htmlspecialchars($t['label']) ?>" class="form-control" style="padding:5px 8px;" maxlength="60">
                            <input type="number" name="urutan" value="<?= (int)$t['urutan'] ?>" class="form-control" style="width:60px;padding:5px;text-align:center;" min="0">
                            <button type="submit" class="btn-sm" title="Simpan perubahan label/urutan">💾</button>
                        </form>
                    </td>
                    <td style="text-align:center;color:#9ca3af;"><?= (int)$t['urutan'] ?></td>
                    <td><span class="used-badge"><?= (int)$t['dipakai'] ?> event</span></td>
                    <td>
                        <div class="row-actions">
                            <?php if ((int)$t['dipakai'] === 0): ?>
                            <form method="POST" onsubmit="return confirm('Hapus event type \'<?= htmlspecialchars($t['label'], ENT_QUOTES) ?>\'?')">
                                <input type="hidden" name="delete_id" value="<?= $t['id'] ?>">
                                <button type="submit" class="btn-sm btn-danger">🗑 Hapus</button>
                            </form>
                            <?php else: ?>
                            <span style="font-size:11px;color:#c0c4cc;" title="Masih dipakai event, tidak bisa dihapus">🔒 Terpakai</span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>
