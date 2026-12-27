<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Domain\Users\Services;

/** قالب فشرده داخل همان VARCHAR(20)، بدون تغییر ساختار؛ ترتیب بیت‌ها ثابت است. */
final class TourProgress
{
    public const PAGES = ['dashboard','projects','tasks','board','calendar','subjects','texts','colleagues','chat','profile','support','tokens','workflow','project-detail','task-detail','search','usage','install','project-analysis','storage-files','board-picker','board-locked'];
    public const NEW_ACCOUNT = 'p3:0';
    public static function decode(?string $value): array
    {
        if (preg_match('/^p3:([0-9a-f]{1,6})$/D', $value ?? '', $m)) {
            return ['mask' => hexdec($m[1]), 'automatic' => true];
        }
        if ($value === null) return ['mask' => 0, 'automatic' => true];
        return ['mask' => (1 << count(self::PAGES)) - 1, 'automatic' => false];
    }
    public static function seen(array $s, string $page): bool
    {
        $i = array_search($page, self::PAGES, true);
        return $i === false || (bool)($s['mask'] & (1 << $i));
    }
    public static function apply(?string $old, string $action, string $page): ?string
    {
        $s = self::decode($old);
        $i = array_search($page, self::PAGES, true);
        if (!$s['automatic'] || $i === false) return $old;
        if (!in_array($action, ['show','skip'], true) || self::seen($s, $page)) return $old;
        $mask = $s['mask'] | (1 << $i);
        return $mask === (1 << count(self::PAGES)) - 1 ? 'done' : 'p3:' . dechex($mask);
    }
    public static function page(string $active, string $path): string
    {
        if (preg_match('~/projects/[^/]+/(?:analysis|analytics)$~', $path)) return 'project-analysis';
        if (preg_match('~/profile/storage/[^/]+$~', $path)) return 'storage-files';
        if (str_ends_with($path, '/profile/ai-usage')) return 'usage';
        if (str_ends_with($path, '/search')) return 'search';
        if (str_ends_with($path, '/install')) return 'install';
        if (preg_match('~/projects/[^/]+/workflow$~', $path)) return 'workflow';
        if (preg_match('~/projects/[^/]+$~', $path)) return 'project-detail';
        if (preg_match('~/tasks/[^/]+$~', $path)) return 'task-detail';
        return $active;
    }
}
