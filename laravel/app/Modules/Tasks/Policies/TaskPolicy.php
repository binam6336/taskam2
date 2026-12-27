<?php
namespace KarlixLaravel\Modules\Tasks\Policies;
use KarlixLaravel\Shared\Persistence\Models\User;
use KarlixLaravel\Shared\Persistence\Models\Task;
use KarlixLaravel\Shared\Domain\Access;
final class TaskPolicy
{
    public function view(User $u, Task $t): bool { return Access::canTask($t->attributesToArray(), (int)$u->id, 'view'); }
    public function update(User $u, Task $t): bool { return Access::canTask($t->attributesToArray(), (int)$u->id, 'edit_info'); }
    public function complete(User $u, Task $t): bool { return Access::canTask($t->attributesToArray(), (int)$u->id, 'complete'); }
}
