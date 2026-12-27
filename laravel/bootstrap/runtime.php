<?php
declare(strict_types=1);
// توابع و قراردادهای قدیمی داده، پیش از helperهای Laravel بارگذاری می‌شوند.
if (!defined('BASE_PATH')) define('BASE_PATH', dirname(__DIR__, 2));
if (!defined('APP_PATH')) define('APP_PATH', BASE_PATH . '/laravel/app');
if (!defined('STORAGE_PATH')) define('STORAGE_PATH', BASE_PATH . '/storage');
spl_autoload_register(static function (string $class): void {
    foreach (['KarlixLaravel\\' => BASE_PATH . '/laravel/app/'] as $prefix => $directory) {
        if (str_starts_with($class, $prefix)) {
            $file = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) require_once $file;
            return;
        }
    }
});
// نگاشت سازگاری نام کلاس‌های ابزارها/serialization قدیمی؛ هیچ فایل MVC بارگذاری نمی‌شود.
spl_autoload_register(static function (string $class): void {
    static $aliases = null;
    $aliases ??= require __DIR__ . '/class-map.php';
    if (isset($aliases[$class]) && $aliases[$class] !== $class) class_alias($aliases[$class], $class);
});
require_once BASE_PATH . '/laravel/app/Shared/helpers.php';
KarlixLaravel\Shared\Core\Env::load(BASE_PATH . '/.env');
date_default_timezone_set((string) env('APP_TIMEZONE', 'Asia/Tehran'));
mb_internal_encoding('UTF-8');
// پارامترهای شناسهٔ نشست قبلی، پیش از نصب error handler لاراول و بدون هشدار PHP 8.4 حفظ می‌شوند.
@ini_set('session.sid_length', '48');
@ini_set('session.sid_bits_per_character', '6');
require_once BASE_PATH . '/laravel/vendor/autoload.php';
KarlixLaravel\Shared\Core\ErrorHandler::register();
