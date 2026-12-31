<?php
/** @var array $tokens @var ?string $newToken @var int $max */
$base = rtrim(full_url('api/v1'), '/');
?>
<div class="kx-view-tokens-index page-head"><h2><i class="dc-961bcb fa-solid fa-key"></i> توکن‌های API</h2><div class="flex gap-1 wrap"><a class="btn" href="<?= e(url('/docs/authentication')) ?>"><i class="fa-solid fa-key"></i> نحوه ارسال توکن</a><a class="btn btn-primary" href="<?= e(url('/docs')) ?>"><i class="fa-solid fa-book"></i> مستندات API</a></div></div>

<?php if ($newToken): ?>
<div class="dc-21c7e0 alert success">
    <b><i class="fa-solid fa-circle-check"></i> توکن جدید ساخته شد — همین حالا کپی کنید، دیگر نمایش داده نمی‌شود.</b>
    <?php $meCurl = 'curl -H "Authorization: Bearer ' . $newToken . '" ' . $base . '/me'; ?>
    <div class="codebox tok-box"><pre id="new-token"><?= e($newToken) ?></pre><button class="btn btn-xs copy" data-copy="<?= e($newToken) ?>"><i class="fa-regular fa-copy"></i> کپی</button></div>
    <div class="codebox tok-box"><pre><?= e($meCurl) ?></pre><button class="btn btn-xs copy" data-copy="<?= e($meCurl) ?>" title="کپی دستور curl"><i class="fa-regular fa-copy"></i> کپی</button></div>
</div>
<?php endif; ?>

<div class="grid grid-2">
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-plus"></i> ساخت توکن جدید</h3><span class="badge"><?= e(fa_num(count($tokens))) ?> / <?= e(fa_num($max)) ?></span></div>
        <form method="post" action="<?= e(url('/tokens')) ?>"><?= csrf_field() ?>
            <div class="field"><label for="tok-name">نام توکن <span class="req" aria-hidden="true">*</span></label><input class="input" id="tok-name" name="name" maxlength="100" required placeholder="<?= e(ph('token_name')) ?>"></div>
            <div class="field"><label>انقضا</label><select class="input" name="expires_days"><option value="0">بدون انقضا</option><option value="30">۳۰ روز</option><option value="90" selected>۹۰ روز</option><option value="365">۱ سال</option></select></div>
            <div class="field"><label>سطح دسترسی</label><select class="input" name="scope"><option value="write" selected>خواندن و نوشتن</option><option value="read">فقط خواندن (فقط درخواست‌های GET)</option></select></div>
            <div class="field"><label for="tok-password">رمز عبور حساب کاربری <span class="req" aria-hidden="true">*</span></label><input class="input ltr" id="tok-password" name="password" type="password" autocomplete="current-password" required></div>
            <button class="btn btn-primary"><i class="fa-solid fa-key"></i> ساخت توکن</button></form>
        <div class="callout warn mt-2 small"><i class="fa-solid fa-shield-halved"></i> توکن مانند رمز عبور است. فقط هش آن در سرور ذخیره می‌شود و بعد از ساخت قابل بازیابی نیست.</div></div>
    <div class="card"><div class="card-head"><h3><i class="fa-solid fa-terminal"></i> شروع سریع</h3></div>
        <?php $curl = "curl -X POST \\\n  -H \"Authorization: Bearer YOUR_TOKEN\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\"count\":20,\"page\":1,\"status\":\"pending\"}' \\\n  \"" . $base . "/tasks/list\""; ?>
        <div class="codebox tok-quick"><div class="code-bar"><span class="code-lang">bash</span><button type="button" class="btn btn-xs" data-copy="<?= e($curl) ?>"><i class="fa-regular fa-copy"></i> کپی</button></div>
            <pre class="code"><?php foreach (explode("\n", $curl) as $line): ?><span class="l"><?= e($line) ?></span><?php endforeach; ?></pre></div>
        <p class="small muted">نشانی پایه: <code><?= e($base) ?></code></p></div>
</div>

<div class="card mt-2"><div class="card-head"><h3><i class="fa-solid fa-list"></i> توکن‌های شما</h3></div>
<?php if (!$tokens): ?><p class="muted">هنوز توکنی نساخته‌اید.</p><?php else: ?>
<div class="table-wrap"><table class="table"><thead><tr><th>نام</th><th>شروع توکن</th><th>دسترسی</th><th>آخرین استفاده</th><th>انقضا</th><th>وضعیت</th><th></th></tr></thead><tbody>
<?php foreach ($tokens as $t): $expired = $t['expires_at'] && strtotime($t['expires_at']) < time(); ?>
    <tr><td class="bold"><?= e($t['name']) ?></td><td><code><?= e($t['token_prefix']) ?>…</code></td>
        <td><?= ($t['scope'] ?? 'write') === 'read' ? '<span class="badge">فقط خواندن</span>' : '<span class="badge yellow">خواندن و نوشتن</span>' ?></td>
        <td class="small muted"><?= $t['last_used_at'] ? e(time_ago($t['last_used_at'])) . ' <span class="ltr xs">(' . e($t['last_ip']) . ')</span>' : 'هرگز' ?></td>
        <td class="small"><?= $t['expires_at'] ? e(jdate($t['expires_at'], false)) : '—' ?></td>
        <td><?php if ($expired): ?><span class="badge red">منقضی</span><?php elseif ((int) $t['is_active'] === 1): ?><span class="badge green">فعال</span><?php else: ?><span class="badge">غیرفعال</span><?php endif; ?></td>
        <td class="nowrap"><button class="btn btn-xs" data-post="<?= e(url('/tokens/' . pid('api_tokens', $t) . '/toggle')) ?>"><?= (int) $t['is_active'] === 1 ? 'غیرفعال‌سازی' : 'فعال‌سازی' ?></button>
            <button class="btn btn-xs btn-danger" data-post="<?= e(url('/tokens/' . pid('api_tokens', $t) . '/delete')) ?>" title="حذف توکن" aria-label="حذف توکن «<?= e($t['name']) ?>»" data-confirm="این توکن حذف شود؟ برنامه‌هایی که از آن استفاده می‌کنند از کار می‌افتند."><i class="fa-solid fa-trash"></i></button></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></div>
