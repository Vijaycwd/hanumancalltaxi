CREATE TABLE customers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    mobile VARCHAR(16) NOT NULL,
    password_hash VARCHAR(255) NULL,
    email VARCHAR(254) NULL,
    is_blocked TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY customers_mobile_unique (mobile)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_push_subscriptions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id BIGINT UNSIGNED NOT NULL,
    endpoint_hash CHAR(64) NOT NULL,
    subscription_json TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY admin_push_endpoint_hash_unique (endpoint_hash),
    KEY admin_push_customer_created (customer_id, created_at),
    CONSTRAINT admin_push_customer_fk FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    ('wagon_r', 'Wagon R', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('swift', 'Swift Dzire', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('etios', 'Etios', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('tavera', 'Tavera', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('ertiga', 'Ertiga', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('innova_standard', 'Innova', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('innova', 'Innova Crysta', 'Available', UTC_TIMESTAMP(), UTC_TIMESTAMP());

CREATE TABLE bookings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id VARCHAR(32) NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    cab_id BIGINT UNSIGNED NULL,
    pickup VARCHAR(300) NOT NULL,
    destination VARCHAR(300) NOT NULL,
    departure_at DATETIME NOT NULL,
    return_at DATETIME NULL,
    service_type VARCHAR(20) NOT NULL,
    trip_type VARCHAR(20) NOT NULL,
    trip_mode VARCHAR(20) NULL,
    passengers TINYINT UNSIGNED NOT NULL,
    vehicle_id VARCHAR(40) NOT NULL DEFAULT '',
    vehicle_name VARCHAR(80) NOT NULL DEFAULT '',
    ac_type VARCHAR(20) NULL,
    rental_hours SMALLINT UNSIGNED NULL,
    outstation_package_hours SMALLINT UNSIGNED NULL,
    route_distance_km DECIMAL(8,2) NULL,
    outbound_km DECIMAL(8,2) NULL,
    return_km DECIMAL(8,2) NULL,
    fare DECIMAL(10,2) NULL,
    fare_pending TINYINT(1) NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    driver_name VARCHAR(120) NULL,
    driver_mobile VARCHAR(16) NULL,
    driver_vehicle VARCHAR(120) NULL,
    whatsapp VARCHAR(30) NULL,
    notes VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY bookings_booking_id_unique (booking_id),
    KEY bookings_customer_created (customer_id, created_at),
    KEY bookings_cab_id (cab_id),
    KEY bookings_status (status),
    CONSTRAINT bookings_customer_fk FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE RESTRICT,
    CONSTRAINT bookings_cab_fk FOREIGN KEY (cab_id) REFERENCES cabs (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE outstation_packages (
    id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    hours TINYINT UNSIGNED NOT NULL,
    km_limit SMALLINT UNSIGNED NOT NULL,
    one_way_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    one_way_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    drop_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    drop_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    round_trip_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    round_trip_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    extra_km_rate_ac DECIMAL(10,2) NOT NULL DEFAULT 13,
    extra_km_rate_non_ac DECIMAL(10,2) NOT NULL DEFAULT 13,
    extra_hour_rate DECIMAL(10,2) NOT NULL DEFAULT 100,
    night_charge DECIMAL(10,2) NOT NULL DEFAULT 150,
    is_enabled TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by VARCHAR(50) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY outstation_packages_km_limit_unique (km_limit)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO outstation_packages
    (hours, km_limit, one_way_ac, one_way_non_ac, drop_ac, drop_non_ac, round_trip_ac, round_trip_non_ac, extra_km_rate_ac, extra_km_rate_non_ac, extra_hour_rate, night_charge, is_enabled)
VALUES
    (1, 10, 330, 300, 330, 300, 350, 320, 13, 13, 100, 150, 1),
    (2, 20, 490, 450, 490, 450, 520, 480, 13, 13, 100, 150, 1),
    (3, 30, 690, 630, 690, 630, 730, 670, 13, 13, 100, 150, 1),
    (4, 50, 920, 850, 920, 850, 1000, 920, 13, 13, 100, 150, 1),
    (5, 96, 1518, 1400, 1518, 1400, 1650, 1520, 13, 13, 100, 150, 1),
    (6, 142, 2116, 1950, 2116, 1950, 2300, 2120, 13, 13, 100, 150, 1),
    (7, 188, 2714, 2500, 2714, 2500, 2950, 2720, 13, 13, 100, 150, 1),
    (8, 234, 3312, 3050, 3312, 3050, 3600, 3320, 13, 13, 100, 150, 1),
    (9, 280, 3910, 3600, 3910, 3600, 4250, 3920, 13, 13, 100, 150, 1),
    (10, 326, 4508, 4150, 4508, 4150, 4900, 4520, 13, 13, 100, 150, 1),
    (11, 372, 5106, 4700, 5106, 4700, 5550, 5120, 13, 13, 100, 150, 1),
    (12, 418, 5704, 5250, 5704, 5250, 6200, 5720, 13, 13, 100, 150, 1);

CREATE TABLE outstation_package_vehicle_prices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    package_id SMALLINT UNSIGNED NOT NULL,
    cab_key VARCHAR(50) NOT NULL,
    one_way_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    one_way_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    drop_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    drop_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    round_trip_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    round_trip_non_ac DECIMAL(10,2) NOT NULL DEFAULT 0,
    extra_km_rate_ac DECIMAL(10,2) NOT NULL DEFAULT 13,
    extra_km_rate_non_ac DECIMAL(10,2) NOT NULL DEFAULT 13,
    extra_hour_rate DECIMAL(10,2) NOT NULL DEFAULT 100,
    night_charge DECIMAL(10,2) NOT NULL DEFAULT 150,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by VARCHAR(50) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY outstation_package_vehicle_unique (package_id, cab_key),
    KEY outstation_package_vehicle_cab (cab_key),
    CONSTRAINT outstation_package_vehicle_package_fk FOREIGN KEY (package_id)
        REFERENCES outstation_packages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
