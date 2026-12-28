<!DOCTYPE html>
<html data-mode="dark" data-experience="<?= e(require BASE_PATH . '/config/experience.php') ?>" lang="fa" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="<?= e(themes()[THEME_DEFAULT]['meta']) ?>"><title>آفلاین • کارلیکس</title>
<link rel="icon" type="image/svg+xml" href="<?= e(favicon_uri()) ?>">
<link rel="stylesheet" href="<?= e(url('assets/vendor/noto-sans-arabic/noto-sans-arabic.css')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/palette.css')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/offline.css')) ?>">
</head>
<body><div class="w"><div>
    <div class="logo"><?= logo_svg('off') ?></div>
    <h1>اتصال اینترنت برقرار نیست</h1>
    <p>کارلیکس برای نمایش اطلاعات به اینترنت نیاز دارد.<br>بعد از وصل شدن، دوباره تلاش کنید.</p>
    <a href="<?= e(url('/')) ?>">تلاش دوباره</a>
</div></div></body>
</html>
