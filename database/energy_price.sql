CREATE TABLE IF NOT EXISTS energy_price_time (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    date_time DATETIME NOT NULL,
    kurzel VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    price DECIMAL(14,6) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY energy_price_zone_time (kurzel, date_time)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS energy_price_day (
    data_date DATE NOT NULL,
    kurzel VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    price DECIMAL(14,6) NOT NULL,
    min_price DECIMAL(14,6) NOT NULL,
    max_price DECIMAL(14,6) NOT NULL,
    interval_count SMALLINT UNSIGNED NOT NULL,
    priced_minutes SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (kurzel, data_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS energy_price_import (
    kurzel VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    checked_through DATE NOT NULL,
    currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NULL,
    PRIMARY KEY (kurzel)
) ENGINE=InnoDB;
