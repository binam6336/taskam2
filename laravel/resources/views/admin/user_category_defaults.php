<?php
use KarlixLaravel\Shared\Domain\Users\Services\AccountCategory;

/** @var array $categories */
?>
<form class="card" method="post" action="<?= e(url('/admin/user-categories/defaults')) ?>" data-ajax>
    <?= csrf_field() ?>
    <div class="card-head">
        <h3><i class="fa-solid fa-list-check" aria-hidden="true"></i> پیش‌فرض‌های دسته‌های کاربری</h3>
        <a class="btn btn-sm" href="<?= e(url('/admin/user-categories')) ?>">دسته‌بندی کاربران</a>
    </div>
    <p class="small muted">این سقف برای مجموع تسک‌های باز پروژه‌های ساخته‌شده با هر حساب اعمال می‌شود.</p>
    <div class="grid grid-3">
        <?php foreach (AccountCategory::TIERS as $tier => $label): $category = $categories[$tier]; ?>
            <fieldset class="card">
                <legend class="bold"><?= e($label) ?></legend>
                <div class="field">
                    <label for="category-<?= e($tier) ?>-description">توضیح در پنجرهٔ مقایسه</label>
                    <textarea class="input" id="category-<?= e($tier) ?>-description" name="categories[<?= e($tier) ?>][description]"
                        rows="3" maxlength="<?= AccountCategory::DESCRIPTION_MAX ?>"><?= e($category['description']) ?></textarea>
                </div>
                <div class="field">
                    <label for="category-<?= e($tier) ?>-board">دسترسی به کانبان</label>
                    <select class="input" id="category-<?= e($tier) ?>-board" name="categories[<?= e($tier) ?>][board]">
                        <option value="1" <?= $category['board'] ? 'selected' : '' ?>>فعال</option>
                        <option value="0" <?= !$category['board'] ? 'selected' : '' ?>>غیرفعال</option>
                    </select>
                </div>
                <?php foreach (AccountCategory::NUMBERS as $field => [$title]): $id = 'category-' . $tier . '-' . $field; ?>
                    <div class="field">
                        <label for="<?= e($id) ?>"><?= e($title) ?></label>
                        <input class="input ltr" id="<?= e($id) ?>" name="categories[<?= e($tier) ?>][<?= e($field) ?>]" type="text"
                            inputmode="numeric" maxlength="12" value="<?= e((string) $category[$field]) ?>" aria-describedby="category-default-hint">
                    </div>
                <?php endforeach; ?>
            </fieldset>
        <?php endforeach; ?>
    </div>
    <p class="small muted" id="category-default-hint">فیلد خالی یعنی نامحدود. برای تعداد اعضا، فیلد خالی یعنی ظرفیت تعیین‌شده در خود پروژه. کاهش سقف، داده‌های موجود را حذف نمی‌کند.</p>
    <div class="flex mt-2"><button type="submit" class="btn btn-primary">ذخیرهٔ پیش‌فرض‌ها</button></div>
</form>
