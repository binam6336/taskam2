<?php
$this->bodyClass = trim($this->bodyClass . ' kx-notes'); /** @var array $texts */
// یادداشت‌ها (v6.0؛ قبلاً «متن‌های آماده»): یادداشت چسبان رنگی، مرتب‌سازی با کشیدن
$colors = \KarlixLaravel\Shared\Persistence\Repositories\TextModel::COLORS;
$this->boot['texts'] = $texts;
$this->boot['noteColors'] = $colors;
$this->boot['noteFocus'] = $focus ?? '';
$this->scripts[] = 'texts'; ?>
<div class="page-head">
    <div class="ph-text"><h2>یادداشت‌ها</h2><p class="ph-desc">یادداشت‌های شخصی و متن‌های آماده؛ فقط برای خودتان. برای مرتب کردن، کارت را بکشید و با دایره‌های رنگی پایین هر کارت رنگش را عوض کنید.</p></div>
    <div class="ph-actions"><?php if (!empty($focus)): ?><a class="btn" href="<?= e(url('/notes')) ?>"><i class="fa-solid fa-arrow-right"></i> همه‌ی یادداشت‌ها</a><?php endif; ?><button class="btn btn-primary" id="btn-new-text" data-create-default><i class="fa-solid fa-plus"></i> یادداشت جدید</button></div>
</div>
<section class="kx-notes-workspace" aria-label="فضای یادداشت‌های شخصی"><?php if (empty($focus)): ?><div class="search notes-search"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="text-search" placeholder="<?= e(ph('texts_search')) ?>" aria-label="جستجو در یادداشت‌ها" data-page-search></div><?php endif; ?>
<div class="notes-grid" id="text-grid"></div>
<div class="card empty hidden" id="text-empty"><i class="fa-solid fa-note-sticky"></i><p id="text-empty-msg">هنوز یادداشتی ندارید.</p></div>

</section><div class="modal" id="m-text" data-guard><div class="modal-box">
    <form id="f-text"><div class="modal-head"><h3><i class="fa-solid fa-note-sticky"></i> <span id="text-modal-title">یادداشت جدید</span></h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
        <div class="modal-body"><input type="hidden" name="id">
            <div class="field"><label for="note-title">عنوان <span class="faint xs">(اختیاری)</span></label><input class="input" id="note-title" name="title" maxlength="255"></div>
            <div class="field"><label for="note-content">متن <span class="req" aria-hidden="true">*</span></label><textarea class="input" id="note-content" name="content" rows="7" required></textarea></div>
            <fieldset class="field note-colors"><legend>رنگ</legend>
                <div class="note-swatches">
                <?php foreach ($colors as $k => $label): ?>
                    <label class="note-sw note-c-<?= e($k) ?>" title="<?= e($label) ?>"><input type="radio" name="color" value="<?= e($k) ?>" <?= $k === \KarlixLaravel\Shared\Persistence\Repositories\TextModel::DEFAULT_COLOR ? 'checked' : '' ?> aria-label="<?= e($label) ?>"><i class="fa-solid fa-check" aria-hidden="true"></i></label>
                <?php endforeach; ?>
                </div>
            </fieldset></div>
        <div class="modal-foot"><button type="button" class="btn" data-close>انصراف</button><button class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> ذخیره</button></div></form></div></div>
