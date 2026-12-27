<?php
// مقایسهٔ دو طراحی؛ تنظیمات فقط در همین مرورگر ذخیره می‌شوند.
$demoColors = ['violet'=>'بنفش','indigo'=>'نیلی','blue'=>'آبی','cyan'=>'فیروزه‌ای','teal'=>'سبز آبی','emerald'=>'زمردی','lime'=>'زیتونی','amber'=>'کهربایی','coral'=>'مرجانی','rose'=>'رز'];
?>
<div class="design-lab" id="design-lab" aria-label="طراحی پنل">
    <div class="design-lab-styles" role="group" aria-label="انتخاب سبک رابط کاربری">
        <button type="button" class="design-style" data-demo-select-style="glass" aria-pressed="false" title="Liquid Glass — شفاف، آرام و چندلایه"><i class="fa-solid fa-layer-group" aria-hidden="true"></i><span class="design-style-name" lang="en" dir="ltr">Liquid Glass</span></button>
        <button type="button" class="design-style" data-demo-select-style="aurora" aria-pressed="false" title="Living Gradients & Aurora UI — زنده و لایه‌دار"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><span class="design-style-name" lang="en" dir="ltr">Aurora UI</span></button>
    </div>
    <details class="design-colors">
        <summary aria-label="رنگ‌های طراحی" title="رنگ اولیه و ثانویه"><i class="fa-solid fa-palette" aria-hidden="true"></i></summary>
        <div class="design-colors-panel"><b>رنگ اولیه <span data-demo-color-name>بنفش</span></b>
            <div class="design-swatches" role="group" aria-label="انتخاب رنگ اولیه">
                <?php foreach ($demoColors as $key => $label): ?><button type="button" class="design-swatch" data-demo-select-color="<?= e($key) ?>" aria-label="<?= e($label) ?>" title="<?= e($label) ?>" aria-pressed="false"><i class="fa-solid fa-check" aria-hidden="true"></i></button><?php endforeach; ?>
            </div>
            <b class="design-secondary-label">رنگ ثانویه <span data-demo-secondary-name>فیروزه‌ای</span></b>
            <div class="design-swatches" role="group" aria-label="انتخاب رنگ ثانویه">
                <?php foreach ($demoColors as $key => $label): ?><button type="button" class="design-swatch" data-demo-select-secondary="<?= e($key) ?>" aria-label="ثانویه: <?= e($label) ?>" title="<?= e($label) ?>" aria-pressed="false"><i class="fa-solid fa-check" aria-hidden="true"></i></button><?php endforeach; ?>
            </div>
            <button type="button" class="design-reset" data-demo-reset>بازگشت به ترکیب پیش‌فرض</button>
        </div>
    </details>
    <span class="sr-only" role="status" aria-live="polite" data-demo-status></span>
</div>
