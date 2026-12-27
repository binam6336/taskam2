<?php
namespace KarlixLaravel\Shared\Console\Commands;
final class SendReminders extends \Illuminate\Console\Command
{
    protected $signature = 'karlix:reminders';
    protected $description = 'یادآوری مهلت تسک‌ها از صف موجود';
    public function handle(): int
    {
        $n = \KarlixLaravel\Shared\Domain\Notifications\Services\Push::sweepDue(true);
        \KarlixLaravel\Shared\Domain\Notifications\Services\Push::flush();
        $this->line(date('Y-m-d H:i:s') . " — {$n} reminder(s) queued");
        return self::SUCCESS;
    }
}
