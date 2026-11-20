-- Run once on existing deployments before enabling password_hash() authentication.
ALTER TABLE `ACCOUNTS` MODIFY `PASSWORD` varchar(255) NOT NULL;
