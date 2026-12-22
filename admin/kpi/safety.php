<?php
session_start();
require_once '../config.php';
requireAdminLogin();
require_once __DIR__ . '/../../config/db.php';
$db = getDB();

// Kolom tanggal kejadian: ditambahkan otomatis sekali kalau belum ada
if (!$db->query("SHOW COLUMNS FROM kpi_safety LIKE 'accident_date'")->fetch()) {
    $db->exec("ALTER TABLE kpi_safety ADD COLUMN accident_date DATE NULL DEFAULT NULL AFTER severity");
}

$sections = ['MS1', 'MS2', 'Conrod', 'HDE'];
$months   = ['Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec','Jan','Feb','Mar'];
$fy_list  = ['fy2025' => 2025, 'fy2026' => 2026, 'fy2027' => 2027];

function fyToPeriodes(string $fy): array {
    $year = (int) str_replace('fy', '', $fy);
    $periodes = [];
    for ($m = 4; $m <= 12; $m++) {
        $periodes[] = sprintf('%d-%02d-01', $year, $m);
    }
    for ($m = 1; $m <= 3; $m++) {
        $periodes[] = sprintf('%d-%02d-01', $year + 1, $m);
    }
    return $periodes;
}

$alert = '';
$alert_type = '';

// ===== DEBUG LOG START =====
error_log("\n" . str_repeat("=", 60));
error_log("SAFETY.PHP - " . date('Y-m-d H:i:s'));
error_log("REQUEST: " . $_SERVER['REQUEST_METHOD']);
error_log("POST keys: " . implode(', ', array_keys($_POST ?? [])));

// ===== HANDLE SAVE =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
    error_log(">>> SAVE TRIGGERED");
    
    $fy      = $_POST['fy']      ?? 'fy2026';
    $section = $_POST['section'] ?? 'MS1';
    $periodes = fyToPeriodes($fy);

    error_log("FY: $fy | Section: $section");

    $saved = 0;
    $failed = 0;
    $error_details = [];
    
    try {
        $stmt = $db->prepare("
            INSERT INTO kpi_safety (periode, section, ltifr, tifr, severity, accident_date)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                ltifr    = VALUES(ltifr),
                tifr     = VALUES(tifr),
                severity = VALUES(severity),
                accident_date = VALUES(accident_date)
        ");
        error_log("Prepared statement OK");
    } catch (Exception $e) {
        error_log("❌ PREPARE ERROR: " . $e->getMessage());
        $alert = "❌ Database error: " . $e->getMessage();
        $alert_type = 'danger';
        goto skip_save;
    }

    foreach ($periodes as $i => $periode) {
        $ltifr   = $_POST['ltifr'][$i]   ?? '';
        $tifr    = $_POST['tifr'][$i]    ?? '';
        $severity = $_POST['severity'][$i] ?? '';

        error_log("  Index $i - Periode: $periode");

        if ($ltifr === '' && $tifr === '' && $severity === '') {
            error_log("    → Skipped (all empty)");
            continue;
        }

        try {
            $ltifrVal   = $ltifr   !== '' ? (float)$ltifr   : null;
            $tifrVal    = $tifr    !== '' ? (float)$tifr    : null;
            $severityVal = $severity !== '' ? (int)$severity : null;

            // Tanggal hanya disimpan kalau ada case, dan harus di bulan yang sama
            $dateVal = null;
            if ((float)$ltifrVal + (float)$tifrVal + (int)$severityVal > 0) {
                $dateVal = trim($_POST['accident_date'][$i] ?? '') ?: null;
                if ($dateVal !== null) {
                    $dt = DateTime::createFromFormat('!Y-m-d', $dateVal);
                    if (!$dt || $dt->format('Y-m-d') !== $dateVal
                        || substr($dateVal, 0, 7) !== substr($periode, 0, 7)
                        || $dt > new DateTime('today')) {
                        throw new Exception('tanggal kejadian harus di bulan ' . date('M Y', strtotime($periode)) . ' dan tidak boleh lewat hari ini');
                    }
                }
            }

            error_log("    → Values: ltifr=$ltifrVal, tifr=$tifrVal, severity=$severityVal");

            $stmt->execute([
                $periode,
                $section,
                $ltifrVal,
                $tifrVal,
                $severityVal,
                $dateVal,
            ]);
            $saved++;
            error_log("    ✓ Success (total: $saved)");
            
        } catch (PDOException $e) {
            $failed++;
            $error_msg = "Periode $periode: " . $e->getMessage();
            error_log("    ✗ PDOException: $error_msg");
            $error_details[] = $error_msg;
        } catch (Exception $e) {
            $failed++;
            $error_msg = "Periode $periode: " . $e->getMessage();
            error_log("    ✗ Exception: $error_msg");
            $error_details[] = $error_msg;
        }
    }

    if ($failed > 0) {
        $alert = "⚠️ $saved data berhasil, $failed data gagal<br>" . htmlspecialchars(implode(' | ', $error_details));
        $alert_type = 'danger';
    } else {
        $alert = "✓ $saved data berhasil disimpan untuk $section - " . strtoupper($fy);
        $alert_type = 'success';
    }
    
    error_log("<<< SAVE END - Saved: $saved | Failed: $failed");
}

skip_save:
error_log("=== SAFETY.PHP END ===\n");

// ===== HANDLE DELETE =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_periode'])) {
    error_log(">>> DELETE TRIGGERED");
    $periode = $_POST['delete_periode'];
    $section = $_POST['delete_section'];
    
    try {
        $db->prepare("DELETE FROM kpi_safety WHERE periode = ? AND section = ?")
           ->execute([$periode, $section]);
        error_log("✓ Deleted periode=$periode, section=$section");
        $alert      = '✓ Data berhasil dihapus.';
        $alert_type = 'success';
    } catch (Exception $e) {
        error_log("❌ DELETE ERROR: " . $e->getMessage());
        $alert = "❌ Delete error: " . $e->getMessage();
        $alert_type = 'danger';
    }
}

// ===== LOAD EXISTING DATA =====
$view_fy      = $_GET['fy']      ?? 'fy2026';
$view_section = $_GET['section'] ?? 'MS1';
$periodes_view = fyToPeriodes($view_fy);

$existing = [];
try {
    $stmt2 = $db->prepare("
        SELECT DATE_FORMAT(periode,'%Y-%m-%d') AS p, ltifr, tifr, severity, accident_date
        FROM kpi_safety
        WHERE section = ? AND periode IN (" . implode(',', array_fill(0, 12, '?')) . ")
        ORDER BY periode ASC
    ");
    $stmt2->execute(array_merge([$view_section], $periodes_view));
    foreach ($stmt2->fetchAll() as $row) {
        $existing[$row['p']] = $row;
    }
    error_log("Loaded " . count($existing) . " existing records");
} catch (Exception $e) {
    error_log("❌ Load data error: " . $e->getMessage());
}

$filled = 0;
foreach ($periodes_view as $p) {
    if (isset($existing[$p]) && $existing[$p]['ltifr'] !== null) $filled++;
}
$pct_filled = round($filled / 12 * 100);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Safety KPI Input — Admin YWK</title>
    <style>
        * { box-sizing:border-box; margin:0; padding:0; }
        body { font-family:'Segoe UI',sans-serif; background:#f0f2f5; }

        .topbar {
            background: linear-gradient(135deg, #7B0000 0%, #D0021B 100%);
            padding: 12px 1.5rem;
            display: flex; align-items: center; justify-content: space-between;
        }
        .topbar-left { display:flex; align-items:center; gap:12px; }
        .back-btn { font-size:12px; color:rgba(255,255,255,0.75); text-decoration:none; }
        .back-btn:hover { color:#fff; }
        .topbar-title { font-size:15px; font-weight:700; color:#fff; }

        .content { padding:1.25rem; display:flex; flex-direction:column; gap:1rem; max-width:1400px; }

        .card { background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:1.25rem; }
        .card-title {
            font-size:11px; font-weight:700; color:#6b7280;
            text-transform:uppercase; letter-spacing:0.05em; margin-bottom:1rem;
        }

        .section-tabs, .fy-tabs { display:flex; gap:4px; margin-bottom:1rem; flex-wrap:wrap; }
        .section-tab {
            padding:6px 14px; font-size:11px; font-weight:700;
            border:1.5px solid #e5e7eb; border-radius:20px;
            background:#fff; color:#6b7280; cursor:pointer; text-decoration:none;
            transition:all 0.15s;
        }
        .section-tab:hover { border-color:#D0021B; color:#D0021B; }
        .section-tab.active { background:#D0021B; border-color:#D0021B; color:#fff; }
        .fy-tab {
            padding:5px 12px; font-size:11px; font-weight:700;
            border:1.5px solid #e5e7eb; border-radius:20px;
            background:#fff; color:#6b7280; cursor:pointer; text-decoration:none;
            transition:all 0.15s;
        }
        .fy-tab:hover { border-color:#185FA5; color:#185FA5; }
        .fy-tab.active { background:#185FA5; border-color:#185FA5; color:#fff; }

        .input-table { width:100%; border-collapse:collapse; font-size:12px; }
        .input-table th {
            padding:8px 10px; background:#f4f5f7; text-align:center;
            font-size:10px; font-weight:700; color:#6b7280;
            text-transform:uppercase; letter-spacing:0.04em;
        }
        .input-table th:first-child { text-align:left; min-width:100px; }
        .input-table td { padding:6px 8px; border-bottom:1px solid #f0f0f0; text-align:center; }
        .input-table td:first-child { text-align:left; font-weight:600; color:#374151; }

        .num-input {
            width:75px; padding:4px 4px; font-size:10px; text-align:center;
            border:1px solid #e5e7eb; border-radius:6px; outline:none;
            transition:border-color 0.15s;
        }
        .num-input:focus { border-color:#D0021B; }
        .num-input.has-value { background:#EAF3DE; border-color:#3B6D11; }

        .date-input { width:118px; }
        .date-input:disabled { background:#f4f5f7; color:#c4c8ce; }

        .btn-save {
            background:#D0021B; color:#fff; border:none; border-radius:8px;
            padding:10px 28px; font-size:13px; font-weight:600; cursor:pointer;
            margin-top:1rem;
        }
        .btn-save:hover { background:#7B0000; }
        .btn-cancel {
            background:#fff; color:#6b7280; border:1px solid #e5e7eb;
            border-radius:8px; padding:10px 20px; font-size:13px;
            text-decoration:none; display:inline-block; margin-top:1rem; margin-left:8px;
        }
        .btn-cancel:hover { background:#f4f5f7; }

        .data-table { width:100%; border-collapse:collapse; font-size:12px; }
        .data-table th {
            padding:8px 10px; background:#f4f5f7; text-align:left;
            font-size:10px; font-weight:700; color:#6b7280;
            text-transform:uppercase; letter-spacing:0.04em;
        }
        .data-table td { padding:8px 10px; border-bottom:1px solid #f0f0f0; color:#374151; }
        .data-table tr:last-child td { border-bottom:none; }
        .data-table tr:hover td { background:#fafafa; }

        .btn-del {
            background:#fff; color:#D0021B; border:1px solid #D0021B;
            border-radius:6px; font-size:10px; padding:2px 8px; cursor:pointer;
        }
        .btn-del:hover { background:#FDECEA; }

        .alert-success { background:#EAF3DE; color:#3B6D11; padding:10px 14px; border-radius:8px; font-size:13px; }
        .alert-danger  { background:#FDECEA; color:#7B0000; padding:10px 14px; border-radius:8px; font-size:13px; }

        .progress-bar-wrap { background:#f0f0f0; border-radius:4px; height:6px; margin-top:4px; }
        .progress-bar-fill { height:100%; border-radius:4px; background:#D0021B; transition:width 0.3s ease; }
        .progress-label { font-size:10px; color:#6b7280; margin-top:3px; }

        .unit-note {
            font-size:11px; color:#6b7280; margin-bottom:0.75rem;
            padding:6px 10px; background:#fffbeb; border-left:3px solid #f59e0b;
            border-radius:0 6px 6px 0;
        }

        .row-ltifr { background:#fff; }
        .row-tifr { background:#fef9f0; }
        .row-severity { background:#f9fafb; }
    </style>
</head>
<body>

<div class="topbar">
    <div class="topbar-left">
        <a href="index.php" class="back-btn">← Back</a>
        <div class="topbar-title">Input Safety KPI</div>
    </div>
    <div style="font-size:12px; color:rgba(255,255,255,0.7);">
        Section: <?= $view_section ?> · <?= strtoupper($view_fy) ?>
    </div>
</div>

<div class="content">

    <?php if ($alert): ?>
        <div class="alert-<?= $alert_type ?>"><?= $alert ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-title">Input Data Safety</div>

        <!-- FY Tabs -->
        <div class="fy-tabs">
            <?php foreach ($fy_list as $fy_key => $fy_year): ?>
            <a href="safety.php?fy=<?= $fy_key ?>&section=<?= $view_section ?>"
               class="fy-tab <?= $view_fy === $fy_key ? 'active' : '' ?>">
                FY<?= $fy_year ?>
            </a>
            <?php endforeach; ?>
        </div>

        <!-- Section Tabs -->
        <div class="section-tabs">
            <?php foreach ($sections as $sec): ?>
            <a href="safety.php?fy=<?= $view_fy ?>&section=<?= $sec ?>"
               class="section-tab <?= $view_section === $sec ? 'active' : '' ?>">
                <?= $sec ?>
            </a>
            <?php endforeach; ?>
        </div>

        <div class="unit-note">
            💡 Masukkan <strong>LTIFR (Lost Time Injury Frequency Rate)</strong>, <strong>TIFR (Total Injury Frequency Rate)</strong>, dan <strong>Severity Index</strong>.
            Kalau ada case, isi <strong>Tanggal Kejadian</strong> (tanggal case terakhir di bulan itu): hitungan hari tanpa accident di dashboard restart dari tanggal ini. Kalau kosong, dihitung dari akhir bulan.
        </div>

        <form method="POST">
            <input type="hidden" name="save" value="1">
            <input type="hidden" name="fy" value="<?= $view_fy ?>">
            <input type="hidden" name="section" value="<?= $view_section ?>">

            <div style="overflow-x:auto;">
            <table class="input-table">
                <thead>
                    <tr>
                        <th>Row</th>
                        <?php foreach ($months as $m): ?><th><?= $m ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <tr class="row-ltifr">
                        <td>LTIFR</td>
                        <?php foreach ($periodes_view as $i => $p): ?>
                        <td>
                            <input type="number" name="ltifr[]"
                                   class="num-input <?= isset($existing[$p]) && $existing[$p]['ltifr'] !== null ? 'has-value' : '' ?>"
                                   value="<?= isset($existing[$p]) ? ($existing[$p]['ltifr'] ?? '') : '' ?>"
                                   min="0" step="0.01" placeholder="—">
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="row-tifr">
                        <td>TIFR</td>
                        <?php foreach ($periodes_view as $i => $p): ?>
                        <td>
                            <input type="number" name="tifr[]"
                                   class="num-input <?= isset($existing[$p]) && $existing[$p]['tifr'] !== null ? 'has-value' : '' ?>"
                                   value="<?= isset($existing[$p]) ? ($existing[$p]['tifr'] ?? '') : '' ?>"
                                   min="0" step="0.01" placeholder="—">
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="row-severity">
                        <td>Severity Index</td>
                        <?php foreach ($periodes_view as $i => $p): ?>
                        <td>
                            <input type="number" name="severity[]"
                                   class="num-input <?= isset($existing[$p]) && $existing[$p]['severity'] !== null ? 'has-value' : '' ?>"
                                   value="<?= isset($existing[$p]) ? ($existing[$p]['severity'] ?? '') : '' ?>"
                                   min="0" step="1" placeholder="—">
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="row-date">
                        <td>Tanggal Kejadian</td>
                        <?php foreach ($periodes_view as $i => $p):
                            $ex  = $existing[$p] ?? null;
                            $has = $ex && ((float)$ex['ltifr'] + (float)$ex['tifr'] + (int)$ex['severity']) > 0; ?>
                        <td>
                            <input type="date" name="accident_date[<?= $i ?>]"
                                   class="num-input date-input <?= !empty($ex['accident_date']) ? 'has-value' : '' ?>"
                                   value="<?= $ex['accident_date'] ?? '' ?>"
                                   min="<?= $p ?>" max="<?= min(date('Y-m-t', strtotime($p)), max($p, date('Y-m-d'))) ?>"
                                   <?= $has ? '' : 'disabled' ?>>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                </tbody>
            </table>
            </div>

            <div style="margin-top:12px;">
                <div class="progress-label">
                    Progress pengisian: <?= $filled ?>/12 bulan (<?= $pct_filled ?>%)
                </div>
                <div class="progress-bar-wrap">
                    <div class="progress-bar-fill" style="width:<?= $pct_filled ?>%;"></div>
                </div>
            </div>

            <div>
                <button type="submit" class="btn-save">💾 Simpan Data</button>
                <a href="safety.php?fy=<?= $view_fy ?>&section=<?= $view_section ?>"
                   class="btn-cancel">Reset</a>
            </div>
        </form>
    </div>

    <!-- Existing Data -->
    <div class="card">
        <div class="card-title">
            Data Tersimpan — <?= $view_section ?> · <?= strtoupper($view_fy) ?>
            (<?= count($existing) ?> dari 12 bulan)
        </div>

        <?php if (empty($existing)): ?>
            <div style="text-align:center; color:#9ca3af; padding:2rem; font-size:13px;">
                📭 Belum ada data untuk <?= $view_section ?> - <?= strtoupper($view_fy) ?>
            </div>
        <?php else: ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Periode</th>
                    <th>Section</th>
                    <th>LTIFR</th>
                    <th>TIFR</th>
                    <th>Severity</th>
                    <th>Tanggal Kejadian</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($existing as $p => $row): ?>
                <tr>
                    <td><?= date('M Y', strtotime($p)) ?></td>
                    <td><?= $view_section ?></td>
                    <td><?= $row['ltifr'] !== null ? number_format($row['ltifr'], 2) : '—' ?></td>
                    <td><?= $row['tifr'] !== null ? number_format($row['tifr'], 2) : '—' ?></td>
                    <td><?= $row['severity'] !== null ? $row['severity'] : '—' ?></td>
                    <td><?= $row['accident_date'] ? date('d M Y', strtotime($row['accident_date'])) : '—' ?></td>
                    <td>
                        <form method="POST" style="display:inline"
                              onsubmit="return confirm('Hapus data <?= date('M Y', strtotime($p)) ?>?')">
                            <input type="hidden" name="delete_periode" value="<?= $p ?>">
                            <input type="hidden" name="delete_section" value="<?= $view_section ?>">
                            <button type="submit" class="btn-del">Hapus</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

</div>

<script>
document.querySelectorAll('.num-input').forEach(input => {
    input.addEventListener('input', () => {
        input.classList.toggle('has-value', input.value !== '');
    });
});

// Tanggal kejadian hanya aktif di bulan yang ada case
const caseInputs = ['ltifr[]', 'tifr[]', 'severity[]'].map(n => document.getElementsByName(n));
document.querySelectorAll('.date-input').forEach((dateInput, i) => {
    const update = () => {
        dateInput.disabled = !caseInputs.some(list => Number(list[i].value) > 0);
    };
    caseInputs.forEach(list => list[i].addEventListener('input', update));
});
</script>
</body>
</html>