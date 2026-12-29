<?php
$this->bodyClass = trim($this->bodyClass . ' kx-workflow');
$this->scripts[] = 'workflow_canvas';
$this->scripts[] = 'role_workflow_designer';
$this->boot['roleWorkflow'] = $designer;
$this->boot['workflowTemplates'] = \KarlixLaravel\Shared\Domain\Workflows\Services\WorkflowTemplates::all();
?>
<section class="wf wf-designer" id="workflow" data-endpoint="<?= e(url('/projects/' . $project['id'] . '/workflow')) ?>" aria-labelledby="wf-title">
    <nav class="wf-crumb" aria-label="مسیر صفحه">
        <a href="<?= e(url('/projects')) ?>">پروژه‌ها</a><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
        <span><?= e($project['title']) ?></span><i class="fa-solid fa-chevron-left" aria-hidden="true"></i><span>فرآیند</span>
    </nav>
    <header class="wf-hero">
        <div><h1 id="wf-title">مدیریت فرآیند</h1><p><?= e($project['title']) ?></p></div>
        <a class="btn btn-sm" href="<?= e(url('/board?project=' . $project['id'])) ?>"><i class="fa-solid fa-table-columns" aria-hidden="true"></i> بورد پروژه</a>
    </header>
    <section class="wf-role-editor" data-wf-role-designer aria-label="طراح فرآیند">
        <div class="wf-designer-bar">
            <div class="wf-designer-state"><span class="wf-studio-mark" aria-hidden="true"><i class="fa-solid fa-code-branch"></i></span><strong>ویرایشگر فرآیند</strong><span class="badge" data-wf-role-state></span></div>
            <div class="wf-designer-actions">
                <button type="button" class="btn btn-sm" data-wf-inspector aria-expanded="true" aria-controls="wf-inspector"><i class="fa-solid fa-sliders" aria-hidden="true"></i> <span>جزئیات</span></button>
                <button type="button" class="btn btn-sm" data-wf-fullscreen aria-pressed="false"><i class="wf-fullscreen-icon" aria-hidden="true"></i> <span>تمام‌صفحه</span></button>
                <button type="button" class="btn btn-sm btn-primary" data-wf-role-publish hidden><i class="fa-solid fa-check" aria-hidden="true"></i> ذخیره فرآیند</button>
            </div>
        </div>
        <div class="wf-designer-workspace">
            <div class="wf-designer-main">
                <div class="wf-designer-tools" data-wf-role-tools hidden>
                    <div class="wf-history" role="group" aria-label="تاریخچهٔ ویرایش بوم">
                        <button type="button" class="btn btn-sm" data-wf-undo disabled title="Ctrl+Z"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> واگرد</button>
                        <button type="button" class="btn btn-sm" data-wf-redo disabled title="Ctrl+Shift+Z"><i class="fa-solid fa-rotate-right" aria-hidden="true"></i> ازنو</button>
                    </div>
                    <button type="button" class="btn btn-sm" data-wf-add-status aria-label="ایجاد وضعیت" title="ایجاد وضعیت جدید"><i class="fa-solid fa-plus" aria-hidden="true"></i> ایجاد وضعیت</button>
                    <button type="button" class="btn btn-sm" data-wf-templates aria-haspopup="dialog"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> فرآیندهای پیشنهادی</button>
                    <button type="button" class="btn btn-sm" data-wf-permissions>دسترسی‌های عملیاتی</button>
                    <button type="button" class="btn btn-sm" data-wf-arrange-states>مرتب‌سازی بوم</button>
                </div>
                <div class="wf-diagram-options">
                    <label class="wf-toggle"><input type="checkbox" data-wf-show-secondary> <span>نمایش مسیرهای بازگشت و کنسل</span></label>
                    <output class="wf-selection-count" data-wf-selection-count hidden></output>
                    <div class="wf-role-zoom" role="group" aria-label="زوم بوم">
                        <button type="button" class="btn btn-sm" data-wf-role-zoom="out" aria-label="کوچک‌نمایی">−</button>
                        <output data-wf-role-scale aria-live="polite"></output>
                        <button type="button" class="btn btn-sm" data-wf-role-zoom="in" aria-label="بزرگ‌نمایی">+</button>
                        <button type="button" class="btn btn-sm" data-wf-role-zoom="fit">نمای کلی</button>
                    </div>
                </div>
                <div class="wf-role-diagram" data-wf-role-diagram tabindex="0" aria-label="بوم فرآیند، برای جابه‌جایی Space را نگه دارید و بکشید">
                    <svg data-wf-role-graph aria-label="نمودار وضعیت‌ها و انتقال‌های فرآیند"></svg>
                </div>
                <div class="wf-edge-legend" aria-label="راهنمای مسیرها"><span><i class="wf-legend-step" aria-hidden="true"></i> مسیر مرحله‌ای</span><span><i class="wf-legend-direct" aria-hidden="true"></i> تکمیل مستقیم</span></div>
                <p class="wf-edge-summary" data-wf-edge-summary role="status" aria-live="polite">برای دیدن مبدأ، مقصد و نقش‌های مجاز، روی خط بروید یا آن را انتخاب کنید.</p>
                <p class="wf-designer-hint">برای حرکت بوم، Space را نگه دارید و بکشید.<?php if ($designer['can_publish']): ?> با مداد روی کارت، وضعیت را ویرایش کنید. برای ویرایش انتقال، خط را انتخاب کنید و مداد را بزنید. برای اتصال، خروجی یک کارت را به ورودی کارت بعدی بکشید. برای انتخاب گروهی، از فضای خالی کادر بکشید یا با Ctrl روی کارت‌ها کلیک کنید.<?php endif; ?></p>
                <p class="wf-designer-feedback" data-wf-role-result role="status" aria-live="polite"></p>
            </div>
            <aside id="wf-inspector" class="wf-designer-details" aria-label="جزئیات فرآیند">
                <h2>ترتیب وضعیت‌ها</h2>
                <p class="wf-list-hint" id="wf-list-hint"><?php if ($designer['can_publish']): ?> برای تغییر ترتیب، دستگیرهٔ هر ردیف را بکشید. مداد، تنظیمات را باز می‌کند. حذف وضعیت از منوی سه‌نقطهٔ کارت روی بوم انجام می‌شود.<?php else: ?>ترتیب نمایش ستون‌ها در کانبان<?php endif; ?></p>
                <ul data-wf-role-statuses aria-describedby="wf-list-hint"></ul>
                <output class="wf-sr-only" data-wf-order-status></output>
                <h2>انتقال‌ها</h2>
                <ul data-wf-role-edges></ul>
            </aside>
        </div>
        <dialog class="wf-role-settings wf-template-dialog" data-wf-template-dialog aria-labelledby="wf-template-title">
            <header class="wf-template-heading"><div><h3 id="wf-template-title">یک مسیر برای شروع انتخاب کنید</h3><p>الگو را انتخاب کنید و سپس وضعیت‌ها و انتقال‌ها را متناسب با تیم خود تغییر دهید.</p></div><button type="button" class="btn btn-ghost btn-icon" data-wf-template-close aria-label="بستن پیشنهادها"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>
            <p class="wf-template-note">انتخاب الگو فقط پیش‌نویس بوم را عوض می‌کند و قابل واگرد است. مجوزهای عملیاتی اعضا حفظ می‌شوند. برای اعمال، فرآیند را ذخیره کنید؛ مقصد تسک‌های وضعیت‌های حذف‌شده هنگام ذخیره مشخص می‌شود.</p>
            <div class="wf-template-grid" data-wf-template-list></div>
        </dialog>
        <dialog class="wf-role-settings" data-wf-role-settings aria-labelledby="wf-role-settings-title">
            <form method="dialog">
                <header class="wf-edit-heading">
                    <h3 id="wf-role-settings-title"></h3>
                    <p data-wf-settings-description hidden dir="auto"></p>
                    <aside class="wf-practice-guide" data-wf-practice-guide aria-live="polite" hidden>
                        <small data-wf-practice-progress></small>
                        <h4 data-wf-practice-title></h4>
                        <p id="wf-practice-hint" data-wf-practice-hint></p>
                    </aside>
                </header>
                <div data-wf-role-settings-fields></div>
                <div class="wf-role-footer wf-settings-footer">
                    <button class="btn btn-primary" type="submit" value="save">اعمال در پیش‌نویس</button>
                    <button class="btn btn-ghost" type="submit" value="remove" formnovalidate hidden>حذف انتقال</button>
                    <button class="btn btn-primary" type="button" data-wf-practice-next hidden>ادامه</button>
                    <button class="btn btn-ghost" type="button" data-wf-practice-back hidden>قبلی</button>
                    <button class="btn btn-ghost" type="submit" value="cancel" formnovalidate>انصراف</button>
                </div>
            </form>
        </dialog>
        <dialog class="wf-role-settings wf-discard-dialog" data-wf-discard aria-labelledby="wf-discard-title">
            <form method="dialog">
                <h3 id="wf-discard-title">تغییرات ذخیره نشده‌اند</h3>
                <p data-wf-discard-message></p>
                <div class="wf-role-footer">
                    <button class="btn" type="submit" value="stay" autofocus>ادامه ویرایش</button>
                    <button class="btn btn-primary" type="submit" value="save-exit" hidden>ذخیره و خروج</button>
                    <button class="btn btn-danger" type="submit" value="discard">خروج بدون ذخیره</button>
                </div>
            </form>
        </dialog>
        <dialog class="wf-role-settings" data-wf-role-release aria-labelledby="wf-role-release-title">
            <form method="dialog">
                <h3 id="wf-role-release-title">تأیید ذخیره فرآیند</h3>
                <p>این تغییرات فقط برای پروژهٔ «<bdi><?= e($project['title']) ?></bdi>» ذخیره می‌شوند.</p>
                <p data-wf-role-impact hidden></p>
                <div data-wf-role-mapping></div>
                <div class="wf-role-footer">
                    <button class="btn btn-danger" type="submit" value="cancel" formnovalidate>انصراف</button>
                    <button class="btn btn-primary" type="submit" data-wf-role-release-submit>ذخیره فرآیند</button>
                </div>
            </form>
        </dialog>
    </section>
</section>
