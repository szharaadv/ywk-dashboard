<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
require_once '../config/db.php';

$db   = getDB();
$year = $_GET['year'] ?? 'fy2026';

$where  = "WHERE section != 'HDE'";
$params = [];

$fyRange = getFYRange($year);
if ($fyRange) {
    $where  .= " AND periode BETWEEN :fy_start AND :fy_end";
    $params[':fy_start'] = $fyRange['start'];
    $params[':fy_end']   = $fyRange['end'];
}

// Helper: ambil MAX periode yang ada data (non-null, non-zero)
function getLastPeriode($db, $table, $where, $params, $col = 'actual', $allow_zero = false) {
    $zc = $allow_zero ? '' : "AND $col != 0";
    $stmt = $db->prepare("SELECT MAX(periode) AS lp FROM $table $where AND $col IS NOT NULL $zc");
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row['lp'] ?? null;
}

// Helper: format range label "Apr 2026 – Jun 2026"
function rangeLabel($start, $end) {
    if (!$start || !$end) return null;
    $s = date('M Y', strtotime($start));
    $e = date('M Y', strtotime($end));
    return $s === $e ? $s : "$s – $e";
}

// ── OPERATION RATIO (YTD avg) ──────────────────────────────────────────────
$lp_or = getLastPeriode($db, 'kpi_operation_ratio', $where, $params, 'actual');
$or    = ['actual' => null, 'target' => null, 'periode' => null, 'bulan' => 0];
if ($lp_or) {
    // Ambil semua bulan dari awal FY s/d bulan terakhir
    $w2 = $where . " AND periode <= :lp_or";
    $p2 = array_merge($params, [':lp_or' => $lp_or]);
    $stmt = $db->prepare("
        SELECT
            ROUND(AVG(actual), 1) AS actual,
            ROUND(AVG(target), 1) AS target,
            COUNT(DISTINCT periode) AS bulan,
            MIN(periode) AS first_p
        FROM kpi_operation_ratio $w2
    ");
    $stmt->execute($p2);
    $row = $stmt->fetch();
    $or  = [
        'actual'  => $row['actual'] !== null ? (float)$row['actual'] : null,
        'target'  => $row['target'] !== null ? (float)$row['target'] : null,
        'periode' => rangeLabel($row['first_p'], $lp_or),
        'bulan'   => (int)$row['bulan'],
    ];
}

// ── SAFETY (YTD total accident + days safe) ────────────────────────────────
// Semua section dihitung (termasuk HDE) dan semua tingkat case:
// ltifr = Minor, tifr = Significant, severity = Fatality
$case_sum = "(COALESCE(ltifr,0) + COALESCE(tifr,0) + COALESCE(severity,0))";

// Hari tanpa accident: restart dari 0 setiap ada case, tidak tergantung filter tahun.
// Dihitung dari accident_date; kalau tanggalnya kosong, dari akhir bulan kejadian.
$last_accident_date = '2025-05-28'; // accident terakhir sebelum data tercatat di kpi_safety
$has_date  = $db->query("SHOW COLUMNS FROM kpi_safety LIKE 'accident_date'")->fetch();
$date_expr = $has_date ? 'COALESCE(accident_date, LAST_DAY(periode))' : 'LAST_DAY(periode)';
$last_case = $db->query("
    SELECT MAX($date_expr) AS d FROM kpi_safety
    WHERE $case_sum > 0 AND periode > '$last_accident_date'
")->fetch()['d'] ?? null;
if ($last_case) $last_accident_date = $last_case;
$today     = new DateTime('today');
$last_acc  = new DateTime($last_accident_date);
$days_safe = $last_acc >= $today ? 0 : (int)$today->diff($last_acc)->days;

$where_sf = 'WHERE 1=1' . ($fyRange ? ' AND periode BETWEEN :fy_start AND :fy_end' : '');
$lp_sf = getLastPeriode($db, 'kpi_safety', $where_sf, $params, 'COALESCE(ltifr, tifr, severity)', true);
$sf    = ['total' => 0, 'target' => 0, 'periode' => null, 'days_safe' => $days_safe, 'bulan' => 0];
if ($lp_sf) {
    $w2 = $where_sf . " AND periode <= :lp_sf";
    $p2 = array_merge($params, [':lp_sf' => $lp_sf]);
    $stmt = $db->prepare("
        SELECT
            SUM($case_sum) AS total_accident,
            COUNT(DISTINCT periode) AS bulan,
            MIN(periode) AS first_p
        FROM kpi_safety $w2
    ");
    $stmt->execute($p2);
    $row = $stmt->fetch();
    $sf  = [
        'total'     => (int)($row['total_accident'] ?? 0),
        'target'    => 0,
        'periode'   => rangeLabel($row['first_p'], $lp_sf),
        'days_safe' => $days_safe,
        'bulan'     => (int)$row['bulan'],
    ];
}

// ── QUALITY (YTD avg reject inhouse) ──────────────────────────────────────
$lp_ql = getLastPeriode($db, 'kpi_quality', $where, $params, 'reject_inhouse');
$ql    = ['actual' => null, 'target' => null, 'periode' => null, 'bulan' => 0];
if ($lp_ql) {
    $w2 = $where . " AND periode <= :lp_ql";
    $p2 = array_merge($params, [':lp_ql' => $lp_ql]);
    $stmt = $db->prepare("
        SELECT
            ROUND(AVG(reject_inhouse), 0) AS actual,
            ROUND(AVG(reject_target),  0) AS target,
            COUNT(DISTINCT periode) AS bulan,
            MIN(periode) AS first_p
        FROM kpi_quality $w2
    ");
    $stmt->execute($p2);
    $row = $stmt->fetch();
    $ql  = [
        'actual'  => $row['actual'] !== null ? (float)$row['actual'] : null,
        'target'  => $row['target'] !== null ? (float)$row['target'] : null,
        'periode' => rangeLabel($row['first_p'], $lp_ql),
        'bulan'   => (int)$row['bulan'],
    ];
}

// ── F-COST per section (Conrod & HDE) sebagai ratio % ─────────────────────
function getFcostSection($db, $section, $fyRange) {
    $w = "WHERE section = :section";
    $p = [':section' => $section];
    if ($fyRange) {
        $w .= " AND periode BETWEEN :fy_start AND :fy_end";
        $p[':fy_start'] = $fyRange['start'];
        $p[':fy_end']   = $fyRange['end'];
    }
    // Cari periode terakhir yang ada actual
    $stmt = $db->prepare("SELECT MAX(periode) AS lp FROM kpi_fcost $w AND actual IS NOT NULL AND actual != 0");
    $stmt->execute($p);
    $lp = $stmt->fetch()['lp'] ?? null;
    if (!$lp) return ['pct' => null, 'target_pct' => null, 'periode' => null, 'status' => null];

    $w2 = $w . " AND periode <= :lp";
    $p2 = array_merge($p, [':lp' => $lp]);
    $stmt2 = $db->prepare("
        SELECT SUM(actual) AS total_actual, SUM(sales) AS total_sales,
               MIN(periode) AS first_p
        FROM kpi_fcost $w2
    ");
    $stmt2->execute($p2);
    $row = $stmt2->fetch();

    $pct        = ($row['total_sales'] > 0) ? round($row['total_actual'] / $row['total_sales'] * 100, 2) : null;
    $target_pct = $section === 'Conrod' ? 0.50 : 0.15;
    $status     = $pct !== null ? ($pct <= $target_pct ? 'ok' : 'over') : null;

    return [
        'pct'        => $pct,
        'target_pct' => $target_pct,
        'periode'    => rangeLabel($row['first_p'], $lp),
        'status'     => $status,
    ];
}

$fc_conrod = getFcostSection($db, 'Conrod', $fyRange);
$fc_hde    = getFcostSection($db, 'HDE',    $fyRange);

echo json_encode([
    'operation_ratio' => $or,
    'safety'          => $sf,
    'quality'         => $ql,
    'fcost'           => [
        'conrod' => $fc_conrod,
        'hde'    => $fc_hde,
    ],
    'fy'              => $year,
]);