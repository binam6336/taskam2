<?php
// آزمایشگاه طراحی: انتخاب‌ها فقط در مرورگر ذخیره می‌شوند، نه در حساب یا دیتابیس.
$demoStyles = [
    'glass' => ['Liquid Glass', 'شیشهٔ چندلایه، بازتاب و نور واقعی', 'fa-droplet'],
    'dark' => ['Refined Dark Mode', 'تیرهٔ مستقل، آرام و دقیق', 'fa-moon'],
    'spatial' => ['Spatial UI', 'عمق و سطوح لایه‌دار', 'fa-layer-group'],
    'aurora' => ['Living Gradients & Aurora UI', 'نور زنده، ورود نرم و حرکت سه‌بعدی', 'fa-wand-magic-sparkles'],
    'editorial' => ['Editorial Minimalism', 'تیتر برجسته و خطوط ساده', 'fa-align-right'],
];
$demoColors = [
    'violet'=>'بنفش', 'indigo'=>'نیلی', 'blue'=>'آبی', 'cyan'=>'فیروزه‌ای',
    'teal'=>'سبز آبی', 'emerald'=>'زمردی', 'lime'=>'زیتونی', 'amber'=>'کهربایی',
    'coral'=>'مرجانی', 'rose'=>'رز',
];
?>
<section class="design-lab" id="design-lab" aria-labelledby="design-lab-title">
    <div class="design-lab-head">
        <div class="design-lab-title"><span class="design-lab-icon"><i class="fa-solid fa-palette" aria-hidden="true"></i></span>
            <div><h3 id="design-lab-title">آزمایشگاه طراحی کارلیکس <span class="design-lab-badge">DEMO</span></h3><p>ظاهر کل پنل کاربر را بدون خروج از صفحه عوض کنید.</p></div>
        </div>
        <button type="button" class="design-lab-reset" data-demo-reset><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> ظاهر اصلی</button>
    </div>
    <div class="design-lab-styles" role="group" aria-label="انتخاب سبک رابط کاربری">
        <?php foreach ($demoStyles as $key => [$title, $desc, $icon]): ?>
            <button type="button" class="design-style" data-demo-select-style="<?= e($key) ?>" aria-pressed="false">
                <span class="design-style-preview" aria-hidden="true"><i class="fa-solid <?= e($icon) ?>"></i><span></span><span></span></span>
                <span class="design-style-name" dir="ltr" lang="en"><?= e($title) ?></span>
                <small><?= e($desc) ?></small>
                <i class="fa-solid fa-circle-check design-selected" aria-hidden="true"></i>
            </button>
        <?php endforeach; ?>
    </div>
    <div class="design-lab-colors">
        <div><b>رنگ تأکیدی</b><span class="design-lab-color-name" data-demo-color-name>بنفش</span></div>
        <div class="design-swatches" role="group" aria-label="انتخاب رنگ تأکیدی">
            <?php foreach ($demoColors as $key => $label): ?>
                <button type="button" class="design-swatch" data-demo-select-color="<?= e($key) ?>" aria-label="<?= e($label) ?>" title="<?= e($label) ?>" aria-pressed="false"><i class="fa-solid fa-check" aria-hidden="true"></i></button>
            <?php endforeach; ?>
        </div>
        <span class="design-lab-summary" role="status" aria-live="polite" data-demo-status></span>
    </div>
</section>
