<?php
/*
 * Kaizen Analytics — sumber data: http://kaizen-dashboard.yadin.com (API per bulan).
 * Bisa satu bulan atau semua bulan dalam satu FY (kumulatif). Data mentah per FY disimpan
 * di folder cache/ supaya cepat dan grafik tetap tampil kalau website sumber sedang mati.
 */
const KAIZEN_API_URL   = 'http://kaizen-dashboard.yadin.com/get_data.php';
const KAIZEN_CACHE_TTL = 600; // detik

function kaizenFY(): int {
    return (int) date('n') >= 4 ? (int) date('Y') : (int) date('Y') - 1;
}

// FY yang bisa dipilih (data di website sumber mulai FY2025)
function kaizenFYList(): array {
    return range(2025, max(2025, kaizenFY()));
}

// Ambil 12 bulan satu FY: [bulan => data]. null kalau ada satu bulan saja yang gagal,
// supaya total yang tidak lengkap tidak pernah ditampilkan.
function fetchKaizenMonths(int $fy): ?array {
    $ctx    = stream_context_create(['http' => ['timeout' => 5]]);
    $months = [];
    foreach ([4, 5, 6, 7, 8, 9, 10, 11, 12, 1, 2, 3] as $bulan) {
        // Sama seperti website sumber: Jan–Mar tetap memakai tahun fiskalnya
        $raw = @file_get_contents(KAIZEN_API_URL . "?bulan=$bulan&tahun=$fy", false, $ctx);
        $d   = $raw === false ? null : json_decode($raw, true);
        if (!isset($d['radar']['values'], $d['dept']['labels'], $d['kaizen_list'])) return null;
        $months[$bulan] = ['radar' => $d['radar'], 'dept' => $d['dept'], 'kaizen_list' => $d['kaizen_list']];
    }
    return $months;
}

function buildKaizenAnalytics(array $months, int $fy): array {
    $months = array_values($months);
    $radar = array_fill(0, count($months[0]['radar']['labels']), 0);
    $best = $total = $subs = $people = $list = [];

    foreach ($months as $m) {
        foreach ($m['radar']['values'] as $i => $v) $radar[$i] += (int) $v;
        foreach ($m['kaizen_list'] as $k) {
            $name  = strtoupper(trim($k['nama_karyawan'] ?? ''));
            $dept  = trim($k['nama_dept'] ?? '');
            $score = (float) ($k['total_score'] ?? 0);
            if ($name !== '') {
                $best[$name]  = max($best[$name] ?? 0, $score);   // Top Kaizen Idea = skor tertinggi satu kaizen
                $total[$name] = ($total[$name] ?? 0) + $score;    // Top Performance = total skor
                $subs[$name]  = ($subs[$name] ?? 0) + 1;
                $people[$dept][$name] = ($people[$dept][$name] ?? 0) + 1;
            }
            $list[] = [
                'judul_kaizen'  => trim($k['judul_kaizen'] ?? '') ?: '-',
                'nama_category' => trim($k['nama_category'] ?? '') ?: '-',
                'nama_karyawan' => $name ?: '-',
                'nama_dept'     => $dept ?: '-',
                'total_score'   => $score,
            ];
        }
    }
    arsort($best);
    arsort($total);
    usort($list, fn($a, $b) => $b['total_score'] <=> $a['total_score']);

    // Headcount per dept dari bulan terbaru
    $dept   = end($months)['dept'];
    $ikut   = array_map(fn($d) => count($people[trim($d)] ?? []), $dept['labels']);
    $hc     = array_map('intval', $dept['total_karyawan']);
    $values = array_map(fn($i, $t) => $t > 0 ? round($i / $t * 100, 1) : 0, $ikut, $hc);

    // Nama angka-saja berubah jadi int saat dipakai sebagai key array
    $names = fn($arr) => array_map('strval', array_keys($arr));

    return [
        'fy'    => $fy,
        'radar' => ['labels' => $months[0]['radar']['labels'], 'values' => $radar],
        'dept'  => [
            'labels'         => $dept['labels'],
            'values'         => $values,
            'karyawan_ikut'  => $ikut,
            'total_karyawan' => $hc,
        ],
        'employee'        => ['labels' => $names($best), 'values' => array_values($best)],
        'top_performance' => [
            'labels'      => $names($total),
            'values'      => array_values($total),
            'submissions' => array_map(fn($n) => $subs[$n], array_keys($total)),
        ],
        'kaizen_list' => $list,
        'dept_people' => $people,
    ];
}

// Data mentah 12 bulan satu FY dari cache/sumber, atau null kalau sumber mati dan belum ada cache.
function getKaizenMonths(int $fy): ?array {
    $dir   = __DIR__ . '/../cache';
    $file  = "$dir/kaizen_months_fy$fy.json";
    $cache = is_file($file) ? json_decode(file_get_contents($file), true) : null;
    if ($cache && time() - filemtime($file) < KAIZEN_CACHE_TTL) return $cache;

    $months = fetchKaizenMonths($fy);
    if ($months === null) {
        // Sumber mati: pakai data terakhir, coba lagi 1 menit kemudian
        if ($cache) @touch($file, time() - KAIZEN_CACHE_TTL + 60);
        return $cache;
    }

    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (@file_put_contents($file, json_encode($months), LOCK_EX) === false) {
        error_log("Kaizen cache tidak bisa ditulis: $file");
    }
    return $months;
}

// Analytics sesuai parameter URL: fy (default FY berjalan) dan month 1-12 (kosong = kumulatif).
function getKaizenAnalyticsFromRequest(): ?array {
    $fy    = (int) ($_GET['fy'] ?? 0);
    $month = (int) ($_GET['month'] ?? 0);
    if (!in_array($fy, kaizenFYList(), true)) $fy = kaizenFY();

    $months = getKaizenMonths($fy);
    if ($months === null) return null;
    if (isset($months[$month])) $months = [$month => $months[$month]];
    return buildKaizenAnalytics($months, $fy);
}
