<?php
// سازگاری ورودی ابزارهای CLI؛ زیرساخت و container فقط در Laravel ساخته می‌شوند.
require_once dirname(__DIR__) . '/laravel/bootstrap/runtime.php';
return KarlixLaravel\Bridge::application();
