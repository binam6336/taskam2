<?php
/** @var array $project @var array $a @var array $k @var array $people @var array $speed */
use KarlixLaravel\Shared\Domain\Projects\Services\TaskAnalytics;

$t = $a['totals'];
$sum = $k['summary'];
$this->boot['analytics'] = [
    'reportRows' => \KarlixLaravel\Shared\Domain\Projects\Services\AnalyticsReport::rows($project, $a, $k),
    'id' => pid('projects', $project), 'trend' => $a['trend'], 'totals' => $t, 'subjects' => $k['subjects'], 'label_count' => $k['label_count'],
    'people' => array_map(static fn($u) => ['id' => pid('users', $u['id'])] + $u, $people), 'speed' => \KarlixLaravel\Modules\Projects\Http\Controllers\ProjectController::speedOut($speed), 'ranges' => array_map(static fn($r) => $r[0], TaskAnalytics::RANGES),
];
$this->scripts[] = 'analytics';
$this->scripts[] = 'analytics_report';
$pc = ['low' => ['کم', 'green'], 'medium' => ['متوسط', 'yellow'], 'high' => ['زیاد', 'red']];
$toneBar = ['green' => '', 'blue' => 'blue', 'yellow' => 'yellow', 'red' => 'red', '' => ''];
// کارت‌ها و اعضا لینک به صفحه‌ی تسک‌ها با فیلتر همین پروژه
$tl = static fn(array $q) => url('/tasks') . '?' . http_build_query(['scope' => 'project', 'project' => pid('projects', $project)] + $q);
?>
<div class="kx-view-projects-analytics page-head an-project-head"><div><a class="small muted an-back" href="<?= e(url('/projects')) ?>"><i class="fa-solid fa-arrow-right"></i> پروژه‌ها</a><h2 class="mt-1">تحلیل «<?= e($project['title']) ?>»</h2></div>
    <div id="an-reports" class="an-reports" data-export="<?= e(url('/projects/' . pid('projects', $project) . '/analytics/export')) ?>" data-project="<?= e(pid('projects', $project)) ?>" data-excel-script="<?= e(asset('vendor/reports/exceljs.min.js')) ?>" data-pdf-script="<?= e(asset('vendor/reports/html2pdf.bundle.min.js')) ?>">
        <details><summary class="btn btn-sm"><i class="fa-solid fa-download" aria-hidden="true"></i> دریافت گزارش</summary>
            <div class="an-report-options">
                <a class="btn btn-sm" href="<?= e(url('/projects/' . pid('projects', $project) . '/analytics/export')) ?>" data-no-nav download data-report="csv">CSV (داده خام)</a>
                <button type="button" class="btn btn-sm" data-report="excel">Excel (.xlsx)</button>
                <button type="button" class="btn btn-sm" data-report="pdf">دریافت گزارش PDF</button>
            </div>
        </details><span id="an-report-status" class="small muted" role="status" aria-live="polite"></span>
    </div></div>
<?php // v7.10: تب‌های «بورد | تحلیل | بار کاری» (همان تب‌های صفحه‌ی بار کاری) ?>
<nav class="wl-host wl-tabs an-wl-tabs" aria-label="نماهای پروژه">
    <a class="wl-tab" href="<?= e(url('/board?project=' . pid('projects', $project))) ?>"><i class="fa-solid fa-table-columns"></i> بورد</a>
    <a class="wl-tab is-active" aria-current="page" href="<?= e(url('/projects/' . pid('projects', $project) . '/analytics')) ?>"><i class="fa-solid fa-chart-line"></i> تحلیل</a>
    <?php if (\KarlixLaravel\Shared\Domain\Projects\Services\WorkloadService::enabled()): ?>
    <a class="wl-tab" href="<?= e(url('/projects/' . pid('projects', $project) . '/workload')) ?>"><i class="fa-solid fa-gauge-high"></i> بار کاری</a>
    <?php endif; ?>
</nav>
<?php // کارت‌ها هم‌تعریف با «خلاصه‌ی تحلیل» (v5.4): «تأییدشده» (تکمیل‌شده با تأیید سرپرست) جدا از «منتظر تأیید» (تحویل‌شده، هنوز تأییدنشده)؛ تحویل‌شده = جمع این دو ?>
<section class="an-dashboard" aria-label="آمار و نمودارهای پروژه">
<div class="grid an-cards mb-2">
    <a class="card stat" href="<?= e($tl(['status' => 'all'])) ?>" title="نمایش همه‌ی تسک‌های پروژه"><div class="ico"><i class="fa-solid fa-list-check"></i></div><div><div class="num"><?= e(fa_num((int) $t['total'])) ?></div><div class="lbl">کل تسک‌ها</div></div></a>
    <a class="card stat" href="<?= e($tl(['status' => 'done'])) ?>" title="تسک‌هایی که سرپرست تأیید و تکمیل کرده است"><div class="ico"><i class="fa-solid fa-circle-check"></i></div><div><div class="num"><?= e(fa_num((int) $t['done'])) ?></div><div class="lbl">تأییدشده</div></div></a>
    <a class="card stat" href="<?= e(url('/board?project=' . pid('projects', $project))) ?>" title="تحویل‌شده و منتظر تأیید سرپرست"><div class="ico purple"><i class="fa-solid fa-hourglass-half"></i></div><div><div class="num"><?= e(fa_num((int) $t['review'])) ?></div><div class="lbl">منتظر تأیید</div></div></a>
    <a class="card stat" href="<?= e($tl(['status' => 'open'])) ?>" title="تسک‌هایی که هنوز تحویل نشده‌اند (منتظر تأیید جدا شمرده می‌شود)"><div class="ico warn"><i class="fa-solid fa-person-digging"></i></div><div><div class="num"><?= e(fa_num((int) $t['open'] - (int) $t['review'])) ?></div><div class="lbl">تحویل‌نشده</div></div></a>
    <a class="card stat" href="<?= e($tl(['status' => 'open', 'when' => 'overdue'])) ?>" title="سررسید روزهای قبل و هنوز تحویل نشده (تحویل‌شده‌های منتظر تأیید عقب‌افتاده نیستند)"><div class="ico danger"><i class="fa-solid fa-triangle-exclamation"></i></div><div><div class="num"><?= e(fa_num((int) $t['overdue'])) ?></div><div class="lbl">عقب‌افتاده</div></div></a>
</div>

<div class="card mb-2 an-summary">
    <div class="card-head"><h3><i class="fa-solid fa-clipboard-check"></i> خلاصه‌ی تحلیل پروژه</h3>
        <?php if ($sum['rating']['score'] !== null): ?><span class="badge <?= e($sum['rating']['tone']) ?>" title="بر اساس <?= e(fa_num($sum['rating']['n'])) ?> تسک تحویل‌شده">عملکرد کلی: <?= e($sum['rating']['label']) ?> (<?= e(fa_num($sum['rating']['score'])) ?> از ۱۰۰ · <?= e(fa_num($sum['rating']['n'])) ?> تسک)</span><?php endif; ?>
        <details class="an-note an-summary-guide">
            <summary>دربارهٔ این آمار</summary>
            <p class="an-summary-text"><?= e($sum['text']) ?></p><p class="hint">بخش‌ها روی هم ۱۰۰٪ همه‌ی وظایف‌اند. <b>تحویل‌شده</b> = مسئول کار را تحویل داده (تأییدشده + منتظر تأیید سرپرست، همان دو کارت بالا)؛ <b>تأییدشده</b> = سرپرست تأیید کرده و بسته؛ <b>با تأخیر</b> = روز اولین تحویل بعد از روز سررسید بوده؛ <b>عقب‌افتاده</b> = روز سررسید گذشته و هنوز تحویل نشده. برگرداندن کار برای اصلاح تأخیر اولین تحویل را پاک نمی‌کند. ارزیابی عملکرد بر اساس استاندارد KPI سرعت (پایین صفحه) است و فقط با دست‌کم <?= e(fa_num(TaskAnalytics::MIN_SAMPLE)) ?> تسک تحویل‌شده برچسب کیفی می‌گیرد.</p><?php if ($sum['rework_pct'] !== null): ?><p class="small mt-1"><i class="fa-solid fa-rotate-left faint" aria-hidden="true"></i> نرخ برگشت برای اصلاح: <b><?= e(fa_num($sum['rework_pct'])) ?>٪</b> <span class="faint">از تسک‌های تحویل‌شده دست‌کم یک بار به «بازبینی مسئول» برگشته‌اند</span></p><?php endif; ?>
        </details>
    </div>
    <div class="an-summary-metrics">
        <div><span>امتیاز سرعت</span><strong><?= $sum['rating']['score'] === null ? '—' : e(fa_num($sum['rating']['score'])) ?><small> / ۱۰۰</small></strong></div>
        <div><span>تحویل‌شده</span><strong><?= e(fa_num($sum['delivered'])) ?><small> از <?= e(fa_num($t['total'])) ?></small></strong></div>
        <div><span>برگشت برای اصلاح</span><strong><?= $sum['rework_pct'] === null ? '—' : e(fa_num($sum['rework_pct'])) . '٪' ?></strong></div>
    </div>

    <?php $sp = $sum['split']; $cn = $sum['counts']; $segs = [['done_ontime', 'به‌موقع تحویل‌شده', 'ok'], ['done_late', 'با تأخیر تحویل‌شده', 'warn'], ['open_ontime', 'باز (در مهلت)', 'info'], ['open_late', 'باز و عقب‌افتاده', 'danger']];
    if (!empty($cn['cancelled'])) $segs[] = ['cancelled', 'کنسل شده', 'cancelled']; ?>
    <?php // یک نوار انباشته با جمع ۱۰۰٪ (بخش‌ها هم‌پوشانی ندارند) ?>
    <div class="an-stack" role="img" aria-label="<?= e(implode('، ', array_map(static fn($g) => $g[1] . ' ' . fa_num($sp[$g[0]]) . '٪', $segs))) ?>">
        <?php foreach ($segs as [$sk, $l, $tone]): if ($sp[$sk] > 0): ?><div class="an-stack-seg <?= $tone ?>" data-css="width:<?= (int) $sp[$sk] ?>%" title="<?= e($l) ?>: <?= e(fa_num($sp[$sk])) ?>٪ (<?= e(fa_num($cn[$sk])) ?> تسک)"></div><?php endif; endforeach; ?>
    </div>
    <div class="an-stack-legend">
        <?php foreach ($segs as [$sk, $l, $tone]): ?><span><i class="<?= $tone ?>"></i><?= e($l) ?> <b><?= e(fa_num($sp[$sk])) ?>٪</b> <span class="faint">(<?= e(fa_num($cn[$sk])) ?> تسک)</span></span><?php endforeach; ?>
    </div>


</div>

<div class="grid mb-2 an-row an-main-charts">
    <?php // DATA-017: زیرعنوان دقیق؛ DATA-016: راهنمای هم برای موس و هم لمس ?>
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-chart-line"></i> ثبت و تحویل در ۱۴ روز اخیر<span class="an-sub">«ثبت‌شده» = تسک‌های تازه‌ی هر روز؛ «تحویل‌شده» = اولین تحویل برای بررسی در همان روز</span></h3></div><div class="chart" id="ch-trend"></div>
        <details class="an-note"><summary>راهنمای این شاخص</summary><p class="hint">برای دیدن عدد هر روز، موس را روی نمودار ببرید یا روی آن ضربه بزنید.</p></details></div>
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-flag"></i> توزیع اولویت<span class="an-sub">همه‌ی تسک‌های پروژه (باز و بسته)</span></h3></div><div id="ch-prio"></div></div>
</div>

<div class="grid mb-2 an-row">
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-gauge-high"></i> مقایسه‌ی سرعت انجام وظایف</h3></div>
        <div class="an-controls">
            <div class="an-people" id="sp-people">
                <?php foreach ($people as $i => $u): $on = in_array($u['id'], array_column($speed['series'], 'id'), true); ?>
                    <label class="an-chip"><input type="checkbox" value="<?= e(pid('users', $u['id'])) ?>" <?= $on ? 'checked' : '' ?>><span><?= e($u['name']) ?></span></label>
                <?php endforeach; ?>
            </div>
            <div class="flex gap-1 wrap items-center an-seg-row">
                <div class="seg-btns" id="sp-range"><?php foreach (TaskAnalytics::RANGES as $key => [$label]): ?><button type="button" data-v="<?= e($key) ?>" class="<?= $key === '1m' ? 'on' : '' ?>"><?= e($label) ?></button><?php endforeach; ?></div>
                <div class="seg-btns" id="sp-metric"><button type="button" data-v="score" class="on">امتیاز سرعت</button><button type="button" data-v="count">تعداد انجام‌شده</button></div>
            </div>
        </div>
        <div class="chart" id="ch-speed"></div>
        <details class="an-note"><summary>راهنمای این شاخص</summary><p class="hint">حداکثر ۵ کاربر را برای مقایسه انتخاب کنید (پیش‌فرض: پرکارترین اعضا). هر نقطه یک روز، هفته (از شنبه) یا ماه شمسی است و تاریخ زیر آن شروع همان بازه است. «امتیاز سرعت» میانگین امتیاز تسک‌هایی است که در آن بازه برای اولین بار تحویل شده‌اند (۰ تا ۱۰۰)، همان مبنای جدول «عملکرد اعضا»؛ جای خالی در خط یعنی در آن بازه تحویلی نبوده است.</p></details>
    </div>
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-tags"></i> توزیع لیبل‌ها</h3></div>
        <?php // «بدون لیبل» شمرده نمی‌شود؛ اگر هیچ تسکی لیبل ندارد، به‌جای نمودار راهنما ?>
        <?php if (!$k['subjects']): ?><div class="empty small"><i class="fa-solid fa-tags"></i><p>هیچ تسکی در این پروژه لیبل ندارد.</p><a class="btn btn-sm" href="<?= e(url('/labels')) ?>"><i class="fa-solid fa-plus"></i> افزودن لیبل</a></div><?php else: ?><div id="ch-subjects"></div><details class="an-note"><summary>راهنمای این شاخص</summary><p class="hint center">سهم هر لیبل از تسک‌های لیبل‌دار (تسک‌های بدون لیبل شمرده نمی‌شوند؛ درصدها روی هم ۱۰۰٪).</p></details><?php endif; ?></div>
</div>

<div class="card mb-2 an-members-panel"><div class="card-head"><h3><i class="fa-solid fa-users"></i> عملکرد اعضا</h3>
</div>
    <?php // DATA-016: زیر ۷۶۰px هر ردیف یک کارت (امتیاز اول دیده می‌شود)؛ DATA-007: ردیف «اعضای سابق / بدون مسئول» تا جمع ردیف‌ها = کل تسک‌ها ?>
    <div class="table-wrap"><table class="table table-cards an-members"><thead><tr><th scope="col">عضو</th><th scope="col" title="امتیاز سرعت ۰ تا ۱۰۰ و تعداد تسک تحویل‌شده‌ی مبنای آن">پیشرفت سرعت</th><th scope="col">کل</th><th scope="col" title="سرپرست تأیید و بسته است">تأییدشده</th><th scope="col" title="تحویل شده و منتظر تأیید سرپرست">منتظر تأیید</th><th scope="col">تحویل‌نشده</th><th scope="col">عقب‌افتاده</th><th scope="col" title="درصد تسک‌های تحویل‌شده‌ای که دست‌کم یک بار برای اصلاح برگشته‌اند">برگشت</th></tr></thead><tbody>
    <?php foreach ($k['members'] as $m): $r = $m['rating']; $orph = $m['is_orphan']; ?>
        <tr class="<?= $orph ? 'an-orphan' : '' ?>"><td data-label="عضو"><?php if ($orph): ?><span class="flex items-center gap-1" title="تسک‌های بی‌مسئول یا با مسئولی که دیگر عضو پروژه نیست؛ نیاز به واگذاری مجدد"><span class="avatar sm"><i class="fa-solid fa-user-slash" aria-hidden="true"></i></span><b><?= e(full_name($m)) ?></b></span>
            <?php else: ?><a class="flex items-center gap-1 an-member-link" href="<?= e($tl(['status' => 'all', 'assignee' => pid('users', $m['id'])])) ?>" title="تسک‌های <?= e(full_name($m)) ?> در این پروژه"><?php $this->partial('avatar', ['name' => full_name($m), 'src' => avatar_url($m['avatar']), 'size' => 'sm']); ?><?= e(full_name($m)) ?></a><?php endif; ?></td>
            <td data-label="پیشرفت سرعت"><?php if ($r['score'] === null): ?><span class="faint small">هنوز تسکی تحویل نداده</span><?php else: ?>
                <div class="an-speed"><div class="progress <?= e($toneBar[$r['tone']] ?? '') ?>" title="امتیاز سرعت <?= e(fa_num($r['score'])) ?> از ۱۰۰"><div data-css="width:<?= (int) $r['score'] ?>%"></div></div><b><?= e(fa_num($r['score'])) ?></b><span class="badge <?= e($r['tone']) ?>" <?= $r['enough'] ? '' : 'title="برای برچسب کیفی دست‌کم ' . e(fa_num(TaskAnalytics::MIN_SAMPLE)) . ' تسک تحویل‌شده لازم است"' ?>><?= e($r['label']) ?></span><span class="an-n"><?= e(fa_num($r['n'])) ?> تسک</span></div><?php endif; ?></td>
            <td data-label="کل"><?= e(fa_num($m['total'])) ?></td><td data-label="تأییدشده"><?= e(fa_num($m['done'])) ?></td><td data-label="منتظر تأیید"><?= (int) $m['waiting'] > 0 ? '<span class="badge purple">' . e(fa_num($m['waiting'])) . '</span>' : '—' ?></td><td data-label="تحویل‌نشده"><?= e(fa_num($m['open'])) ?></td>
            <td data-label="عقب‌افتاده"><?= (int) $m['overdue'] > 0 ? '<span class="badge red">' . e(fa_num($m['overdue'])) . '</span>' : '—' ?></td>
            <td data-label="برگشت برای اصلاح"><?= $m['rework_pct'] === null ? '—' : e(fa_num($m['rework_pct'])) . '٪' ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
    <details class="an-note"><summary>راهنمای این شاخص</summary><p class="hint">«پیشرفت سرعت» امتیاز ۰ تا ۱۰۰ سرعت انجام وظایف هر عضو است: ۶۰٪ آن از زمان تا اولین تحویل (۲۴ ساعت یا کمتر = کامل، ۱۴ روز یا بیشتر = صفر) و ۴۰٪ از تحویل به‌موقع (تا پایان روز سررسید)؛ برای هر بار برگشت برای اصلاح <?= e(fa_num(TaskAnalytics::REWORK_PENALTY)) ?> امتیاز کم می‌شود. زمان انتظار برای تأیید سرپرست به پای مسئول نوشته نمی‌شود. با کمتر از <?= e(fa_num(TaskAnalytics::MIN_SAMPLE)) ?> تسک تحویل‌شده عدد نمایش داده می‌شود ولی ارزیابی «داده‌ی ناکافی» است.</p></details>
</div>

<?php $dur = $k['durations']; ?>
<div class="card mb-2 an-duration-panel"><div class="card-head"><h3><i class="fa-solid fa-stopwatch"></i> KPI میانگین زمان انجام<span class="an-sub">از ثبت تسک تا تحویل برای بررسی (همان تعریف پیشخوان)</span></h3>
    <span class="xs muted">کل پروژه: <b><?= e($dur['a'] === null ? '—' : duration_fa((float) $dur['a'])) ?></b> · میانه <b><?= e($dur['med'] === null ? '—' : duration_fa((float) $dur['med'])) ?></b> · <?= e(fa_num($dur['c'])) ?> تسک</span></div>
    <div class="an-kpis">
    <?php foreach ($k['members'] as $m): $r = $m['rating']; if ($m['is_orphan']) continue; ?>
        <div class="an-kpi">
            <div class="flex items-center gap-1"><?php $this->partial('avatar', ['name' => full_name($m), 'src' => avatar_url($m['avatar']), 'size' => 'sm']); ?><b class="truncate"><?= e(full_name($m)) ?></b></div>
            <div class="an-kpi-v"><?= e($m['avg_hours'] === null ? '—' : duration_fa((float) $m['avg_hours'])) ?></div>
            <div class="xs muted">میانگین زمان تا تحویل · میانه <?= e($m['median_hours'] === null ? '—' : duration_fa((float) $m['median_hours'])) ?> · <?= e(fa_num($m['hours_n'])) ?> تسک</div>
            <div class="flex between items-center mt-1"><span class="xs muted">به‌موقع: <?= $m['on_time'] === null ? '—' : e(fa_num($m['on_time'])) . '٪' ?></span><span class="badge <?= e($r['tone']) ?>"><?= e($r['label']) ?></span></div>
        </div>
    <?php endforeach; ?>
    </div>
    <details class="an-std mt-2"><summary><i class="fa-solid fa-circle-info"></i> استاندارد ارزیابی (KPI)</summary>
        <table class="table mt-1"><thead><tr><th>امتیاز سرعت</th><th>ارزیابی</th></tr></thead><tbody>
        <?php $prev = 100; foreach (TaskAnalytics::RATINGS as [$min, $label, $tone]): ?>
            <tr><td><?= e(fa_num($min)) ?> تا <?= e(fa_num($prev)) ?></td><td><span class="badge <?= e($tone) ?>"><?= e($label) ?></span></td></tr>
        <?php $prev = $min - 1; endforeach; ?></tbody></table></details>
</div>

<div class="card mb-2 an-reviewer-panel"><div class="card-head"><h3><i class="fa-solid fa-user-check"></i> KPI زمان تأیید سرپرست</h3></div>
    <?php // سرپرست‌ها: فاصله‌ی تحویل مسئول تا تأیید در «بررسی سرپرست»، به نام تأییدکننده ?>
    <?php if (!$k['reviewers']): ?><p class="muted small">هنوز تسکی در «بررسی سرپرست» تأیید نشده است.</p><?php else: ?>
    <div class="an-kpis"><?php foreach ($k['reviewers'] as $rv): ?>
        <div class="an-kpi">
            <div class="flex items-center gap-1"><?php $this->partial('avatar', ['name' => full_name($rv), 'src' => avatar_url($rv['avatar']), 'size' => 'sm']); ?><b class="truncate"><?= e(full_name($rv)) ?></b></div>
            <div class="an-kpi-v" title="میانه"><?= e(duration_fa((float) $rv['median_hours'])) ?></div>
            <div class="xs muted">میانه‌ی زمان تأیید · میانگین <?= e(duration_fa((float) $rv['avg_hours'])) ?> · <?= e(fa_num($rv['count'])) ?> تسک</div>
        </div><?php endforeach; ?></div><?php endif; ?>
    <details class="an-note"><summary>راهنمای این شاخص</summary><p class="hint">از لحظه‌ی تحویل تسک برای بررسی تا تأیید و بستن آن. تسک‌هایی که تأییدکننده خودش تحویل داده (تحویل و تأیید هم‌زمان) شمرده نمی‌شوند؛ چون یک تأیید طولانی میانگین را زیاد جابه‌جا می‌کند، عدد اصلی میانه است.</p></details>
</div>

<div class="card an-recent-panel"><div class="card-head"><h3><i class="fa-solid fa-clock-rotate-left"></i> آخرین تسک‌ها</h3></div>
    <?php if (!$a['recent']): ?><p class="muted">تسکی در این پروژه ثبت نشده است.</p><?php else: ?><div class="list"><?php foreach ($a['recent'] as $r): ?>
        <div class="flex between items-center gap-2"><span class="<?= $r['is_completed'] ? 'faint' : '' ?>" data-css="<?= $r['is_completed'] ? 'text-decoration:line-through' : '' ?>"><?= e($r['title']) ?></span>
            <span class="flex gap-1"><span class="badge <?= e($pc[$r['priority']][1]) ?>"><?= e($pc[$r['priority']][0]) ?></span><span class="xs muted"><?= e($r['first_name'] ? full_name($r) : '—') ?></span></span></div><?php endforeach; ?></div><?php endif; ?></div>

</section>
