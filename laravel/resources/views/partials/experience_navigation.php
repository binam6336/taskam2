<?php if ($experience === 'studio'): ?>
<nav class="ux-studio-nav" aria-label="ناوبری اصلی فضای تیم">
<?php foreach ([['dashboard','/dashboard','پیشخوان'],['tasks','/tasks','وظایف'],['board','/board','بورد'],['projects','/projects','پروژه‌ها'],['colleagues','/colleagues','همکاران'],['profile','/profile','پروفایل و تنظیمات']] as [$key,$path,$label]): ?><a href="<?= e(url($path)) ?>" <?= $active === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?>
</nav>
<?php elseif ($experience === 'focus'): ?>
<nav class="ux-focus-dock" aria-label="دسترسی سریع میزکار"><a href="<?= e(url('/tasks?when=today')) ?>"><i class="fa-regular fa-calendar" aria-hidden="true"></i> امروز</a><a href="<?= e(url('/calendar')) ?>">زمان‌بندی</a><a href="<?= e(url('/notes')) ?>">یادداشت سریع</a><a href="<?= e(url('/projects?new=1')) ?>">+ فضای پروژه</a></nav>
<?php endif; ?>
