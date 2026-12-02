-- Set the initial configurable One Way outstation rate to ₹13/km.
-- Admin > Pricing can change the rate later for each cab and AC type.
UPDATE tariffs
SET rate_per_km = 13.00
WHERE trip_type = 'outstation_oneway';
