<?php
/** @var array $d @var array $me @var array $focus @var array $waiting @var array $subjects @var array $projects @var array $assignees */
$this->bodyClass = trim($this->bodyClass . ' page-dashboard');
$s = $d['stats'];
$this->boot['d'] = ['stats' => $s, 'trend' => $d['trend'], 'prio_open' => $d['prio_open']];
$this->scripts[] = 'dashboard';
$time = static fn(array $t) => !empty($t['c']) ? duration_fa((float) $t['a']) : '—';
$med = static fn(array $t) => !empty($t['c']) ? duration_fa((float) $t['med']) : '—';
$nToday = $focus['today_count'];
$nLate = $focus['overdue_count'];
$prioName = ['high' => 'بالا', 'medium' => 'متوسط', 'low' => 'پایین'];
/** یک ردیف تسک «کارهای من» (v7.16، ردیف .tr دمو): عنوان، چیپ وضعیت/سررسید/لیبل/یادداشت؛ پروژه و نقطه‌ی اولویت (کلیک = جزئیات در همین صفحه) */
$taskRow = static function (array $t, string $kind) use ($prioName): string {
    $pr = isset($prioName[$t['priority']]) ? $t['priority'] : 'medium';
    $time = $t['due_time'] ? fa_num(substr((string) $t['due_time'], 0, 5)) : '';
    $hourPast = $kind === 'today' && $t['due_time'] && strtotime($t['due_date'] . ' ' . $t['due_time']) < time();
    if ($kind === 'late') {
        $due = '<span class="chip-s is-danger"><i class="fa-regular fa-calendar" aria-hidden="true"></i>' . e(fa_num($t['late_days'] ?? 1)) . ' روز تأخیر</span>';
    } elseif ($kind === 'today') {
        $due = '<span class="chip-s ' . ($hourPast ? 'is-danger' : 'is-warn') . '"><i class="fa-regular fa-calendar" aria-hidden="true"></i>' . ($time !== '' ? ($hourPast ? 'ساعت ' . e($time) . ' گذشته' : 'امروز ' . e($time)) : 'امروز') . '</span>';
    } else {
        $due = '<span class="chip-s"><i class="fa-regular fa-calendar" aria-hidden="true"></i>' . e(jdate($t['due_date'] . ' 00:00:00', false)) . ($time !== '' ? ' ' . e($time) : '') . '</span>';
    }
    $st = \KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::label(isset($t['project_id']) ? (int) $t['project_id'] : null, (string) ($t['board_status'] ?? ''));
    $lbl = $t['subject_title'] ? '<span class="chip-s is-outline"><span class="dot" data-css="background:' . e((string) $t['subject_color']) . '" aria-hidden="true"></span>' . e($t['subject_title']) . '</span>' : '';
    $notes = (int) ($t['notes_count'] ?? 0) ? '<span class="tr-cnt"><i class="fa-regular fa-comment" aria-hidden="true"></i>' . e(fa_num((int) $t['notes_count'])) . '</span>' : '';
    return '<a class="dash-task tr p-' . e($pr) . '" data-prio="' . e($pr) . '" href="' . e(url('/tasks?task=' . $t['share_token'])) . '" data-open-task="' . e(pid('tasks', $t)) . '">'
        . '<span class="tr-main"><span class="tr-title"><span class="sr-only">اولویت ' . e($prioName[$pr]) . ': </span>' . e($t['title']) . '</span>'
        . '<span class="tr-meta">' . ($st !== '' ? '<span class="chip-s"><i class="fa-solid fa-layer-group" aria-hidden="true"></i>' . e($st) . '</span>' : '') . $due . $lbl . $notes . '</span></span>'
        . ($t['project_title'] ? '<span class="tr-proj"><span class="proj-ic sm" aria-hidden="true">' . e(initial($t['project_title'])) . '</span><span class="truncate">' . e($t['project_title']) . '</span></span>' : '')
        . '<span class="dot p-' . e($pr) . '" title="اولویت ' . e($prioName[$pr]) . '" aria-hidden="true"></span></a>';
};
// سلام بر اساس ساعت تهران (v5.6)
$nowTeh = new \DateTime('now', new \DateTimeZone('Asia/Tehran'));
$hr = (int) $nowTeh->format('G');
$greet = $hr < 11 ? 'صبح بخیر' : ($hr < 16 ? 'ظهر بخیر' : ($hr < 20 ? 'عصر بخیر' : 'شب بخیر'));
$mix = $focus['mix'];
$mixTotal = $mix['high'] + $mix['medium'] + $mix['low'];
$w = $waiting;
$wCount = count($w['mentions']) + count($w['chats']) + count($w['colleagues']) + count($w['invites']) + count($w['review']) + count($w['rework']);
$nSoon = $focus['upcoming_count'];
$tabs = [['today', 'امروز', $nToday, $focus['today'], 'برای امروز تسکی ندارید.', '/tasks?scope=mine&when=today'],
    ['late', 'عقب‌افتاده', $nLate, $focus['overdue'], 'تسک عقب‌افتاده‌ای ندارید.', '/tasks?scope=mine&when=overdue'],
    ['soon', '۷ روز آینده', $nSoon, $focus['upcoming'], 'در هفت روز آینده سررسیدی ندارید.', '/tasks?scope=mine&status=open']];
?>
<?php $experience = require BASE_PATH . '/config/experience.php'; ?>
<div class="ux-home ux-home-<?= e($experience) ?>">
<header class="ux-welcome">
    <div>
        <span class="ux-eyebrow"><?= e(jdate($nowTeh->format('Y-m-d H:i:s'), false, true)) ?></span>
        <h2><?= e($greet) ?>، <?= e($me['first_name'] ?: full_name($me)) ?></h2>
    </div>
    <div class="ux-welcome-actions">
        <button type="button" class="btn btn-primary" id="btn-new-task" data-create-default><i class="fa-solid fa-plus" aria-hidden="true"></i> وظیفهٔ جدید</button>
        <a class="btn" href="<?= e(url('/projects')) ?>">پروژه‌ها</a>
    </div>
</header>
<?php if (!$projects): ?><section class="ux-start card"><div><h3>اولین پروژهٔ تیم‌تان را بسازید</h3><p>یک نام کافی است. سپس همکاران را دعوت کنید و اولین وظیفه را بسازید؛ فرآیند پیش‌فرض آمادهٔ کار است.</p></div><a class="btn btn-primary" href="<?= e(url('/projects?new=1')) ?>">ساخت پروژه</a></section><?php endif; ?>
<div class="kx-dashboard-workspace">
    <div class="kx-dashboard-primary">
        <?php require __DIR__ . '/../partials/experience_work.php'; ?>
        <?php require __DIR__ . '/../partials/experience_trend.php'; ?>
        <?php require __DIR__ . '/../partials/experience_reports.php'; ?>
    </div>
    <aside class="kx-dashboard-queue" aria-label="خلاصه و اقدام‌های تیم">
        <?php require __DIR__ . '/../partials/experience_wait.php'; ?>
        <?php require __DIR__ . '/../partials/experience_meetings.php'; ?>
        <?php require __DIR__ . '/../partials/experience_metrics.php'; ?>
    </aside>
</div>
</div>
<?php $this->partial('task_modals', ['subjects'=>$subjects,'projects'=>$projects,'assignees'=>$assignees,'shared'=>null,'context'=>'dashboard']); ?>
<?php if ($w['review'] || $w['reviewer']) $this->partial('review_inbox'); ?>
