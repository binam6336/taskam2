<details class="dash-secondary"><summary><span><i class="fa-solid fa-people-group" aria-hidden="true"></i> تیم و آمار بیشتر</span><small>ترکیب اولویت‌ها و آمار کلی</small><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary><div class="dash-secondary-body">
    <?php $mixLabel = fa_num($mix['high']) . ' تسک اولویت بالا، ' . fa_num($mix['medium']) . ' تسک اولویت متوسط، ' . fa_num($mix['low']) . ' تسک اولویت پایین'; ?>
    <section class="card dash-mix" aria-labelledby="dash-mix-h">
        <div class="card-head"><h3 id="dash-mix-h"><i class="fa-solid fa-chart-simple" aria-hidden="true"></i> ترکیب اولویت‌ها</h3><span class="xs faint">امروز + عقب‌افتاده</span></div>
        <div class="dash-mix-bar<?= $mixTotal ? '' : ' is-empty' ?>" role="img" aria-label="<?= e($mixTotal ? $mixLabel : 'تسکی برای امروز یا عقب‌افتاده نیست') ?>">
            <?php foreach (['high', 'medium', 'low'] as $k): if ($mix[$k]): ?><span class="dash-mix-seg p-<?= $k ?>" data-css="flex:<?= (int) $mix[$k] ?> 1 0"></span><?php endif; endforeach; ?>
        </div>
        <?php if (!$mixTotal): ?><div class="xs faint mt-1">تسکی برای امروز یا عقب‌افتاده ندارید.</div><?php endif; ?>
        <ul class="dash-mix-legend">
            <?php foreach (['high', 'medium', 'low'] as $k): ?><li class="p-<?= $k ?>"><span class="dash-mix-sq" aria-hidden="true"></span>اولویت <?= e($prioName[$k]) ?> <b><?= e(fa_num($mix[$k])) ?></b></li><?php endforeach; ?>
        </ul>
    </section>
<?php if (!empty($team)): // «تیم من» (v5.4): وضعیت تیم برای کسی که در پروژه دسترسی تحلیل دارد ?>
<div class="card dash-team">
    <div class="card-head"><h3><i class="fa-solid fa-people-group"></i> تیم من</h3><span class="xs faint">پروژه‌هایی که تحلیلشان را می‌بینید؛ روی هر عدد بزنید تا همان فهرست باز شود</span></div>
    <div class="dash-team-grid">
    <?php foreach ($team as $tm): $p = $tm['project']; $c = $tm['c']; $pp = pid('projects', $p);
        $tl = static fn(array $q) => url('/tasks') . '?' . http_build_query(['scope' => 'project', 'project' => $pp] + $q); ?>
        <div class="dash-team-proj">
            <div class="flex between items-center gap-1"><a class="bold truncate" href="<?= e(url('/projects/' . $pp . '/analytics')) ?>" title="تحلیل پروژه"><i class="fa-solid fa-diagram-project"></i> <?= e($p['title']) ?></a><span class="xs faint nowrap"><?= e(fa_num($tm['members'])) ?> نفر • <?= e(fa_num($c['open'])) ?> باز</span></div>
            <div class="dash-team-nums">
                <a class="<?= $c['overdue'] ? 'is-bad' : '' ?>" href="<?= e($tl(['status' => 'open', 'when' => 'overdue'])) ?>"><b><?= e(fa_num($c['overdue'])) ?></b><span>عقب‌افتاده</span></a>
                <a class="<?= $c['review'] ? 'is-warn' : '' ?>" href="<?= e(url('/board?project=' . $pp)) ?>" title="تسک‌های منتظر تأیید همین پروژه"><b><?= e(fa_num($c['review'])) ?></b><span>منتظر تأیید</span></a>
                <a href="<?= e(url('/board?project=' . $pp)) ?>" title="تسک‌های برگشتی در ستون‌های کاری این پروژه"><b><?= e(fa_num($c['rework'])) ?></b><span>برگشت برای اصلاح</span></a>
                <span title="تسک‌های مسدودشده‌ی این پروژه"><b><?= e(fa_num($c['blocked'])) ?></b><span>مسدود</span></span>
            </div>
            <?php if ($tm['top']): ?><div class="dash-team-top xs"><span class="faint">بیشترین عقب‌افتاده:</span>
                <?php foreach ($tm['top'] as $u): ?><a href="<?= e($tl(['status' => 'open', 'when' => 'overdue', 'assignee' => pid('users', $u)])) ?>"><?= e(full_name($u)) ?> <b><?= e(fa_num($u['n'])) ?></b></a><?php endforeach; ?></div>
            <?php else: ?><div class="dash-team-top xs dash-pv-ok"><i class="fa-solid fa-circle-check"></i> هیچ عضوی کار عقب‌افتاده ندارد.</div><?php endif; ?>
        </div>
    <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
    <section class="card dash-kv" aria-labelledby="dash-kv-h">
        <div class="card-head"><h3 id="dash-kv-h">آمار کلی من</h3></div>
        <dl class="kv">
            <dt><a href="<?= e(url('/tasks?scope=mine&status=all')) ?>">کل تسک‌های من</a></dt><dd><?= e(fa_num($s['total'])) ?></dd>
            <dt><a href="<?= e(url('/tasks?scope=mine&status=done')) ?>">تأییدشده</a></dt><dd><?= e(fa_num($s['completed'])) ?></dd>
            <dt><a href="<?= e(url('/tasks?scope=mine&status=open')) ?>">در جریان (تحویل‌نشده)</a></dt><dd><?= e(fa_num($s['pending'])) ?></dd>
            <dt><a href="<?= e(url('/tasks?scope=mine&status=open&prio=high')) ?>">اولویت زیاد (در جریان)</a></dt><dd><?= e(fa_num($d['prio_open']['high'])) ?></dd>
            <dt>میانگین زمان انجام</dt><dd><?= e($time($d['task_time'])) ?></dd>
            <dt><a href="<?= e(url('/notes')) ?>">یادداشت‌ها</a></dt><dd><?= e(fa_num($d['texts'])) ?></dd>
        </dl>
    </section>
    </div></details>
<details class="dash-secondary dash-report" data-dashboard-report><summary><span><i class="fa-solid fa-chart-line" aria-hidden="true"></i> گزارش‌ها و روند کار</span><small>نمودارها، گردش کار و زمان انجام</small><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary><div class="dash-secondary-body">
<?php if (($experience ?? '') === 'focus') require __DIR__ . '/experience_trend.php'; ?>
<div class="grid grid-2 dash-charts"><section class="card"><h3>نرخ تکمیل</h3><div id="ch-ratio"></div></section>
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-flag"></i> اولویت تسک‌های در جریان</h3><span class="xs faint">تحویل‌نشده</span></div><div class="chart" id="ch-prio"></div></div>
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-people-arrows"></i> گردش کار</h3></div>
        <div class="list">
            <?php // «باز از کل»؛ هر ردیف به فهرست فیلترشده‌ی خودش می‌رود ?>
            <a class="flex between dash-flow-row" href="<?= e(url('/tasks?scope=others&status=open')) ?>" title="تسک‌های باز واگذارشده به دیگران"><span class="muted">ساخته‌شده توسط من برای دیگران</span><b><?= e(fa_num($d['by_me_open'])) ?> باز <span class="faint xs">از <?= e(fa_num($d['by_me'])) ?></span></b></a>
            <a class="flex between dash-flow-row" href="<?= e(url('/tasks?scope=mine&status=open')) ?>" title="وظایف باز من"><span class="muted">واگذارشده به من از دیگران</span><b><?= e(fa_num($d['to_me_open'])) ?> باز <span class="faint xs">از <?= e(fa_num($d['to_me'])) ?></span></b></a>
            <a class="flex between dash-flow-row" href="<?= e(url('/notes')) ?>"><span class="muted">یادداشت‌ها</span><b><?= e(fa_num($d['texts'])) ?></b></a>
        </div></div>
    <?php // DATA-004: همان تعریف تحلیل پروژه = ایجاد تا تحویل، فقط تسک‌هایی که مسئولشان من هستم؛ با میانه و تعداد نمونه ?>
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-stopwatch"></i> میانگین زمان انجام</h3><span class="xs faint">از ثبت تا تحویل</span></div>
        <div class="list">
            <div class="flex between"><span class="muted">میانگین</span><b><?= e($time($d['task_time'])) ?></b></div>
            <div class="flex between"><span class="muted">میانه</span><b><?= e($med($d['task_time'])) ?></b></div>
            <div class="flex between"><span class="muted">تعداد تسک</span><b><?= e(fa_num((int) $d['task_time']['c'])) ?></b></div>
        </div>
        <p class="hint">فقط تسک‌هایی که مسئولشان من هستم و تحویل داده‌ام (منتظر تأیید یا تأییدشده)؛ زمان انتظار تأیید سرپرست حساب نمی‌شود.</p></div>
</div>

</div></details>
