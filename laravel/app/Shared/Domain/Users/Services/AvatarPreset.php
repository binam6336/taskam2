<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Domain\Users\Services;

final class AvatarPreset
{
    /** @return list<string> */
    public static function choices(): array
    {
        return array_map(static fn(int $i): string => sprintf('preset:%02d', $i), range(1, 10));
    }

    public static function valid(?string $value): bool
    {
        return $value !== null && in_array($value, self::choices(), true);
    }

    public static function url(string $value): string
    {
        return asset('img/avatars/karlix-minimal-avatar-' . substr($value, -2) . '.png');
    }
}
