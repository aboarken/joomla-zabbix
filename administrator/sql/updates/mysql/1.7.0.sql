-- 1.7.0: cache keys are compared exactly (binary collation), not case-insensitively.
ALTER TABLE `#__zabbix_cache` MODIFY `cache_key` VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
