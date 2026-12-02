ALTER TABLE bookings
    ADD COLUMN trip_mode VARCHAR(20) NULL AFTER trip_type;

INSERT IGNORE INTO cabs (vehicle_id, vehicle_name, status, created_at, updated_at) VALUES
    ('wagon_r', 'Wagon R', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('tavera', 'Tavera', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('innova_standard', 'Innova', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP());
