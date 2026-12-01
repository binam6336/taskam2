<?php
$projectTitle = (string) ($project['title'] ?? 'پروژه');
$showIcon = static function (string $title, ?string $file): void {
    $image = project_image_url($file);
    ?>
    <span class="proj-ic kb-project-icon" aria-hidden="true">
        <?php if ($image !== null): ?><img src="<?= e($image) ?>" alt="" decoding="async"><?php else: ?><?= e(initial($title)) ?><?php endif; ?>
    </span>
    <?php
};
?>
<details class="kb-project-picker" data-kb-project-picker>
    <summary class="kb-project-trigger">
        <?php $showIcon($projectTitle, $project['profile_image'] ?? null); ?>
        <span class="sr-only">انتخاب پروژه، پروژهٔ فعلی:</span>
        <bdi class="kb-project-title"><?= e($projectTitle) ?></bdi>
        <i class="fa-solid fa-chevron-down kb-project-chevron" aria-hidden="true"></i>
    </summary>
    <ul class="kb-project-list" aria-label="پروژه‌ها">
        <?php foreach ($projects as $item):
            $title = (string) $item['title'];
            $itemPid = pid('projects', $item);
            $current = $itemPid === $projectPid;
            ?>
            <li>
                <a class="kb-project-link" href="<?= e(url('/board') . '?project=' . rawurlencode($itemPid)) ?>"<?= $current ? ' aria-current="page"' : '' ?>>
                    <?php $showIcon($title, $item['profile_image'] ?? null); ?>
                    <bdi class="kb-project-title"><?= e($title) ?></bdi>
                    <?php if ($current): ?><i class="fa-solid fa-check" aria-hidden="true"></i><?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</details>
