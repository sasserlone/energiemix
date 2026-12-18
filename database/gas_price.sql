CREATE TABLE IF NOT EXISTS gas_price_day (
    data_date DATE NOT NULL,
    eur_per_mwh DECIMAL(12,6) NOT NULL,
    PRIMARY KEY (data_date)
) ENGINE=InnoDB;
