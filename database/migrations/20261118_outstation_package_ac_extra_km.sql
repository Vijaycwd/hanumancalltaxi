-- Split the outstation package extra-kilometre rate by AC type.
-- Preserve each existing rate as the initial value for both options.
ALTER TABLE outstation_packages
    ADD COLUMN extra_km_rate_ac DECIMAL(10,2) NOT NULL DEFAULT 13 AFTER round_trip_non_ac,
    ADD COLUMN extra_km_rate_non_ac DECIMAL(10,2) NOT NULL DEFAULT 13 AFTER extra_km_rate_ac;

UPDATE outstation_packages
SET extra_km_rate_ac = extra_km_rate,
    extra_km_rate_non_ac = extra_km_rate;

ALTER TABLE outstation_package_vehicle_prices
    ADD COLUMN extra_km_rate_ac DECIMAL(10,2) NOT NULL DEFAULT 13 AFTER round_trip_non_ac,
    ADD COLUMN extra_km_rate_non_ac DECIMAL(10,2) NOT NULL DEFAULT 13 AFTER extra_km_rate_ac;

UPDATE outstation_package_vehicle_prices
SET extra_km_rate_ac = extra_km_rate,
    extra_km_rate_non_ac = extra_km_rate;
