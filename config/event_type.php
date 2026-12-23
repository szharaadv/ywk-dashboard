<?php
// Tabel master tipe event, dibuat otomatis (dengan tipe bawaan) kalau belum ada.
// Isinya diatur dari Admin > Event > Types.
function ensureEventTypeTable(PDO $db): void {
    if ($db->query("SHOW TABLES LIKE 'ywk_event_type'")->fetch()) return;

    $db->exec("
        CREATE TABLE IF NOT EXISTS ywk_event_type (
            id     INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            kode   VARCHAR(20)  NOT NULL UNIQUE,
            label  VARCHAR(100) NOT NULL,
            urutan INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
    $db->exec("INSERT IGNORE INTO ywk_event_type (kode, label, urutan) VALUES ('YWKS', 'YWKS', 1), ('YGP', 'YGP Internal', 2)");
}
