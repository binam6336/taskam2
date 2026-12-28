<section class="ux-metrics" data-live="dash-stats" aria-label="خلاصهٔ کار من">
<?php foreach ([['امروز',$nToday,'/tasks?when=today','fa-calendar-days'],['عقب‌افتاده',$nLate,'/tasks?when=overdue','fa-clock'],['منتظر اقدام',$wCount,'#dash-wait','fa-hourglass-half'],['در جریان',$s['pending'],'/tasks?scope=mine&status=open','fa-person-running']] as [$label,$value,$path,$icon]): ?>
<a class="ux-metric" href="<?= e(str_starts_with($path,'#') ? $path : url($path)) ?>"><span><i class="fa-solid <?= e($icon) ?>" aria-hidden="true"></i><?= e($label) ?></span><strong><?= e(fa_num($value)) ?></strong></a>
<?php endforeach; ?></section>
