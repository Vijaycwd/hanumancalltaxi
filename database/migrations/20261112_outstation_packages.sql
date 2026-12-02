CREATE TABLE IF NOT EXISTS outstation_packages (
    id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    hours TINYINT UNSIGNED NOT NULL,
    km_limit SMALLINT UNSIGNED NOT NULL,
    package_price DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY outstation_packages_hours_unique (hours),
    UNIQUE KEY outstation_packages_km_limit_unique (km_limit)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO outstation_packages (hours, km_limit, package_price) VALUES
(1, 10, 184.00), (2, 20, 368.00), (3, 30, 552.00), (4, 50, 920.00),
(5, 96, 1518.00), (6, 142, 2116.00), (7, 188, 2714.00), (8, 234, 3312.00),
(9, 280, 3910.00), (10, 326, 4508.00), (11, 372, 5106.00), (12, 418, 5704.00);
