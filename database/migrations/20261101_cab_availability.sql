CREATE TABLE cabs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    vehicle_id VARCHAR(40) NOT NULL,
    vehicle_name VARCHAR(80) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Available',
    active_booking_id VARCHAR(32) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY cabs_active_booking_unique (active_booking_id),
    KEY cabs_availability (vehicle_id, status),
    CONSTRAINT cabs_status_check CHECK (status IN ('Available', 'Booked', 'On Trip', 'Maintenance'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO cabs (vehicle_id, vehicle_name, status, created_at, updated_at) VALUES
    ('swift', 'Swift Dzire', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('etios', 'Etios', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('ertiga', 'Ertiga', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('innova', 'Innova Crysta', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('rental_hatchback', 'Hatchback', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP());

ALTER TABLE bookings
    ADD COLUMN cab_id BIGINT UNSIGNED NULL AFTER customer_id,
    ADD KEY bookings_cab_id (cab_id),
    ADD CONSTRAINT bookings_cab_fk FOREIGN KEY (cab_id) REFERENCES cabs (id) ON DELETE RESTRICT;
