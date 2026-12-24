<?php
// Daftar peringkat event. Angkanya disimpan di ywk_event.peringkat dan menentukan urutan tampil:
// 1-6 dan 99 bawaan; 7-98 untuk peringkat tambahan, diketik lewat "+ Others..." di form event.
const EVENT_RANK_PARTICIPANT = 99;
const EVENT_RANK_DEFAULTS = [
    1  => '1st Winner',
    2  => '2nd Winner',
    3  => '3rd Winner',
    4  => 'Honorable Mention 1',
    5  => 'Honorable Mention 2',
    6  => 'Honorable Mention 3',
    99 => 'Participant',
];

// [angka => label], urut tampil. Tabel dibuat otomatis kalau belum ada.
function getEventRanks(PDO $db): array {
    try {
        if (!$db->query("SHOW TABLES LIKE 'ywk_event_rank'")->fetch()) {
            $db->exec("
                CREATE TABLE IF NOT EXISTS ywk_event_rank (
                    peringkat INT NOT NULL PRIMARY KEY,
                    label     VARCHAR(40) NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
            $stmt = $db->prepare("INSERT IGNORE INTO ywk_event_rank (peringkat, label) VALUES (?, ?)");
            foreach (EVENT_RANK_DEFAULTS as $value => $label) $stmt->execute([$value, $label]);
        }
        $ranks = $db->query("SELECT peringkat, label FROM ywk_event_rank ORDER BY peringkat")->fetchAll(PDO::FETCH_KEY_PAIR);
        return $ranks ?: EVENT_RANK_DEFAULTS;
    } catch (PDOException $e) {
        return EVENT_RANK_DEFAULTS;   // dashboard tetap jalan walau tabel tidak bisa dibuat
    }
}

// Tambahkan peringkat_label ke tiap baris event (untuk API)
function withRankLabel(array $rows, array $ranks): array {
    foreach ($rows as &$row) $row['peringkat_label'] = $ranks[(int) $row['peringkat']] ?? 'Participant';
    return $rows;
}

// Dropdown Rank + kotak ketik yang muncul saat "+ Others..." dipilih.
// Nilai lama di luar daftar tetap bisa dipilih supaya tidak berubah sendiri.
function eventRankField(array $ranks, ?int $current = null): string {
    if ($current !== null && !isset($ranks[$current])) $ranks[$current] = "Rank $current (old)";
    $options = '<option value="">-- Select Rank --</option>';
    foreach ($ranks as $value => $label) {
        $options .= '<option value="' . $value . '"' . ($current === $value ? ' selected' : '') . '>' . htmlspecialchars($label) . '</option>';
    }
    return <<<HTML
<div class="grid-2">
                <div>
                    <label class="form-label">Rank <span class="required">*</span></label>
                    <select name="peringkat" id="rankSelect" class="form-control" required>
                        $options
                        <option value="new">+ Others...</option>
                    </select>
                </div>
                <div id="rankOther" style="display:none;">
                    <label class="form-label">Other Rank <span class="required">*</span></label>
                    <input type="text" name="peringkat_baru" class="form-control" maxlength="40"
                           placeholder="e.g. Best Presentation" disabled required>
                </div>
            </div>
            <script>
            document.getElementById('rankSelect').addEventListener('change', e => {
                const box = document.getElementById('rankOther'), input = box.querySelector('input');
                const isNew = e.target.value === 'new';
                box.style.display = isNew ? '' : 'none';
                input.disabled = !isNew;
                if (isNew && e.isTrusted) input.focus();
            });
            </script>
HTML;
}

// Pilihan Rank dari form -> [angka, null], [null, label] untuk peringkat baru, atau [null, null] kalau kosong.
function readEventRank(array $ranks, array $post): array {
    $value = $post['peringkat'] ?? '';
    if ($value !== 'new') return [ctype_digit((string) $value) ? (int) $value : null, null];

    $label = mb_substr(trim($post['peringkat_baru'] ?? ''), 0, 40);
    if ($label === '') return [null, null];
    foreach ($ranks as $v => $l) {
        if (mb_strtolower($l) === mb_strtolower($label)) return [$v, null];   // sudah ada, pakai yang itu
    }
    return [null, $label];
}

// Simpan peringkat baru: angkanya setelah semua peringkat dan event lama, sebelum Participant
function saveNewEventRank(PDO $db, string $label): int {
    $value = 1 + (int) $db->query("
        SELECT GREATEST(6,
            (SELECT COALESCE(MAX(peringkat), 0) FROM ywk_event_rank WHERE peringkat < 99),
            (SELECT COALESCE(MAX(peringkat), 0) FROM ywk_event      WHERE peringkat < 99))
    ")->fetchColumn();
    if ($value >= EVENT_RANK_PARTICIPANT) throw new RuntimeException('No more ranks can be added.');
    $db->prepare("INSERT INTO ywk_event_rank (peringkat, label) VALUES (?, ?)")->execute([$value, $label]);
    return $value;
}

// Peringkat tambahan yang tidak dipakai event lagi hilang dari dropdown (mis. salah ketik lalu diganti)
function pruneEventRanks(PDO $db): void {
    try {
        $db->exec("
            DELETE FROM ywk_event_rank
            WHERE peringkat BETWEEN 7 AND 98
              AND NOT EXISTS (SELECT 1 FROM ywk_event e WHERE e.peringkat = ywk_event_rank.peringkat)
        ");
    } catch (PDOException $e) {}
}
