-- Pulihkan 6 event YWKS 2025 (sumber: dump 2 Jun 2026, commit ee92331).
-- Aman dijalankan ulang: baris dengan id yang sudah ada dilewati.
SET NAMES utf8mb4;
INSERT IGNORE INTO `ywk_event` (`id`, `tahun`, `jenis_event`, `judul_materi`, `peserta`, `departemen`, `peringkat`, `foto`, `deskripsi`, `created_at`) VALUES
(17, '2025', 'YWKS', 'Increase Productivity at Machine Shop', 'RPM Team', 'CONROD + MS1', 1, 'event_20260529_8886.png', '', '2026-05-29 04:23:02'),
(18, '2025', 'YWKS', 'SMART QC: Digital Integration of NCR, Callibration, and Skill Matrix', 'QRIS Team', 'QC', 2, 'event_20260529_8342.png', '', '2026-05-29 04:24:30'),
(19, '2025', 'YWKS', 'Countermeasure Regarding Voice of Customer for model TF85N-L', 'KEPO Team', 'Engineering', 3, 'event_20260529_8942.png', '', '2026-05-29 04:25:37'),
(22, '2025', 'YWKS', 'Proforma System', 'HAKUNA MATATA Team', 'Marketing + Accounting', 4, 'event_20260529_6187.png', '', '2026-05-29 04:29:42'),
(23, '2025', 'YWKS', 'Enhance delivery safety, efficiency, and cost performance for BAM delivery trucking', 'Logistic Team', 'Logistic', 5, 'event_20260529_2749.png', '', '2026-05-29 04:30:30'),
(24, '2025', 'YWKS', 'DX Transformation for integrated cost reduction promotion', 'Procores Team', 'Procurement', 6, 'event_20260529_6686.png', '', '2026-05-29 04:31:18');
