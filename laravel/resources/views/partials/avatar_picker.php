<?php use KarlixLaravel\Shared\Domain\Users\Services\AvatarPreset; ?>
<fieldset class="avatar-picker">
    <legend>انتخاب آواتار</legend>
    <div class="avatar-options">
        <?php foreach (AvatarPreset::choices() as $index => $preset): ?>
            <label class="avatar-choice">
                <input class="sr-only" type="radio" name="avatar_preset" value="<?= e($preset) ?>" aria-label="<?= e('آواتار ' . fa_num($index + 1)) ?>" <?= $preset === $selectedAvatar ? 'checked' : '' ?> <?= ($avatarRequired ?? true) ? 'required' : '' ?>>
                <span class="avatar-choice-image">
                    <img src="<?= e(AvatarPreset::url($preset)) ?>" alt="" width="56" height="56" loading="lazy" decoding="async">
                </span>
            </label>
        <?php endforeach; ?>
    </div>
</fieldset>
