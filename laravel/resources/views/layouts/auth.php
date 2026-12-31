<?php
use KarlixLaravel\Shared\Core\Session;

$this->boot['flash'] = Session::pullFlash();
$authDark = (themes()[user_theme($currentUser ?? null)]['mode'] ?? 'light') === 'dark';
?>
<!DOCTYPE html>
<html data-experience="<?= e(require BASE_PATH . '/config/experience.php') ?>" lang="fa" dir="rtl" <?= theme_attrs($currentUser ?? null) ?>>
<head><?php require __DIR__ . '/head.php'; ?><link rel="stylesheet" href="<?= e(asset('css/avatar-picker.css')) ?>"><link rel="stylesheet" href="<?= e(asset('css/signup.css')) ?>"></head>
<body class="auth-body">
<?php /* v7.16 (دموی UI): دوستونه — پنل برند تیره (فقط دسکتاپ) + فرم */ ?>
<main class="auth" id="main-content">
    <section class="auth-brand<?= !empty($this->boot['loginVideo']) ? ' auth-brand-video' : '' ?>" aria-hidden="true">
        <?php if (!empty($this->boot['loginVideo'])): ?>
        <video class="auth-brand-media" autoplay muted loop playsinline preload="auto" tabindex="-1" disablepictureinpicture>
            <source src="<?= e(asset('video/karlix-login-violet.mp4')) ?>" type="video/mp4">
        </video>
        <?php endif; ?>
        <div class="ab-inner"><span class="kx-auth-kicker">فضای کار تیم شما</span>
            <div class="ab-head"><?= brand_lockup_svg('fa') ?></div>
            <h2 class="ab-title">کارها را مرتب ببینید،<br>تیم را هماهنگ نگه دارید.</h2>
            <ul class="ab-points">
                <li><i class="fa-solid fa-circle-check"></i>بورد اختصاصی هر پروژه با گردش کار تأیید سرپرست</li>
                <li><i class="fa-solid fa-chart-line"></i>تحلیل عملکرد و بار کاری اعضا</li>
                <li><i class="fa-solid fa-bell"></i>یادآوری سررسید و اعلان روی همه‌ی دستگاه‌ها</li>
            </ul>
        </div>
    </section>
    <section class="auth-form">
        <div class="auth-card">
            <div class="auth-top">
                <span class="auth-mini"><?= brand_lockup_svg('fa') ?></span>
                <button type="button" class="tb-ib" data-theme-toggle aria-label="<?= $authDark ? 'حالت روشن' : 'حالت تیره' ?>" title="<?= $authDark ? 'حالت روشن' : 'حالت تیره' ?>"><i class="fa-solid <?= $authDark ? 'fa-sun' : 'fa-moon' ?>" aria-hidden="true"></i></button>
            </div>
            <?= $content ?>
        </div>
    </section>
</main>
<?php require __DIR__ . '/scripts.php'; ?>
</body>
</html>
