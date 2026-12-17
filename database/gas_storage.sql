CREATE TABLE IF NOT EXISTS gas_storage_day (
    country CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    gas_day DATE NOT NULL,
    fill_percent DECIMAL(9,4) UNSIGNED NOT NULL,
    PRIMARY KEY (country, gas_day)
) ENGINE=InnoDB;
