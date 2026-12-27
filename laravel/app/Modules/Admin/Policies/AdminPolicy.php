<?php
namespace KarlixLaravel\Modules\Admin\Policies;
use KarlixLaravel\Shared\Core\AdminAccess;
final class AdminPolicy
{
    public function allows(?array $actor, string $permission): bool
    {
        return $actor !== null && in_array($permission, AdminAccess::of($actor), true);
    }
}
