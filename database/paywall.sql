-- Bezahlschranke (Paywall) – Tabelle `kaeufe`
-- Einmal in phpMyAdmin (Reiter "SQL") ausfuehren. Aendert keine bestehende Tabelle.
-- Die Tabelle wird bei Bedarf auch automatisch von config/zugang.php angelegt;
-- dieses SQL ist fuer eine saubere, kontrollierte Einrichtung gedacht.
--
-- Ablauf: Schueler zahlt (CCP / BaridiMob) und stellt in kaufen.php eine
-- Anfrage (status 'offen') -> Admin prueft und schaltet in admin-kaeufe.php
-- frei (status 'bezahlt', laeuft_bis = bezahlt_am + 365 Tage).
-- 'bundle' schaltet beide Kurse (bac + 2as) frei.

CREATE TABLE IF NOT EXISTS kaeufe (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    kurs        ENUM('bac','2as','bundle') NOT NULL,
    betrag_dzd  INT NOT NULL DEFAULT 0,
    zahlart     VARCHAR(30) NOT NULL DEFAULT 'manuell',
    referenz    VARCHAR(120) NULL,
    externe_id  VARCHAR(80) NULL,
    status      ENUM('offen','bezahlt','abgelehnt','storniert') NOT NULL DEFAULT 'offen',
    bezahlt_am  DATETIME NULL,
    laeuft_bis  DATETIME NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_kaeufe_user (user_id, status),
    KEY idx_kaeufe_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lektions-Texte (neues Modell: 1 Text + 2 Videos pro Lektion, im Admin bearbeitbar)
CREATE TABLE IF NOT EXISTS lektionstexte (
    lektion INT NOT NULL PRIMARY KEY,
    titel VARCHAR(255) NOT NULL DEFAULT '',
    text MEDIUMTEXT NOT NULL,
    aktualisiert_am TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
