<?php
// Tabel jumlah karyawan per section (untuk Awareness Ratio), dibuat otomatis kalau belum ada.
// Isinya diatur dari Admin > Kaizen Analytics.
function ensureKaizenHeadcountTable(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS kaizen_section_headcount (
            section        VARCHAR(100) NOT NULL PRIMARY KEY,
            total_karyawan INT NOT NULL DEFAULT 0,
            urutan         INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
}
