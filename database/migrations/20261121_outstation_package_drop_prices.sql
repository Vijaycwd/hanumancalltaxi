-- Add a separate Drop package price for each cab and AC option.
-- Existing packages keep their current one-way price as the initial Drop price.
ALTER TABLE outstation_packages
    ADD COLUMN drop_ac DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER one_way_non_ac,
    ADD COLUMN drop_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER drop_ac;

UPDATE outstation_packages
SET drop_ac = one_way_ac,
    drop_non_ac = one_way_non_ac;

ALTER TABLE outstation_package_vehicle_prices
    ADD COLUMN drop_ac DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER one_way_non_ac,
    ADD COLUMN drop_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER drop_ac;

UPDATE outstation_package_vehicle_prices
SET drop_ac = one_way_ac,
    drop_non_ac = one_way_non_ac;
