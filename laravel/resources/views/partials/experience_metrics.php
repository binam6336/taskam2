<section class="ux-metrics" data-live="dash-stats" aria-label="خلاصهٔ کار من">
<?php
$completion = $s['total'] ? (int) round(100 * $s['completed'] / $s['total']) : null;
$cards = [
    ['تسک‌های امروز', fa_num($nToday), '/tasks?scope=mine&when=today', 'fa-calendar-days', false],
    ['عقب‌افتاده', fa_num($nLate), '/tasks?scope=mine&when=overdue', 'fa-clock', $nLate > 0],
    ['در جریان', fa_num($s['pending']), '/tasks?scope=mine&status=open', 'fa-person-running', false],
    ['نرخ تکمیل', $completion === null ? '—' : fa_num($completion) . '٪', '/tasks?scope=mine&status=done', 'fa-circle-check', false],
];
foreach ($cards as [$label, $value, $path, $icon, $late]): ?>
    <a class="ux-metric<?= $late ? ' is-late' : '' ?>" href="<?= e(url($path)) ?>">
        <span><i class="fa-solid <?= e($icon) ?>" aria-hidden="true"></i><?= e($label) ?></span>
        <strong><?= e($value) ?></strong>
    </a>
<?php endforeach; ?></section>
