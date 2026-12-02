ALTER TABLE customers
    ADD COLUMN password_hash VARCHAR(255) NULL AFTER mobile;

DROP TABLE IF EXISTS otp_challenges;
