<?php
$this->bodyClass = trim($this->bodyClass . ' kx-kanban');
/**
 * بورد یک پروژه (v6.1). @var array $order @var array $columns @var array $statuses ستون‌های همین پروژه @var array $projects @var array|null $project
 * @var array $filters @var array $archive @var int $archivable @var array $over @var bool $canManage @var bool $customBoard
 */
$this->scripts[] = 'board';
$this->scripts[] = 'board_ai';
$total = array_sum(array_map('count', $columns));
$ppid = pid('projects', (int) $filters['project']);
$boardColumns = [];
$groupCards = [];
foreach ($statuses as $statusKey => $status) {
    $columnKey = $status['column'] ?? $statusKey;
    if (!isset($boardColumns[$columnKey]) || $columnKey === $statusKey) $boardColumns[$columnKey] = $status;
    foreach ($columns[$statusKey] ?? [] as $card) {
        $groupCards[$columnKey][] = [$card, $statusKey];
    }
}
$order = [...array_keys($boardColumns), 'archived'];
$startCol = $statuses[$startCol]['column'] ?? (isset($boardColumns[$startCol]) ? $startCol : array_key_first($boardColumns));
?>
<?php // v7.18: نوار ابزار مثل صفحه‌ی کانبان دمو — پروژه، جستجو، «فقط مسئولیت من»، ابزارها و تسک جدید در یک ردیف ?>
<header class="kx-board-heading"><div><h2><?= e($project['title']) ?></h2><p>فضای کار پروژه؛ جابه‌جایی تسک‌ها میان مراحل</p></div><a class="btn btn-sm" href="<?= e(url('/projects')) ?>"><i class="fa-solid fa-folder" aria-hidden="true"></i> پروژه‌ها</a></header>
<div class="kb-bar">
    <?php $this->partial('board_project_picker', ['project' => $project, 'projects' => $projects, 'projectPid' => $ppid]); ?>
    <form class="kb-filters" id="kb-filters" method="get" action="<?= e(url('/board')) ?>" role="search">
        <input type="hidden" name="project" value="<?= e($ppid) ?>">
        <div class="kb-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input class="input" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(ph('board_search')) ?>" aria-label="جستجو در همه‌ی تسک‌های پروژه" autocomplete="off"></div>
        <label class="kb-mine"><input type="checkbox" name="mine" value="1" <?= $filters['mine'] ? 'checked' : '' ?> data-autosubmit><i class="fa-solid fa-user" aria-hidden="true"></i><span>فقط مسئولیت من</span></label>
    </form>
    <span class="kb-bar-gap"></span>
    <div class="kb-bar-acts">
<details class="ux-board-tools"><summary>ابزارهای بورد</summary><div><button type="button" class="btn btn-sm" data-ux-board-density aria-pressed="false">جزئیات کارت‌ها</button>        <button type="button" class="kb-ib" data-bulk-toggle aria-pressed="false" aria-label="تغییر گروهی" title="انتخاب چند کارت و تغییر هم‌زمان (وضعیت، اولویت، مسئول، …)"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></button>
        <button type="button" class="btn btn-sm kb-ai-btn" id="kb-ai" data-project="<?= e($ppid) ?>" aria-haspopup="dialog" aria-controls="ai-panel" title="دستیار هوش مصنوعی بورد: تحلیل، گزارش و تغییر گروهی با تأیید شما"><i class="fa-solid fa-brain" aria-hidden="true"></i> <span>هوش مصنوعی</span></button>
        <?php if ($canManage): ?><a class="kb-ib" id="kb-settings" href="<?= e(url('/projects/' . $ppid . '/workflow')) ?>" aria-label="تنظیمات بورد" title="مدیریت فرآیند"><i class="fa-solid fa-gear" aria-hidden="true"></i></a><?php endif; ?>
</div></details>        <button type="button" class="btn btn-primary btn-sm" id="btn-new-task" data-create-default><i class="fa-solid fa-plus" aria-hidden="true"></i> <span>تسک جدید</span></button>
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
<?php continue; endif; $s = $boardColumns[$key]; $cards = $groupCards[$key] ?? []; $ov = $over[$key] ?? []; ?>
    <section class="kb-col tone-<?= e($s['tone']) ?><?= $ov ? ' kb-limit-over' : '' ?><?= $cards ? '' : ' kb-collapsed' ?>" data-col="<?= e($key) ?>" aria-label="<?= e($s['label']) ?>">
        <button type="button" class="kb-col-strip" data-kb-expand aria-label="باز کردن ستون <?= e($s['label']) ?>"><i class="fa-solid <?= e($s['icon']) ?>" aria-hidden="true"></i><span class="kb-strip-t"><?= e($s['label']) ?></span><span class="kb-count"><?= e(fa_num(count($cards))) ?></span></button>
        <header class="kb-col-head" title="<?= e($s['label'] . ($s['desc'] !== '' ? ' — ' . $s['desc'] : '')) ?>">
            <span class="kb-col-ic"><?php if (isset($s['color'])): ?><svg width="12" height="12" viewBox="0 0 12 12" aria-hidden="true"><circle cx="6" cy="6" r="5" fill="<?= e($s['color']) ?>"></circle></svg><?php else: ?><i class="fa-solid <?= e($s['icon']) ?>" aria-hidden="true"></i><?php endif; ?></span>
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
        <?php foreach ($cards as [$t, $statusKey]) { $this->partial('kb_card', ['t' => $t, 'key' => $statusKey, 'filters' => $filters]); } ?>
        <div class="kb-empty">کارتی اینجا نیست</div>
        </div>
    </section>
<?php endforeach; ?>
</div>
</div>
</div>

<script type="application/json" id="kb-data"><?= json_html(['project' => $ppid, 'can_override'=>$canOverride, 'role_workflow' => \KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflowRelease::active((int) $filters['project']) !== null, 'statuses' => array_map(static fn($s) => ['label' => $s['label'], 'icon' => $s['icon'], 'column' => $s['column'] ?? null], $statuses) + ['archived' => ['label' => 'آرشیو', 'icon' => 'fa-box-archive']]]) ?></script>

<!-- همه‌ی آرشیو -->
<div class="modal" id="m-kb-archive"><div class="modal-box lg">
    <div class="modal-head"><h3><i class="fa-solid fa-box-archive"></i> آرشیو تسک‌ها <span class="badge" id="kb-arch-count"></span></h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="modal-body">
        <div class="search mb-1"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="kb-arch-q" placeholder="<?= e(ph('board_archive')) ?>" autocomplete="off" aria-label="جستجو در آرشیو"></div>
        <div id="kb-arch-list" class="list kb-arch-list"></div>
    </div>
</div></div>


<?php $this->partial('task_modals', ['subjects' => $subjects, 'projects' => $taskProjects, 'assignees' => $assignees, 'shared' => null, 'context' => 'board']); ?>
<?php $this->partial('bulk_edit'); ?>
