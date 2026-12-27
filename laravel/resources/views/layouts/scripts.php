<?php if ($errs = \KarlixLaravel\Shared\Core\ErrorText::clientMap()) { $this->boot['errs'] = $errs; } // متن خطاهای ویرایش‌شده برای TK.toast ?>
<?php if ($phs = \KarlixLaravel\Shared\Core\PlaceholderText::overrides()) { $this->boot['ph'] = $phs; } // placeholderهای ویرایش‌شده برای TK.ph ?>
<?php $this->boot['brand'] = ['icon' => brand_icon_url('icon-192.png'), 'badge' => brand_icon_url('badge-96.png')]; ?>
<script type="application/json" id="boot"><?= json_html($this->boot) ?></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script src="<?= e(asset('js/widgets.js')) ?>"></script>
<?php if (in_array('meeting', $this->scripts, true)): ?><script src="<?= e(asset('vendor/livekit/livekit-client-2.25.0.umd.js')) ?>"></script><?php endif; ?>
<?php foreach ($this->scripts as $s): ?>
<script src="<?= e(asset('js/modules/' . $s . '.js') . ($s === 'tasks' ? '&release=' . rawurlencode(trim((string) @file_get_contents(BASE_PATH . '/VERSION')) ?: '0') : '')) ?>"></script>
<?php endforeach; ?>
