<?php if ($experience === 'studio'): ?>
<nav class="ux-studio-nav" aria-label="ناوبری اصلی فضای تیم">
<?php foreach ([['dashboard','/dashboard','پیشخوان'],['tasks','/tasks','وظایف'],['board','/board','بورد'],['projects','/projects','پروژه‌ها'],['colleagues','/colleagues','همکاران']] as [$key,$path,$label]): ?><a href="<?= e(url($path)) ?>" <?= $active === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?>
</nav>
<?php endif; ?>
<nav class="ux-focus-dock" aria-label="دسترسی سریع میزکار">
    <a href="<?= e(url('/tasks?when=today')) ?>"<?= $active === 'tasks' && ($_GET['when'] ?? '') === 'today' ? ' aria-current="page"' : '' ?>><i class="fa-solid fa-list-check" aria-hidden="true"></i> کارهای امروز</a>
    <a href="<?= e(url('/calendar')) ?>"<?= $active === 'calendar' ? ' aria-current="page"' : '' ?>><i class="fa-regular fa-calendar" aria-hidden="true"></i> تقویم</a>
    <a href="<?= e(url('/notes')) ?>"<?= $active === 'texts' ? ' aria-current="page"' : '' ?>><i class="fa-solid fa-note-sticky" aria-hidden="true"></i> یادداشت</a>
</nav>
