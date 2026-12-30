<?php
namespace KarlixLaravel\Shared\Console\Commands;
final class RecoverOccurrences extends \Illuminate\Console\Command
{
    protected $signature = 'karlix:recurring';
    protected $description = 'باز کردن تسک‌های تکرارشونده در موعد نوبت بعد';
    public function handle(): int
    {
        $this->line('تعداد تسک‌های تکرارشونده که دوباره باز شدند: ' . \KarlixLaravel\Shared\Domain\Tasks\Services\TaskRecurrence::recover());
        return self::SUCCESS;
    }
}
