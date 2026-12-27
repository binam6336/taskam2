<?php
/** @var array $stats @var array $days @var array $topUsers @var array $topProjects @var array $topSubjects @var array $audit @var array $chatSec */
$u = $stats['users']; $t = $stats['tasks']; $m = $stats['misc'];
$this->boot['an'] = ['days' => $days, 'tasks' => $t, 'subjects' => $topSubjects];
$this->scripts[] = 'admin';
$this->scripts[] = 'admin_crypto';
// کارت با $href قابل کلیک است و فهرست همان مورد را باز می‌کند (کاربران، چت، متن‌های آماده و توکن فهرست جدا ندارند)
$card = static fn(string $ico, string $cls, $num, string $lbl, ?string $href = null) => ($href ? '<a class="card stat" href="' . e(url($href)) . '" title="نمایش فهرست ' . e($lbl) . '">' : '<div class="card stat">')
    . '<div class="ico ' . $cls . '"><i class="fa-solid ' . $ico . '"></i></div><div><div class="num">' . e(fa_num($num)) . '</div><div class="lbl">' . e($lbl) . '</div></div>' . ($href ? '</a>' : '</div>');
?>
<section class="kx-admin-overview" aria-label="نمای کلی سامانه"><header class="page-head"><div class="ph-text"><h2>نمای کلی سامانه</h2><p class="ph-desc">کاربران، پروژه‌ها و روند فعالیت در یک نگاه</p></div></header><div class="grid grid-4 mb-2">
    <?= $card('fa-users', '', $u['total'], 'کاربران') ?><?= $card('fa-list-check', 'info', $t['total'], 'تسک‌ها (فعال)', '/admin/list/tasks') ?><?= $card('fa-headset', 'warn', $m['support_open'], 'تیکت پشتیبانی باز', '/admin/support') ?>
    <?= $card('fa-diagram-project', '', $m['projects'], 'پروژه‌ها', '/admin/list/projects') ?><?= $card('fa-comments', 'info', $m['messages'], 'پیام‌های چت') ?><?= $card('fa-note-sticky', '', $m['texts'], 'یادداشت‌ها') ?><?= $card('fa-key', 'warn', $m['tokens'], 'توکن فعال') ?>
</div>
</section><div class="grid grid-wide mb-2"><div class="card"><div class="card-head"><h3><i class="fa-solid fa-chart-line"></i> فعالیت ۱۴ روز اخیر</h3><span class="xs faint">تسک‌ها و کاربران تازه‌ثبت‌شده در هر روز</span></div><div class="chart" id="ch-days"></div></div>
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-chart-pie"></i> وضعیت تسک‌ها</h3><span class="xs faint">بدون مسدودها و پروژه‌های نمونه</span></div><div id="ch-tasks"></div>
        <?php if ($t['blocked'] > 0): ?><p class="small muted center mt-1"><i class="fa-solid fa-ban" aria-hidden="true"></i> <?= e(fa_num($t['blocked'])) ?> تسک مسدودشده (جدا، در هیچ عددی شمرده نشده)</p><?php endif; ?></div></div>
<div class="grid grid-3 mb-2">
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-trophy"></i> فعال‌ترین کاربران</h3><span class="xs faint">تأییدشده / کل</span></div><div class="list"><?php foreach ($topUsers as $x): ?><div class="flex items-center gap-1"><?php $this->partial('avatar', ['name' => full_name($x), 'src' => avatar_url($x['avatar']), 'size' => 'sm']); ?><span class="grow truncate"><?= e(full_name($x)) ?></span><span class="badge green"><?= e(fa_num($x['done'])) ?>/<?= e(fa_num($x['cnt'])) ?></span></div><?php endforeach; ?></div></div>
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-diagram-project"></i> پروژه‌های برتر</h3></div><div class="list"><?php foreach ($topProjects as $x): ?><div class="flex between"><span class="truncate"><?= e($x['title']) ?></span><span class="small muted"><?= e(fa_num($x['tasks'])) ?> تسک • <?= e(fa_num($x['members'])) ?> عضو</span></div><?php endforeach; ?></div></div>
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-tags"></i> لیبل‌های پرتکرار</h3></div><div class="chart" id="ch-subj"></div></div>
</div>
<div class="card mb-2"><h3>رمزگذاری اطلاعات رمزگذاری‌نشده</h3><p>فیلدهای محتوایی باقی‌مانده: <span data-crypto-remaining><?= e(fa_num($chatSec['contentPending'])) ?></span></p><p class="small muted">نام و توضیحات تسک، توضیحات پروژه، یادداشت‌ها، گزارش‌های تسک و متن پیام‌های پشتیبانی. با یک کلیک، بسته‌های ۱۰۰تایی خودکار اجرا می‌شوند؛ داده‌های چت با کلید قبلی خود حفظ می‌شوند.</p><?php if ($chatSec['isSuper']): ?><button class="btn" data-crypto-start>شروع یا ادامه رمزگذاری خودکار</button><p class="small muted" data-crypto-progress aria-live="polite"></p><p class="small muted">تا پایان، این صفحه را باز نگه دارید. برای ادامه با صفحه بسته، cron سرور لازم است؛ وضعیت صف ذخیره می‌شود.</p><?php endif; ?></div>
<div class="card mb-2"><div class="card-head"><h3><i class="fa-solid fa-lock"></i> رمزگذاری پیام‌های چت</h3>
    <span class="badge <?= $chatSec['configured'] ? 'green' : 'yellow' ?>"><?= $chatSec['configured'] ? 'فعال (AES-256-GCM)' : 'غیرفعال' ?></span></div>
    <div class="grid grid-3 mb-1">
        <div class="center"><div class="dc-ab66dd num bold"><?= e(fa_num($chatSec['total'])) ?></div><div class="xs muted">کل پیام‌ها</div></div>
        <div class="center"><div class="dc-1ce200 num bold"><?= e(fa_num($chatSec['enc'])) ?></div><div class="xs muted">رمزشده</div></div>
        <div class="center"><div class="num bold" data-css="font-size:1.4rem;color:<?= $chatSec['plain'] ? 'var(--warn)' : 'var(--g-400)' ?>"><?= e(fa_num($chatSec['plain'])) ?></div><div class="xs muted">متن‌ساده (رمزگذاری‌نشده)</div></div>
    </div>
    <?php if (!$chatSec['configured']): ?><p class="small muted">در <code>.env</code> مقدار <code>ENCODE_PASSWORD</code> را (حداقل ۱۲ نویسه) بگذارید تا پیام‌های جدید رمزگذاری شوند.</p>
    <?php elseif ($chatSec['plain'] > 0 && $chatSec['isSuper']): ?><button class="btn btn-primary btn-sm" data-post="<?= e(url('/admin/chat/encrypt')) ?>" data-confirm="پیام‌های متن‌ساده‌ی موجود با رمز فعلی رمزگذاری شوند؟ (قبلش از دیتابیس بکاپ بگیرید)" data-danger="0"><i class="fa-solid fa-lock"></i> رمزگذاری پیام‌های قبلی</button>
    <?php elseif ($chatSec['plain'] > 0): ?><p class="small muted">فقط مدیر کل می‌تواند پیام‌های قبلی را رمزگذاری کند.</p>
    <?php else: ?><p class="dc-13fd80 small"><i class="fa-solid fa-circle-check"></i> همه‌ی پیام‌ها رمزگذاری شده‌اند.</p><?php endif; ?></div>

<div class="card"><div class="card-head"><h3><i class="fa-solid fa-shield-halved"></i> رویدادهای امنیتی اخیر</h3></div>
<div class="table-wrap"><table class="table"><thead><tr><th>زمان</th><th>کاربر</th><th>رویداد</th><th>IP</th></tr></thead><tbody>
<?php foreach ($audit as $a): ?><tr><td class="small"><?= e(jdate($a['created_at'])) ?></td><td><?= e($a['first_name'] ? full_name($a) : '—') ?></td><td><code><?= e($a['action']) ?></code></td><td class="ltr small"><?= e($a['ip']) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
