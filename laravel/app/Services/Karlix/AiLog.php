<?php
declare(strict_types=1);
namespace KarlixLaravel\Services\Karlix;

/** سیاست مشترک لاگ کمینه برای پنل Laravel و مسیر میراثی. */
final class AiLog
{
    public const CAUSES = \App\Services\Karlix\AiLog::CAUSES;
    public static function failure(array $entry): void { \App\Services\Karlix\AiLog::failure($entry); }
}
