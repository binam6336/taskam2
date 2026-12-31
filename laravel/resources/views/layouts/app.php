<?php
use KarlixLaravel\Shared\Auth\Authentication as Auth;
use KarlixLaravel\Shared\Core\Session;
use KarlixLaravel\Shared\Domain\Users\Services\AccountCategory;
use KarlixLaravel\Shared\Domain\Users\Services\TourProgress;

$u = $currentUser;
$currentPlan = $u['task_quota_tier'] ?? 'normal';
if (!isset(AccountCategory::TIERS[$currentPlan])) $currentPlan = 'normal';
$upgradePlans = match ($currentPlan) {
    'normal' => ['special', 'professional'],
    'special' => ['professional'],
    'professional' => [],
};
$upgradeLabels = array_map(static fn ($tier) => AccountCategory::TIERS[$tier], $upgradePlans);
$name = full_name($u);
$active = $this->page;
$menu = \KarlixLaravel\Shared\Persistence\Repositories\SidebarModel::nav(); // چیدمان از «محتوا ← سایدبار» در پنل ادمین (پیش‌فرض: config/sidebar.php)
$experience = require BASE_PATH . '/config/experience.php';
$configuredMenu = $menu;
$menu = require BASE_PATH . '/config/experience_nav.php';
$extraLinks = [];
$collectLinks = static function (array $items) use (&$collectLinks, &$extraLinks): void {
    foreach ($items as $item) {
        if (isset($item['items'])) $collectLinks($item['items']);
        elseif (isset($item['link'])) $extraLinks[] = $item;
    }
};
$collectLinks($configuredMenu);
if ($extraLinks) $menu[] = ['group'=>'custom-links','icon'=>'fa-link','label'=>'پیوندهای سازمان','items'=>$extraLinks];
$this->scripts[] = 'experience';
$badges = array_fill_keys(['tasks', 'colleagues', 'projects', 'chat', 'support'], 0);
$this->boot['flash'] = Session::pullFlash();
$this->boot['live'] = ['scope' => $active, 'uid' => pid('users', $u)];
$this->boot['clock'] = ['now' => time(), 'tz' => (int) date('Z')];   // v7.7: «امروز» در JS = تاریخ سرور (TK.jalali.now)
// آموزش مستقل هر صفحه؛ پیشرفت حساب و متن‌های قابل ویرایش در پنل مدیر.
$tourPage = $this->boot['tourPage'] ?? TourProgress::page($active, (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
$tourState = TourProgress::decode($u['tour'] ?? null);
$manualTour = ($_GET['tour'] ?? '') === 'start';
$tourAllowed = !Auth::isImpersonating();
$tourLabels = require BASE_PATH . '/config/tour_page_labels.php';
$tourHelpLabel = 'راهنمای ' . ($tourLabels[$tourPage] ?? $this->title);
$tourHelpHref = '?' . http_build_query(array_replace($_GET, ['tour' => 'start']));
$autoTour = $tourAllowed && $tourState['automatic'] && !TourProgress::seen($tourState, $tourPage);
$this->boot['tourAuto'] = $autoTour;
if ($tourAllowed && ($manualTour || $autoTour)) {
    $tourPages = require BASE_PATH . '/config/tour_pages.php';
    $currentTour = $tourPages[$tourPage] ?? ['steps' => [[
        'target' => '#main-content',
        'text' => 'شما در صفحهٔ «' . $this->title . '» هستید. محتوای این بخش در فضای اصلی و گزینه‌های مرتبط در بالای صفحه قرار دارند.',
    ]]];
    $tourTexts = array_filter(
        \KarlixLaravel\Shared\Persistence\Repositories\ContentModel::tour(),
        static fn(string $id): bool => str_starts_with($id, 'page_' . $tourPage . '_')
            || ($tourPage === 'tasks' && str_starts_with($id, 'step_'))
            || ($tourPage === 'dashboard' && $id === 'help_location'),
        ARRAY_FILTER_USE_KEY
    );
    $this->boot['tour'] = ['page' => $tourPage,
        'restart' => $manualTour, 'texts' => $tourTexts,
        'pages' => [$tourPage => $currentTour]];
    $this->scripts[] = 'tour';
}
$meetingInvitations = $meetingInvitations ?? (Auth::isImpersonating() ? [] : (new \KarlixLaravel\Shared\Domain\Meetings\Services\MeetingService())->invitations((int) $u['id']));
$this->boot['meetingInvitations'] = $meetingInvitations;
$this->scripts[] = 'meeting_invites';
$this->scripts[] = 'quicktask';                       // «ثبت سریع تسک» (دکمه‌ی صاعقه، همه‌ی صفحه‌ها)
$this->scripts[] = 'blocked';                         // پنجره‌ی «مسدودشده‌ها» (مسدود کردن به‌جای حذف)
// نوار بالا (v7.15): تغییر روشن/تیره‌ی همان پالت، زنگ اعلان‌ها (NotificationCenter)، گفتگو و منوی «ایجاد»
$tbTheme = user_theme($u);
$tbDark = (themes()[$tbTheme]['mode'] ?? 'light') === 'dark';
$tbNotifs = \KarlixLaravel\Shared\Domain\Notifications\Services\NotificationCenter::unread((int) $u['id']);
$badges['notifs'] = $tbNotifs;
?>
<!DOCTYPE html>
<html data-experience="<?= e(require BASE_PATH . '/config/experience.php') ?>" lang="fa" dir="rtl" <?= theme_attrs($currentUser ?? null) ?>>
<head><?php require __DIR__ . '/head.php'; ?>
<link rel="stylesheet" href="<?= e(asset('css/product.css')) ?>">
</head>
<body class="<?= e($this->bodyClass) ?>" data-layout="app" data-product-view="<?= e($active) ?>"<?= Auth::isReadOnly($u) ? ' data-product-readonly' : '' ?> data-experience="<?= e($experience) ?>">
<div class="app">
    <?php $sb = [
        'home' => url('/dashboard'), 'title' => 'کارلیکس', 'sub' => 'مدیریت وظایف و تیم', 'user' => $u, 'user_sub' => fa_num((string) $u['mobile']), 'user_sub_ltr' => true,
        'logout' => Auth::isImpersonating() ? 'بستن این پنجره' : 'خروج از حساب', 'desc' => [],   // توضیح‌ها داخل خود $menu (SidebarModel::nav)
        'search' => url('/search'),                                // پالت = جستجوی سراسری محتوا (v7.13)
    ];
    $tbSearch = true;
    require __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="overlay"></div>
    <div class="main kx-user-main">
        <?php if ($impCtx = \KarlixLaravel\Shared\Core\Impersonation::current()): ?>
        <div class="impersonate" role="status">
    <span><i class="fa-solid fa-user-secret"></i> پنل «<?= e($name) ?>» با نقش مدیر «<?= e(full_name($impCtx['admin'])) ?>»</span>
    <span class="xs faint" title="همه‌ی کارهای این پنجره به نام مدیر در لاگ ثبت می‌شود">بسته شدن خودکار: <?= e(fa_num(intdiv(\KarlixLaravel\Shared\Core\Impersonation::idleSeconds(), 60))) ?> دقیقه بی‌فعالیتی یا <?= e(jdate((string) $impCtx['expires_at'])) ?></span>
    <form method="post" action="<?= e(url('/admin/impersonate/exit')) ?>" data-no-nav data-imp-exit><?= csrf_field() ?><button class="btn btn-sm btn-primary"><i class="fa-solid fa-right-from-bracket"></i> پایان و بستن این پنجره</button></form>
</div>
<?php endif; ?>
        <?php if (\KarlixLaravel\Shared\Auth\Authentication::isReadOnly($u)): // v7.8: حساب غیرفعال = فقط مشاهده ?>
        <div class="ro-bar" role="status"><i class="fa-solid fa-eye" aria-hidden="true"></i> <span>حساب شما <b>غیرفعال</b> است: همه‌چیز را می‌بینید ولی ثبت، ارسال پیام یا تغییر وضعیت ممکن نیست. برای فعال‌سازی با مدیر تماس بگیرید.</span></div>
        <?php endif; ?>
        <header class="topbar">
            <button type="button" class="tb-ib menu-btn" data-sidebar aria-controls="sidebar" aria-expanded="false" aria-label="باز کردن منو"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
            <a class="kx-top-home" href="<?= e(url('/dashboard')) ?>" aria-label="کارلیکس، پیشخوان"><?= brand_lockup_svg('fa') ?></a>
            <?php require __DIR__ . '/../partials/topbar_search.php'; ?>
            <div class="tb-acts">
                <?php if ($tourAllowed): ?><a class="tb-ib kx-context-help" href="<?= e($tourHelpHref) ?>" data-page-guide aria-label="<?= e($tourHelpLabel) ?>" title="<?= e($tourHelpLabel) ?>"><i class="fa-solid fa-circle-info" aria-hidden="true"></i></a><?php endif; ?>
                <button type="button" class="tb-ib tb-hide-sm" data-theme-toggle aria-pressed="<?= $tbDark ? 'true' : 'false' ?>" aria-label="<?= $tbDark ? 'حالت روشن' : 'حالت تیره' ?>" title="<?= $tbDark ? 'حالت روشن' : 'حالت تیره' ?>"><i class="fa-solid <?= $tbDark ? 'fa-sun' : 'fa-moon' ?>" aria-hidden="true"></i></button>
                <button type="button" class="tb-ib" id="nt-btn" aria-haspopup="dialog" aria-expanded="false" aria-controls="nt-panel" aria-label="تنظیمات اطلاع‌رسانی" title="تنظیمات اطلاع‌رسانی"><i class="fa-regular fa-bell" aria-hidden="true"></i></button>
                <a class="tb-ib tb-chat" href="<?= e(url('/chat')) ?>" aria-label="ورود به گفتگو" title="گفتگو"><i class="fa-solid fa-comments" aria-hidden="true"></i></a>
                <div class="tb-create">
                    <button type="button" class="btn btn-primary tb-create-btn" aria-label="ایجاد" aria-haspopup="menu" aria-expanded="false" aria-controls="tb-create-menu"><i class="fa-solid fa-plus" aria-hidden="true"></i><span class="tb-hide-sm">ایجاد</span></button>
                    <div class="tb-menu" id="tb-create-menu" role="menu" aria-label="ایجاد" hidden>
                        <button type="button" role="menuitem" data-create="task"><i class="fa-solid fa-list-check" aria-hidden="true"></i><span>تسک جدید</span></button>
                        <button type="button" role="menuitem" data-quick-task><i class="fa-solid fa-bolt" aria-hidden="true"></i><span>ثبت سریع تسک</span></button>
                        <div class="menu-sep" role="separator"></div>
                        <a role="menuitem" href="<?= e(url('/projects?new=1')) ?>" data-create="project"><i class="fa-solid fa-folder" aria-hidden="true"></i><span>پروژه‌ی جدید</span></a>
                        <a role="menuitem" href="<?= e(url('/notes?new=1')) ?>"><i class="fa-solid fa-note-sticky" aria-hidden="true"></i><span>یادداشت جدید</span></a>
                        <a role="menuitem" href="<?= e(url('/colleagues?add=1')) ?>"><i class="fa-solid fa-user-plus" aria-hidden="true"></i><span>دعوت همکار</span></a>
                        <a role="menuitem" href="<?= e(url('/support?new=1')) ?>"><i class="fa-solid fa-life-ring" aria-hidden="true"></i><span>تیکت پشتیبانی</span></a>
                    </div>
                </div>
            </div>
        </header>
        <section class="kx-context">
            <div class="tb-title"><span class="kx-workspace-mark" aria-hidden="true"><?php
                $contextIcon = $tourPage === 'workflow' ? 'fa-code-branch' : ([
                    'dashboard'=>'fa-house', 'tasks'=>'fa-list-check', 'board'=>'fa-table-columns',
                    'projects'=>'fa-folder', 'calendar'=>'fa-calendar-days', 'texts'=>'fa-note-sticky',
                    'chat'=>'fa-comments', 'support'=>'fa-life-ring', 'colleagues'=>'fa-users',
                    'profile'=>'fa-user', 'tokens'=>'fa-key',
                ][$active] ?? 'fa-layer-group');
                ?><i class="fa-solid <?= e($contextIcon) ?>"></i></span><?php if (!empty($this->crumbs)): ?><div class="tb-crumbs"><?php foreach ($this->crumbs as [$cl, $ch]): ?><?php if ($ch): ?><a href="<?= e(url($ch)) ?>"><?= e($cl) ?></a><i class="fa-solid fa-chevron-left" aria-hidden="true"></i><?php else: ?><span><?= e($cl) ?></span><?php endif; ?><?php endforeach; ?></div><?php endif; ?><h1 class="tb-h"><?= e($this->title) ?></h1></div>
            <?php require __DIR__ . '/../partials/experience_navigation.php'; ?>
        </section>
        <?php if ($upgradePlans): ?>
            <button type="button" class="account-upgrade-banner" data-account-upgrade aria-haspopup="dialog" aria-controls="account-upgrade">
                <i class="fa-solid fa-crown account-upgrade-icon" aria-hidden="true"></i>
                <span>حساب شما <strong><?= e(AccountCategory::TIERS[$currentPlan]) ?></strong> است، به <strong><?= e(implode(' یا ', $upgradeLabels)) ?> ارتقا پیدا کنید</strong></span>
                <i class="fa-solid fa-arrow-left account-upgrade-arrow" aria-hidden="true"></i>
            </button>
        <?php endif; ?>
        <?php if (!in_array($active, ['chat', 'support'], true)) { require __DIR__ . '/../partials/workspace_nav.php'; } ?><main class="content kx-product-main" id="main-content" tabindex="-1"><?= $content ?></main>
    </div>
</div>
<?php $noticePreferences = \KarlixLaravel\Shared\Domain\Notifications\Services\NotificationPreferences::get((int)$u['id']); ?>
<div class="nt-panel nt-preferences" id="nt-panel" role="dialog" aria-modal="false" aria-labelledby="nt-title" data-notification-preferences="<?= e(json_encode($noticePreferences)) ?>" hidden>
    <div class="nt-head"><b id="nt-title">تنظیمات اطلاع‌رسانی</b><button type="button" class="tb-ib nt-x" data-nt-close aria-label="بستن تنظیمات اطلاع‌رسانی"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></div>
    <div class="nt-prefs-body">
        <label class="nt-toggle nt-toggle-master"><span><b>وضعیت کلی اطلاع‌رسانی</b><small>کنترل همهٔ نوتیف‌ها در تمام دستگاه‌ها</small></span><input type="checkbox" role="switch" data-notif-key="enabled" <?= $noticePreferences['enabled']?'checked':'' ?>></label>
        <fieldset data-notif-options <?= !$noticePreferences['enabled']?'disabled':'' ?>><legend class="sr-only">نوع اطلاع‌رسانی</legend>
        <?php foreach (['reminders'=>'اطلاع‌رسانی یادآوری تسک','overdue'=>'اطلاع‌رسانی یادآوری تأخیر','colleagues'=>'اطلاع‌رسانی پیام‌های همکاران','karlix'=>'اطلاع‌رسانی پیام‌های کارلیکس'] as $key=>$label): ?>
            <label class="nt-toggle"><span><?= e($label) ?></span><input type="checkbox" role="switch" data-notif-key="<?= e($key) ?>" <?= $noticePreferences[$key]?'checked':'' ?>></label>
        <?php endforeach; ?>
        </fieldset>
        <p class="nt-prefs-note">پیام‌ها همچنان در گفتگو دریافت می‌شوند؛ این گزینه‌ها فقط نوتیف را کنترل می‌کنند.</p>
        <p class="nt-prefs-status" data-notif-save-status role="status" aria-live="polite"></p>
    </div>
    <div class="nt-foot"><button type="button" class="btn btn-ghost btn-sm" id="notif-btn" aria-label="بررسی نوتیف"><i class="fa-regular fa-bell" aria-hidden="true"></i> <span>بررسی نوتیف</span></button></div>
</div>
<div class="modal meeting-invite-modal" id="m-meeting-incoming" role="dialog" aria-modal="true" aria-labelledby="meeting-incoming-title"><div class="modal-box"><div class="modal-head"><h3 id="meeting-incoming-title">به جلسه دعوت شده‌اید</h3><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="بستن">×</button></div><div class="modal-body" data-meeting-incoming-body></div></div></div>
<div id="meeting-invitations" class="meeting-invitations" aria-live="polite" hidden></div>
<div class="qa">
    <button type="button" class="btn btn-primary qa-fab" aria-label="ثبت سریع تسک" title="ثبت سریع تسک" data-quick-task><i class="fa-solid fa-bolt"></i></button>
</div>
<?php require __DIR__ . '/../partials/quick_task.php'; ?>
<?php require __DIR__ . '/../partials/blocked_modal.php'; ?>
<?php require __DIR__ . '/../partials/account_upgrade.php'; ?>
<?php require __DIR__ . '/../partials/confirm.php'; ?>
<?php require __DIR__ . '/scripts.php'; ?>
</body>
</html>
