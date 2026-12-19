-- Barangay Information Center (BIC) - MySQL 8 / MariaDB 10.4+
CREATE DATABASE IF NOT EXISTS bic_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bic_db;

CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name     VARCHAR(120) NOT NULL,
  role          ENUM('captain','secretary','clerk','treasurer') NOT NULL DEFAULT 'clerk',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE households (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  household_no     VARCHAR(30) NOT NULL UNIQUE,
  purok            VARCHAR(50) NOT NULL,
  address_line     VARCHAR(200) NULL,
  head_resident_id INT UNSIGNED NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_hh_purok (purok)
) ENGINE=InnoDB;

CREATE TABLE residents (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  resident_code  VARCHAR(20) NOT NULL UNIQUE,            -- printed on QR / ID
  photo          VARCHAR(255) NULL,                      -- relative path under public/
  first_name     VARCHAR(60) NOT NULL,
  middle_name    VARCHAR(60) NULL,
  last_name      VARCHAR(60) NOT NULL,
  suffix         VARCHAR(10) NULL,
  birthdate      DATE NOT NULL,                          -- age is computed, never stored
  sex            ENUM('Male','Female') NOT NULL,
  civil_status   ENUM('Single','Married','Widowed','Separated','Annulled') NOT NULL DEFAULT 'Single',
  purok          VARCHAR(50) NOT NULL,
  household_id   INT UNSIGNED NULL,
  is_head        TINYINT(1) NOT NULL DEFAULT 0,
  contact_no     VARCHAR(30) NULL,
  occupation     VARCHAR(100) NULL,
  is_voter       TINYINT(1) NOT NULL DEFAULT 0,
  is_pwd         TINYINT(1) NOT NULL DEFAULT 0,
  is_solo_parent TINYINT(1) NOT NULL DEFAULT 0,
  is_4ps         TINYINT(1) NOT NULL DEFAULT 0,
  is_indigent    TINYINT(1) NOT NULL DEFAULT 0,
  resident_since SMALLINT UNSIGNED NULL,                 -- year
  ethnicity      VARCHAR(60) NULL,
  religion       VARCHAR(60) NULL,
  income_source  VARCHAR(60) NULL,
  profession     VARCHAR(100) NULL,
  has_business   TINYINT(1) NOT NULL DEFAULT 0,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,          -- 0 = moved out / deceased
  created_by     INT UNSIGNED NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_res_name (last_name, first_name),
  INDEX idx_res_purok (purok),
  INDEX idx_res_birth (birthdate),
  INDEX idx_res_flags (is_pwd, is_solo_parent, is_4ps, is_indigent),
  CONSTRAINT fk_res_hh   FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE SET NULL,
  CONSTRAINT fk_res_user FOREIGN KEY (created_by)   REFERENCES users(id)      ON DELETE SET NULL
) ENGINE=InnoDB;

ALTER TABLE households
  ADD CONSTRAINT fk_hh_head FOREIGN KEY (head_resident_id) REFERENCES residents(id) ON DELETE SET NULL;

CREATE TABLE benefit_programs (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(120) NOT NULL UNIQUE,
  description VARCHAR(255) NULL,
  criteria    ENUM('senior','pwd','solo_parent','fourps','indigent','all') NOT NULL,
  min_age     TINYINT UNSIGNED NULL,                     -- used by 'senior'
  is_active   TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE distribution_drives (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  program_id  INT UNSIGNED NOT NULL,
  title       VARCHAR(150) NOT NULL,
  drive_date  DATE NOT NULL,
  claim_basis ENUM('resident','household') NOT NULL DEFAULT 'resident',
  status      ENUM('open','closed') NOT NULL DEFAULT 'open',
  created_by  INT UNSIGNED NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_drive_status (status, drive_date),
  CONSTRAINT fk_drive_prog FOREIGN KEY (program_id) REFERENCES benefit_programs(id),
  CONSTRAINT fk_drive_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE benefit_claims (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  drive_id     INT UNSIGNED NOT NULL,
  resident_id  INT UNSIGNED NOT NULL,
  household_id INT UNSIGNED NULL,
  released_by  INT UNSIGNED NOT NULL,
  claimed_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  remarks      VARCHAR(200) NULL,
  UNIQUE KEY uq_claim_once (drive_id, resident_id),       -- DB-level double-claim guard
  INDEX idx_claim_hh (drive_id, household_id),
  CONSTRAINT fk_claim_drive FOREIGN KEY (drive_id)    REFERENCES distribution_drives(id) ON DELETE CASCADE,
  CONSTRAINT fk_claim_res   FOREIGN KEY (resident_id) REFERENCES residents(id),
  CONSTRAINT fk_claim_hh    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE SET NULL,
  CONSTRAINT fk_claim_user  FOREIGN KEY (released_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE blotter_records (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  case_no             VARCHAR(30) NOT NULL UNIQUE,
  complainant_name    VARCHAR(150) NOT NULL,
  respondent_resident_id INT UNSIGNED NULL,
  respondent_name     VARCHAR(150) NULL,
  incident_date       DATE NOT NULL,
  nature              VARCHAR(120) NOT NULL,
  details             TEXT NULL,
  status              ENUM('open','mediation','escalated','settled','dismissed') NOT NULL DEFAULT 'open',
  resolved_at         DATE NULL,
  resolution          VARCHAR(255) NULL,
  updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  recorded_by         INT UNSIGNED NULL,
  created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_blotter_resp (respondent_resident_id, status),
  CONSTRAINT fk_blot_res  FOREIGN KEY (respondent_resident_id) REFERENCES residents(id) ON DELETE SET NULL,
  CONSTRAINT fk_blot_user FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE certificate_requests (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  control_no       VARCHAR(25) NULL UNIQUE,
  resident_id      INT UNSIGNED NOT NULL,
  cert_type        VARCHAR(40) NOT NULL,
  purpose          VARCHAR(200) NULL,
  business_name    VARCHAR(150) NULL,
  business_address VARCHAR(200) NULL,
  or_number        VARCHAR(30) NULL,
  amount_due       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  status           ENUM('pending_approval','pending_payment','paid','released','rejected') NOT NULL DEFAULT 'pending_approval',
  blotter_flag     TINYINT(1) NOT NULL DEFAULT 0,
  override_note    VARCHAR(255) NULL,
  requested_by     INT UNSIGNED NOT NULL,
  approved_by      INT UNSIGNED NULL,
  issued_at        DATETIME NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_cert_status (status, created_at),
  INDEX idx_cert_res (resident_id),
  CONSTRAINT fk_cert_res  FOREIGN KEY (resident_id)  REFERENCES residents(id),
  CONSTRAINT fk_cert_req  FOREIGN KEY (requested_by) REFERENCES users(id),
  CONSTRAINT fk_cert_appr FOREIGN KEY (approved_by)  REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE payments (
  id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  certificate_request_id INT UNSIGNED NOT NULL UNIQUE,
  or_number              VARCHAR(30)  NOT NULL UNIQUE,
  amount                 DECIMAL(10,2) NOT NULL,
  payment_date           DATE NOT NULL,
  received_by            INT UNSIGNED NOT NULL,
  remarks                VARCHAR(200) NULL,
  created_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pay_date (payment_date),
  CONSTRAINT fk_pay_cert FOREIGN KEY (certificate_request_id) REFERENCES certificate_requests(id),
  CONSTRAINT fk_pay_user FOREIGN KEY (received_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE settings (
  skey       VARCHAR(60) NOT NULL PRIMARY KEY,
  svalue     TEXT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_set_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE certificate_types (
  code       VARCHAR(40)  NOT NULL PRIMARY KEY,
  name       VARCHAR(120) NOT NULL,
  fee        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  is_builtin TINYINT(1) NOT NULL DEFAULT 0,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 100,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO certificate_types (code, name, fee, is_builtin, sort_order) VALUES
 ('barangay_clearance', 'Barangay Clearance', 50, 1, 10),
 ('residency', 'Certificate of Residency', 50, 1, 20),
 ('indigency', 'Certificate of Indigency', 0, 1, 30),
 ('business_clearance', 'Business Clearance', 300, 1, 40);

CREATE TABLE audit_logs (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NULL,
  user_name  VARCHAR(120) NULL,
  action     VARCHAR(50)  NOT NULL,
  entity     VARCHAR(50)  NOT NULL,
  entity_id  INT UNSIGNED NULL,
  details    VARCHAR(500) NULL,
  ip_address VARCHAR(45)  NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_entity (entity, entity_id),
  INDEX idx_audit_time (created_at)
) ENGINE=InnoDB;

INSERT INTO benefit_programs (name, description, criteria, min_age) VALUES
 ('Social Pension for Indigent Senior Citizens','Seniors 60+','senior',60),
 ('AICS / Relief Goods','Indigent families','indigent',NULL),
 ('4Ps Beneficiary Support','Pantawid Pamilya members','fourps',NULL),
 ('PWD Assistance','Persons with disability','pwd',NULL),
 ('Solo Parent Assistance','Solo parents','solo_parent',NULL),
 ('General Relief (All Residents)','All active residents','all',NULL);
