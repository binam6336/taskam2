<?php
declare(strict_types=1);

use Illuminate\Foundation\Bootstrap\SetRequestForConsole;

$app = require __DIR__ . '/app.php';
// ورودی مشترک ابتدا Kernel وب را bootstrap می‌کند؛ در نتیجه Console Kernel
// bootstrapper استاندارد ساخت Request را رد می‌کند. آن را یک‌بار در ورودی CLI اجرا می‌کنیم.
$app['config']->set('app.url', app_url_config() ?: 'http://localhost');
(new SetRequestForConsole())->bootstrap($app);

return $app;
