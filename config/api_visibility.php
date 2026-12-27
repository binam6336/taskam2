<?php
/** طبقه‌بندی مستندات عمومی؛ این فهرست هیچ Route یا مجوز اجرایی را حذف نمی‌کند. */
return [
    'internal' => [
        'GET /projects/{project}/workflow', 'POST /projects/{project}/workflow',
        'POST /projects/{project}/workflow/preview', 'POST /projects/{project}/workflow/status-key', 'POST /projects/{project}/workflow/publish',
        'POST /projects/member-add', 'POST /projects/member-remove', 'POST /projects/member-permissions',
        'POST /projects/task-permissions', 'POST /projects/board-permissions', 'POST /projects/member-role',
    ],
    'retired' => ['POST /colleagues/permissions', 'POST /projects/block'],
    'disabled' => \KarlixLaravel\Shared\Domain\Projects\Services\WorkloadService::enabled() ? [] : [
        'GET /projects/workload', 'POST /projects/workload/reassign', 'POST /projects/workload/capacity',
    ],
];
