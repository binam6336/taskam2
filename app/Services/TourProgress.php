<?php
declare(strict_types=1);
namespace App\Services;

/** قالب فشرده داخل همان VARCHAR(20)، بدون تغییر ساختار؛ ترتیب بیت‌ها ثابت است. */
final class TourProgress
{
    public const PAGES = ['dashboard','projects','tasks','board','calendar','subjects','texts','colleagues','chat','profile','support','tokens','workflow','project-detail','task-detail','search','usage','install','project-analysis','storage-files','board-picker','board-locked'];
    public const GLOBAL = ['dashboard','projects','tasks','board','calendar','subjects','texts','colleagues','chat','profile','support','tokens'];
    public static function decode(?string $value): array
    {
        if (preg_match('/^p2:([0-9a-f]{1,6}):(-|\d{1,2})$/D', $value ?? '', $m)) {
            return ['mask' => hexdec($m[1]), 'global' => $m[2] === '-' ? null : min(count(self::GLOBAL)-1, (int)$m[2])];
        }
        return ['mask' => in_array($value, ['done','skip'], true) ? (1 << count(self::PAGES))-1 : 0, 'global' => null];
    }
    public static function encode(array $s): string { return 'p2:'.dechex($s['mask']).':'.($s['global'] ?? '-'); }
    public static function seen(array $s, string $page): bool
    {
        $i = array_search($page, self::PAGES, true);
        return $i === false || (bool)($s['mask'] & (1 << $i));
    }
    public static function apply(?string $old, string $action, string $page): string
    {
        $s = self::decode($old);
        if ($action === 'begin') $s['global'] = 0;
        elseif ($action === 'stop') $s['global'] = null;
        elseif (in_array($action, ['finish','skip'], true)) {
            $i = array_search($page, self::PAGES, true);
            if ($i !== false) $s['mask'] |= 1 << $i;
            if ($s['global'] !== null && (self::GLOBAL[$s['global']] === $page || (self::GLOBAL[$s['global']] === 'board' && in_array($page, ['board-picker','board-locked'], true)))) {
                $s['global'] = $action === 'skip' || $s['global'] + 1 >= count(self::GLOBAL) ? null : $s['global'] + 1;
            }
        }
        return self::encode($s);
    }
    public static function page(string $active, string $path): string
    {
        if (preg_match('~/projects/[^/]+/analysis$~', $path)) return 'project-analysis';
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
