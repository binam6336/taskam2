<?php /** @var int $me */ $this->boot['chat'] = ['me' => $me, 'open' => \KarlixLaravel\Shared\Core\Pid::id('users', (string) ($_GET['user'] ?? '')) ? strtolower((string) $_GET['user']) : '', 'now' => time()]; $this->scripts[] = 'chat'; ?>
<div class="kx-view-chat-index chat" id="chat">
    <aside class="chat-side">
        <div class="chat-side-head">
            <div class="search"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="chat-search" placeholder="<?= e(ph('chat_search')) ?>" autocomplete="off"></div>
            <?php if (\KarlixLaravel\Shared\Core\Crypto::configured()): ?><div class="xs muted mt-1" title="متن پیام‌ها و نام فایل‌ها در دیتابیس رمزگذاری‌شده ذخیره می‌شود"><i class="dc-961bcb fa-solid fa-lock"></i> پیام‌ها در دیتابیس رمزگذاری می‌شوند</div><?php endif; ?>
        </div>
        <div class="chat-contacts" id="contacts" role="list" tabindex="0" aria-label="فهرست گفتگوها"></div>
        <button type="button" class="chat-new-btn" id="chat-new" title="پیام جدید با شماره موبایل" aria-label="پیام جدید با شماره موبایل"><i class="fa-solid fa-pen"></i></button>
    </aside>
    <section class="chat-main">
        <div class="chat-empty" id="chat-empty"><i class="dc-d04413 fa-regular fa-comments"></i><p class="mt-1">یک گفتگو را انتخاب کنید.</p></div>
        <div id="chat-conv" data-css="display:none;flex-direction:column;min-height:0;flex:1">
            <div class="chat-head">
                <button class="btn btn-ghost btn-icon btn-sm" id="chat-back" aria-label="بازگشت"><i class="fa-solid fa-arrow-right"></i></button>
                <span class="avatar" id="ch-avatar"></span>
                <div class="grow"><div class="bold" id="ch-name"></div><div class="xs muted" id="ch-status"></div></div>
                <div class="search"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="conv-search" placeholder="<?= e(ph('chat_conv_search')) ?>"></div>
                <button type="button" class="btn btn-ghost btn-icon conv-search-btn" id="conv-search-btn" title="جستجو در این گفتگو" aria-label="جستجو در این گفتگو"><i class="fa-solid fa-magnifying-glass"></i></button>
            </div>
            <div class="chat-msgs" id="msgs"></div>
            <div class="chat-req" id="chat-req" hidden role="region" aria-label="درخواست گفتگو">
                <div class="grow"><b><i class="fa-solid fa-user-clock"></i> درخواست گفتگو</b>
                    <div class="xs muted">«<span data-req-name></span>» همکار شما نیست و برایتان پیام فرستاده است. اگر گفتگو را بپذیرید می‌توانید با هم پیام بدهید؛ وگرنه می‌توانید مسدودش کنید.</div></div>
                <div class="flex gap-1"><button type="button" class="btn btn-primary btn-sm" data-req-accept><i class="fa-solid fa-check"></i> پذیرفتن گفتگو</button>
                    <button type="button" class="btn btn-danger btn-sm" data-req-block><i class="fa-solid fa-ban"></i> مسدود کردن</button></div>
            </div>
            <form class="chat-input" id="chat-form" enctype="multipart/form-data">
                <label class="btn btn-icon" title="پیوست فایل"><i class="fa-solid fa-paperclip" aria-hidden="true"></i><input type="file" id="chat-file" class="sr-only" aria-label="پیوست فایل" accept=".png,.jpg,.jpeg,.pdf,.zip,.txt"></label>
                <textarea class="input" id="chat-text" rows="1" aria-label="متن پیام" placeholder="<?= e(ph('chat_message')) ?>" maxlength="2000"></textarea>
                <button type="submit" class="btn btn-primary btn-icon" aria-label="ارسال"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i></button>
            </form>
        </div>
    </section>
</div>
<div class="modal" id="m-results"><div class="modal-box"><div class="modal-head"><h3><i class="fa-solid fa-magnifying-glass"></i> نتایج جستجو</h3><button class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div><div class="modal-body" id="results-body"></div></div></div>
<div class="modal" id="m-forward"><div class="modal-box sm"><div class="modal-head"><h3><i class="fa-solid fa-share"></i> بازارسال پیام به…</h3><button class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="modal-body"><div class="search mb-1"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="fwd-search" placeholder="<?= e(ph('chat_forward')) ?>" autocomplete="off"></div><div class="fwd-list" id="fwd-list"></div></div></div></div>
<div class="img-viewer" id="img-viewer" hidden role="dialog" aria-modal="true" aria-label="نمایش تصویر">
    <div class="iv-bar">
        <span class="iv-name truncate" id="iv-name"></span>
        <div class="iv-tools">
            <button type="button" class="btn btn-icon btn-sm" id="iv-out" title="کوچک‌نمایی (-)" aria-label="کوچک‌نمایی"><i class="fa-solid fa-magnifying-glass-minus"></i></button>
            <button type="button" class="btn btn-sm iv-zoom" id="iv-reset" title="اندازه‌ی واقعی (0)"><span id="iv-zoom">۱۰۰٪</span></button>
            <button type="button" class="btn btn-icon btn-sm" id="iv-in" title="بزرگ‌نمایی (+)" aria-label="بزرگ‌نمایی"><i class="fa-solid fa-magnifying-glass-plus"></i></button>
            <button type="button" class="btn btn-icon btn-sm" id="iv-dl" title="دانلود" aria-label="دانلود"><i class="fa-solid fa-download"></i></button>
            <button type="button" class="btn btn-icon btn-sm" id="iv-close" title="بستن (Esc)" aria-label="بستن"><i class="fa-solid fa-xmark"></i></button>
        </div>
    </div>
    <div class="iv-stage" id="iv-stage"><img loading="lazy" decoding="async" id="iv-img" alt="" draggable="false"></div>
</div>
<div class="modal" id="m-conv-search"><div class="modal-box sm"><div class="modal-head"><h3><i class="fa-solid fa-magnifying-glass"></i> جستجو در این گفتگو</h3><button class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
    <form class="modal-body" id="f-conv-search"><div class="search"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="conv-search-m" placeholder="<?= e(ph('chat_conv_search_m')) ?>" autocomplete="off" enterkeyhint="search"></div>
        <button class="btn btn-primary btn-block mt-1">جستجو</button></form></div></div>

<div class="modal" id="m-chat-new"><div class="modal-box sm"><form id="f-chat-new">
    <div class="modal-head"><h3><i class="fa-solid fa-pen"></i> پیام جدید</h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="modal-body">
        <div class="field"><label for="chat-new-mobile">شماره موبایل</label>
            <input class="input ltr" id="chat-new-mobile" name="mobile" data-mobile inputmode="numeric" required placeholder="<?= e(ph('chat_new_mobile')) ?>"></div>
        <p class="hint">کاربر با این شماره جستجو می‌شود و اگر پیدا شد، گفتگو با او باز می‌شود.</p>
    </div>
    <div class="modal-foot"><button type="button" class="btn" data-close>انصراف</button><button class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> جستجو و شروع گفتگو</button></div>
</form></div></div>
