-- Preserve any Outstation package edits made in the briefly misassigned table.
SET @has_local_package_pricing = (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'local_package_pricing'
);
SET @copy_misassigned_prices = IF(
    @has_local_package_pricing > 0,
    'UPDATE outstation_packages AS outstation JOIN local_package_pricing AS misplaced ON misplaced.hours = outstation.hours SET outstation.km_limit = misplaced.included_km, outstation.one_way_ac = misplaced.one_way_ac, outstation.one_way_non_ac = misplaced.one_way_non_ac, outstation.round_trip_ac = misplaced.round_trip_ac, outstation.round_trip_non_ac = misplaced.round_trip_non_ac, outstation.extra_km_rate = misplaced.extra_km_rate, outstation.extra_hour_rate = misplaced.extra_hour_rate, outstation.is_enabled = misplaced.is_enabled, outstation.updated_at = misplaced.updated_at, outstation.updated_by = misplaced.updated_by',
    'SELECT 1'
);
PREPARE copy_misassigned_prices_stmt FROM @copy_misassigned_prices;
EXECUTE copy_misassigned_prices_stmt;
DEALLOCATE PREPARE copy_misassigned_prices_stmt;

-- This table was created for package pricing by mistake; package pricing now belongs to Outstation.
DROP TABLE IF EXISTS local_package_pricing;
