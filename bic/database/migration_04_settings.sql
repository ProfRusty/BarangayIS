-- Setup screens (barangay profile, logo, fees) store their values here. Safe to run more than once.
USE bic_db;
CREATE TABLE IF NOT EXISTS settings (
  skey       VARCHAR(60) NOT NULL PRIMARY KEY,
  svalue     TEXT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_set_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
