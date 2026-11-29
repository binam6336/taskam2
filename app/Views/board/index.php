<?php
/**
 * بورد یک پروژه (v6.1). @var array $order @var array $columns @var array $statuses ستون‌های همین پروژه @var array $projects @var array|null $project
 * @var array $filters @var array $archive @var int $archivable @var array $over @var bool $canManage @var bool $customBoard
 */
$this->scripts[] = 'board';
$this->scripts[] = 'board_ai';
$total = array_sum(array_map('count', $columns));
$ppid = pid('projects', (int) $filters['project']);
?>
<?php // v7.18: نوار ابزار مثل صفحه‌ی کانبان دمو — پروژه، جستجو، «فقط مسئولیت من»، ابزارها و تسک جدید در یک ردیف ?>
<div class="kb-bar">
    <label class="kb-proj" for="kb-project">
        <span class="proj-ic sm kb-proj-ic"><?php if (!empty($project['profile_image'])): ?><img loading="lazy" decoding="async" src="<?= e((string) project_image_url($project['profile_image'])) ?>" alt=""><?php else: ?><?= e(initial((string) ($project['title'] ?? '؟'))) ?><?php endif; ?></span>
        <span class="sr-only">پروژه</span>
        <select class="kb-project-sel" id="kb-project" data-kb-project aria-label="انتخاب پروژه">
            <?php foreach ($projects as $p): ?><option value="<?= e(pid('projects', $p)) ?>" <?= (int) $p['id'] === (int) $filters['project'] ? 'selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?>
        </select>
        <i class="fa-solid fa-chevron-down kb-proj-chev" aria-hidden="true"></i>
    </label>
    <form class="kb-filters" id="kb-filters" method="get" action="<?= e(url('/board')) ?>" role="search">
        <input type="hidden" name="project" value="<?= e($ppid) ?>">
        <div class="kb-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input class="input" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(ph('board_search')) ?>" aria-label="جستجو در همه‌ی تسک‌های پروژه" autocomplete="off"></div>
        <label class="kb-mine"><input type="checkbox" name="mine" value="1" <?= $filters['mine'] ? 'checked' : '' ?> data-autosubmit><i class="fa-solid fa-user" aria-hidden="true"></i><span>فقط مسئولیت من</span></label>
    </form>
    <span class="kb-bar-gap"></span>
    <div class="kb-bar-acts">
        <button type="button" class="kb-ib" data-bulk-toggle aria-pressed="false" aria-label="تغییر گروهی" title="انتخاب چند کارت و تغییر هم‌زمان (وضعیت، اولویت، مسئول، …)"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></button>
        <button type="button" class="btn btn-sm kb-ai-btn" id="kb-ai" data-project="<?= e($ppid) ?>" aria-haspopup="dialog" aria-controls="ai-panel" title="دستیار هوش مصنوعی بورد: تحلیل، گزارش و تغییر گروهی با تأیید شما"><i class="fa-solid fa-brain" aria-hidden="true"></i> <span>هوش مصنوعی</span></button>
        <?php if ($canManage): ?><button type="button" class="kb-ib" id="kb-settings" disabled data-project="<?= e($ppid) ?>" aria-label="تنظیمات بورد" title="تنظیمات ستون‌های بورد"><i class="fa-solid fa-gear" aria-hidden="true"></i></button><?php endif; ?>
        <button type="button" class="btn btn-primary btn-sm" id="btn-new-task" data-create-default><i class="fa-solid fa-plus" aria-hidden="true"></i> <span>تسک جدید</span></button>
    </div>
</div>
<?php if ($filters['q'] !== ''): ?><p class="kb-search-note small muted"><i class="fa-solid fa-circle-info"></i> جستجو در همه‌ی تسک‌های این پروژه (هر مسئول و سازنده‌ای؛ جز تسک‌های محرمانه‌ای که به شما مربوط نیست).</p><?php endif; ?>

<div data-live="board-body">
<?php if ($total === 0 && !$archive['total']): ?>
<div class="card empty kb-empty-board"><i class="fa-solid fa-table-columns"></i><p><?= $filters['q'] !== '' ? 'تسکی با این جستجو در این پروژه پیدا نشد.' : 'هنوز تسکی در بورد این پروژه نیست.' ?></p></div>
<?php endif; ?>
<div class="kb-wrap" id="kb-wrap">
<div class="kb-board" id="kb-board" tabindex="0" aria-label="ستون‌های بورد (برای پیمایش افقی از کلیدهای جهت استفاده کنید)" data-kb-start="<?= e($startCol) ?>" data-project="<?= e($ppid) ?>">
<?php foreach ($order as $key): if ($key === 'archived'): ?>
    <section class="kb-col tone-archive<?= $archive['total'] ? '' : ' kb-collapsed' ?>" data-col="archived" aria-label="آرشیو">
        <button type="button" class="kb-col-strip" data-kb-expand aria-label="باز کردن ستون آرشیو"><i class="fa-solid fa-box-archive" aria-hidden="true"></i><span class="kb-strip-t">آرشیو</span><span class="kb-count"><?= e(fa_num($archive['total'])) ?></span></button>
        <header class="kb-col-head" title="تسک‌های انجام‌شده‌ای که بایگانی شده‌اند">
            <span class="kb-col-ic"><i class="fa-solid fa-box-archive" aria-hidden="true"></i></span>
            <h2 class="kb-col-t">آرشیو</h2>
            <span class="kb-count"><?= e(fa_num($archive['total'])) ?></span>
            <span class="kb-grow"></span>
            <button type="button" class="kb-ib xs" data-kb-collapse aria-label="جمع کردن ستون آرشیو" title="جمع کردن ستون"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
        </header>
        <div class="kb-list" data-drop="archived">
        <?php foreach ($archive['cards'] as $t) { $this->partial('kb_card', ['t' => $t, 'key' => 'archived', 'filters' => $filters]); } ?>
        <div class="kb-empty">آرشیو خالی است</div>
        </div>
        <?php if ($archive['total'] > 0): ?>
        <footer class="kb-col-foot"><button type="button" class="btn btn-sm kb-more" data-kb-archive-more><i class="fa-solid fa-angles-down"></i> مشاهده بیشتر <span class="faint">(<?= e(fa_num($archive['total'])) ?>)</span></button></footer>
        <?php endif; ?>
    </section>
<?php continue; endif; $s = $statuses[$key]; $cards = $columns[$key] ?? []; $ov = $over[$key] ?? []; ?>
    <section class="kb-col tone-<?= e($s['tone']) ?><?= $ov ? ' kb-limit-over' : '' ?><?= $cards ? '' : ' kb-collapsed' ?>" data-col="<?= e($key) ?>" aria-label="<?= e($s['label']) ?>">
        <button type="button" class="kb-col-strip" data-kb-expand aria-label="باز کردن ستون <?= e($s['label']) ?>"><i class="fa-solid <?= e($s['icon']) ?>" aria-hidden="true"></i><span class="kb-strip-t"><?= e($s['label']) ?></span><span class="kb-count"><?= e(fa_num(count($cards))) ?></span></button>
        <header class="kb-col-head" title="<?= e($s['label'] . ($s['desc'] !== '' ? ' — ' . $s['desc'] : '')) ?>">
            <span class="kb-col-ic"><i class="fa-solid <?= e($s['icon']) ?>" aria-hidden="true"></i></span>
            <h2 class="kb-col-t truncate"><?= e($s['label']) ?></h2>
            <span class="kb-count"><?= e(fa_num(count($cards))) ?></span>
            <?php if ($ov): ?>
            <button type="button" class="kb-limit-btn" data-kb-limit aria-expanded="false" aria-label="بیشتر از سقف تعداد تسک"><i class="fa-solid fa-exclamation"></i></button>
            <div class="kb-limit-pop" role="tooltip" hidden>
                <b><i class="fa-solid fa-triangle-exclamation"></i> تسک‌هایت از سقف تعیین‌شده برای این وضعیت بیشتر است.</b>
                <ul><?php foreach ($ov as $o): ?><li><?= e(fa_num($o['count'])) ?> تسک، سقف <?= e(fa_num($o['limit'])) ?></li><?php endforeach; ?></ul>
                <p>تا وقتی تعدادشان کمتر از سقف نشود، نمی‌توانی تسک دیگری به «<?= e($s['label']) ?>» منتقل کنی.</p>
            </div>
            <?php endif; ?>
            <span class="kb-grow"></span>
            <?php if ($key === 'done'): ?><button type="button" class="kb-ib xs kb-archive-all" data-kb-archive-all="<?= (int) $archivable ?>" <?= $archivable ? '' : 'disabled' ?> title="<?= $archivable ? 'انتقال همه‌ی تسک‌های انجام‌شده به آرشیو (فقط در برد؛ روی خود تسک‌ها اثری ندارد)' : 'تسک انجام‌شده‌ای برای آرشیو نیست' ?>" aria-label="آرشیو انجام‌شده‌ها"><i class="fa-solid fa-box-archive"></i></button><?php endif; ?>
            <button type="button" class="kb-ib xs" data-kb-collapse aria-label="جمع کردن ستون <?= e($s['label']) ?>" title="جمع کردن ستون"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
        </header>
        <div class="kb-list" data-drop="<?= e($key) ?>">
        <?php foreach ($cards as $t) { $this->partial('kb_card', ['t' => $t, 'key' => $key, 'filters' => $filters]); } ?>
        <div class="kb-empty">کارتی اینجا نیست</div>
        </div>
    </section>
<?php endforeach; ?>
</div>
</div>
</div>

<script type="application/json" id="kb-data"><?= json_html(['project' => $ppid, 'statuses' => array_map(static fn($s) => ['label' => $s['label'], 'icon' => $s['icon']], $statuses) + ['archived' => ['label' => 'آرشیو', 'icon' => 'fa-box-archive']]]) ?></script>

<!-- علت برگشت به بازبینی مسئول -->
<div class="modal" id="m-kb-rework"><div class="modal-box sm"><form id="f-kb-rework">
    <div class="modal-head"><h3><i class="dc-483f44 fa-solid fa-rotate-left"></i> برگشت به «<?= e($statuses['rework']['label']) ?>»</h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="modal-body"><div class="field"><label for="kb-rework-reason">چه ایرادی دیدید که باید اصلاح شود؟ (اختیاری؛ به‌صورت یادداشت روی تسک ثبت و برای مسئول فرستاده می‌شود)</label>
        <textarea class="input" id="kb-rework-reason" name="reason" rows="3" maxlength="255" placeholder="<?= e(ph('board_rework')) ?>"></textarea></div></div>
    <div class="modal-foot"><button type="button" class="btn" data-close>انصراف</button><button class="btn btn-primary">برگرداندن برای اصلاح</button></div>
</form></div></div>

<!-- همه‌ی آرشیو -->
<div class="modal" id="m-kb-archive"><div class="modal-box lg">
    <div class="modal-head"><h3><i class="fa-solid fa-box-archive"></i> آرشیو تسک‌ها <span class="badge" id="kb-arch-count"></span></h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="modal-body">
        <div class="search mb-1"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="kb-arch-q" placeholder="<?= e(ph('board_archive')) ?>" autocomplete="off" aria-label="جستجو در آرشیو"></div>
        <div id="kb-arch-list" class="list kb-arch-list"></div>
    </div>
</div></div>

<?php if ($canManage) { $this->partial('board_settings', ['scope' => 'project', 'project' => $ppid, 'custom' => $customBoard]); } ?>

<?php $this->partial('task_modals', ['subjects' => $subjects, 'projects' => $taskProjects, 'assignees' => $assignees, 'shared' => null, 'context' => 'board']); ?>
<?php $this->partial('bulk_edit'); ?>
