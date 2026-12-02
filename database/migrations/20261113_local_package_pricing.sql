CREATE TABLE IF NOT EXISTS local_package_pricing (
    id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    hours TINYINT UNSIGNED NOT NULL,
    included_km DECIMAL(8,2) NOT NULL DEFAULT 0,
    one_way_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    one_way_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    round_trip_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    round_trip_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    extra_km_rate DECIMAL(10,2) NOT NULL DEFAULT 0,
    extra_hour_rate DECIMAL(10,2) NOT NULL DEFAULT 0,
    is_enabled TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by VARCHAR(50) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY local_package_hours_unique (hours)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO local_package_pricing
    (hours, included_km, one_way_ac, one_way_non_ac, round_trip_ac, round_trip_non_ac, extra_km_rate, extra_hour_rate, is_enabled)
VALUES
    (1, 10, 330, 300, 350, 320, 13, 100, 1),
    (2, 20, 490, 450, 520, 480, 13, 100, 1),
    (3, 30, 690, 630, 730, 670, 13, 100, 1),
    (4, 50, 920, 850, 1000, 920, 13, 100, 1),
    (5, 96, 1518, 1400, 1650, 1520, 13, 100, 1),
    (6, 142, 2116, 1950, 2300, 2120, 13, 100, 1),
    (7, 188, 2714, 2500, 2950, 2720, 13, 100, 1),
    (8, 234, 3312, 3050, 3600, 3320, 13, 100, 1),
    (9, 280, 3910, 3600, 4250, 3920, 13, 100, 1),
    (10, 326, 4508, 4150, 4900, 4520, 13, 100, 1),
    (11, 372, 5106, 4700, 5550, 5120, 13, 100, 1),
    (12, 418, 5704, 5250, 6200, 5720, 13, 100, 1);

SET @has_local_package_hours = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'bookings'
      AND COLUMN_NAME = 'local_package_hours'
);
SET @has_bookings_table = (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'bookings'
);
SET @alter_local_package_hours = IF(
    @has_bookings_table > 0 AND @has_local_package_hours = 0,
    'ALTER TABLE bookings ADD COLUMN local_package_hours SMALLINT UNSIGNED NULL AFTER rental_hours',
    'SELECT 1'
);
PREPARE local_package_hours_stmt FROM @alter_local_package_hours;
EXECUTE local_package_hours_stmt;
DEALLOCATE PREPARE local_package_hours_stmt;
