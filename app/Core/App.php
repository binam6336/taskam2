<?php
declare(strict_types=1);

namespace App\Core;
use KarlixLaravel\Shared\Core\LiveKitConfig;
use KarlixLaravel\Shared\Core\Request;
use KarlixLaravel\Shared\Core\Session;
use KarlixLaravel\Shared\Core\Impersonation;
use KarlixLaravel\Shared\Core\ErrorHandler;
use KarlixLaravel\Shared\Core\Schema;
use KarlixLaravel\Database\DB;

/** Front controller: هدرهای امنیتی، سشن، بارگذاری مسیرها و dispatch. */
final class App
{
    public static function run(): void
    {
        // مهاجرت قبل از خواندن درخواست: Request ورودی‌های شناسه‌دار را با ستون pid ترجمه می‌کند
        // SCHEMA_AUTO=false: مهاجرت خودکار در درخواست وب خاموش است (کاربر DB برنامه بدون ALTER/CREATE؛ مهاجرت با php bin/migrate.php)
        if (filter_var(env('SCHEMA_AUTO', true), FILTER_VALIDATE_BOOLEAN)) {
            Schema::ensure();
        }
        $req = Request::capture();
        self::securityHeaders();
        // نشست فقط اگر مرورگر کوکی نشست دارد از ابتدا باز می‌شود؛ برای مهمان در اولین نوشتن (توکن CSRF فرم‌ها، پیام فلش) ساخته می‌شود.
        // درخواست‌های API با توکن Bearer اصلاً نشست ندارند. (جلوی ساخت یک فایل نشست به ازای هر درخواست ناشناس را می‌گیرد)
        if (!($req->isApi() && $req->bearerToken() !== null) && Session::hasCookie()) {
            Session::start();
        }
        // پنجره‌ی ورود مدیر به پنل کاربر (/as/<توکن>/…): اعتبارسنجی کامل پیش از هر کار؛ نامعتبر = صفحه‌ی «پنجره بسته شد»
        Impersonation::boot($req);
        // یادآوری تسک‌ها برای اعلان PWA: حداکثر دقیقه‌ای یک‌بار، بعد از پاسخ (جایگزین کران‌جاب روی هاست اشتراکی)
        register_shutdown_function(static function (): void {
            if (Router::laravelActive()) { return; } // ترافیک کاربر صف اعلان Laravel خودش را تخلیه می‌کند
            try {
                \App\Services\Push::sweepDue();
                \App\Services\Push::flush();
            } catch (\Throwable $e) {
                ErrorHandler::log($e);
            }
        });
        $router = new Router();
        require BASE_PATH . '/config/routes.php';
        $router->dispatch($req);
    }

    private static function securityHeaders(): void
    {
        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        // مجوز رسانه فقط روی سند کامل جلسه؛ ناوبری به این صفحه بارگذاری کامل دارد.
        $meetingPage = (bool) preg_match('~^/meetings/[2-9a-hjkmnp-z]{12}$~D', Request::capture()->path());
        $meetingMedia = $meetingPage && LiveKitConfig::configured();
        header($meetingMedia ? 'Permissions-Policy: geolocation=(), camera=(self), microphone=(self), display-capture=(self), payment=()'
            : 'Permissions-Policy: geolocation=(), camera=(), microphone=(), display-capture=(), payment=()');
        $meetingConnect = $meetingMedia ? ' https://*.livekit.cloud wss://*.livekit.cloud' : '';
        $meetingBlob = $meetingMedia ? ' blob:' : '';
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Resource-Policy: same-origin');
        header('X-Permitted-Cross-Domain-Policies: none');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; "
            // فونت و آیکون‌ها روی همین سرور (بدون CDN) و بدون 'unsafe-inline': نه تگ <style> درون‌خطی و نه ویژگی style؛
            // استایل‌های پویا با data-css و CSSOM (TK.applyCss در app.js، فقط ویژگی‌های مجاز و بدون url())
            . "style-src 'self'; "
            . "font-src 'self'; "
            . "img-src 'self' data: blob:; connect-src 'self'" . $meetingConnect . "; media-src 'self'" . $meetingBlob . "; object-src 'none'; "
            . "frame-ancestors 'none'; base-uri 'self'; form-action 'self'; worker-src 'self'; manifest-src 'self'");
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (\KarlixLaravel\Shared\Core\Request::fromTrustedProxy() && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        if ($https) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}
