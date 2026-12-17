CREATE TABLE IF NOT EXISTS energy_source_group (
    id INT NOT NULL AUTO_INCREMENT,
    energy_source VARCHAR(80) NOT NULL,
    energy_group VARCHAR(80) NOT NULL,
    energy_category VARCHAR(80) NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO energy_source_group (energy_source, energy_group, energy_category)
SELECT defaults.energy_source, defaults.energy_group, defaults.energy_category
FROM (
    SELECT 'wind_onshore' AS energy_source, 'Wind' AS energy_group, 'Erneuerbare' AS energy_category
    UNION ALL SELECT 'wind_offshore', 'Wind', 'Erneuerbare'
    UNION ALL SELECT 'fossil_brown_coal_lignite', 'Kohle', 'Fossile'
    UNION ALL SELECT 'fossil_hard_coal', 'Kohle', 'Fossile'
    UNION ALL SELECT 'fossil_gas', 'Erdgas', 'Fossile'
    UNION ALL SELECT 'biomass', 'Biomasse', 'Erneuerbare'
    UNION ALL SELECT 'solar', 'Solar', 'Erneuerbare'
    UNION ALL SELECT 'nuclear', 'Kernenergie', 'Kernenergie'
    UNION ALL SELECT 'hydro_run_of_river', 'Wasserkraft', 'Erneuerbare'
    UNION ALL SELECT 'hydro_water_reservoir', 'Speicher', 'Erneuerbare'
    UNION ALL SELECT 'hydro_pumped_storage', 'Speicher', 'Erneuerbare'
    UNION ALL SELECT 'geothermal', 'Geothermie', 'Erneuerbare'
    UNION ALL SELECT 'fossil_oil', 'Mineralöl', 'Fossile'
    UNION ALL SELECT 'fossil_coal_derived_gas', 'Kohlengas', 'Fossile'
    UNION ALL SELECT 'waste', 'Müll', 'Sonstige'
    UNION ALL SELECT 'others', 'Sonstige', 'Sonstige'
) AS defaults
WHERE NOT EXISTS (
    SELECT 1 FROM energy_source_group existing WHERE existing.energy_source = defaults.energy_source
);
