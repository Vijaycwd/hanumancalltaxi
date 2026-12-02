ALTER TABLE tariffs
    ADD COLUMN included_km INT UNSIGNED NULL AFTER km_limit;

UPDATE tariffs
SET included_km = 4
WHERE trip_type = 'local';
