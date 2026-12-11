SET @onu_device_type_column_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'CUSTOMERS'
    AND COLUMN_NAME = 'DEVICE_TYPE'
);

SET @onu_device_type_migration = IF(
  @onu_device_type_column_exists > 0,
  'SELECT ''CUSTOMERS.DEVICE_TYPE already exists''',
  'ALTER TABLE `CUSTOMERS` ADD COLUMN `DEVICE_TYPE` varchar(100) DEFAULT NULL AFTER `STATE_RF`'
);
PREPARE onu_device_type_statement FROM @onu_device_type_migration;
EXECUTE onu_device_type_statement;
DEALLOCATE PREPARE onu_device_type_statement;
