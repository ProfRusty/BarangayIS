-- Adds resident photos. Safe to run more than once.
USE bic_db;
SET @has = (SELECT COUNT(*) FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'residents' AND column_name = 'photo');
SET @sql = IF(@has = 0, 'ALTER TABLE residents ADD COLUMN photo VARCHAR(255) NULL AFTER resident_code', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
