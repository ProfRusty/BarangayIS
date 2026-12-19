-- Run ONCE on an existing bic_db (fresh installs use schema.sql, which already includes this)
USE bic_db;

ALTER TABLE users MODIFY role ENUM('captain','secretary','clerk','treasurer') NOT NULL DEFAULT 'clerk';

ALTER TABLE certificate_requests
  MODIFY status ENUM('pending_approval','pending_payment','paid','approved','released','rejected') NOT NULL DEFAULT 'pending_approval',
  ADD COLUMN amount_due DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER or_number;

UPDATE certificate_requests SET amount_due = amount_paid;
UPDATE certificate_requests SET status = 'paid' WHERE status = 'approved';   -- old "approved" = ready to release

ALTER TABLE certificate_requests
  MODIFY status ENUM('pending_approval','pending_payment','paid','released','rejected') NOT NULL DEFAULT 'pending_approval';

CREATE TABLE payments (
  id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  certificate_request_id INT UNSIGNED NOT NULL UNIQUE,      -- one payment per certificate
  or_number              VARCHAR(30)  NOT NULL UNIQUE,      -- Official Receipt no.
  amount                 DECIMAL(10,2) NOT NULL,
  payment_date           DATE NOT NULL,
  received_by            INT UNSIGNED NOT NULL,
  remarks                VARCHAR(200) NULL,
  created_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pay_date (payment_date),
  CONSTRAINT fk_pay_cert FOREIGN KEY (certificate_request_id) REFERENCES certificate_requests(id),
  CONSTRAINT fk_pay_user FOREIGN KEY (received_by) REFERENCES users(id)
) ENGINE=InnoDB;
