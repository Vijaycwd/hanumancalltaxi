CREATE TABLE trip_cab_availability (
    trip_type VARCHAR(32) NOT NULL,
    cab_key VARCHAR(50) NOT NULL,
    is_available TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (trip_type, cab_key),
    CONSTRAINT trip_cab_availability_trip_check CHECK (trip_type IN ('local', 'rental', 'outstation_oneway', 'outstation_round', 'airport'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
