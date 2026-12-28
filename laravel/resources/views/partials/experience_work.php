<section class="ux-work dash-main" aria-label="صف کارهای من" data-live="dash-main">
<header class="ux-section-head"><h3>کارهای من</h3><a href="<?= e(url('/tasks')) ?>">همهٔ وظایف ←</a></header>
<div class="ux-work-lanes">
<?php foreach ($tabs as [$k,$lbl,$n,$rows,$none,$more]): ?>
<details class="ux-work-lane" <?= $k !== 'soon' ? 'open' : '' ?>><summary><span><?= e($lbl) ?></span><b><?= e(fa_num($n)) ?></b><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
<div data-dash-period="<?= e($k) ?>" data-preview-limit="4"><div class="dash-tasks" id="dash-list-<?= e($k) ?>"><?php foreach ($rows as $t) echo $taskRow($t,$k); ?></div><div class="empty sm dash-empty" <?= $rows ? 'hidden' : '' ?>><?= e($none) ?></div><button type="button" class="dash-more" data-dash-more="<?= e($k) ?>" hidden>نمایش بیشتر</button><a class="ux-all" href="<?= e(url($more)) ?>">فهرست کامل ←</a></div>
</details><?php endforeach; ?></div></section>
