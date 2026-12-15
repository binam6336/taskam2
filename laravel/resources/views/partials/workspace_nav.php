<?php
/* مسیرهای پرکاربرد فضای کار؛ امکانات کامل در سایدبار قابل دسترس‌اند. */
$workspaceLinks = [
    ['dashboard', '/dashboard', 'fa-house', 'نمای کلی'],
    ['tasks', '/tasks', 'fa-list-check', 'تسک‌ها'],
    ['projects', '/projects', 'fa-folder', 'پروژه‌ها'],
    ['board', '/board', 'fa-table-columns', 'کانبان'],
    ['calendar', '/calendar', 'fa-calendar-days', 'تقویم'],
];
?>
<nav class="kx-workspace-nav" aria-label="نماهای فضای کار">
    <?php foreach ($workspaceLinks as [$workspaceKey, $workspacePath, $workspaceIcon, $workspaceLabel]): ?>
    <a href="<?= e(url($workspacePath)) ?>"<?= $active === $workspaceKey ? ' aria-current="page"' : '' ?>><i class="fa-solid <?= e($workspaceIcon) ?>" aria-hidden="true"></i><span><?= e($workspaceLabel) ?></span></a>
    <?php endforeach; ?>
</nav>
