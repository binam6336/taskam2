<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Logging;
use KarlixLaravel\Shared\Core\Log;
// Laravel و کد دامنه یک خروجی پالایش‌شده و یک سیاست نگهداری لاگ دارند.
final class KarlixLogger extends \Psr\Log\AbstractLogger
{
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if (($context['exception'] ?? null) instanceof \Throwable) {
            Log::error($context['exception']);
            return;
        }
        Log::general(strtoupper((string)$level), (string)$message, $context);
    }
}
