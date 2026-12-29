<?php $contextProject = $project ?? null; ?>
<?php if (is_array($contextProject) && !empty($contextProject['id'])): $contextPid = pid('projects', $contextProject); ?>
<nav class="ux-project-nav" aria-label="فضای اختصاصی پروژه">
 <a href="<?= e(url('/projects')) ?>">پروژه‌ها</a><span aria-hidden="true">/</span><strong><?= e($contextProject['title']) ?></strong>
 <a href="<?= e(url('/board?project='.$contextPid)) ?>">بورد</a>
 <details class="ux-project-tools"><summary>ابزارهای پروژه</summary><div>
 <a href="<?= e(url('/projects/'.$contextPid.'/workflow')) ?>"><i class="fa-solid fa-code-branch" aria-hidden="true"></i> فرآیند و دسترسی‌ها</a>
 <a href="<?= e(url('/projects/'.$contextPid.'/analytics')) ?>">تحلیل پروژه</a>
 <?php if (\KarlixLaravel\Shared\Domain\Projects\Services\WorkloadService::enabled()): ?>
 <a href="<?= e(url('/projects/'.$contextPid.'/workload')) ?>">بار کاری</a>
 <?php endif; ?>
 </div></details>
</nav><?php endif; ?>
