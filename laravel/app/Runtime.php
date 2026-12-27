<?php
declare(strict_types=1);
namespace KarlixLaravel;
use KarlixLaravel\Shared\Core\Request;
use KarlixLaravel\Shared\Core\Session;
use KarlixLaravel\Shared\Core\Schema;
use KarlixLaravel\Shared\Core\Impersonation;
use KarlixLaravel\Shared\Core\LiveKitConfig;
final class Runtime
{
    public static function run(): void { Bridge::dispatch(Request::capture()); }
    public static function prepare(): void {
        if (filter_var(env('SCHEMA_AUTO',true),FILTER_VALIDATE_BOOLEAN)) Schema::ensure();
        $req=Request::capture(); self::securityHeaders();
        if (!($req->isApi() && $req->bearerToken()!==null) && Session::hasCookie()) Session::start();
        Impersonation::boot($req);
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
