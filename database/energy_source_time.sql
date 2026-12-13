RENAME TABLE IF EXISTS energy_source_date TO energy_source_time;

CREATE TABLE IF NOT EXISTS energy_source_time (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    date_time DATETIME NOT NULL,
    energy_typ VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    power DOUBLE NULL,
    PRIMARY KEY (id),
    UNIQUE KEY energy_source_date_time_type (date_time, energy_typ)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS energy_source_day (
    data_date DATE NOT NULL,
    interval_minutes SMALLINT UNSIGNED NOT NULL,
    totals JSON NOT NULL,
    imported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (data_date)
) ENGINE=InnoDB;

ALTER TABLE energy_source_day ADD COLUMN IF NOT EXISTS indicators JSON NULL;
