<?php
/** @var array $spec @var string $current @var string $baseUrl @var bool $loggedIn @var string $content */
$this->scripts[] = 'docs';
$isActive = static fn(string $k): string => $current === $k ? ' active' : '';
?>
<!DOCTYPE html>
<html data-experience="<?= e(require BASE_PATH . '/config/experience.php') ?>" lang="fa" dir="rtl" <?= theme_attrs($currentUser ?? null) ?>>
<head><?php require __DIR__ . '/head.php'; ?></head>
<body class="docs" data-layout="docs">
<header class="dx-nav">
    <button class="btn btn-ghost btn-icon dx-burger" data-dx-menu aria-label="منو"><i class="fa-solid fa-bars"></i></button>
    <a class="dx-brand" href="<?= e(url('/docs')) ?>"><?= brand_lockup_svg('en') ?><span class="dx-tag">API v1</span></a>
    <nav class="dx-links">
        <a href="<?= e(url('/docs')) ?>" class="<?= $current === 'home' ? 'on' : '' ?>"><i class="fa-solid fa-house"></i> خانه</a>
        <a href="<?= e(url('/docs/authentication')) ?>" class="<?= $current === 'auth' ? 'on' : '' ?>"><i class="fa-solid fa-key"></i> ارسال توکن</a>
        <a href="<?= e(url('/docs/errors')) ?>" class="<?= $current === 'errors' ? 'on' : '' ?>"><i class="fa-solid fa-triangle-exclamation"></i> کد خطاها</a>
        <a href="<?= e(url('/docs/swagger')) ?>" class="<?= $current === 'swagger' ? 'on' : '' ?>"><i class="fa-solid fa-flask"></i> تست API</a>
    </nav>
    <div class="dx-search"><i class="fa-solid fa-magnifying-glass"></i><input id="dx-q" class="input" placeholder="<?= e(ph('docs_search')) ?>" autocomplete="off"><div class="dx-results" id="dx-results" hidden></div></div>
    <a class="btn btn-sm dx-back" href="<?= e(url('/dashboard')) ?>" title="بازگشت به کارلیکس" aria-label="بازگشت به کارلیکس"><i class="fa-solid fa-arrow-right"></i> <span>بازگشت به کارلیکس</span></a>
    <a class="btn btn-sm btn-primary dx-panel" href="<?= e(url($loggedIn ? '/tokens' : '/login')) ?>"><i class="fa-solid fa-key"></i> <?= $loggedIn ? 'ساخت توکن' : 'ورود به پنل' ?></a>
</header>
<div class="dx-wrap">
    <aside class="dx-side" id="dx-side">
        <a class="dx-item<?= $isActive('home') ?>" href="<?= e(url('/docs')) ?>"><i class="fa-solid fa-house"></i> خانه</a>
        <a class="dx-item<?= $isActive('auth') ?>" href="<?= e(url('/docs/authentication')) ?>"><span class="dx-get">GET</span> نحوه دریافت و ارسال توکن</a>
        <a class="dx-item<?= $isActive('errors') ?>" href="<?= e(url('/docs/errors')) ?>"><i class="fa-solid fa-triangle-exclamation"></i> قالب پاسخ و کد خطاها</a>
        <a class="dx-item dx-item-try<?= $isActive('swagger') ?>" href="<?= e(url('/docs/swagger')) ?>"><i class="fa-solid fa-flask"></i> تست API <span class="dx-tag">Swagger</span></a>
        <?php foreach ($spec['groups'] as $g):
            $open = $current === 'g:' . $g['id'] || str_starts_with($current, 'e:' . $g['id'] . '/'); ?>
        <details class="dx-group" <?= $open ? 'open' : '' ?>>
            <summary><i class="fa-solid <?= e($g['icon']) ?>"></i><span><?= e($g['title']) ?></span><i class="fa-solid fa-chevron-down dx-chev"></i></summary>
            <a class="dx-sub<?= $isActive('g:' . $g['id']) ?>" href="<?= e(url('/docs/' . $g['id'])) ?>">نمای کلی</a>
            <?php foreach ($g['endpoints'] as $ep): $s = \KarlixLaravel\Shared\Domain\DocsHelper::slug($ep); ?>
                <a class="dx-sub<?= $isActive('e:' . $g['id'] . '/' . $s) ?>" href="<?= e(\KarlixLaravel\Shared\Domain\DocsHelper::url($g['id'], $ep)) ?>"><span class="m m-<?= strtolower($ep['method']) ?>"><?= e($ep['method']) ?></span><span class="truncate"><?= e($ep['summary']) ?></span></a>
            <?php endforeach; ?>
        </details>
        <?php endforeach; ?>
    </aside>
    <main class="dx-main-wrap"><?= $content ?></main>
</div>
<div class="toasts"></div>
<?php require __DIR__ . '/scripts.php'; ?>
</body>
</html>
