<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$app = require dirname(__DIR__) . '/laravel/bootstrap/console.php';
$arguments = array_merge([$argv[0], 'karlix:recurring'], array_slice($argv, 1));
exit($app->handleCommand(new \Symfony\Component\Console\Input\ArgvInput($arguments)));
