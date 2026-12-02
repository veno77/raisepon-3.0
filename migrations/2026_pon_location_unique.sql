-- Resolve duplicate OLT/SLOT_ID/PORT_ID rows before running this migration.
SET @pon_location_unique_exists = (
  SELECT COUNT(*)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'PON'
    AND NON_UNIQUE = 0
  GROUP BY INDEX_NAME
  HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) = 'OLT,SLOT_ID,PORT_ID'
);

SET @pon_location_migration = IF(
  @pon_location_unique_exists > 0,
  'SELECT ''PON already has a unique location key''',
  'ALTER TABLE `PON` ADD UNIQUE KEY `uq_pon_location` (`OLT`, `SLOT_ID`, `PORT_ID`)'
);
PREPARE pon_location_statement FROM @pon_location_migration;
EXECUTE pon_location_statement;
DEALLOCATE PREPARE pon_location_statement;
