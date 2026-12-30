<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require_once dirname(__DIR__) . '/laravel/bootstrap/app.php';
if (!str_ends_with((string) env('DB_NAME'), '_test')) { exit(1); }
require dirname(__DIR__) . '/tests/regression/recurring-tasks.php';
