CREATE TABLE IF NOT EXISTS energy_price_map_day (
    data_date DATE NOT NULL,
    kurzel VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    source ENUM('ember', 'norway', 'sweden') NOT NULL,
    price DECIMAL(14,6) NOT NULL,
    PRIMARY KEY (data_date, kurzel)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS energy_price_map_time (
    kurzel VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    date_time DATETIME NOT NULL,
    end_time DATETIME NOT NULL,
    source ENUM('norway', 'sweden') NOT NULL,
    price DECIMAL(14,6) NOT NULL,
    PRIMARY KEY (kurzel, date_time),
    KEY energy_price_map_time_start (date_time)
) ENGINE=InnoDB;
