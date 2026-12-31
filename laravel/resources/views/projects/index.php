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
<div class="page-head kx-portfolio-actions"><h2 class="sr-only">پروژه‌ها</h2>
    <div class="ph-actions"><?php $this->partial('blocked_button', ['kind' => 'projects', 'count' => $blockedCount ?? 0, 'label' => 'پروژه‌های مسدودشده', 'text' => 'موارد مسدود']); ?>
    <button class="btn btn-primary" id="btn-new-project" data-create-default><i class="fa-solid fa-plus"></i> پروژه‌ی جدید</button></div></div>
<details class="project-onboarding" <?= $projects ? '' : 'open' ?>>
    <summary>شروع همکاری</summary>
    <div class="ux-start-steps"><a href="<?= e(url('/projects?new=1')) ?>"><b>۱</b> ساخت پروژه</a><a href="<?= e(url('/colleagues')) ?>"><b>۲</b> دعوت همکار</a><span><b>۳</b> اعضا با نقش پیش‌فرض</span><a href="<?= e(url('/tasks?new=1')) ?>"><b>۴</b> اولین وظیفه</a></div>
</details>

<div class="kx-portfolio-layout" data-live="proj-body"><aside class="kx-portfolio-rail"><section class="kx-portfolio" aria-label="خلاصهٔ پروژه‌های این فهرست">
    <div><span>پروژه‌های من</span><b><?= e(fa_num(count($projects))) ?></b></div>
    <div><span>سازندهٔ پروژه</span><b><?= e(fa_num(count(array_filter($projects, static fn($p) => !empty($p['is_creator']))))) ?></b></div>
    <div><span>پروژه‌های تیمی</span><b><?= e(fa_num(count(array_filter($projects, static fn($p) => (int) $p['members_count'] > 1)))) ?></b></div>
</section>
</aside>
<div class="kx-portfolio-content">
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
    <?php
    $delivered = (int) $p['tasks_done'] + (int) $p['tasks_review'];
    $all = (int) $p['tasks_count'];
    $ppid = pid('projects', $p);
    $projectPath = '/projects/' . $ppid;
    $canAnalyze = in_array('view_analytics', $p['perms'], true);
    $ongoingMeeting = $meetingSummary[$p['id']] ?? null;
    ?>
    <article class="card proj-card" id="proj-<?= e($ppid) ?>" data-meeting-project="<?= e($ppid) ?>">
        <div class="pc-head">
            <span class="proj-ic lg pc-ic" aria-hidden="true"><?php if ($p['profile_image']): ?><img loading="lazy" decoding="async" src="<?= e(project_image_url($p['profile_image'])) ?>" alt=""><?php else: ?><?= e(initial($p['title'])) ?><?php endif; ?></span>
            <div class="pc-ttl"><h3 class="pc-name" title="<?= e($p['title']) ?>"><?= e($p['title']) ?></h3>
                <div class="pc-badges"><?php if ($p['is_creator']): ?><span class="badge green"><i class="fa-solid fa-star"></i> سازنده</span><?php else: $rl = $roles[$p['my_role']] ?? $roles['custom']; ?><span class="badge role-badge <?= e($rl['tone']) ?>" title="نقش شما در این پروژه: <?= e($rl['desc']) ?>"><i class="fa-solid <?= e($rl['icon']) ?>"></i> <?= e($rl['label']) ?></span><?php endif; ?>
                    <?php if ((int) $p['is_blocked_by_me'] > 0): ?><span class="badge red">مسدود</span><?php endif; ?></div></div>
            <div class="dropdown proj-menu">
                <button type="button" class="btn btn-ghost btn-icon btn-sm" data-toggle aria-expanded="false" aria-controls="proj-menu-<?= e($ppid) ?>" title="ابزارهای پروژه" aria-label="ابزارهای پروژهٔ <?= e($p['title']) ?>"><i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i></button>
                <div class="dropdown-menu" id="proj-menu-<?= e($ppid) ?>">
                    <a href="<?= e(url($projectPath . '/workflow')) ?>" data-project-workflow><i class="fa-solid fa-code-branch" aria-hidden="true"></i> فرآیند</a>
                    <?php if ($canAnalyze): ?><a href="<?= e(url($projectPath . '/analytics')) ?>"><i class="fa-solid fa-chart-line" aria-hidden="true"></i> تحلیل</a><?php endif; ?>
                    <?php if ($canAnalyze && \KarlixLaravel\Shared\Domain\Projects\Services\WorkloadService::enabled()): ?><a href="<?= e(url($projectPath . '/workload')) ?>"><i class="fa-solid fa-kx-scale" aria-hidden="true"></i> بار کاری</a><?php endif; ?>
                    <div class="menu-sep"></div>
                    <button type="button" data-meeting-history><i class="fa-solid fa-calendar-days" aria-hidden="true"></i> جلسه‌ها</button>
                    <?php foreach (['video' => ['تصویری', 'fa-video'], 'audio' => ['صوتی', 'fa-phone']] as $mode => [$label, $icon]): ?>
                    <button type="button" data-meeting-start="<?= e($mode) ?>"><i class="fa-solid <?= e($icon) ?>" aria-hidden="true"></i> جلسهٔ <?= e($label) ?></button>
                    <?php endforeach; ?>
                    <div class="menu-sep"></div>
                <?php if (!$p['is_creator']): ?>
                    <?php if ((int) $p['is_blocked_by_me'] > 0): ?><button type="button" data-post="<?= e(url('/projects/' . pid('projects', $p) . '/unblock')) ?>"><i class="fa-solid fa-lock-open"></i> رفع مسدودی</button>
                    <?php else: ?><button type="button" data-post="<?= e(url('/projects/' . pid('projects', $p) . '/block')) ?>" data-confirm="دیگر دعوتی از این پروژه نمی‌خواهید؟"><i class="fa-solid fa-ban"></i> مسدود کردن دعوت‌ها</button><?php endif; ?>
                    <button type="button" class="text-danger" data-post="<?= e(url('/projects/' . pid('projects', $p) . '/leave')) ?>" data-confirm="از پروژه «<?= e($p['title']) ?>» خارج می‌شوید؟"><i class="fa-solid fa-right-from-bracket"></i> خروج از پروژه</button>
                <?php else: ?>
                    <button type="button" class="text-danger" data-post="<?= e(url('/block/projects/' . pid('projects', $p))) ?>" data-confirm="پروژه‌ی «<?= e($p['title']) ?>» مسدود شود؟ از فهرست همه‌ی اعضا کنار می‌رود و تسک یا عضو جدید نمی‌گیرد (تسک‌های فعلی‌اش می‌مانند). از «پروژه‌های مسدودشده» برمی‌گردد."><i class="fa-solid fa-ban"></i> مسدود کردن پروژه</button>
                <?php endif; ?>
                </div></div>
        </div>
        <?php if ($p['description']): ?><p class="pc-desc" title="<?= e((string) $p['description']) ?>"><?= e($p['description']) ?></p><?php endif; ?>
        <div class="pc-overview">
            <div class="pc-prog"><span><?= e(fa_num($delivered)) ?> از <?= e(fa_num($all)) ?> تحویل‌شده</span><strong><?= e(fa_num($all ? (int) round($delivered * 100 / $all) : 0)) ?>٪</strong></div>
            <div class="progress dual" role="img" aria-label="<?= e('تأییدشده ' . fa_num($pct) . '٪، منتظر تأیید ' . fa_num($pctW) . '٪') ?>"><div data-css="width:<?= $pct ?>%"></div><div class="p-wait" data-css="width:<?= $pctW ?>%"></div></div>
            <div class="pc-stats"><span>تأییدشده <?= e(fa_num($p['tasks_done'])) ?></span><span>منتظر تأیید <?= e(fa_num($p['tasks_review'])) ?></span></div>
        </div>
        <footer class="pc-foot">
            <span class="pc-mem" title="تعداد اعضای فعلی از سقف اعضای پروژه"><i class="fa-solid fa-users" aria-hidden="true"></i> <?= e(fa_num($p['members_count'])) ?> عضو از <?= e(fa_num($p['max_members'])) ?></span>
            <?php if ($ongoingMeeting): ?><button type="button" class="btn btn-ghost btn-sm" data-meeting-history><i class="fa-solid fa-video" aria-hidden="true"></i><?= $ongoingMeeting['status'] === 'waiting' ? 'جلسه منتظر شروع' : 'جلسه فعال' ?></button><?php endif; ?>
            <div class="pc-acts">
                <a class="btn btn-primary" href="<?= e(url('/board?project=' . $ppid)) ?>"><i class="fa-solid fa-table-columns" aria-hidden="true"></i> بورد پروژه</a>
                <button type="button" class="btn" data-project="<?= e($ppid) ?>"><i class="fa-solid fa-users" aria-hidden="true"></i> اعضا و مدیریت</button>
            </div>
        </footer>
    </article>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($history): ?>
<div class="card mt-3"><div class="card-head"><h3><i class="fa-solid fa-clock-rotate-left"></i> پروژه‌های سابق</h3>
    <button class="btn btn-sm btn-danger" data-post="<?= e(url('/projects/history/clear')) ?>" data-confirm="تاریخچه پاک شود؟">پاک‌کردن</button></div>
    <div class="flex wrap gap-1"><?php foreach ($history as $h): ?><span class="chip"><?= e($h['project_title'] ?: 'پروژه‌ی حذف‌شده') ?> <span class="faint xs"><?= e(time_ago($h['left_at'])) ?></span></span><?php endforeach; ?></div></div>
<?php endif; ?>
</div>
</div>

<!-- ایجاد / ویرایش -->
<div class="modal" id="m-project"><div class="modal-box">
    <form method="post" action="<?= e(url('/projects')) ?>" enctype="multipart/form-data" data-ajax id="f-project"><?= csrf_field() ?>
        <div class="modal-head"><h3><i class="fa-solid fa-diagram-project"></i> <span id="proj-title-h">پروژه جدید</span></h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
        <div class="modal-body">
            <input type="hidden" name="members_present" value="1" id="members-present">
            <div class="project-steps" data-ux-project-steps="1" hidden>
                <span data-ux-project-progress role="status"></span>
                <div class="project-step-track" aria-hidden="true"><span></span><span></span></div>
            </div>
            <div data-ux-project-stage="basics"><div class="field"><label for="project-title-input">نام پروژه *</label><input class="input" id="project-title-input" name="project_title" maxlength="255" required></div>
            <div class="field"><label>توضیحات</label><textarea class="input" name="project_description" rows="3"></textarea></div>
            <details class="ux-advanced"><summary>تنظیمات پیشرفتهٔ پروژه</summary>            <div class="row"><div class="field"><label>حداکثر اعضا</label><input class="input" type="number" name="max_members" min="1" max="100" value="10"></div>
                <div class="field"><label>تصویر پروژه</label><input class="input" type="file" name="profile_image" accept="image/*"></div></div>
            <div class="field"><label>نوع اولویت تسک‌ها</label>
                <div class="seg-radio"><?php foreach (\KarlixLaravel\Shared\Domain\Tasks\Services\Priority::TYPES as $pk => $pl): ?><label><input type="radio" name="priority_type" value="<?= e($pk) ?>" <?= $pk === 'category' ? 'checked' : '' ?>><span><i class="fa-solid <?= $pk === 'percent' ? 'fa-percent' : 'fa-layer-group' ?>"></i> <?= e($pl) ?></span></label><?php endforeach; ?></div>
                <div class="hint">در حالت درصدی، اولویت هنگام ثبت/ویرایش با نوار انتخاب می‌شود (مضرب ۵٪). با تغییر به درصدی: کم = ۲۵٪، متوسط = ۵۰٪، زیاد = ۷۵٪.</div></div>
</details>
</div><div data-ux-project-stage="people"><p class="hint">همکاران را انتخاب کنید. نقش و دسترسی پیش‌فرض حفظ می‌شود؛ بعداً از مدیریت پروژه قابل تغییر است.</p><div class="field" id="members-field"><h4 id="project-members-label" class="project-people-title" tabindex="-1">اعضا (از همکاران شما)</h4><div id="members-list" class="project-people" role="group" aria-labelledby="project-members-label"></div>
                <div class="hint">اگر کاربری تأیید دستی عضویت را فعال کرده باشد، برایش درخواست ارسال می‌شود.</div></div>
        </div>
</div>
        <div class="modal-foot project-wizard-foot">
            <div class="project-wizard-nav">
                <button type="button" class="btn" data-ux-project-back hidden><i class="fa-solid fa-chevron-right" aria-hidden="true"></i> مرحلهٔ قبل</button>
                <button type="button" class="btn btn-ghost" data-close>انصراف</button>
            </div>
            <button type="button" class="btn btn-primary" data-ux-project-next hidden>انتخاب همکاران <i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
            <button type="submit" class="btn btn-primary" data-ux-project-save>ساخت پروژه</button>
        </div>
    </form></div></div>

<!-- مدیریت اعضا -->
<div class="modal" id="m-members"><div class="modal-box lg"><div class="modal-head"><h3><i class="fa-solid fa-users"></i> <span id="mem-title"></span></h3><button class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="modal-body"><div id="mem-body"></div></div></div></div>
<div class="modal" id="m-mdetail"><div class="modal-box"><div class="modal-head"><h3><i class="fa-solid fa-id-badge"></i> دسترسی‌های <span id="md-name"></span></h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="modal-body" id="md-body"></div></div></div>
