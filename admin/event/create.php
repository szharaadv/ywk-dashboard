<?php
session_start();
require_once '../config.php';
requireAdminLogin();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/event_type.php';
require_once __DIR__ . '/../../config/event_rank.php';

$db    = getDB();
ensureEventTypeTable($db);
$ranks = getEventRanks($db);
$error = '';

// Simpan pesan lalu muat ulang halaman ini (supaya refresh tidak menyimpan dua kali)
function backWithMessage(string $msg, bool $ok = true): void {
    $_SESSION['event_flash'] = ['msg' => $msg, 'ok' => $ok];
    header('Location: create.php');
    exit;
}

$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['action'] ?? 'event') : '';

// ===== SIMPAN PARTICIPANTS =====
if ($action === 'participants') {
    $tahun = (int) ($_POST['tahun'] ?? date('Y'));
    $stmt  = $db->prepare("
        INSERT INTO ywk_event_config (tahun, jenis_event, participants)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE participants = VALUES(participants)
    ");
    $stmt->execute([$tahun, 'YWKS', (int) ($_POST['participants_ywks'] ?? 0)]);
    $stmt->execute([$tahun, 'YGP',  (int) ($_POST['participants_ygp']  ?? 0)]);
    backWithMessage("✓ Participants for $tahun saved.");
}

// ===== TAMBAH / UPDATE TIPE =====
if ($action === 'type_save') {
    $id     = (int) ($_POST['id'] ?? 0);
    $kode   = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($_POST['kode'] ?? ''));
    $label  = trim($_POST['label'] ?? '');
    $urutan = (int) ($_POST['urutan'] ?? 0);

    if ($label === '' || ($id === 0 && $kode === '')) backWithMessage('Code and Label are required.', false);
    try {
        if ($id > 0) {
            // Kode dikunci supaya data event lama tetap valid
            $db->prepare("UPDATE ywk_event_type SET label=?, urutan=? WHERE id=?")->execute([$label, $urutan, $id]);
        } else {
            $db->prepare("INSERT INTO ywk_event_type (kode, label, urutan) VALUES (?,?,?)")->execute([$kode, $label, $urutan]);
        }
    } catch (PDOException $e) {
        backWithMessage(strpos($e->getMessage(), 'Duplicate') !== false
            ? "Code \"$kode\" already exists. Please use another code."
            : 'Failed to save: ' . $e->getMessage(), false);
    }
    backWithMessage("✓ Event type \"$label\" saved.");
}

// ===== HAPUS TIPE (hanya kalau tidak dipakai event) =====
if ($action === 'type_delete') {
    $stmt = $db->prepare("
        DELETE FROM ywk_event_type
        WHERE id = ? AND NOT EXISTS (SELECT 1 FROM ywk_event e WHERE e.jenis_event = ywk_event_type.kode)
    ");
    $stmt->execute([(int) ($_POST['id'] ?? 0)]);
    if ($stmt->rowCount()) backWithMessage('✓ Event type deleted.');
    backWithMessage('This event type cannot be deleted because it is still used by an event.', false);
}

// ===== SIMPAN EVENT =====
if ($action === 'event') {
    $tahun      = (int)  ($_POST['tahun']       ?? date('Y'));
    $judul      = trim(   $_POST['judul_materi'] ?? '');
    $peserta    = trim(   $_POST['peserta']      ?? '');
    $departemen = trim(   $_POST['departemen']   ?? '');
    [$peringkat, $rank_baru] = readEventRank($ranks, $_POST);
    $jenis_event = trim($_POST['jenis_event'] ?? 'YWKS');
    $deskripsi  = trim(   $_POST['deskripsi']    ?? '');
    $foto_name  = null;

    // Validasi
    if (!$judul)   $error = 'Material title is required.';
    if (!$peserta) $error = 'Participant name is required.';
    if ($rank_baru === null && !isset($ranks[$peringkat])) $error = 'Please select a rank.';

    // Upload foto
    if (!$error && isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
        $ext     = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png'];
        if (!in_array($ext, $allowed)) {
            $error = 'Photo must be a JPG or PNG file.';
        } elseif ($_FILES['foto']['size'] > 5 * 1024 * 1024) {
            $error = 'Photo must be 5MB or smaller.';
        } else {
            $foto_name = 'event_' . date('Ymd') . '_' . rand(1000, 9999) . '.' . $ext;
            $dest = __DIR__ . '/../../assets/img/' . $foto_name;
            if (!move_uploaded_file($_FILES['foto']['tmp_name'], $dest)) {
                $error     = 'Failed to save the photo. Check the permission of the assets/img/ folder.';
                $foto_name = null;
            }
        }
    }

    if (!$error && $rank_baru !== null) {
        try { $peringkat = saveNewEventRank($db, $rank_baru); }
        catch (Exception $e) { $error = 'Failed to save the new rank: ' . $e->getMessage(); }
    }

    if (!$error) {
        $stmt = $db->prepare("
            INSERT INTO ywk_event
                (tahun, jenis_event, judul_materi, peserta, departemen, peringkat, foto, deskripsi)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$tahun, $jenis_event, $judul, $peserta, $departemen, $peringkat, $foto_name, $deskripsi]);
        header('Location: index.php?created=1');
        exit;
    }
}

// ===== DATA TAMPILAN =====
$flash = $_SESSION['event_flash'] ?? null;
unset($_SESSION['event_flash']);

$event_types = $db->query("
    SELECT t.*, (SELECT COUNT(*) FROM ywk_event e WHERE e.jenis_event = t.kode) AS dipakai
    FROM ywk_event_type t ORDER BY t.urutan, t.id
")->fetchAll(PDO::FETCH_ASSOC);

$configs = [];
foreach ($db->query("SELECT tahun, jenis_event, participants FROM ywk_event_config ORDER BY tahun DESC") as $r) {
    $configs[(int) $r['tahun']][$r['jenis_event']] = (int) $r['participants'];
}
$this_year = (int) date('Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Events — Admin YWK</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', sans-serif; background: #f0f2f5; }

        .topbar {
            background: linear-gradient(135deg, #7B0000 0%, #D0021B 100%);
            padding: 12px 1.5rem;
            display: flex; align-items: center; gap: 12px;
        }
        .back-btn { font-size:12px; color:rgba(255,255,255,0.75); text-decoration:none; }
        .back-btn:hover { color:#fff; }
        .topbar-title { font-size:15px; font-weight:700; color:#fff; }

        .content { padding:1.25rem; }
        .layout { display:grid; grid-template-columns:minmax(0,3fr) minmax(0,2fr); gap:1rem; align-items:start; }
        .side { display:flex; flex-direction:column; gap:1rem; }
        @media (max-width:950px) { .layout { grid-template-columns:1fr; } }

        .card { background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:1.5rem; }

        .section-title {
            font-size:11px; font-weight:700; color:#6b7280;
            text-transform:uppercase; letter-spacing:0.05em;
            margin-bottom:1rem; padding-bottom:6px;
            border-bottom:1px solid #f0f0f0;
        }

        .form-label { font-size:12px; font-weight:600; color:#374151; margin-bottom:4px; display:block; }
        .required   { color:#D0021B; }

        .form-control {
            width:100%; padding:9px 12px; border:1px solid #e5e7eb;
            border-radius:8px; font-size:13px; margin-bottom:14px;
            outline:none; font-family:inherit; background:#fff;
        }
        .form-control:focus { border-color:#D0021B; }
        textarea.form-control { min-height:80px; resize:vertical; }

        .grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:14px; }

        .upload-zone {
            border:2px dashed #e5e7eb; border-radius:10px;
            padding:1.5rem; text-align:center; cursor:pointer;
            margin-bottom:14px; transition:border-color 0.15s;
        }
        .upload-zone:hover { border-color:#D0021B; }

        .preview-img {
            max-width:100%; max-height:180px; border-radius:8px;
            margin-top:10px; display:none; object-fit:cover;
        }

        .btn {
            background:#D0021B; color:#fff; border:none;
            border-radius:8px; padding:10px 24px;
            font-size:13px; font-weight:600; cursor:pointer;
        }
        .btn:hover { background:#7B0000; }

        .btn-cancel {
            background:#fff; color:#6b7280;
            border:1px solid #e5e7eb; border-radius:8px;
            padding:10px 20px; font-size:13px;
            text-decoration:none; display:inline-block;
        }
        .btn-cancel:hover { background:#f4f5f7; }

        .btn-sm {
            background:#fff; color:#374151; border:1px solid #e5e7eb;
            border-radius:8px; padding:7px 10px; font-size:12px; font-weight:600; cursor:pointer;
        }
        .btn-sm:hover { background:#f4f5f7; }
        .side .form-control { margin-bottom:0; padding:7px 10px; }
        .note { font-size:11px; color:#6b7280; line-height:1.5; margin-bottom:12px; }
        .row-year { display:grid; grid-template-columns:90px 1fr 1fr auto; gap:8px; align-items:end; }
        .row-type { display:grid; grid-template-columns:80px 1fr 60px 38px 38px; gap:8px; align-items:center; margin-bottom:8px; }
        .row-type form { display:contents; }
        .row-type.head { font-size:11px; font-weight:700; color:#6b7280; margin-bottom:4px; }
        .row-type.add  { margin-top:12px; padding-top:12px; border-top:1px solid #f0f0f0; grid-template-columns:80px 1fr 60px 84px; }
        .row-type.add .btn { padding:8px 0; }
        .kode { font-size:11px; font-weight:700; color:#D0021B; background:#FDECEA; border-radius:20px; padding:3px 8px; text-align:center; overflow:hidden; text-overflow:ellipsis; }
        .rekap { width:100%; border-collapse:collapse; font-size:12px; margin-top:12px; }
        .rekap th, .rekap td { padding:6px 8px; text-align:center; border-bottom:1px solid #f0f0f0; color:#374151; }
        .rekap th { font-size:11px; color:#6b7280; background:#f4f5f7; }

        .alert-success {
            background:#EAF3DE; color:#3B6D11;
            padding:10px 14px; border-radius:8px;
            font-size:13px; margin-bottom:1rem;
        }
        .alert-danger {
            background:#FDECEA; color:#7B0000;
            padding:10px 14px; border-radius:8px;
            font-size:13px; margin-bottom:1rem;
        }
    </style>
</head>
<body>

<div class="topbar">
    <a href="index.php" class="back-btn">← Back</a>
    <div class="topbar-title">Manage Events</div>
</div>

<div class="content">
    <?php if ($error): ?>
        <div class="alert-danger" style="margin-bottom:1rem;">⚠ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($flash): ?>
        <div class="alert-<?= $flash['ok'] ? 'success' : 'danger' ?>"><?= htmlspecialchars($flash['msg']) ?></div>
    <?php endif; ?>

    <div class="layout">
    <div class="card">
        <form method="POST" enctype="multipart/form-data" id="eventForm">
            <input type="hidden" name="action" value="event">

            <div class="section-title">Event Info</div>

            <div class="grid-2">
                <div>
                    <label class="form-label">
                        Year <span class="required">*</span>
                    </label>
                    <input type="number" name="tahun" class="form-control"
                        value="<?= date('Y') ?>"
                        min="2020" max="2035" required>
                </div>
                <div>
                    <label class="form-label">
                        Event Type <span class="required">*</span>
                    </label>
                    <select name="jenis_event" class="form-control" required>
                        <?php foreach ($event_types as $t): ?>
                        <option value="<?= htmlspecialchars($t['kode']) ?>"><?= htmlspecialchars($t['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?= eventRankField($ranks) ?>

            <label class="form-label">
                Material Title <span class="required">*</span>
            </label>
            <input type="text" name="judul_materi" class="form-control"
                   placeholder="Title of the competition material" required>

            <div class="grid-2">
                <div>
                    <label class="form-label">
                        Participant <span class="required">*</span>
                    </label>
                    <input type="text" name="peserta" class="form-control"
                           placeholder="Participant / team name" required>
                </div>
                <div>
                    <label class="form-label">Department</label>
                    <input type="text" name="departemen" class="form-control"
                           placeholder="Department name">
                </div>
            </div>

            <label class="form-label">Description</label>
            <textarea name="deskripsi" class="form-control"
                      placeholder="Brief description (optional)..."></textarea>

            <div class="section-title">Photo</div>

            <div class="upload-zone"
                 onclick="document.getElementById('fotoInput').click()">
                <div style="font-size:28px; margin-bottom:6px;">📷</div>
                <div style="font-size:13px; font-weight:600; color:#374151;">
                    Click to Upload Photo
                </div>
                <div style="font-size:11px; color:#6b7280; margin-top:4px;">
                    JPG, PNG (optional) — you can move &amp; zoom it after selecting
                </div>
                <input type="file" id="fotoInput" name="foto"
                       accept=".jpg,.jpeg,.png" style="display:none">
                <img id="fotoPreview" class="preview-img">
            </div>
            <button type="button" id="fotoAtur" class="btn-cancel" style="display:none; cursor:pointer; margin-bottom:14px;">✂ Adjust Photo</button>

            <div style="display:flex; gap:10px; justify-content:flex-end; margin-top:8px;">
                <a href="index.php" class="btn-cancel">Cancel</a>
                <button type="submit" class="btn">Save Event</button>
            </div>

        </form>
    </div>

    <div class="side">
        <!-- Participants -->
        <div class="card">
            <div class="section-title">Participants</div>
            <form method="POST" class="side-form">
                <input type="hidden" name="action" value="participants">
                <div class="row-year">
                    <div>
                        <label class="form-label">Year</label>
                        <input type="number" name="tahun" id="cfgTahun" class="form-control" value="<?= $this_year ?>" min="2020" max="2035" required>
                    </div>
                    <div>
                        <label class="form-label">YWKS</label>
                        <input type="number" name="participants_ywks" id="cfgYwks" class="form-control" value="<?= $configs[$this_year]['YWKS'] ?? 0 ?>" min="0" required>
                    </div>
                    <div>
                        <label class="form-label">YGP Internal</label>
                        <input type="number" name="participants_ygp" id="cfgYgp" class="form-control" value="<?= $configs[$this_year]['YGP'] ?? 0 ?>" min="0" required>
                    </div>
                    <button type="submit" class="btn" style="padding:9px 16px;">Save</button>
                </div>
            </form>
            <?php if ($configs): ?>
            <table class="rekap">
                <tr><th>Year</th><th>YWKS</th><th>YGP Internal</th></tr>
                <?php foreach ($configs as $y => $c): ?>
                <tr><td><b><?= $y ?></b></td><td><?= $c['YWKS'] ?? 0 ?></td><td><?= $c['YGP'] ?? 0 ?></td></tr>
                <?php endforeach; ?>
            </table>
            <?php endif; ?>
        </div>

        <!-- Event type -->
        <div class="card">
            <div class="section-title">Event Type</div>
            <div class="note">The dashboard only has panels for <b>YWKS</b> and <b>YGP</b>. Other types can still be selected and saved. Types used by an event cannot be deleted.</div>
            <div class="row-type head"><span>Code</span><span>Label</span><span>Order</span><span></span><span></span></div>
            <?php foreach ($event_types as $t): ?>
            <div class="row-type">
                <form method="POST" class="side-form">
                    <input type="hidden" name="action" value="type_save">
                    <input type="hidden" name="id" value="<?= $t['id'] ?>">
                    <span class="kode"><?= htmlspecialchars($t['kode']) ?></span>
                    <input type="text" name="label" class="form-control" value="<?= htmlspecialchars($t['label']) ?>" maxlength="60" required>
                    <input type="number" name="urutan" class="form-control" value="<?= (int) $t['urutan'] ?>" min="0">
                    <button type="submit" class="btn-sm" title="Save changes">💾</button>
                </form>
                <?php if ((int) $t['dipakai'] === 0): ?>
                <form method="POST" class="side-form" onsubmit="return confirm('Delete this event type?')">
                    <input type="hidden" name="action" value="type_delete">
                    <input type="hidden" name="id" value="<?= $t['id'] ?>">
                    <button type="submit" class="btn-sm" title="Delete">🗑</button>
                </form>
                <?php else: ?>
                <span title="Used by <?= (int) $t['dipakai'] ?> event(s)" style="text-align:center;">🔒</span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <form method="POST" class="side-form row-type add">
                <input type="hidden" name="action" value="type_save">
                <input type="text" name="kode" class="form-control" placeholder="SGA" maxlength="20" style="text-transform:uppercase;" required>
                <input type="text" name="label" class="form-control" placeholder="Small Group Activity" maxlength="60" required>
                <input type="number" name="urutan" class="form-control" value="<?= count($event_types) + 1 ?>" min="0">
                <button type="submit" class="btn">Add</button>
            </form>
        </div>
    </div>
    </div>
</div>

<script src="../../assets/js/photo-crop.js?v=<?= filemtime(__DIR__ . '/../../assets/js/photo-crop.js') ?>"></script>
<script>
// Isi participants sesuai tahun yang diketik
const CONFIGS = <?= json_encode((object) $configs) ?>;
document.getElementById('cfgTahun').addEventListener('input', e => {
    const c = CONFIGS[e.target.value] ?? {};
    document.getElementById('cfgYwks').value = c.YWKS ?? 0;
    document.getElementById('cfgYgp').value  = c.YGP ?? 0;
});

// Isian event yang belum disimpan tidak hilang saat menyimpan participants/tipe (kecuali foto)
const eventForm = document.getElementById('eventForm');
const DRAFT_KEY = 'ywk_event_draft';
document.querySelectorAll('.side-form').forEach(f => f.addEventListener('submit', e => {
    if (e.defaultPrevented) return;
    const draft = Object.fromEntries([...new FormData(eventForm)].filter(([k, v]) => k !== 'action' && typeof v === 'string'));
    sessionStorage.setItem(DRAFT_KEY, JSON.stringify(draft));
}));
const draft = JSON.parse(sessionStorage.getItem(DRAFT_KEY) || 'null');
sessionStorage.removeItem(DRAFT_KEY);
if (draft) {
    for (const [name, value] of Object.entries(draft)) {
        const el = eventForm.elements[name];
        if (el && (el.tagName !== 'SELECT' || [...el.options].some(o => o.value === value))) el.value = value;
    }
}

document.getElementById('rankSelect').dispatchEvent(new Event('change'));   // tampilkan kotak Others sesuai pilihan

setupPhotoCrop({
    input:    document.getElementById('fotoInput'),
    preview:  document.getElementById('fotoPreview'),
    button:   document.getElementById('fotoAtur'),
    existing: null,
});
</script>
</body>
</html>