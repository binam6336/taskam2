<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Domain\AI\Services;

/** سیاست مشترک لاگ کمینه برای پنل Laravel و مسیر میراثی. */
final class AiLog
{
    public const CAUSES = \KarlixLaravel\Shared\Domain\AI\Services\AiLog::CAUSES;
    public static function failure(array $entry): void { \KarlixLaravel\Shared\Domain\AI\Services\AiLog::failure($entry); }
}
