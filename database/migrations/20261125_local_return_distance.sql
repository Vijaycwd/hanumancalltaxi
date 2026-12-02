ALTER TABLE tariffs
    ADD COLUMN local_return_km DECIMAL(8,2) NULL AFTER included_km;

UPDATE tariffs
SET local_return_km = 10
WHERE trip_type = 'local';