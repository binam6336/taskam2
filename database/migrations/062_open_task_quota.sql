ALTER TABLE `users` ADD COLUMN `task_quota_tier` ENUM('normal','special','professional') NOT NULL DEFAULT 'normal' AFTER `admin_role`;
