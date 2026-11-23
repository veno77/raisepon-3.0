-- Stop polling and resolve duplicate CUSTOMERS_ID rows before running this migration.
-- A failed unique-key creation leaves existing distance rows unchanged.
SET @onu_dist_unique_exists = (
  SELECT COUNT(*)
  FROM (
    SELECT INDEX_NAME
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'ONU_DIST'
      AND NON_UNIQUE = 0
    GROUP BY INDEX_NAME
    HAVING COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'CUSTOMERS_ID'
  ) AS unique_indexes
);

SET @onu_dist_migration = IF(
  @onu_dist_unique_exists > 0,
  'SELECT ''ONU_DIST already has a unique key on CUSTOMERS_ID''',
  'ALTER TABLE `ONU_DIST` ADD UNIQUE KEY `uq_onu_dist_customer` (`CUSTOMERS_ID`)'
);
PREPARE onu_dist_statement FROM @onu_dist_migration;
EXECUTE onu_dist_statement;
DEALLOCATE PREPARE onu_dist_statement;
