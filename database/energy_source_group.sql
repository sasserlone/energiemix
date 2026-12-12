CREATE TABLE IF NOT EXISTS energy_source_group (
    id INT NOT NULL AUTO_INCREMENT,
    energy_source VARCHAR(80) NOT NULL,
    energy_typ VARCHAR(80) NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO energy_source_group (energy_source, energy_typ)
SELECT defaults.energy_source, defaults.energy_typ
FROM (
    SELECT 'wind_onshore' AS energy_source, 'Wind' AS energy_typ
    UNION ALL SELECT 'wind_offshore', 'Wind'
    UNION ALL SELECT 'fossil_brown_coal_lignite', 'Kohle'
    UNION ALL SELECT 'fossil_hard_coal', 'Kohle'
    UNION ALL SELECT 'fossil_gas', 'Erdgas'
    UNION ALL SELECT 'biomass', 'Biomasse'
    UNION ALL SELECT 'solar', 'Solar'
    UNION ALL SELECT 'nuclear', 'Kernenergie'
    UNION ALL SELECT 'hydro_run_of_river', 'Sonstige'
    UNION ALL SELECT 'hydro_water_reservoir', 'Sonstige'
    UNION ALL SELECT 'hydro_pumped_storage', 'Sonstige'
    UNION ALL SELECT 'geothermal', 'Sonstige'
    UNION ALL SELECT 'fossil_oil', 'Sonstige'
    UNION ALL SELECT 'fossil_coal_derived_gas', 'Sonstige'
    UNION ALL SELECT 'waste', 'Sonstige'
    UNION ALL SELECT 'others', 'Sonstige'
) AS defaults
WHERE NOT EXISTS (
    SELECT 1 FROM energy_source_group existing WHERE existing.energy_source = defaults.energy_source
);
