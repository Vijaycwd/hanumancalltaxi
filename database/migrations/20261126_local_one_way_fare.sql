ALTER TABLE tariffs
    ADD COLUMN local_one_way_fare DECIMAL(10,2) NULL AFTER included_km;

UPDATE tariffs
SET local_one_way_fare = 200
WHERE trip_type = 'local' AND local_one_way_fare IS NULL;
