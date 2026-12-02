ALTER TABLE outstation_packages
    ADD COLUMN one_way_ac DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER km_limit,
    ADD COLUMN one_way_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER one_way_ac,
    ADD COLUMN round_trip_ac DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER one_way_non_ac,
    ADD COLUMN round_trip_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER round_trip_ac,
    ADD COLUMN extra_km_rate DECIMAL(10,2) NOT NULL DEFAULT 13 AFTER round_trip_non_ac,
    ADD COLUMN extra_hour_rate DECIMAL(10,2) NOT NULL DEFAULT 100 AFTER extra_km_rate,
    ADD COLUMN is_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER extra_hour_rate,
    ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ADD COLUMN updated_by VARCHAR(50) NULL,
    DROP COLUMN package_price;

UPDATE outstation_packages
SET one_way_ac = CASE hours
        WHEN 1 THEN 330 WHEN 2 THEN 490 WHEN 3 THEN 690 WHEN 4 THEN 920
        WHEN 5 THEN 1518 WHEN 6 THEN 2116 WHEN 7 THEN 2714 WHEN 8 THEN 3312
        WHEN 9 THEN 3910 WHEN 10 THEN 4508 WHEN 11 THEN 5106 WHEN 12 THEN 5704 END,
    one_way_non_ac = CASE hours
        WHEN 1 THEN 300 WHEN 2 THEN 450 WHEN 3 THEN 630 WHEN 4 THEN 850
        WHEN 5 THEN 1400 WHEN 6 THEN 1950 WHEN 7 THEN 2500 WHEN 8 THEN 3050
        WHEN 9 THEN 3600 WHEN 10 THEN 4150 WHEN 11 THEN 4700 WHEN 12 THEN 5250 END,
    round_trip_ac = CASE hours
        WHEN 1 THEN 350 WHEN 2 THEN 520 WHEN 3 THEN 730 WHEN 4 THEN 1000
        WHEN 5 THEN 1650 WHEN 6 THEN 2300 WHEN 7 THEN 2950 WHEN 8 THEN 3600
        WHEN 9 THEN 4250 WHEN 10 THEN 4900 WHEN 11 THEN 5550 WHEN 12 THEN 6200 END,
    round_trip_non_ac = CASE hours
        WHEN 1 THEN 320 WHEN 2 THEN 480 WHEN 3 THEN 670 WHEN 4 THEN 920
        WHEN 5 THEN 1520 WHEN 6 THEN 2120 WHEN 7 THEN 2720 WHEN 8 THEN 3320
        WHEN 9 THEN 3920 WHEN 10 THEN 4520 WHEN 11 THEN 5120 WHEN 12 THEN 5720 END,
    extra_km_rate = 13,
    extra_hour_rate = 100,
    is_enabled = 1;

SET @has_outstation_package_hours = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'outstation_package_hours'
);
SET @has_bookings_table = (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings'
);
SET @alter_outstation_package_hours = IF(
    @has_bookings_table > 0 AND @has_outstation_package_hours = 0,
    'ALTER TABLE bookings ADD COLUMN outstation_package_hours SMALLINT UNSIGNED NULL AFTER rental_hours',
    'SELECT 1'
);
PREPARE outstation_package_hours_stmt FROM @alter_outstation_package_hours;
EXECUTE outstation_package_hours_stmt;
DEALLOCATE PREPARE outstation_package_hours_stmt;
