-- Store a cab-specific outstation night charge (10 PM to 6 AM).
ALTER TABLE outstation_packages
    ADD COLUMN night_charge DECIMAL(10,2) NOT NULL DEFAULT 150 AFTER extra_hour_rate;

ALTER TABLE outstation_package_vehicle_prices
    ADD COLUMN night_charge DECIMAL(10,2) NOT NULL DEFAULT 150 AFTER extra_hour_rate;

UPDATE outstation_packages SET night_charge = 150;
UPDATE outstation_package_vehicle_prices SET night_charge = 150;
