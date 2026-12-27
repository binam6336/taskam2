<?php // پنجره‌های «جزئیات کاربر» و «تسک‌های کاربر» (modules/admin_list.js) — فهرست کاربران و صفحه‌ی امنیت ?>
<div class="modal" id="m-udetail"><div class="modal-box lg">
    <div class="modal-head"><h3><i class="fa-solid fa-id-card"></i> <span id="ud-title">جزئیات کاربر</span></h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="modal-body" id="ud-body"></div></div></div>
<div class="modal" id="m-utasks"><div class="modal-box lg">
    <div class="modal-head"><h3><i class="fa-solid fa-list-check"></i> <span id="ut-title">تسک‌ها</span></h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="modal-body" id="ut-body"></div></div></div>
<?php if (\KarlixLaravel\Shared\Auth\Authentication::adminCan('manage_ai_usage') || \KarlixLaravel\Shared\Auth\Authentication::adminCan('manage_storage')): ?>
<div class="modal" id="m-ud-quota"><div class="modal-box">
    <form method="post" id="f-ud-quota"><?= csrf_field() ?>
        <div class="modal-head"><h3 id="ud-quota-title">ویرایش سهمیهٔ کاربر</h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
        <div class="modal-body">
            <p class="bold" id="ud-quota-name"></p>
            <p class="small muted" id="ud-quota-hint"></p>
            <div id="ud-quota-fields"></div>
        </div>
        <div class="modal-foot"><button type="submit" class="btn btn-primary">ذخیره</button><button type="submit" class="btn btn-ghost" name="reset" value="1" formnovalidate>بازگشت به پیش‌فرض</button><button type="button" class="btn" data-close>انصراف</button></div>
    </form>
</div></div>
<?php endif; ?>
