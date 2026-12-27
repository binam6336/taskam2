<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Core;
use KarlixLaravel\Shared\Core\Pid;
use KarlixLaravel\Shared\Core\Log;
use KarlixLaravel\Shared\Database\DB;

/**
 * تغییرات افزایشی دیتابیس (migrationهای ۰۰۴ به بعد) که اگر روی سرور اجرا نشده باشند خودکار اعمال می‌شوند؛
 * تا جا انداختن یک migration دیگر به خطای ۵۰۰ ختم نشود. فقط ستون/جدول اضافه می‌کند و به داده‌ها دست نمی‌زند.
 * بعد از موفقیت یک فایل نشانه در storage/cache نوشته می‌شود تا بررسی در هر درخواست تکرار نشود.
 */
final class Schema
{
    public const VERSION = '063';

    /** [جدول، ستون، DDL افزودن، کوئری پس از افزودن (اختیاری)] */
    private const COLUMNS = [
        ['users', 'notification_preferences', 'ADD COLUMN `notification_preferences` TEXT NULL DEFAULT NULL AFTER `tour`', null],
        ['projects', 'workflow_config', 'ADD COLUMN `workflow_config` TEXT NULL DEFAULT NULL', null],
        ['tasks', 'workflow_state', 'ADD COLUMN `workflow_state` TEXT NULL DEFAULT NULL', null],
        ['tasks', 'reminder_every', 'ADD COLUMN `reminder_every` SMALLINT UNSIGNED NULL DEFAULT NULL AFTER `due_time`', null],
        ['tasks', 'reminder_unit', 'ADD COLUMN `reminder_unit` VARCHAR(8) NULL DEFAULT NULL AFTER `reminder_every`', null],
        ['projects', 'storage_limit_mb', 'ADD COLUMN `storage_limit_mb` INT UNSIGNED NULL DEFAULT NULL', null],
        ['storage_files', 'project_id', 'ADD COLUMN `project_id` INT UNSIGNED NULL DEFAULT NULL, ADD KEY `idx_storage_project` (`project_id`), ADD CONSTRAINT `fk_storage_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL', null],
        ['users', 'storage_limit_mb', 'ADD COLUMN `storage_limit_mb` INT UNSIGNED NULL DEFAULT NULL', null],
        ['users', 'storage_custom', 'ADD COLUMN `storage_custom` TINYINT(1) NOT NULL DEFAULT 0', null],
        ['tasks', 'recurrence_id', 'ADD COLUMN `recurrence_id` INT UNSIGNED NULL DEFAULT NULL, ADD KEY `idx_tasks_recurrence` (`recurrence_id`), ADD CONSTRAINT `fk_tasks_recurrence` FOREIGN KEY (`recurrence_id`) REFERENCES `task_recurrences` (`id`) ON DELETE SET NULL', null],
        ['tasks', 'recurrence_previous_id', 'ADD COLUMN `recurrence_previous_id` INT UNSIGNED NULL DEFAULT NULL, ADD UNIQUE KEY `uq_tasks_recurrence_previous` (`recurrence_previous_id`), ADD CONSTRAINT `fk_tasks_recurrence_previous` FOREIGN KEY (`recurrence_previous_id`) REFERENCES `tasks` (`id`) ON DELETE SET NULL', null],
        // 032 شناسه‌ی عمومی
        ['users', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_users_pid` (`pid`)", null],
        ['projects', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_projects_pid` (`pid`)", null],
        ['tasks', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_tasks_pid` (`pid`)", null],
        ['task_notes', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_task_notes_pid` (`pid`)", null],
        ['task_attachments', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_task_attachments_pid` (`pid`)", null],
        ['note_attachments', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_note_attachments_pid` (`pid`)", null],
        ['subjects', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_subjects_pid` (`pid`)", null],
        ['support_tickets', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_support_tickets_pid` (`pid`)", null],
        ['support_messages', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_support_messages_pid` (`pid`)", null],
        ['chat_messages', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_chat_messages_pid` (`pid`)", null],
        ['api_tokens', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_api_tokens_pid` (`pid`)", null],
        ['project_join_requests', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_project_join_requests_pid` (`pid`)", null],
        ['colleague_requests', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_colleague_requests_pid` (`pid`)", null],
        ['project_members', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_project_members_pid` (`pid`)", null],
        ['colleagues', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_colleagues_pid` (`pid`)", null],
        ['chat_requests', 'pid', "ADD COLUMN `pid` CHAR(12) NULL DEFAULT NULL AFTER `id`, ADD UNIQUE KEY `uq_chat_requests_pid` (`pid`)", null],
        // 031
        ['projects', 'is_sample', "ADD COLUMN `is_sample` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`", null],
        // 046 (v7.10، بار کاری): ظرفیت هفتگی پروژه و ظرفیت اختصاصی هر عضو
        ['projects', 'workload_capacity', "ADD COLUMN `workload_capacity` INT NOT NULL DEFAULT 12 AFTER `board_config`", null],
        ['subjects', 'project_id', "ADD COLUMN `project_id` INT UNSIGNED NULL DEFAULT NULL AFTER `user_id`, ADD KEY `idx_subjects_project` (`project_id`)", null],
        ['project_members', 'weekly_capacity', "ADD COLUMN `weekly_capacity` INT NULL DEFAULT NULL AFTER `board_limits`", null],
        // 045 (v7.9، صندوق بررسی): دسته‌های علت آخرین برگشت برای اصلاح
        ['tasks', 'rework_category', "ADD COLUMN `rework_category` VARCHAR(120) NULL DEFAULT NULL AFTER `rework_count`", null],
        // 044 (v7.7، DATA-002): اولین تحویل و تعداد برگشت برای اصلاح (KPI)؛ مقدار قدیمی‌ها از task_events
        ['tasks', 'first_delivered_at', "ADD COLUMN `first_delivered_at` TIMESTAMP NULL DEFAULT NULL AFTER `approved_by`, ADD COLUMN `rework_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `first_delivered_at`",
            "UPDATE `tasks` t SET t.`first_delivered_at` = COALESCE((SELECT MIN(e.`created_at`) FROM `task_events` e WHERE e.`task_id` = t.`id` AND e.`type` = 'board' AND (e.`data` LIKE '%\"to\":\"review\"%' OR e.`data` LIKE '%\"to\":\"done\"%')), t.`delivered_at`), t.`rework_count` = (SELECT COUNT(*) FROM `task_events` e WHERE e.`task_id` = t.`id` AND e.`type` = 'board' AND e.`data` LIKE '%\"to\":\"rework\"%')"],
        // 030
        ['users', 'last_active_at', "ADD COLUMN `last_active_at` DATETIME NULL DEFAULT NULL AFTER `last_login_ip`", null],
        // 029
        ['users', 'admin_role', "ADD COLUMN `admin_role` VARCHAR(20) NULL DEFAULT NULL AFTER `admin_permissions`", null],
        ['users', 'task_quota_tier', "ADD COLUMN `task_quota_tier` ENUM('normal','special','professional') NOT NULL DEFAULT 'normal' AFTER `admin_role`", null],
        // 028
        ['tasks', 'delivered_at', "ADD COLUMN `delivered_at` TIMESTAMP NULL DEFAULT NULL AFTER `completed_at`, ADD COLUMN `delivered_by` INT UNSIGNED NULL DEFAULT NULL AFTER `delivered_at`, ADD COLUMN `approved_by` INT UNSIGNED NULL DEFAULT NULL AFTER `delivered_by`", null],
        // 027
        ['tasks', 'blocked_at', "ADD COLUMN `blocked_at` TIMESTAMP NULL DEFAULT NULL AFTER `archived_at`, ADD COLUMN `blocked_by` INT UNSIGNED NULL DEFAULT NULL AFTER `blocked_at`, ADD KEY `idx_tasks_blocked` (`blocked_at`)", null],
        ['projects', 'blocked_at', "ADD COLUMN `blocked_at` TIMESTAMP NULL DEFAULT NULL AFTER `status`, ADD COLUMN `blocked_by` INT UNSIGNED NULL DEFAULT NULL AFTER `blocked_at`", null],
        // 026
        ['tasks', 'is_quick', "ADD COLUMN `is_quick` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_completed`", null],
        // 025
        ['user_sessions', 'reauth_at', "ADD COLUMN `reauth_at` INT UNSIGNED NULL DEFAULT NULL AFTER `last_activity`", null],
        // 008
        ['support_messages', 'attachment', "ADD COLUMN `attachment` VARCHAR(255) NULL DEFAULT NULL AFTER `message`, ADD COLUMN `attachment_name` VARCHAR(255) NULL DEFAULT NULL AFTER `attachment`, ADD COLUMN `attachment_size` INT UNSIGNED NULL DEFAULT NULL AFTER `attachment_name`, ADD KEY `idx_sm_attachment` (`attachment`)", null],
        // 004
        ['projects', 'priority_type', "ADD COLUMN `priority_type` ENUM('category','percent') NOT NULL DEFAULT 'category' AFTER `max_members`", null],
        ['tasks', 'priority_percent', 'ADD COLUMN `priority_percent` TINYINT UNSIGNED NULL DEFAULT NULL AFTER `priority`',
            "UPDATE `tasks` SET `priority_percent` = CASE `priority` WHEN 'low' THEN 25 WHEN 'high' THEN 75 ELSE 50 END WHERE `priority_percent` IS NULL"],
        ['users', 'task_link_access', "ADD COLUMN `task_link_access` ENUM('members','colleagues','me','all') NOT NULL DEFAULT 'members' AFTER `project_join_requires_approval`", null],
        // 005
        ['users', 'theme', "ADD COLUMN `theme` VARCHAR(20) NOT NULL DEFAULT 'dark' AFTER `quick_links`", null],
        // 006
        ['chat_messages', 'forwarded_from', 'ADD COLUMN `forwarded_from` INT UNSIGNED NULL DEFAULT NULL AFTER `attachment_type`', null],
        // 009
        ['project_members', 'task_permissions', 'ADD COLUMN `task_permissions` TEXT NULL DEFAULT NULL AFTER `permissions`', null],
        // 010
        ['tasks', 'board_status', "ADD COLUMN `board_status` ENUM('backlog','todo','in_progress','blocked','review','done') NOT NULL DEFAULT 'todo' AFTER `is_completed`",
            "UPDATE `tasks` SET `board_status` = 'done' WHERE `is_completed` = 1"],
        ['tasks', 'blocked_reason', 'ADD COLUMN `blocked_reason` VARCHAR(255) NULL DEFAULT NULL AFTER `board_status`', null],
        ['tasks', 'board_moved_at', 'ADD COLUMN `board_moved_at` TIMESTAMP NULL DEFAULT NULL AFTER `blocked_reason`', null],
        // 011
        ['project_members', 'board_permissions', 'ADD COLUMN `board_permissions` TEXT NULL DEFAULT NULL AFTER `task_permissions`', null],
        // 012
        ['project_members', 'board_view_users', 'ADD COLUMN `board_view_users` TEXT NULL DEFAULT NULL AFTER `board_permissions`', null],
        // 013
        ['tasks', 'archived_at', 'ADD COLUMN `archived_at` TIMESTAMP NULL DEFAULT NULL AFTER `board_moved_at`, ADD KEY `idx_tasks_archived` (`archived_at`)', null],
        // 014
        ['users', 'tour', "ADD COLUMN `tour` VARCHAR(20) NULL DEFAULT NULL AFTER `theme`", "UPDATE `users` SET `tour` = 'done'"],
        // 016
        ['project_members', 'board_limits', 'ADD COLUMN `board_limits` TEXT NULL DEFAULT NULL AFTER `board_view_users`', null],
        // 018
        ['api_tokens', 'scope', "ADD COLUMN `scope` ENUM('read','write') NOT NULL DEFAULT 'write' AFTER `token_prefix`", null],
        // 023
        ['users', 'board_order', 'ADD COLUMN `board_order` VARCHAR(255) NULL DEFAULT NULL AFTER `tour`', null],
        ['texts', 'color', "ADD COLUMN `color` VARCHAR(12) NOT NULL DEFAULT 'yellow' AFTER `content`", null],   // ۰۳۹: رنگ یادداشت
        // ۰۴۰ بورد اختصاصی هر پروژه و تسک محرمانه
        ['projects', 'board_config', 'ADD COLUMN `board_config` TEXT NULL DEFAULT NULL AFTER `priority_type`', null],
        ['tasks', 'is_confidential', 'ADD COLUMN `is_confidential` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_quick`', null],
        // ۰۵۱ تلاش مجدد خودکار کارلیکس
        ['ai_requests', 'attempts', 'ADD COLUMN `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `tokens`', null],
        ['ai_requests', 'retry_at', 'ADD COLUMN `retry_at` TIMESTAMP NULL DEFAULT NULL AFTER `attempts`', null],
        ['ai_board_sessions', 'progress', 'ADD COLUMN `progress` VARCHAR(20) NULL DEFAULT NULL AFTER `busy_at`', null],
        ['ai_board_sessions', 'pending_ref', 'ADD COLUMN `pending_ref` CHAR(16) NULL DEFAULT NULL AFTER `progress`', null],
        ['ai_board_messages', 'client_ref', 'ADD COLUMN `client_ref` CHAR(16) NULL DEFAULT NULL AFTER `real_user_id`', null],
    ];

    /** مقدارهای تازه‌ی ENUM: [جدول، ستون، مقداری که باید باشد، DDL] */
    private const ENUMS = [
        // 008
        ['support_tickets', 'status', 'in_progress', "MODIFY `status` ENUM('open','in_progress','answered','closed') NOT NULL DEFAULT 'open'"],
        // 021 (مقدار rework) از v6.1 با تبدیل ستون به VARCHAR در TYPES جایگزین شد
    ];

    /**
     * تغییر نوع ستون (v6.1): [جدول، ستون، پیشوند نوع مطلوب، DDL]؛ اگر نوع فعلی با این پیشوند شروع نشود اعمال می‌شود.
     * tasks.board_status: ستون‌های بورد هر پروژه قابل تعریف‌اند (BoardConfig)، پس ENUM ← VARCHAR.
     */
    private const TYPES = [
        ['tasks', 'title', 'mediumtext', 'MODIFY `title` MEDIUMTEXT NOT NULL'],
        ['tasks', 'description', 'mediumtext', 'MODIFY `description` MEDIUMTEXT NULL'],
        ['projects', 'description', 'mediumtext', 'MODIFY `description` MEDIUMTEXT NULL'],
        ['texts', 'title', 'mediumtext', 'MODIFY `title` MEDIUMTEXT NOT NULL'],
        ['texts', 'content', 'mediumtext', 'MODIFY `content` MEDIUMTEXT NOT NULL'],
        ['task_notes', 'note', 'mediumtext', 'MODIFY `note` MEDIUMTEXT NOT NULL'],
        ['support_messages', 'message', 'mediumtext', 'MODIFY `message` MEDIUMTEXT NOT NULL'],

        ['tasks', 'board_status', 'varchar', "MODIFY `board_status` VARCHAR(24) NOT NULL DEFAULT 'backlog'"],
    ];

    /**
     * حذف ستون (v7.0؛ حذف قابلیت): [جدول، ستون، DDL]؛ فقط اگر ستون هنوز هست (نصب تازه آن را ندارد). بعد از DATA اجرا می‌شود.
     */
    private const DROP_COLUMNS = [
        ['subjects', 'blocked_at', 'DROP COLUMN `blocked_at`', null],
        ['subjects', 'blocked_by', 'DROP COLUMN `blocked_by`', null],
        // تسکِ گروهی بی‌مسئول ← مسئول = سازنده‌ی تسک (پیش از حذف ستون)
        ['tasks', 'assignee_group_id', 'DROP COLUMN `assignee_group_id`', 'UPDATE `tasks` SET `assignee_id` = `user_id` WHERE `assignee_id` IS NULL AND `assignee_group_id` IS NOT NULL'],
        ['tasks', 'group_head_approval', 'DROP COLUMN `group_head_approval`', null],
    ];

    /** ایندکس جدید روی جدول موجود (v7.26): [جدول، نام ایندکس، DDL]؛ اگر ایندکس نیست اعمال می‌شود */
    private const INDEXES = [
        ['ai_usage', 'idx_ai_usage_user_status', 'ADD KEY `idx_ai_usage_user_status` (`user_id`, `status`, `created_at`)'],
    ];

    /** تغییر یک‌باره‌ی داده‌ها: [شناسه، فایل migration]؛ هر کدام فقط یک بار (فایل نشانه‌ی data-<شناسه> در storage/cache) */
    /** اصلاح داده‌ی یک‌باره با کد PHP (وقتی SQL خالی کافی نیست)؛ نشانه‌ی storage/cache/data-<id> */
    private const PHP_DATA = [
        ['056', [\KarlixLaravel\Shared\Domain\StorageQuota::class, 'backfill']],
        ['057', [\KarlixLaravel\Shared\Domain\StorageQuota::class, 'migrateProjects']],
        ['047', [\KarlixLaravel\Shared\Persistence\Repositories\SubjectModel::class, 'migrateToProjects']],     // لیبل‌ها در سطح پروژه (v7.12)
        ['053', [\KarlixLaravel\Shared\Domain\AI\Services\Quota::class, 'refundFailed']],         // برگرداندن سهمیه‌ی خطاهای 429/5xx (v7.26، AI-01)
    ];

    private const DATA = [
        ['022', '022_member_board_perms.sql'],
        ['025', '025_chat_requests_block_ghosts.sql'],
        ['027', '027_block_instead_of_delete.sql'],
        ['028', '028_task_delivery_review.sql'],
        ['029', '029_admin_roles.sql'],
        ['030', '030_user_last_active.sql'],
        ['031', '031_sample_projects.sql'],
        ['038', '038_drop_call_requests.sql'],
        ['040', '040_project_boards.sql'],
        ['041', '041_drop_groups.sql'],
        ['042', '042_admin_access.sql'],
        ['043', '043_rebrand_karlix.sql'],
    ];

    /** جدول‌های جدید: [نام، فایل migration] (همه‌ی DDL زمان اجرا فقط همین‌جاست و با SCHEMA_AUTO=false خاموش می‌شود) */
    private const TABLES = [
        ['project_meetings', '059_project_meetings.sql'],
        ['meeting_members', '059_project_meetings.sql'],
        ['meeting_messages', '059_project_meetings.sql'],
        ['meeting_webhook_events', '059_project_meetings.sql'],
        ['storage_files', '056_storage_quota.sql'],
        ['task_recurrences', '055_recurring_tasks.sql'],
        ['chat_history_clears', '006_chat_forward_and_clear.sql'],
        ['push_subscriptions', '007_push_subscriptions.sql'],
        ['chat_requests', '025_chat_requests_block_ghosts.sql'],
        ['colleague_block_ghosts', '025_chat_requests_block_ghosts.sql'],
        ['content_texts', '015_content_texts.sql'],
        ['task_events', '017_task_events.sql'],
        ['user_sessions', '019_user_sessions.sql'],
        ['task_mentions', '020_task_mentions.sql'],
        ['impersonations', '033_impersonations.sql'],
        ['admin_logs', '034_admin_logs.sql'],
        ['task_viewers', '040_project_boards.sql'],
        ['ai_requests', '048_ai_requests.sql'],
        ['ai_board_sessions', '049_ai_board.sql'],
        ['ai_board_messages', '049_ai_board.sql'],
        ['ai_result_sets', '049_ai_board.sql'],
        ['ai_actions', '049_ai_board.sql'],
        ['ai_exports', '049_ai_board.sql'],
        ['ai_quotas', '050_ai_quota.sql'],
        ['ai_usage', '050_ai_quota.sql'],
        ['ai_usage_counters', '050_ai_quota.sql'],
        ['ai_queue', '053_ai_queue.sql'],
    ];

    /** تغییرات دیتابیس این نسخه هنوز کامل اعمال نشده؟ (برای مستندات پنل وقتی SCHEMA_AUTO خاموش است) */
    public static function pending(): bool
    {
        return !is_file(STORAGE_PATH . '/cache/schema-' . self::VERSION);
    }

    /** خطاهای آخرین اجرای ناموفق (برای مستندات پنل و php bin/migrate.php) */
    public static function lastErrors(): array
    {
        $f = STORAGE_PATH . '/cache/schema-errors.json';
        $d = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
        return is_array($d) ? $d : [];
    }

    /** ستون‌ها/جدول‌های این نسخه که در دیتابیس نیستند (بررسی واقعی، مستقل از فایل نشانه) */
    public static function missing(): array
    {
        $out = [];
        try {
            $cols = [];
            foreach (DB::all('SELECT table_name AS t, column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE()') as $r) {
                $cols[strtolower((string) $r['t']) . '.' . strtolower((string) $r['c'])] = true;
            }
            foreach (self::COLUMNS as [$table, $col]) {
                if (!isset($cols[$table . '.' . $col])) {
                    $out[] = $table . '.' . $col;
                }
            }
            foreach (self::INDEXES as [$table, $index]) {
                if (isset($cols[$table . '.id']) && (int) DB::value('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?', [$table, $index]) === 0) {
                    $out[] = $table . ' (ایندکس ' . $index . ')';
                }
            }
            foreach (self::TABLES as [$table]) {
                if (!isset($cols[$table . '.id']) && (int) DB::value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]) === 0) {
                    $out[] = $table;
                }
            }
        } catch (\Throwable $e) {
            $out[] = 'information_schema: ' . $e->getMessage();
        }
        return $out;
    }

    /**
     * اعمال تغییرات افزایشی. $force: بدون توجه به فایل نشانه (php bin/migrate.php --force)؛ $report: گزارش هر مرحله (CLI).
     * خطاها هم در storage/logs/database/ و هم در storage/cache/schema-errors.json ثبت می‌شوند تا در «مستندات پنل» دیده شوند.
     */
    public static function ensure(bool $force = false, ?callable $report = null): void
    {
        $flag = STORAGE_PATH . '/cache/schema-' . self::VERSION;
        if (!$force && is_file($flag)) {
            return;
        }
        $say = $report ?? static function (string $m): void {
        };
        $errors = [];
        $fail = static function (string $what, \Throwable $e) use (&$errors, $say): void {
            $errors[] = $what . ' — ' . $e->getMessage();
            $say('✗ ' . $what . ' — ' . $e->getMessage());
            Log::error(new \RuntimeException('schema: ' . $what . ' — ' . $e->getMessage(), 0, $e), 'database');
        };
        $ok = true;
        try {
            // اول جدول‌های جدید (v5.12.1): ستون‌های بعدی ممکن است مال همین جدول‌ها باشند (مثل project_groups.blocked_at)؛
            // قبلاً ستون‌ها اول اجرا می‌شدند و روی سرور تازه خطای «جدول نیست» و تغییرات ناقص می‌ماند
            foreach (self::TABLES as [$table, $file]) {
                if ((int) DB::value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]) > 0) {
                    continue;
                }
                $sql = (string) @file_get_contents(BASE_PATH . '/database/migrations/' . $file);
                if (preg_match('/CREATE TABLE IF NOT EXISTS `' . preg_quote($table, '/') . '`.*?;/s', $sql, $m)) {
                    try {
                        DB::run($m[0]);
                        $say('✓ جدول ' . $table . ' ساخته شد');
                    } catch (\Throwable $e) {
                        $ok = false;
                        $fail('جدول ' . $table, $e);
                    }
                }
            }
            $cols = [];
            foreach (DB::all('SELECT table_name AS t, column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE()') as $r) {
                $cols[strtolower((string) $r['t']) . '.' . strtolower((string) $r['c'])] = true;
            }
            foreach (self::COLUMNS as [$table, $col, $ddl, $after]) {
                if (isset($cols[$table . '.' . $col])) {
                    continue;
                }
                try {
                    DB::run('ALTER TABLE `' . $table . '` ' . $ddl);
                    if ($after !== null) {
                        DB::run($after);
                    }
                    $say('✓ ستون ' . $table . '.' . $col . ' اضافه شد');
                } catch (\Throwable $e) {
                    $ok = false;
                    $fail('ستون ' . $table . '.' . $col, $e);
                }
            }
            foreach (self::TYPES as [$table, $col, $prefix, $ddl]) {
                $type = strtolower((string) DB::value('SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$table, $col]));
                if ($type === '' || strpos($type, $prefix) === 0) {
                    continue;
                }
                try {
                    DB::run('ALTER TABLE `' . $table . '` ' . $ddl);
                    $say('✓ نوع ' . $table . '.' . $col . ' به ' . $prefix . ' تغییر کرد');
                } catch (\Throwable $e) {
                    $ok = false;
                    $fail('تغییر نوع ' . $table . '.' . $col, $e);
                }
            }
            foreach (self::ENUMS as [$table, $col, $value, $ddl]) {
                $type = (string) DB::value('SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$table, $col]);
                if ($type === '' || strpos($type, "'" . $value . "'") !== false) {
                    continue;
                }
                try {
                    DB::run('ALTER TABLE `' . $table . '` ' . $ddl);
                    $say('✓ مقدار ' . $value . ' به ' . $table . '.' . $col . ' اضافه شد');
                } catch (\Throwable $e) {
                    $ok = false;
                    $fail('مقدار ENUM ' . $table . '.' . $col, $e);
                }
            }
            foreach (self::INDEXES as [$table, $index, $ddl]) {
                if ((int) DB::value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]) === 0
                    || (int) DB::value('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?', [$table, $index]) > 0) {
                    continue;
                }
                try {
                    DB::run('ALTER TABLE `' . $table . '` ' . $ddl);
                    $say('✓ ایندکس ' . $table . '.' . $index . ' اضافه شد');
                } catch (\Throwable $e) {
                    $ok = false;
                    $fail('ایندکس ' . $table . '.' . $index, $e);
                }
            }
            // ساخت pid ردیف‌های بدون شناسه‌ی عمومی (v5.0)
            try {
                Pid::backfill($say);
            } catch (\Throwable $e) {
                $ok = false;
                $fail('شناسه‌ی عمومی', $e);
            }
            foreach (self::DATA as [$id, $file]) {
                $dflag = STORAGE_PATH . '/cache/data-' . $id;
                if (is_file($dflag)) {
                    continue;
                }
                $sql = (string) @file_get_contents(BASE_PATH . '/database/migrations/' . $file);
                try {
                    // داده: UPDATE/INSERT/DELETE؛ حذف قابلیت (v6.0): فقط DROP TABLE IF EXISTS
                    foreach (preg_match_all('/^(UPDATE|INSERT|DELETE|DROP TABLE IF EXISTS)\b.*?;/ms', $sql, $m) ? $m[0] : [] as $q) {
                        DB::run(rtrim($q, ';'));
                    }
                    @file_put_contents($dflag, date('c'));
                    $say('✓ اصلاح داده ' . $id . ' اجرا شد');
                } catch (\Throwable $e) {
                    $ok = false;
                    $fail('اصلاح داده ' . $id, $e);
                }
            }
            $ran = false;
            foreach (self::PHP_DATA as [$id, $fn]) {
                $dflag = STORAGE_PATH . '/cache/data-' . $id;
                if (is_file($dflag)) {
                    continue;
                }
                try {
                    DB::transaction(static function () use ($fn): void {
                        $fn();
                    });
                    @file_put_contents($dflag, date('c'));
                    $ran = true;
                    $say('✓ اصلاح داده ' . $id . ' اجرا شد');
                    Log::info('schema.data', ['step' => $id]);
                } catch (\Throwable $e) {
                    $ok = false;
                    $fail('اصلاح داده ' . $id, $e);
                }
            }
            if ($ran) {
                Pid::backfill($say);                               // ردیف‌هایی که اصلاح داده با INSERT خام ساخته
            }
            foreach (self::DROP_COLUMNS as [$table, $col, $ddl, $before]) {
                if (!DB::value('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$table, $col])) {
                    continue;
                }
                try {
                    if ($before !== null) {
                        DB::run($before);
                    }
                    // ایندکسی که فقط با همین ستون شروع می‌شود اول حذف شود (MySQL قدیمی ستون ایندکس‌دار چندستونی را حذف نمی‌کند)
                    foreach (DB::column('SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND index_name <> \'PRIMARY\'', [$table, $col]) as $ix) {
                        DB::run('ALTER TABLE `' . $table . '` DROP INDEX `' . str_replace('`', '', (string) $ix) . '`');
                    }
                    DB::run('ALTER TABLE `' . $table . '` ' . $ddl);
                    $say('✓ ستون ' . $table . '.' . $col . ' حذف شد');
                } catch (\Throwable $e) {
                    $ok = false;
                    $fail('حذف ستون ' . $table . '.' . $col, $e);
                }
            }
        } catch (\Throwable $e) {
            $ok = false;
            $fail('بررسی دیتابیس', $e);
        }
        $ef = STORAGE_PATH . '/cache/schema-errors.json';
        if ($ok) {
            if (@file_put_contents($flag, date('c')) === false) {
                $say('! فایل نشانه ' . $flag . ' نوشته نشد (پوشه‌ی storage/cache قابل نوشتن نیست؛ بررسی در هر درخواست تکرار می‌شود)');
            }
            @unlink($ef);
            Log::info('schema.ensured', ['version' => self::VERSION, 'force' => $force]);
        } else {
            Log::warning('schema.failed', ['version' => self::VERSION, 'errors' => count($errors)]);
            @file_put_contents($ef, json_encode(['at' => date('c'), 'version' => self::VERSION, 'errors' => $errors], JSON_UNESCAPED_UNICODE));
        }
    }
}
