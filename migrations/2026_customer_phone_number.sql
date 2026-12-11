SET @phone_number_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'CUSTOMERS'
    AND COLUMN_NAME = 'PHONE_NUMBER'
);

SET @egn_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'CUSTOMERS'
    AND COLUMN_NAME = 'EGN'
);

SET @phone_number_migration = CASE
  WHEN @phone_number_exists > 0 THEN
    'ALTER TABLE `CUSTOMERS` CHANGE COLUMN `PHONE_NUMBER` `EGN` varchar(32) DEFAULT NULL'
  WHEN @egn_exists > 0 THEN
    'ALTER TABLE `CUSTOMERS` MODIFY COLUMN `EGN` varchar(32) DEFAULT NULL'
  ELSE
    'ALTER TABLE `CUSTOMERS` ADD COLUMN `EGN` varchar(32) DEFAULT NULL AFTER `ADDRESS`'
END;
PREPARE phone_number_statement FROM @phone_number_migration;
EXECUTE phone_number_statement;
DEALLOCATE PREPARE phone_number_statement;
