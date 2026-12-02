CREATE TABLE IF NOT EXISTS local_trip_service_settings (
    id TINYINT UNSIGNED NOT NULL,
    branch_name VARCHAR(120) NOT NULL,
    branch_address VARCHAR(255) NOT NULL,
    latitude DECIMAL(10,7) NOT NULL,
    longitude DECIMAL(10,7) NOT NULL,
    max_radius_km DECIMAL(6,2) NOT NULL DEFAULT 6.00,
    radius_enabled TINYINT(1) NOT NULL DEFAULT 1,
    call_number VARCHAR(30) NOT NULL,
    whatsapp_number VARCHAR(30) NOT NULL,
    updated_by VARCHAR(100) NOT NULL DEFAULT 'system',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO local_trip_service_settings
    (id, branch_name, branch_address, latitude, longitude, max_radius_km, radius_enabled, call_number, whatsapp_number, updated_by)
VALUES
    (1, 'Katpadi Branch', 'Katpadi, Vellore, Tamil Nadu, India', 12.9698000, 79.1455000, 6.00, 1, '0416 2999 669', '919113052636', 'system')
ON DUPLICATE KEY UPDATE id = VALUES(id);
