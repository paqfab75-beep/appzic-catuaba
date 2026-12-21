CREATE TABLE IF NOT EXISTS instruments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tracks
    ADD COLUMN instrument_id INT UNSIGNED DEFAULT NULL AFTER song_id,
    ADD CONSTRAINT fk_tracks_instrument
        FOREIGN KEY (instrument_id) REFERENCES instruments (id)
        ON DELETE SET NULL,
    ADD INDEX idx_tracks_instrument (instrument_id);
