-- Import the distance-based outstation tariff (20 to 1,000 km) into package settings.
-- Duration is an estimated-hours label and can repeat across distance tiers.
ALTER TABLE outstation_packages
    DROP INDEX outstation_packages_hours_unique;

INSERT INTO outstation_packages (hours, km_limit, is_enabled, updated_by) VALUES
    (2, 20, 1, 'tariff-import'),
    (3, 30, 1, 'tariff-import'),
    (4, 40, 1, 'tariff-import'),
    (4, 50, 1, 'tariff-import'),
    (4, 60, 1, 'tariff-import'),
    (4, 70, 1, 'tariff-import'),
    (4, 80, 1, 'tariff-import'),
    (4, 90, 1, 'tariff-import'),
    (5, 100, 1, 'tariff-import'),
    (5, 110, 1, 'tariff-import'),
    (5, 120, 1, 'tariff-import'),
    (5, 130, 1, 'tariff-import'),
    (5, 140, 1, 'tariff-import'),
    (6, 150, 1, 'tariff-import'),
    (6, 160, 1, 'tariff-import'),
    (6, 170, 1, 'tariff-import'),
    (6, 180, 1, 'tariff-import'),
    (7, 190, 1, 'tariff-import'),
    (7, 200, 1, 'tariff-import'),
    (7, 210, 1, 'tariff-import'),
    (7, 220, 1, 'tariff-import'),
    (8, 230, 1, 'tariff-import'),
    (8, 240, 1, 'tariff-import'),
    (8, 250, 1, 'tariff-import'),
    (9, 260, 1, 'tariff-import'),
    (9, 270, 1, 'tariff-import'),
    (9, 280, 1, 'tariff-import'),
    (10, 290, 1, 'tariff-import'),
    (10, 300, 1, 'tariff-import'),
    (10, 310, 1, 'tariff-import'),
    (10, 320, 1, 'tariff-import'),
    (11, 330, 1, 'tariff-import'),
    (11, 340, 1, 'tariff-import'),
    (12, 350, 1, 'tariff-import'),
    (12, 360, 1, 'tariff-import'),
    (12, 370, 1, 'tariff-import'),
    (13, 380, 1, 'tariff-import'),
    (13, 390, 1, 'tariff-import'),
    (14, 400, 1, 'tariff-import'),
    (14, 410, 1, 'tariff-import'),
    (14, 420, 1, 'tariff-import'),
    (14, 430, 1, 'tariff-import'),
    (15, 440, 1, 'tariff-import'),
    (15, 450, 1, 'tariff-import'),
    (15, 460, 1, 'tariff-import'),
    (16, 470, 1, 'tariff-import'),
    (16, 480, 1, 'tariff-import'),
    (16, 490, 1, 'tariff-import'),
    (17, 500, 1, 'tariff-import'),
    (20, 600, 1, 'tariff-import'),
    (23, 700, 1, 'tariff-import'),
    (27, 800, 1, 'tariff-import'),
    (30, 900, 1, 'tariff-import'),
    (33, 1000, 1, 'tariff-import')
ON DUPLICATE KEY UPDATE
    hours = VALUES(hours),
    is_enabled = 1,
    updated_by = 'tariff-import';

-- Retire the old package distances so the settings page contains only this tariff.
DELETE FROM outstation_packages
WHERE km_limit < 20
   OR km_limit > 1000
   OR (km_limit <= 490 AND MOD(km_limit, 10) <> 0)
   OR (km_limit > 490 AND km_limit NOT IN (500, 600, 700, 800, 900, 1000));

-- Package-level values are a fallback; cab-specific values below carry the tariff.
UPDATE outstation_packages
SET one_way_ac = 270 + (13 * km_limit),
    one_way_non_ac = 270 + (13 * km_limit),
    drop_ac = 270 + (13 * km_limit),
    drop_non_ac = 270 + (13 * km_limit),
    round_trip_ac = 270 + (13 * km_limit),
    round_trip_non_ac = 270 + (13 * km_limit),
    extra_km_rate_ac = 13,
    extra_km_rate_non_ac = 13,
    extra_hour_rate = 0,
    is_enabled = 1,
    updated_by = 'tariff-import'
WHERE km_limit BETWEEN 20 AND 1000
  AND (km_limit <= 490 OR km_limit IN (500, 600, 700, 800, 900, 1000));

INSERT INTO outstation_package_vehicle_prices
    (package_id, cab_key, one_way_ac, one_way_non_ac, drop_ac, drop_non_ac,
     round_trip_ac, round_trip_non_ac, extra_km_rate_ac, extra_km_rate_non_ac,
     extra_hour_rate, night_charge, is_enabled, updated_by)
SELECT p.id,
       r.cab_key,
       r.base_fare + (p.km_limit * r.ac_rate),
       r.base_fare + (p.km_limit * CASE
           WHEN r.cab_key = 'wagon_r' AND p.km_limit >= 800 THEN 13
           ELSE r.non_ac_rate
       END),
       r.base_fare + (p.km_limit * r.ac_rate),
       r.base_fare + (p.km_limit * CASE
           WHEN r.cab_key = 'wagon_r' AND p.km_limit >= 800 THEN 13
           ELSE r.non_ac_rate
       END),
       r.base_fare + (p.km_limit * r.ac_rate),
       r.base_fare + (p.km_limit * CASE
           WHEN r.cab_key = 'wagon_r' AND p.km_limit >= 800 THEN 13
           ELSE r.non_ac_rate
       END),
       r.ac_rate,
       CASE
           WHEN r.cab_key = 'wagon_r' AND p.km_limit = 700 THEN 20
           WHEN r.cab_key = 'wagon_r' AND p.km_limit >= 800 THEN 13
           ELSE r.non_ac_rate
       END,
       0,
       150,
       1,
       'tariff-import'
FROM outstation_packages p
CROSS JOIN (
    SELECT 'wagon_r' AS cab_key, 270 AS base_fare, 13 AS ac_rate, 12 AS non_ac_rate
    UNION ALL SELECT 'swift_dzire', 255, 14, 13
    UNION ALL SELECT 'etios', 255, 14, 13
    UNION ALL SELECT 'tavera', 360, 17, 16
    UNION ALL SELECT 'ertiga', 360, 17, 16
    UNION ALL SELECT 'innova', 480, 19, 19
    UNION ALL SELECT 'innova_crysta', 520, 22, 22
) r
JOIN cabs c ON c.cab_key = r.cab_key
WHERE p.km_limit BETWEEN 20 AND 1000
  AND (p.km_limit <= 490 OR p.km_limit IN (500, 600, 700, 800, 900, 1000))
ON DUPLICATE KEY UPDATE
    one_way_ac = VALUES(one_way_ac),
    one_way_non_ac = VALUES(one_way_non_ac),
    drop_ac = VALUES(drop_ac),
    drop_non_ac = VALUES(drop_non_ac),
    round_trip_ac = VALUES(round_trip_ac),
    round_trip_non_ac = VALUES(round_trip_non_ac),
    extra_km_rate_ac = VALUES(extra_km_rate_ac),
    extra_km_rate_non_ac = VALUES(extra_km_rate_non_ac),
    extra_hour_rate = VALUES(extra_hour_rate),
    is_enabled = 1,
    updated_by = 'tariff-import';
