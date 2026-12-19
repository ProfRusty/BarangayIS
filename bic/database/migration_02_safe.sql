-- Safe, re-runnable version of migration_02. Use this instead of migration_02_payments.sql.
USE bic_db;

-- 1. Treasurer role
ALTER TABLE users MODIFY role ENUM('captain','secretary','clerk','treasurer') NOT NULL DEFAULT 'clerk';

-- 2. Allow every status (old and new) while we convert data
ALTER TABLE certificate_requests
  MODIFY status ENUM('pending_approval','pending_payment','paid','approved','released','rejected') NOT NULL DEFAULT 'pending_approval';

-- 3. Add amount_due only if it is missing
SET @has_due = (SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'certificate_requests' AND column_name = 'amount_due');
SET @sql = IF(@has_due = 0, 'ALTER TABLE certificate_requests ADD COLUMN amount_due DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER or_number', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 4. Copy old fee values only if the old amount_paid column still exists
SET @has_paid = (SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'certificate_requests' AND column_name = 'amount_paid');
SET @sql = IF(@has_paid > 0, 'UPDATE certificate_requests SET amount_due = amount_paid WHERE amount_due = 0 AND amount_paid > 0', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 5. Old "approved" meant ready to release
UPDATE certificate_requests SET status = 'paid' WHERE status = 'approved';

-- 6. Final status list
ALTER TABLE certificate_requests
  MODIFY status ENUM('pending_approval','pending_payment','paid','released','rejected') NOT NULL DEFAULT 'pending_approval';

-- 7. Payments table (skipped if it already exists)
CREATE TABLE IF NOT EXISTS payments (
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

-- Check the result (run these separately if you like):
-- SHOW COLUMNS FROM certificate_requests;
-- SHOW TABLES LIKE 'payments';
