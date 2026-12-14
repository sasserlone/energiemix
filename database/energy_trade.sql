CREATE TABLE IF NOT EXISTS energy_trade_time (
    date_time DATETIME NOT NULL,
    interval_minutes SMALLINT UNSIGNED NOT NULL,
    import_gwh DOUBLE NOT NULL,
    export_gwh DOUBLE NOT NULL,
    PRIMARY KEY (date_time)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS energy_trade_day (
    data_date DATE NOT NULL,
    import_gwh DOUBLE NOT NULL,
    export_gwh DOUBLE NOT NULL,
    covered_minutes SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (data_date)
) ENGINE=InnoDB;
