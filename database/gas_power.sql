CREATE TABLE IF NOT EXISTS gas_power_day (
    data_date DATE NOT NULL,
    total_gwh DECIMAL(12,6) NOT NULL,
    PRIMARY KEY (data_date)
) ENGINE=InnoDB;
