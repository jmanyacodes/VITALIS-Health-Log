-- ═══════════════════════════════════════════════
--  VITALIS — Medication & Health Log
--  Database Setup
--  Run in MySQL client or phpMyAdmin
-- ═══════════════════════════════════════════════

CREATE DATABASE IF NOT EXISTS vitalis CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE vitalis;

-- ── Medications (the drugs you take regularly) ──
CREATE TABLE IF NOT EXISTS medications (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(120)   NOT NULL,
    dosage     VARCHAR(60)    NOT NULL,               -- e.g. "500 mg", "2 tablets"
    frequency  VARCHAR(80)    NOT NULL,               -- e.g. "Twice daily", "Every morning"
    color      VARCHAR(20)    NOT NULL DEFAULT 'cyan', -- UI accent: cyan|green|amber|rose|violet
    notes      VARCHAR(400),
    active     TINYINT(1)     NOT NULL DEFAULT 1,
    created_at DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Dose logs (each time a med is taken) ──
CREATE TABLE IF NOT EXISTS dose_logs (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    medication_id INT            NOT NULL,
    taken_at      DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    note          VARCHAR(280),
    FOREIGN KEY (medication_id) REFERENCES medications(id) ON DELETE CASCADE
);

-- ── Daily health journal entries ──
CREATE TABLE IF NOT EXISTS health_notes (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    entry_date DATE           NOT NULL,
    mood       TINYINT(1)     NOT NULL DEFAULT 3,   -- 1–5
    energy     TINYINT(1)     NOT NULL DEFAULT 3,   -- 1–5
    pain       TINYINT(1)     NOT NULL DEFAULT 0,   -- 0–5
    note       VARCHAR(600),
    created_at DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_date (entry_date)
);

-- ── Sample medications ──
INSERT INTO medications (name, dosage, frequency, color, notes) VALUES
('Metformin',    '500 mg',    'Twice daily with meals',    'cyan',   'Take with food to reduce nausea'),
('Vitamin D3',   '2000 IU',   'Once daily, morning',       'amber',  NULL),
('Lisinopril',   '10 mg',     'Once daily, evening',       'rose',   'Monitor blood pressure weekly'),
('Omega-3',      '1000 mg',   'Once daily with dinner',    'green',  NULL);

-- ── Sample dose logs (last 3 days) ──
INSERT INTO dose_logs (medication_id, taken_at, note) VALUES
(1, NOW() - INTERVAL 3 DAY, NULL),
(2, NOW() - INTERVAL 3 DAY, NULL),
(3, NOW() - INTERVAL 3 DAY, NULL),
(1, NOW() - INTERVAL 2 DAY, 'Taken slightly late'),
(2, NOW() - INTERVAL 2 DAY, NULL),
(4, NOW() - INTERVAL 2 DAY, NULL),
(1, NOW() - INTERVAL 1 DAY, NULL),
(2, NOW() - INTERVAL 1 DAY, NULL),
(3, NOW() - INTERVAL 1 DAY, NULL),
(4, NOW() - INTERVAL 1 DAY, NULL),
(1, NOW(), NULL),
(2, NOW(), NULL);

-- ── Sample health notes ──
INSERT INTO health_notes (entry_date, mood, energy, pain, note) VALUES
(CURRENT_DATE - INTERVAL 3 DAY, 3, 3, 1, 'Mild headache in the afternoon.'),
(CURRENT_DATE - INTERVAL 2 DAY, 4, 4, 0, 'Felt good. Went for a walk.'),
(CURRENT_DATE - INTERVAL 1 DAY, 3, 2, 2, 'Fatigue. Slept poorly.'),
(CURRENT_DATE,                  4, 4, 0, NULL);
