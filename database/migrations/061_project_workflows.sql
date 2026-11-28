-- فرآیند مستقل پروژه؛ داده‌های قبلی و صف بررسی فعلی دست‌نخورده می‌مانند.
ALTER TABLE `projects` ADD COLUMN `workflow_config` TEXT NULL DEFAULT NULL;
ALTER TABLE `tasks` ADD COLUMN `workflow_state` TEXT NULL DEFAULT NULL;
