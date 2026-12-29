<?php
use KarlixLaravel\Shared\Domain\Users\Services\AccountCategory;

$planSettings = AccountCategory::settings();
$currentPlan = $u['task_quota_tier'] ?? 'normal';
if (!isset(AccountCategory::TIERS[$currentPlan])) $currentPlan = 'normal';
?>
<dialog class="account-upgrade-dialog" id="account-upgrade" aria-labelledby="account-upgrade-title" closedby="any">
    <header class="account-upgrade-head">
        <h2 id="account-upgrade-title">مقایسهٔ طرح‌های حساب</h2>
        <form method="dialog">
            <button type="submit" class="btn btn-ghost btn-icon" aria-label="بستن" autofocus><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </form>
    </header>
    <table class="account-plan-table" aria-labelledby="account-upgrade-title">
        <thead>
            <tr>
                <?php foreach (AccountCategory::TIERS as $plan => $label): ?>
                    <th scope="col" data-account-tier="<?= e($plan) ?>">
                        <?= e($label) ?>
                        <?php if ($plan === $currentPlan): ?><small>طرح فعلی شما</small><?php endif; ?>
                    </th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <tr>
                <?php foreach ($planSettings as $plan): ?>
                    <td class="account-plan-description"><?= e($plan['description']) ?></td>
                <?php endforeach; ?>
            </tr>
            <tr>
                <?php foreach ($planSettings as $plan): ?>
                    <td><span class="account-plan-label">دسترسی به کانبان</span><strong><?= $plan['board'] ? 'فعال' : 'غیرفعال' ?></strong></td>
                <?php endforeach; ?>
            </tr>
            <?php foreach (AccountCategory::NUMBERS as $field => [$label]): ?>
                <tr>
                    <?php foreach ($planSettings as $plan):
                        $value = $plan[$field] === null
                            ? ($field === 'members' ? 'طبق ظرفیت پروژه' : 'نامحدود')
                            : fa_num(number_format($plan[$field])); ?>
                        <td><span class="account-plan-label"><?= e($label) ?></span><strong><?= e($value) ?></strong></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <?php foreach (AccountCategory::TIERS as $plan => $label): ?>
                    <td>
                        <?php if ($plan !== 'normal'): ?>
                            <a class="btn btn-primary account-plan-buy" href="<?= e(url('/dashboard')) ?>" aria-label="<?= e('خرید اشتراک ' . $label) ?>">خرید اشتراک</a>
                        <?php endif; ?>
                    </td>
                <?php endforeach; ?>
            </tr>
        </tfoot>
    </table>
</dialog>
