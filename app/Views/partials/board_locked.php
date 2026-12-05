<?php $this->scripts[] = 'board'; ?>
<section class="kb-lock-page" aria-label="کانبان">
    <div class="kb-lock-background" inert aria-hidden="true">
        <div class="kb-lock-toolbar"></div>
        <div class="kb-lock-columns">
            <?php for ($column = 0; $column < 4; $column++): ?>
                <div class="kb-lock-column">
                    <span></span><i></i><i></i><i></i>
                </div>
            <?php endfor; ?>
        </div>
    </div>
    <div class="card kb-lock-dialog" role="dialog" aria-labelledby="kb-lock-message">
        <span class="kb-lock-icon"><i class="fa-solid fa-lock" aria-hidden="true"></i></span>
        <h2 id="kb-lock-message">دسترسی به این بخش فعال نیست</h2>
        <a class="btn btn-primary" href="<?= e(url('/dashboard')) ?>" data-kb-lock-return>بازگشت به صفحه اصلی</a>
    </div>
</section>
