CREATE TABLE IF NOT EXISTS outstation_package_vehicle_prices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    package_id SMALLINT UNSIGNED NOT NULL,
    cab_key VARCHAR(50) NOT NULL,
    one_way_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    one_way_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    round_trip_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    round_trip_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    extra_km_rate DECIMAL(10,2) NOT NULL DEFAULT 13,
    extra_hour_rate DECIMAL(10,2) NOT NULL DEFAULT 100,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by VARCHAR(50) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY outstation_package_vehicle_unique (package_id, cab_key),
    KEY outstation_package_vehicle_cab (cab_key),
    CONSTRAINT outstation_package_vehicle_package_fk FOREIGN KEY (package_id)
        REFERENCES outstation_packages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO outstation_package_vehicle_prices
    (package_id, cab_key, one_way_ac, one_way_non_ac, round_trip_ac, round_trip_non_ac, extra_km_rate, extra_hour_rate, is_enabled)
SELECT p.id, c.cab_key, p.one_way_ac, p.one_way_non_ac, p.round_trip_ac, p.round_trip_non_ac,
       p.extra_km_rate, p.extra_hour_rate, p.is_enabled
FROM outstation_packages p
CROSS JOIN cabs c;
