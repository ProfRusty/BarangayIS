-- Fee items (built-in certificates + your own). Run migration_04_settings.sql first. Safe to run more than once.
USE bic_db;

CREATE TABLE IF NOT EXISTS certificate_types (
  code       VARCHAR(40)  NOT NULL PRIMARY KEY,
  name       VARCHAR(120) NOT NULL,
  fee        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  is_builtin TINYINT(1) NOT NULL DEFAULT 0,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 100,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

ALTER TABLE certificate_requests MODIFY cert_type VARCHAR(40) NOT NULL;

-- Built-in certificates keep any fee you already saved in Setup
INSERT IGNORE INTO certificate_types (code, name, fee, is_builtin, is_active, sort_order) VALUES
 ('barangay_clearance', 'Barangay Clearance',        COALESCE((SELECT CAST(svalue AS DECIMAL(10,2)) FROM settings WHERE skey = 'fee_barangay_clearance'), 50),  1, 1, 10),
 ('residency',          'Certificate of Residency',  COALESCE((SELECT CAST(svalue AS DECIMAL(10,2)) FROM settings WHERE skey = 'fee_residency'), 50),           1, 1, 20),
 ('indigency',          'Certificate of Indigency',  COALESCE((SELECT CAST(svalue AS DECIMAL(10,2)) FROM settings WHERE skey = 'fee_indigency'), 0),            1, 1, 30),
 ('business_clearance', 'Business Clearance',        COALESCE((SELECT CAST(svalue AS DECIMAL(10,2)) FROM settings WHERE skey = 'fee_business_clearance'), 300), 1, 1, 40);
