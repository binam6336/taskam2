<?php
$this->bodyClass = trim($this->bodyClass . ' kx-profile');
/** @var array $u @var array $stats @var array|null $sessions */
$name = full_name($u);
$accountTier = isset(\KarlixLaravel\Shared\Domain\Users\Services\AccountCategory::TIERS[$u['task_quota_tier'] ?? '']) ? $u['task_quota_tier'] : 'normal';
$accountLabel = \KarlixLaravel\Shared\Domain\Users\Services\AccountCategory::TIERS[$accountTier];
$creatorEnv = \KarlixLaravel\Shared\Core\Creator::isId((int)$u['id']);
$this->scripts[] = 'profile';
?>
<?php
// صفحه‌ی پروفایل دسته‌بندی‌شده (v5.14): فهرست بخش‌ها کنار صفحه (روی موبایل بالای صفحه) و یک بخش در هر لحظه
$tabs = [
    'profile'    => ['fa-user', 'پروفایل', 'تصویر پروفایل و خلاصه‌ی حساب'],
    'personal'   => ['fa-id-card', 'اطلاعات شخصی', 'اطلاعات حساب و رمز عبور'],
    'appearance' => ['fa-palette', 'تنظیمات ظاهری', 'تم پنل'],
    'security'   => ['fa-shield-halved', 'امنیت', 'نشست‌های فعال، حریم خصوصی و امنیت تسک‌ها'],
    'ai'         => ['fa-chart-pie', 'میزان مصرف', 'مصرف هوش مصنوعی و فضای ذخیره‌سازی'],
];
$this->boot['aiUsage'] = $ai;
?>
<link rel="stylesheet" href="<?= e(asset('css/avatar-picker.css')) ?>">
<header class="kx-view-profile-index page-head kx-profile-heading"><div class="ph-text"><h2>حساب کاربری</h2><p><?= e($name) ?>؛ اطلاعات، ظاهر و امنیت حساب در یک فضای مشخص</p></div><a class="btn" href="<?= e(url('/dashboard')) ?>"><i class="fa-solid fa-house" aria-hidden="true"></i> فضای کار</a></header>
<div class="pf-layout">
    <nav class="pf-nav" aria-label="بخش‌های پروفایل">
        <?php foreach ($tabs as $k => [$ic, $t, $d]): ?>
        <a href="#<?= e($k) ?>" class="pf-tab" data-pf-tab="<?= e($k) ?>" aria-controls="pf-<?= e($k) ?>" title="<?= e($d) ?>"><i class="fa-solid <?= e($ic) ?>" aria-hidden="true"></i><span><?= e($t) ?></span></a>
        <?php if ($k === 'personal'): ?><span class="pf-sep" aria-hidden="true"></span><?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <div class="pf-panes"><?php if ($creatorEnv): ?><p class="hint card"><?= e(\KarlixLaravel\Shared\Core\Creator::ENV_MESSAGE) ?></p><?php endif; ?>
        <section class="pf-pane" id="pf-profile" data-pf-pane="profile" aria-labelledby="pf-h-profile">
            <h2 class="pf-h" id="pf-h-profile"><i class="fa-solid fa-user"></i> پروفایل</h2>
<div class="card mb-2"><div class="profile-head">
    <div class="profile-tier-avatar" data-account-tier="<?= e($accountTier) ?>">
        <button type="button" class="avatar lg av-pick" id="av-preview" data-modal="m-profile-avatar" aria-haspopup="dialog" aria-controls="m-profile-avatar" aria-label="تغییر تصویر پروفایل" <?= $creatorEnv || \KarlixLaravel\Shared\Auth\Authentication::isReadOnly($u) ? 'disabled' : '' ?>><?php if ($u['avatar']): ?><img loading="lazy" decoding="async" src="<?= e(avatar_url($u['avatar'])) ?>" alt=""><?php else: ?><?= e(initial($name)) ?><?php endif; ?></button>
        <span class="profile-tier-crown" role="img" aria-label="<?= e('حساب '.$accountLabel) ?>" title="<?= e('حساب '.$accountLabel) ?>"><i class="fa-solid fa-crown" aria-hidden="true"></i></span>
    </div>
    <div class="grow"><h2 class="dc-1386d5"><?= e($name) ?></h2><div class="dc-f6e3d7 muted ltr"><?= e(fa_num((string) $u['mobile'])) ?></div>
        <div class="flex gap-1 mt-1 wrap"><button type="button" class="badge profile-tier-badge" data-account-tier="<?= e($accountTier) ?>" data-account-upgrade aria-haspopup="dialog" aria-controls="account-upgrade" aria-label="<?= e('حساب ' . $accountLabel . '، مقایسهٔ طرح‌ها') ?>"><?= e($accountLabel) ?></button><span class="chip"><i class="fa-solid fa-list-check"></i> <?= e(fa_num($stats['tasks'])) ?> تسک</span><span class="chip"><i class="fa-solid fa-users"></i> <?= e(fa_num($stats['colleagues'])) ?> همکار</span><span class="chip"><i class="fa-solid fa-diagram-project"></i> <?= e(fa_num($stats['projects'])) ?> پروژه</span></div></div>
    <?php if (!$creatorEnv && !\KarlixLaravel\Shared\Auth\Authentication::isReadOnly($u)): ?>
    <button type="button" class="btn btn-sm" data-modal="m-profile-avatar" aria-haspopup="dialog" aria-controls="m-profile-avatar"><i class="fa-solid fa-camera" aria-hidden="true"></i> تغییر تصویر پروفایل</button>
    <?php endif; ?>
</div></div>
<?php if (!$creatorEnv && !\KarlixLaravel\Shared\Auth\Authentication::isReadOnly($u)): ?>
<div class="modal" id="m-profile-avatar" aria-labelledby="profile-avatar-title">
    <div class="modal-box avatar-modal">
        <div class="modal-head"><h3 id="profile-avatar-title">تصویر پروفایل</h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></div>
        <div class="modal-body">
            <form method="post" action="<?= e(url('/profile/avatar')) ?>" data-ajax><?= csrf_field() ?>
                <?php $this->partial('avatar_picker', ['selectedAvatar' => $u['avatar']]); ?>
                <button type="submit" class="btn btn-primary">ذخیره آواتار</button>
            </form>
            <div class="avatar-upload-actions">
                <form method="post" action="<?= e(url('/profile/avatar')) ?>" enctype="multipart/form-data" data-ajax id="f-avatar"><?= csrf_field() ?>
                    <label class="btn file-pick avatar-upload-button"><i class="fa-solid fa-camera" aria-hidden="true"></i> آپلود تصویر<input type="file" name="avatar" accept="image/*" id="av-file" class="sr-only"></label>
                </form>
                <?php if ($u['avatar']): ?><button type="button" class="btn btn-danger" data-post="<?= e(url('/profile/avatar/delete')) ?>" data-confirm="تصویر حذف شود؟">حذف تصویر</button><?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
        </section>
        <section class="pf-pane" id="pf-personal" data-pf-pane="personal" aria-labelledby="pf-h-personal" hidden>
            <h2 class="pf-h" id="pf-h-personal"><i class="fa-solid fa-id-card"></i> اطلاعات شخصی</h2>
<div class="grid grid-2">
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-id-card"></i> اطلاعات حساب</h3><span class="dirty-tag" hidden>تغییرات ذخیره نشده</span></div>
        <form method="post" action="<?= e(url('/profile/info')) ?>" data-ajax data-keep-open data-dirty><?= csrf_field() ?><fieldset class="creator-env-fields" <?= $creatorEnv ? 'disabled' : '' ?>>
            <div class="row"><div class="field"><label>نام</label><input class="input" name="first_name" value="<?= e($u['first_name']) ?>" maxlength="100" required></div><div class="field"><label>نام خانوادگی</label><input class="input" name="last_name" value="<?= e($u['last_name']) ?>" maxlength="100"></div></div>
            <div class="field"><label for="pf-mobile"><?= $creatorEnv ? 'نام کاربری' : 'شماره موبایل' ?> <i class="fa-solid fa-lock faint xs" title="غیرقابل ویرایش" aria-hidden="true"></i></label><input class="input ltr" id="pf-mobile" value="<?= e($u['mobile']) ?>" disabled aria-describedby="pf-mobile-hint"><div class="hint" id="pf-mobile-hint">برای تغییر شماره با مدیر تماس بگیرید.</div></div>
            <div class="field"><label>ایمیل</label><input class="input ltr" type="email" name="email" value="<?= e($u['email'] ?? '') ?>" maxlength="150"></div>
            <button class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> ذخیره</button></fieldset></form></div>
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-lock"></i> تغییر رمز عبور</h3><span class="dirty-tag" hidden>تغییرات ذخیره نشده</span></div>
        <form method="post" action="<?= e(url('/profile/password')) ?>" data-ajax data-dirty><?= csrf_field() ?><fieldset class="creator-env-fields" <?= $creatorEnv ? 'disabled' : '' ?>>
            <div class="field"><label>رمز فعلی</label><input class="input ltr" type="password" name="current_password" autocomplete="current-password" required></div>
            <div class="field"><label>رمز جدید</label><input class="input ltr" type="password" name="new_password" autocomplete="new-password" minlength="8" data-pw-meter required><div class="hint">حداقل ۸ نویسه شامل حرف و عدد. بعد از تغییر، سایر دستگاه‌ها خارج می‌شوند.</div></div>
            <div class="field"><label>تکرار رمز جدید</label><input class="input ltr" type="password" name="confirm_password" autocomplete="new-password" data-pw-match="new_password" required></div>
            <button class="btn btn-primary"><i class="fa-solid fa-key"></i> تغییر رمز</button></fieldset></form></div>
</div>
        </section>
        <section class="pf-pane" id="pf-appearance" data-pf-pane="appearance" aria-labelledby="pf-h-appearance" hidden>
            <h2 class="pf-h" id="pf-h-appearance"><i class="fa-solid fa-palette"></i> تنظیمات ظاهری</h2>
<div class="card mb-2" id="appearance"><div class="card-head"><h3><i class="fa-solid fa-palette"></i> تنظیمات ظاهری</h3><span class="dc-1386d5 hint">تم فقط روی همین دستگاه و مرورگر ذخیره می‌شود؛ هر دستگاه می‌تواند تم خودش را داشته باشد.</span></div>
    <form method="post" action="<?= e(url('/profile/appearance')) ?>" id="f-theme" data-modes="<?= e(json_html(array_map(static fn($t) => $t['mode'], themes()))) ?>"><?= csrf_field() ?>
        <div class="theme-grid" role="radiogroup" aria-label="تم ظاهری">
        <?php $cur = user_theme($u); foreach (themes() as $key => $th): [$pBg, $pSide, $pCard, $pAcc] = $th['preview']; ?>
            <label class="theme-opt"><input type="radio" name="theme" value="<?= e($key) ?>" <?= $cur === $key ? 'checked' : '' ?>>
                <span class="theme-card">
                    <span class="theme-prev" data-css="background:<?= e($pBg) ?>" aria-hidden="true">
                        <span class="tp-main"><span class="tp-bar" data-css="background:<?= e($pAcc) ?>;width:55%"></span><span class="tp-cards"><i data-css="background:<?= e($pCard) ?>;box-shadow:inset 0 0 0 1px rgba(127,127,127,.25)"></i><i data-css="background:<?= e($pCard) ?>;box-shadow:inset 0 0 0 1px rgba(127,127,127,.25)"></i></span></span>
                        <span class="tp-side" data-css="background:<?= e($pSide) ?>"><i data-css="background:<?= e($pAcc) ?>"></i><i class="dc-6effa2"></i><i class="dc-6effa2"></i></span>
                    </span>
                    <span class="theme-meta"><span><b><?= e($th['title']) ?></b><br><span><?= e($th['desc']) ?></span></span><span class="theme-check"><i class="fa-solid fa-check"></i></span></span>
                </span></label>
        <?php endforeach; ?>
        </div>
    </form>
</div>
        </section>
        <section class="pf-pane" id="pf-security" data-pf-pane="security" aria-labelledby="pf-h-security" hidden>
            <h2 class="pf-h" id="pf-h-security"><i class="fa-solid fa-shield-halved"></i> امنیت</h2>
<?php if ($sessions !== null): $others = count(array_filter($sessions, static fn($s) => !$s['current'])); ?>
<div class="card mb-2" id="sessions"><div class="card-head"><h3><i class="fa-solid fa-desktop"></i> نشست‌های فعال</h3>
    <?php if ($others > 0): ?><button class="btn btn-sm btn-danger" data-post="<?= e(url('/profile/sessions/revoke-others')) ?>" data-confirm="همه‌ی دستگاه‌های دیگر (<?= e(fa_num($others)) ?> دستگاه) از حساب شما خارج شوند؟" data-after="reload"><i class="fa-solid fa-right-from-bracket"></i> خروج همه‌ی دستگاه‌های دیگر</button><?php endif; ?></div>
    <p class="hint mb-1">دستگاه‌هایی که الان با حساب شما وارد هستند. اگر دستگاهی را نمی‌شناسید، خارجش کنید و رمز عبور را عوض کنید.</p>
    <div class="list">
    <?php foreach ($sessions as $s): ?><div class="item">
        <span class="avatar sm"><i class="fa-solid <?= preg_match('/Android|iPhone|iPad|Mobile/', (string) $s['user_agent']) ? 'fa-mobile-screen' : 'fa-laptop' ?>"></i></span>
        <div class="grow"><div class="bold"><?= e(device_name($s['user_agent'])) ?> <?php if ($s['current']): ?><span class="badge green">همین دستگاه</span><?php endif; ?>
            <?php if (!empty($s['reauth_at'])): ?><span class="badge red" title="این نشست از شبکه‌ی دیگری استفاده شده و منتظر وارد کردن دوباره‌ی رمز است"><i class="fa-solid fa-triangle-exclamation"></i> ورود از شبکه‌ی دیگر — منتظر تأیید رمز</span><?php endif; ?></div>
            <div class="xs muted"><span class="ltr"><?= e((string) $s['ip']) ?></span> • ورود: <?= e(jdate((string) $s['created_at'])) ?> • آخرین فعالیت: <?= e(time_ago(date('Y-m-d H:i:s', (int) $s['last_activity']))) ?></div></div>
        <?php if (!$s['current']): ?><button class="btn btn-sm" data-post="<?= e(url('/profile/sessions/revoke')) ?>" data-data='<?= e(json_encode(['id' => $s['id_hash']])) ?>' data-confirm="این دستگاه از حساب شما خارج شود؟" data-after="reload" aria-label="خروج این دستگاه"><i class="fa-solid fa-right-from-bracket"></i> خروج</button><?php endif; ?>
    </div><?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
<div class="grid grid-2">
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-user-shield"></i> حریم خصوصی</h3></div>
        <form method="post" action="<?= e(url('/profile/privacy')) ?>" data-ajax data-keep-open data-autosave data-after="none"><?= csrf_field() ?><fieldset class="creator-env-fields" <?= $creatorEnv ? 'disabled' : '' ?>>
            <label class="check mb-1"><input type="checkbox" name="allow_colleague_requests" value="1" <?= (int) $u['allow_colleague_requests'] === 1 ? 'checked' : '' ?>><div><b>دریافت درخواست همکاری</b><span>دیگران بتوانند شما را با شماره موبایل پیدا و اضافه کنند.</span></div></label>
            <label class="check mb-2"><input type="checkbox" name="project_join_requires_approval" value="1" <?= (int) $u['project_join_requires_approval'] === 1 ? 'checked' : '' ?>><div><b>تأیید دستی عضویت</b><span>افزودن به پروژه فقط پس از تأیید شما انجام شود (درخواست همکاری همیشه نیاز به تأیید شما دارد).</span></div></label>
            <p class="hint autosave-hint"><i class="fa-solid fa-cloud-arrow-up"></i> تغییرات خودکار ذخیره می‌شود.</p></fieldset></form></div>
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-lock"></i> امنیت تسک‌ها</h3></div>
        <form method="post" action="<?= e(url('/profile/task-security')) ?>" data-ajax data-keep-open data-autosave data-after="none"><?= csrf_field() ?><fieldset class="creator-env-fields" <?= $creatorEnv ? 'disabled' : '' ?>>
            <div class="field"><label for="task-link-access">دسترسی به مشاهده‌ی تسک از طریق لینک برای</label>
                <div class="flex items-center gap-1 wrap"><select class="dc-dd76ed input" id="task-link-access" name="task_link_access">
                    <?php foreach (\KarlixLaravel\Shared\Domain\Tasks\Services\TaskService::LINK_ACCESS as $k => [$label]): ?><option value="<?= e($k) ?>" <?= ($u['task_link_access'] ?? 'members') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select><span class="muted">فعال است.</span></div></div>
            <ul class="dc-3ecf14 hint mb-2">
                <?php foreach (\KarlixLaravel\Shared\Domain\Tasks\Services\TaskService::LINK_ACCESS as [$label, $desc]): ?><li><b><?= e($label) ?>:</b> <?= e($desc) ?></li><?php endforeach; ?>
            </ul>
            <p class="hint mb-2">سازنده، مسئول و همکارانی که به تسک‌هایتان دسترسی داده‌اید همیشه تسک را می‌بینند. اگر کسی بدون دسترسی لینک را باز کند، پیام خطا می‌گیرد و به صفحه‌ی تسک‌های خودش برمی‌گردد.</p>
            <p class="hint autosave-hint"><i class="fa-solid fa-cloud-arrow-up"></i> تغییرات خودکار ذخیره می‌شود.</p></fieldset></form></div>
</div>
        </section>
        <section class="pf-pane" id="pf-ai" data-pf-pane="ai" aria-labelledby="pf-h-ai" hidden>
            <h2 class="pf-h" id="pf-h-ai"><i class="fa-solid fa-chart-pie"></i> میزان مصرف</h2>
            <p class="small muted">مصرف فضا برای هر پروژه جداست و فقط برای پروژه‌هایی که اجازه دارید نمایش داده می‌شود. مصرف هوش مصنوعی بر اساس توکن واقعی‌ای است که سرویس هوش مصنوعی برای هر درخواست کارلیکس (یادداشت تسک و دستیار بورد) گزارش می‌دهد: توکن ورودی + توکن خروجی. روز طبق ساعت تهران و ماه طبق تقویم شمسی حساب می‌شود.</p>
            <div class="aiu-wrap" data-aiu aria-live="polite"><?php $this->partial('ai_usage', ['ai' => $ai]); ?></div>
    </div>
</div>
