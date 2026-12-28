<?php
$this->bodyClass = trim($this->bodyClass . ' kx-projects');
/** @var array $projects @var array $colleagues @var array $requests @var array $history @var array $permDefs @var array $taskPermDefs @var array $boardPermDefs @var array $roles */
$boot = [];
foreach ($projects as $p) {
    $boot[pid('projects', $p)] = [
        'id' => pid('projects', $p), 'title' => $p['title'], 'description' => $p['description'], 'max_members' => (int) $p['max_members'], 'priority_type' => $p['priority_type'] ?? 'category',
        'is_creator' => $p['is_creator'], 'perms' => $p['perms'], 'task_perms' => $p['task_perms'], 'board_perms' => $p['board_perms'], 'board_view' => is_array($p['board_view']) ? \KarlixLaravel\Shared\Core\Pid::many('users', $p['board_view']) : $p['board_view'], 'pending' => \KarlixLaravel\Shared\Core\Pid::many('users', (array) $p['pending_ids']),
        // موبایل کامل اعضا فقط برای سازنده و دارندگان «اعطای دسترسی»؛ بقیه نسخه‌ی ماسک‌شده (و شماره‌ی خودشان)
        'members' => array_map(static fn($m) => [
            'id' => pid('users', $m['user_id']), 'name' => full_name($m), 'mobile' => $p['is_creator'] || in_array('manage_permissions', (array) $p['perms'], true) || (int) $m['user_id'] === (int) ($currentUser['id'] ?? 0) ? $m['mobile'] : mask_mobile($m['mobile']), 'avatar' => avatar_url($m['avatar']),
            'is_creator' => (int) $m['user_id'] === (int) $p['user_id'],
            'perms' => \KarlixLaravel\Shared\Domain\Access::decode($m['permissions'], array_keys($permDefs)),
            'task_perms' => \KarlixLaravel\Shared\Domain\Access::decode($m['task_permissions'] ?? null, array_keys($taskPermDefs)),
            'board_perms' => \KarlixLaravel\Shared\Domain\Access::decode($m['board_permissions'] ?? null, array_keys($boardPermDefs)),
            'board_view' => \KarlixLaravel\Shared\Core\Pid::many('users', \KarlixLaravel\Shared\Domain\Access::ids($m['board_view_users'] ?? null)),
            'board_view_all' => \KarlixLaravel\Shared\Domain\Access::viewAll($m['board_view_users'] ?? null),
            'board_limits' => (object) \KarlixLaravel\Shared\Domain\Boards\Services\BoardService::decodeLimits($m['board_limits'] ?? null, \KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::limited((int) $p['id'])),
            'role' => ($mr = (int) $m['user_id'] === (int) $p['user_id'] ? 'creator' : \KarlixLaravel\Shared\Domain\Access::memberRole($m)),
            'role_limit' => \KarlixLaravel\Shared\Domain\Access::ROLES[$mr]['limit'] ?? null,     // سقف پیش‌فرض نقش (v6.1)
            'weekly_capacity' => isset($m['weekly_capacity']) ? (int) $m['weekly_capacity'] : null,   // ظرفیت هفتگی بار کاری (v7.10)
        ], $p['members']),
        // ستون‌های دارای سقف در بورد همین پروژه (v6.1: هر پروژه بورد خودش را دارد)
        'workload_capacity' => \KarlixLaravel\Shared\Domain\Projects\Services\WorkloadService::capacity((int) $p['id']),
        'limit_defs' => array_map(static fn($k) => ['label' => \KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::label((int) $p['id'], $k), 'icon' => \KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::info((int) $p['id'], $k)['icon']],
            array_combine(\KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::limited((int) $p['id']), \KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::limited((int) $p['id']))),
    ];
}
// نقش‌ها برای تب «نقش کاربر»: پکیج هر نقش [task, project, board, viewAll]
$roleDefs = [];
foreach ($roles as $rk => $r) {
    $roleDefs[$rk] = ['label' => $r['label'], 'icon' => $r['icon'], 'tone' => $r['tone'], 'desc' => $r['desc'], 'pkg' => \KarlixLaravel\Shared\Domain\Access::rolePackage($rk)];
}
// وضعیت‌هایی که سقف تعداد تسک دارند (پاپ‌آپ «سقف تعداد تسک» در تب برد)
$limitDefs = [];
foreach ($boot as $bp) {
    $limitDefs += $bp['limit_defs'];          // اجتماع ستون‌های دارای سقف همه‌ی پروژه‌ها (برای خلاصه‌ی سقف اعضا)
}
$projData = ['limitDefs' => $limitDefs, 'list' => $boot, 'colleagues' => $colleagues, 'permDefs' => $permDefs, 'taskPermDefs' => $taskPermDefs, 'boardPermDefs' => $boardPermDefs, 'roles' => $roleDefs, 'me' => (int) $currentUser['id']];
$this->scripts[] = 'projects';
?>
<section class="ux-start-steps" aria-label="شروع همکاری"><a href="<?= e(url('/projects?new=1')) ?>"><b>۱</b> ساخت پروژه</a><a href="<?= e(url('/colleagues')) ?>"><b>۲</b> دعوت همکار</a><span><b>۳</b> اعضا با نقش پیش‌فرض</span><a href="<?= e(url('/tasks?new=1')) ?>"><b>۴</b> اولین وظیفه</a></section>
<div class="page-head"><div class="ph-text"><h2>پروژه‌ها</h2><p class="ph-desc">پروژه‌هایی که سازنده یا عضو آن‌ها هستید. نقش شما در هر پروژه روی کارتش آمده است.</p></div>
    <div class="ph-actions"><?php $this->partial('blocked_button', ['kind' => 'projects', 'count' => $blockedCount ?? 0, 'label' => 'پروژه‌های مسدودشده', 'text' => 'موارد مسدود']); ?>
    <button class="btn btn-primary" id="btn-new-project" data-create-default><i class="fa-solid fa-plus"></i> پروژه‌ی جدید</button></div></div>

<div data-live="proj-body"><section class="kx-portfolio" aria-label="خلاصهٔ پروژه‌های این فهرست">
    <div><span>پروژه‌های من</span><b><?= e(fa_num(count($projects))) ?></b></div>
    <div><span>سازندهٔ پروژه</span><b><?= e(fa_num(count(array_filter($projects, static fn($p) => !empty($p['is_creator']))))) ?></b></div>
    <div><span>پروژه‌های تیمی</span><b><?= e(fa_num(count(array_filter($projects, static fn($p) => (int) $p['members_count'] > 1)))) ?></b></div>
</section>
<script type="application/json" id="proj-data"><?= json_html($projData) ?></script>
<?php if ($requests): ?>
<div class="dc-acca12 card mb-2"><div class="card-head"><h3><i class="dc-f95e73 fa-solid fa-envelope-open-text"></i> دعوت‌های عضویت</h3></div>
    <div class="list"><?php foreach ($requests as $r): ?>
        <div class="item"><span class="avatar sq"><?php if ($r['profile_image']): ?><img loading="lazy" decoding="async" src="<?= e(project_image_url($r['profile_image'])) ?>" alt=""><?php else: ?><?= e(initial($r['title'])) ?><?php endif; ?></span>
            <div class="grow"><div class="bold"><?= e($r['title']) ?></div><div class="xs muted">دعوت از <?= e(full_name($r)) ?> • <?= e(time_ago($r['created_at'])) ?></div></div>
            <div class="item-actions">
                <form method="post" action="<?= e(url('/projects/requests/' . pid('project_join_requests', $r) . '/respond')) ?>" data-ajax class="flex gap-1"><?= csrf_field() ?>
                    <button name="action" value="accept" class="btn btn-sm btn-primary">پذیرفتن</button><button name="action" value="reject" class="btn btn-sm btn-danger">رد</button></form>
            </div></div><?php endforeach; ?></div></div>
<?php endif; ?>

<?php if (!$projects): ?><div class="card empty"><i class="fa-solid fa-diagram-project"></i><p>هنوز در هیچ پروژه‌ای نیستید. یک پروژه بسازید و همکاران را دعوت کنید.</p></div>
<?php else: ?>
<div class="grid proj-grid">
<?php foreach ($projects as $p):
    // DATA-003 (v7.7): نوار دوبخشی = تأییدشده + منتظر تأیید (تحویل‌شده)؛ عدد همان تعریف خلاصه‌ی تحلیل پروژه
    [$pct, $pctW] = (int) $p['tasks_count'] > 0 ? array_values(\KarlixLaravel\Shared\Domain\Projects\Services\TaskAnalytics::percents(['d' => (int) $p['tasks_done'], 'w' => (int) $p['tasks_review'], 'o' => max(0, (int) $p['tasks_count'] - (int) $p['tasks_done'] - (int) $p['tasks_review'])])) : [0, 0]; ?>
    <?php $delivered = (int) $p['tasks_done'] + (int) $p['tasks_review']; $all = (int) $p['tasks_count']; ?>
    <div class="card proj-card" id="proj-<?= e(pid('projects', $p)) ?>">
        <div class="pc-head">
            <span class="proj-ic lg pc-ic" title="<?= e($p['title']) ?>"><?php if ($p['profile_image']): ?><img loading="lazy" decoding="async" src="<?= e(project_image_url($p['profile_image'])) ?>" alt="" loading="lazy"><?php else: ?><?= e(initial($p['title'])) ?><?php endif; ?></span>
            <div class="pc-ttl"><div class="pc-name"><?= e($p['title']) ?></div>
                <div class="meeting-project-actions" data-meeting-project="<?= e(pid('projects', $p)) ?>">
                    <?php foreach (['video' => ['تصویری', 'fa-video'], 'audio' => ['صوتی', 'fa-phone']] as $mode => [$label, $icon]): ?>
                    <button type="button" class="btn btn-icon btn-sm" data-meeting-start="<?= e($mode) ?>" aria-label="جلسهٔ <?= e($label) ?> پروژه" title="جلسهٔ <?= e($label) ?>"><i class="fa-solid <?= e($icon) ?>" aria-hidden="true"></i></button>
                    <?php endforeach; ?>
                    <button type="button" class="btn btn-ghost btn-xs" data-meeting-history>جلسه‌ها <span data-meeting-active><?= isset($meetingSummary[$p['id']]) ? ($meetingSummary[$p['id']]['status'] === 'waiting' ? '● منتظر شروع' : '● فعال') : '' ?></span></button>
                </div>
                <div class="pc-badges"><?php if ($p['is_creator']): ?><span class="badge green"><i class="fa-solid fa-star"></i> سازنده</span><?php else: $rl = $roles[$p['my_role']] ?? $roles['custom']; ?><span class="badge role-badge <?= e($rl['tone']) ?>" title="نقش شما در این پروژه: <?= e($rl['desc']) ?>"><i class="fa-solid <?= e($rl['icon']) ?>"></i> <?= e($rl['label']) ?></span><?php endif; ?>
                    <?php if ((int) $p['is_blocked_by_me'] > 0): ?><span class="badge red">مسدود</span><?php endif; ?></div></div>
            <div class="dropdown proj-menu"><button type="button" class="btn btn-ghost btn-icon btn-sm" data-toggle title="گزینه‌های بیشتر" aria-label="گزینه‌های بیشتر پروژه"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                <div class="dropdown-menu">
                <?php if (!$p['is_creator']): ?>
                    <?php if ((int) $p['is_blocked_by_me'] > 0): ?><button type="button" data-post="<?= e(url('/projects/' . pid('projects', $p) . '/unblock')) ?>"><i class="fa-solid fa-lock-open"></i> رفع مسدودی</button>
                    <?php else: ?><button type="button" data-post="<?= e(url('/projects/' . pid('projects', $p) . '/block')) ?>" data-confirm="دیگر دعوتی از این پروژه نمی‌خواهید؟"><i class="fa-solid fa-ban"></i> مسدود کردن دعوت‌ها</button><?php endif; ?>
                    <button type="button" class="text-danger" data-post="<?= e(url('/projects/' . pid('projects', $p) . '/leave')) ?>" data-confirm="از پروژه «<?= e($p['title']) ?>» خارج می‌شوید؟"><i class="fa-solid fa-right-from-bracket"></i> خروج از پروژه</button>
                <?php else: ?>
                    <button type="button" class="text-danger" data-post="<?= e(url('/block/projects/' . pid('projects', $p))) ?>" data-confirm="پروژه‌ی «<?= e($p['title']) ?>» مسدود شود؟ از فهرست همه‌ی اعضا کنار می‌رود و تسک یا عضو جدید نمی‌گیرد (تسک‌های فعلی‌اش می‌مانند). از «پروژه‌های مسدودشده» برمی‌گردد."><i class="fa-solid fa-ban"></i> مسدود کردن پروژه</button>
                <?php endif; ?>
                </div></div>
        </div>
        <div class="pc-overview">
        <p class="pc-desc" title="<?= e((string) $p['description']) ?>"><?= $p['description'] ? e($p['description']) : '<span class="faint">بدون توضیح</span>' ?></p>
        <div class="pc-prog"><span><?= e(fa_num($delivered)) ?> از <?= e(fa_num($all)) ?> تحویل‌شده</span><span><?= e(fa_num($all ? (int) round($delivered * 100 / $all) : 0)) ?>٪</span></div>
        <div class="progress dual" role="img" aria-label="<?= e('تأییدشده ' . fa_num($pct) . '٪، منتظر تأیید ' . fa_num($pctW) . '٪') ?>"><div data-css="width:<?= $pct ?>%"></div><div class="p-wait" data-css="width:<?= $pctW ?>%"></div></div>
        <div class="pc-stats">تأییدشده <?= e(fa_num($p['tasks_done'])) ?> · منتظر تأیید <?= e(fa_num($p['tasks_review'])) ?></div>
        </div>
        <div class="pc-foot"><span class="pc-mem" title="تعداد اعضای فعلی از سقف اعضای پروژه"><i class="fa-solid fa-users" aria-hidden="true"></i> <?= e(fa_num($p['members_count'])) ?> عضو از <?= e(fa_num($p['max_members'])) ?></span>
            <button class="btn btn-ghost btn-sm" data-project="<?= e(pid('projects', $p)) ?>"><i class="fa-solid fa-gear"></i> مدیریت</button></div>
        <div class="pc-acts"><button type="button" class="btn btn-primary btn-sm" data-project="<?= e(pid('projects', $p)) ?>">دعوت و اعضا</button>
            <a class="btn btn-sm" href="<?= e(url('/board?project=' . pid('projects', $p))) ?>" title="بورد پروژه"><i class="fa-solid fa-table-columns"></i> بورد</a>
            <details class="ux-project-more"><summary>ابزارهای پروژه</summary><div><?php if (in_array('view_analytics', $p['perms'], true)): ?><a class="btn btn-sm" href="<?= e(url('/projects/' . pid('projects', $p) . '/analytics')) ?>"><i class="fa-solid fa-chart-line"></i> تحلیل</a><?php endif; ?>
            <a class="btn btn-sm" href="<?= e(url('/projects/' . pid('projects', $p) . '/workflow')) ?>" data-project-workflow><i class="fa-solid fa-diagram-project"></i> فرآیند</a>
            <?php if (in_array('view_analytics', $p['perms'], true) && \KarlixLaravel\Shared\Domain\Projects\Services\WorkloadService::enabled()): ?><a class="btn btn-sm" href="<?= e(url('/projects/' . pid('projects', $p) . '/workload')) ?>" title="چه کسی پربار است و چه کسی جا دارد"><i class="fa-solid fa-kx-scale"></i> بار کاری</a><?php endif; ?>
</div></details>        </div>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($history): ?>
<div class="card mt-3"><div class="card-head"><h3><i class="fa-solid fa-clock-rotate-left"></i> پروژه‌های سابق</h3>
    <button class="btn btn-sm btn-danger" data-post="<?= e(url('/projects/history/clear')) ?>" data-confirm="تاریخچه پاک شود؟">پاک‌کردن</button></div>
    <div class="flex wrap gap-1"><?php foreach ($history as $h): ?><span class="chip"><?= e($h['project_title'] ?: 'پروژه‌ی حذف‌شده') ?> <span class="faint xs"><?= e(time_ago($h['left_at'])) ?></span></span><?php endforeach; ?></div></div>
<?php endif; ?>
</div>

<!-- ایجاد / ویرایش -->
<div class="modal" id="m-project"><div class="modal-box">
    <form method="post" action="<?= e(url('/projects')) ?>" enctype="multipart/form-data" data-ajax id="f-project"><?= csrf_field() ?>
        <div class="modal-head"><h3><i class="fa-solid fa-diagram-project"></i> <span id="proj-title-h">پروژه جدید</span></h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
        <div class="modal-body">
            <input type="hidden" name="members_present" value="1" id="members-present">
            <div data-ux-project-stage="basics"><div class="field"><label>نام پروژه *</label><input class="input" name="project_title" maxlength="255" required></div>
            <div class="field"><label>توضیحات</label><textarea class="input" name="project_description" rows="3"></textarea></div>
            <details class="ux-advanced"><summary>تنظیمات پیشرفتهٔ پروژه</summary>            <div class="row"><div class="field"><label>حداکثر اعضا</label><input class="input" type="number" name="max_members" min="1" max="100" value="10"></div>
                <div class="field"><label>تصویر پروژه</label><input class="input" type="file" name="profile_image" accept="image/*"></div></div>
            <div class="field"><label>نوع اولویت تسک‌ها</label>
                <div class="seg-radio"><?php foreach (\KarlixLaravel\Shared\Domain\Tasks\Services\Priority::TYPES as $pk => $pl): ?><label><input type="radio" name="priority_type" value="<?= e($pk) ?>" <?= $pk === 'category' ? 'checked' : '' ?>><span><i class="fa-solid <?= $pk === 'percent' ? 'fa-percent' : 'fa-layer-group' ?>"></i> <?= e($pl) ?></span></label><?php endforeach; ?></div>
                <div class="hint">در حالت درصدی، اولویت هنگام ثبت/ویرایش با نوار انتخاب می‌شود (مضرب ۵٪). با تغییر به درصدی: کم = ۲۵٪، متوسط = ۵۰٪، زیاد = ۷۵٪.</div></div>
</details>
</div><div data-ux-project-stage="people"><p class="hint">همکاران را انتخاب کنید. نقش و دسترسی پیش‌فرض حفظ می‌شود؛ بعداً از مدیریت پروژه قابل تغییر است.</p><div class="field" id="members-field"><label>اعضا (از همکاران شما)</label><div id="members-list" class="dc-b3014d perm-grid"></div>
                <div class="hint">اگر کاربری تأیید دستی عضویت را فعال کرده باشد، برایش درخواست ارسال می‌شود.</div></div>
        </div>
</div><div class="modal-foot"><span data-ux-project-progress class="muted small"></span><button type="button" class="btn" data-ux-project-back hidden>قبلی</button><button type="button" class="btn" data-close>انصراف</button><button type="button" class="btn btn-primary" data-ux-project-next hidden>انتخاب همکاران ←</button><button class="btn btn-primary" data-ux-project-save>ساخت پروژه</button></div>
    </form></div></div>

<!-- مدیریت اعضا -->
<div class="modal" id="m-members"><div class="modal-box lg"><div class="modal-head"><h3><i class="fa-solid fa-users"></i> <span id="mem-title"></span></h3><button class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="modal-body"><div id="mem-body"></div></div></div></div>
<div class="modal" id="m-mdetail"><div class="modal-box"><div class="modal-head"><h3><i class="fa-solid fa-id-badge"></i> دسترسی‌های <span id="md-name"></span></h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="modal-body" id="md-body"></div></div></div>
