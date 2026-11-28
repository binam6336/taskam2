<?php
$this->scripts[] = 'workflow';
$this->boot['workflow'] = $workflow;
?>
<section class="wf" id="workflow" data-endpoint="<?= e(url('/projects/' . $workflow['project']['id'] . '/workflow')) ?>" aria-labelledby="wf-title">
    <nav class="wf-crumb" aria-label="مسیر صفحه"><a href="<?= e(url('/projects')) ?>">پروژه‌ها</a><i class="fa-solid fa-chevron-left" aria-hidden="true"></i><span><?= e($workflow['project']['title']) ?></span><i class="fa-solid fa-chevron-left" aria-hidden="true"></i><span>فرآیند</span></nav>
    <header class="wf-hero">
        <div><span class="wf-eyebrow"><i class="fa-solid fa-diagram-project" aria-hidden="true"></i> مسیر انجام تا تأیید</span><h1 id="wf-title">هر تیم، یک مسیر مخصوص خودش.</h1><p>مشخص کنید کار از دست چه کسی به چه کسی برسد؛ از اولین «انجام شد» تا آخرین تأیید.</p><div class="wf-hero-tags"><span><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> مستقل برای این پروژه</span><span><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> با حفظ تاریخچه</span></div></div>
        <div class="wf-hero-orbit" aria-hidden="true"><span>۰۱</span><i class="fa-solid fa-arrow-left"></i><span>۰۲</span><i class="fa-solid fa-arrow-left"></i><b><i class="fa-solid fa-check"></i></b><small>مسیر روشن، مسئولیت مشخص</small></div>
    </header>
    <div class="wf-toolbar"><div><b>طراح فرآیند</b><span class="wf-save-state" data-wf-state><?= $workflow['enabled'] ? 'نسخهٔ ذخیره‌شده' : 'هنوز فعال نشده' ?></span></div><a class="btn btn-sm" href="<?= e(url('/board?project=' . $workflow['project']['id'])) ?>"><i class="fa-solid fa-table-columns"></i> بورد پروژه</a></div>
    <?php if (!$workflow['can_edit']): ?><div class="wf-notice"><i class="fa-solid fa-eye" aria-hidden="true"></i> شما مسیر را مشاهده می‌کنید. ویرایش با سازنده، مدیر پروژه و مدیر کل همین پروژه است.</div><?php endif; ?>
    <div class="wf-layout">
        <div class="wf-editor">
            <?php if ($workflow['can_edit']): ?>
            <div class="wf-presets" aria-label="الگوی شروع"><span>از یک الگو شروع کنید</span><button type="button" data-wf-preset="simple">سریع و مستقیم</button><button type="button" data-wf-preset="team">بررسی تیمی</button><button type="button" data-wf-preset="full">تأیید چندمرحله‌ای</button></div>
            <div class="wf-palette"><div><b>مقصدها</b><p>یک مقصد را بکشید و روی ردیف نقش رها کنید، یا از فهرست همان ردیف انتخاب کنید.</p></div><div class="wf-destinations"><?php foreach ($workflow['labels'] as $key => $label): if ($key === 'member') continue; ?><button type="button" draggable="true" class="wf-destination" data-wf-drag="<?= e($key) ?>"><i class="fa-solid <?= $key === 'done' ? 'fa-circle-check' : 'fa-user' ?>" aria-hidden="true"></i><?= e($label) ?></button><?php endforeach; ?></div></div>
            <?php endif; ?>
            <div class="wf-lanes" data-wf-lanes>
                <?php foreach ($workflow['targets'] as $key => $targets): ?>
                <article class="wf-lane" data-wf-role="<?= e($key) ?>" data-wf-drop="<?= e($key) ?>">
                    <div class="wf-role"><span class="wf-role-icon"><i class="fa-solid <?= ['member'=>'fa-user','supervisor'=>'fa-user-shield','unit_manager'=>'fa-user-tie','admin'=>'fa-crown'][$key] ?>" aria-hidden="true"></i></span><div><h2><?= e($workflow['labels'][$key]) ?></h2><small><?= $key === 'member' ? 'وقتی «انجام شد» را می‌زند' : 'وقتی کار را تأیید می‌کند' ?></small></div></div>
                    <div class="wf-lane-members"><?php foreach (array_slice($workflow['members'][$key], 0, 3) as $m): ?><span class="avatar sm" title="<?= e($m['name']) ?>"><?php if ($m['avatar']): ?><img src="<?= e($m['avatar']) ?>" alt="<?= e($m['name']) ?>"><?php else: ?><?= e($m['initial']) ?><?php endif; ?></span><?php endforeach; ?><small><?= e(fa_num(count($workflow['members'][$key]))) ?> نفر</small></div>
                    <i class="fa-solid fa-arrow-left wf-lane-arrow" aria-hidden="true"></i>
                    <div class="wf-drop"><label for="wf-next-<?= e($key) ?>">مقصد بعدی</label><select class="input" id="wf-next-<?= e($key) ?>" data-wf-next="<?= e($key) ?>" <?= !$workflow['can_edit'] ? 'disabled' : '' ?>><?php foreach ($targets as $target): ?><option value="<?= e($target) ?>" <?= $workflow['routes'][$key] === $target ? 'selected' : '' ?>><?= e($workflow['labels'][$target]) ?></option><?php endforeach; ?></select></div>
                </article>
                <?php endforeach; ?>
            </div>
            <div class="wf-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><p>«مدیر پروژه» همان نقش فعلی «مدیر واحد» است. نقش‌های سفارشیِ دارای مجوز تکمیل در مرحلهٔ سرپرست بررسی می‌کنند. دسترسی هر نفر فقط در همین پروژه سنجیده می‌شود.</p></div>
        </div>
        <aside class="wf-preview" aria-labelledby="wf-preview-title"><div class="wf-preview-head"><span class="wf-eyebrow">پیش‌نمایش زنده</span><h2 id="wf-preview-title">از تحویل تا پایان</h2><p>مسیر هر نقش را پیش از ذخیره ببینید.</p></div><div data-wf-preview></div><div class="wf-validation" data-wf-validation role="status" aria-live="polite"></div><div class="wf-safe"><i class="fa-solid fa-lock" aria-hidden="true"></i><p>تسک‌های در حال بررسی، مسیر ثبت‌شدهٔ خودشان را ادامه می‌دهند. این تنظیم برای تحویل‌های تازه است.</p></div><?php if ($workflow['can_edit']): ?><button type="button" class="btn btn-primary wf-save" data-wf-save><i class="fa-solid fa-check"></i> ذخیرهٔ فرآیند</button><button type="button" class="btn btn-ghost wf-reset" data-wf-reset>بازگرداندن تغییرات ذخیره‌نشده</button><?php endif; ?></aside>
    </div>
</section>
