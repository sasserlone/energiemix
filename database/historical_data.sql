CREATE TABLE IF NOT EXISTS historical_data (
    data_date DATE NOT NULL,
    payload JSON NOT NULL,
    imported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (data_date)
) ENGINE=InnoDB;
