    <div class="card dash-wait" id="dash-wait">
        <div class="card-head"><h3><i class="fa-solid fa-hourglass-half"></i> منتظر اقدام <?php if ($wCount): ?><span class="badge yellow" data-ri-badge><?= e(fa_num($wCount)) ?></span><?php endif; ?></h3></div>
        <?php if (!$wCount && !$w['reviewer']): ?><div class="empty small"><i class="fa-regular fa-circle-check"></i><p>چیزی منتظر شما نیست.</p></div><?php endif; ?>

        <?php // صندوق بررسی سرپرست (v7.9): نوار خلاصه + ۳ موردِ بیشترین انتظار؛ بقیه با «نمایش همه» و کامل در مودال صندوق بررسی
        $rs = $w['review_sum']; $rsItems = $rs['items'];
        $roleInboxes = $w['role_inboxes'] ?? []; ?>
        <?php if ($roleInboxes): ?><div class="wf-inboxes"><?php foreach ($roleInboxes as $inbox): ?><button type="button" class="wf-inbox" data-ri-open data-ri-role="<?= e($inbox['role']) ?>"><span>صندوق بررسی <?= e($inbox['label']) ?></span><b><?= e(fa_num($inbox['count'])) ?></b><span>تسک منتظر اقدام ←</span></button><?php endforeach; ?></div><?php endif; ?>
        <?php
        if ($w['review'] || $w['reviewer']): ?>
        <div class="dash-sec ri-sec" id="ri-sec">
            <div class="ri-sum">
                <span class="ri-sum-ic" aria-hidden="true"><i class="fa-solid <?= $rs['count'] ? 'fa-inbox' : 'fa-circle-check' ?>"></i></span>
                <div class="grow min0">
                    <?php if ($rs['count']): ?>
                    <b class="ri-sum-t"><span class="ri-num"><?= e(fa_num($rs['count'])) ?></span> تحویل منتظر شماست</b>
                    <div class="xs faint ri-sum-sub">قدیمی‌ترین: <span class="ri-num"><?= e($rs['oldest_label']) ?></span><?php if ($rs['over_sla_count']): ?> <span class="ri-warn">• <span class="ri-num"><?= e(fa_num($rs['over_sla_count'])) ?></span> مورد بیش از مهلت</span><?php endif; ?></div>
                    <?php else: ?>
                    <b class="ri-sum-t ri-ok">صندوق بررسی خالی است</b>
                    <?php endif; ?>
                </div>
                <?php if ($rs['count']): ?><button type="button" class="btn btn-sm btn-primary" data-ri-open aria-haspopup="dialog"><i class="fa-solid fa-inbox" aria-hidden="true"></i> ورود به صندوق بررسی</button><?php endif; ?>
            </div>
            <?php if ($rs['count']): ?>
            <div class="list"><?php foreach ($w['review'] as $ri => $t): ?>
                <div class="item dash-wait-item dash-review-item<?= $ri >= 3 ? ' ri-extra' : '' ?>"<?= $ri >= 3 ? ' hidden' : '' ?>>
                    <a class="flex items-center gap-2 grow min0" href="<?= e(url('/tasks?task=' . ($t['share_token'] ?: ''))) ?>" data-open-task="<?= e(pid('tasks', $t)) ?>">
                    <?php $this->partial('avatar', ['name' => full_name($t), 'src' => avatar_url($t['avatar'] ?? null), 'size' => 'sm']); ?>
                    <div class="grow min0"><div class="small truncate"><b>«<?= e($t['title']) ?>»</b> منتظر تأیید شماست</div><span class="wf-review-next">مقصد پس از تأیید: <?= e($rsItems[$ri]['workflow']['next_label'] ?? 'تکمیل‌شده') ?></span>
                        <div class="xs faint truncate">مسئول: <?= e(full_name($t)) ?> • <?= $t['project_title'] ? '<i class="fa-solid fa-diagram-project"></i> ' . e($t['project_title']) . ' • ' : '' ?>انتظار: <span class="ri-num<?= $rsItems[$ri]['over_sla'] ? ' ri-warn' : '' ?>"><?= e($rsItems[$ri]['wait_label']) ?></span></div>
                        <?php // پیش‌نمایش کار پیش از تأیید: آخرین یادداشت مسئول، پیوست‌ها و تحویل نسبت به سررسید (v5.4)
                        $dl = $t['delivered_at'] ? substr((string) $t['delivered_at'], 0, 10) : date('Y-m-d');
                        $lateDays = $t['due_date'] && $dl > $t['due_date'] ? (int) round((strtotime($dl) - strtotime((string) $t['due_date'])) / 86400) : 0; ?>
                        <div class="dash-preview xs">
                            <?php if (trim((string) $t['last_note']) !== ''): ?><span class="dash-pv-note" title="<?= e((string) $t['last_note']) ?>"><i class="fa-regular fa-comment"></i> «<?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', (string) $t['last_note']), 0, 90, '…')) ?>»</span><?php else: ?><span class="faint"><i class="fa-regular fa-comment"></i> یادداشتی از مسئول نیست</span><?php endif; ?>
                            <span class="<?= (int) $t['files_count'] ? '' : 'faint' ?>"><i class="fa-solid fa-paperclip"></i> <?= (int) $t['files_count'] ? e(fa_num($t['files_count'])) . ' پیوست' : 'بدون پیوست' ?></span>
                            <?php if ($t['due_date']): ?><span class="<?= $lateDays ? 'prio-high' : 'dash-pv-ok' ?>"><i class="fa-regular fa-calendar"></i> <?= $lateDays ? e(fa_num($lateDays)) . ' روز بعد از سررسید تحویل شد' : 'به‌موقع تحویل شد' ?></span><?php else: ?><span class="faint"><i class="fa-regular fa-calendar"></i> بدون سررسید</span><?php endif; ?>
                        </div></div></a>
                    <?php // تأیید یا برگرداندن بدون باز کردن تسک ?>
                    <div class="flex gap-1 dash-review-acts">
                        <button type="button" class="btn btn-xs btn-primary" data-post="<?= e(url('/tasks/' . pid('tasks', $t) . '/status')) ?>" data-data='{"status":"done"}' title="<?= e('تأیید ← ' . ($rsItems[$ri]['workflow']['next_label'] ?? 'تکمیل‌شده')) ?>"><i class="fa-solid fa-check-double"></i> تأیید</button>
                        <button type="button" class="btn btn-xs" data-dash-rework="<?= e(pid('tasks', $t)) ?>" title="برگرداندن برای اصلاح"><i class="fa-solid fa-rotate-left"></i> اصلاح</button>
                    </div></div>
            <?php endforeach; ?></div>
            <?php if ($rs['count'] > 3): ?><button type="button" class="ri-more-link" data-ri-more aria-expanded="false" data-ri-n="<?= e(fa_num($rs['count'] - 3)) ?>">نمایش همه (<?= e(fa_num($rs['count'] - 3)) ?> مورد دیگر)</button><?php endif; ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($w['rework']): ?>
        <div class="dash-sec"><div class="dash-sec-head"><b><i class="dc-483f44 fa-solid fa-rotate-left"></i> برگشته برای اصلاح</b></div>
            <div class="list"><?php foreach ($w['rework'] as $t): ?>
                <a class="item dash-wait-item" href="<?= e(url('/tasks?task=' . ($t['share_token'] ?: ''))) ?>" data-open-task="<?= e(pid('tasks', $t)) ?>">
                    <span class="avatar sm sq dash-rework-ico"><i class="fa-solid fa-rotate-left"></i></span>
                    <div class="grow min0"><div class="small truncate">«<?= e($t['title']) ?>»<?= $t['blocked_reason'] ? ' — ' . e($t['blocked_reason']) : '' ?></div>
                        <div class="xs faint truncate"><?= $t['project_title'] ? '<i class="fa-solid fa-diagram-project"></i> ' . e($t['project_title']) . ' • ' : '' ?><?= e(time_ago($t['board_moved_at'] ?? '')) ?></div></div></a>
            <?php endforeach; ?></div></div>
        <?php endif; ?>

        <?php if ($w['mentions']): ?>
        <div class="dash-sec"><div class="dash-sec-head"><b><i class="fa-solid fa-at"></i> منشن‌ها</b></div>
            <div class="list"><?php foreach ($w['mentions'] as $m): $an = full_name($m); ?>
                <a class="item dash-wait-item" href="<?= e(url('/tasks?task=' . ($m['share_token'] ?: ''))) ?>" data-open-task="<?= e(pid('tasks', $m['task_id'])) ?>">
                    <?php $this->partial('avatar', ['name' => full_name($m), 'src' => avatar_url($m['avatar'] ?? null), 'size' => 'sm']); ?>
                    <div class="grow min0"><div class="small truncate"><b><?= e($an) ?></b> شما را در «<?= e($m['title']) ?>» منشن کرد</div><div class="xs faint"><?= e(time_ago($m['created_at'])) ?></div></div></a>
            <?php endforeach; ?></div></div>
        <?php endif; ?>

        <?php if ($w['chats']): ?>
        <div class="dash-sec"><div class="dash-sec-head"><b><i class="fa-regular fa-comments"></i> پیام‌های خوانده‌نشده</b></div>
            <div class="list"><?php foreach ($w['chats'] as $c): $cn = full_name($c); ?>
                <a class="item dash-wait-item" href="<?= e(url('/chat?user=' . pid('users', $c['sender_id']))) ?>">
                    <?php $this->partial('avatar', ['name' => full_name($c), 'src' => avatar_url($c['avatar'] ?? null), 'size' => 'sm']); ?>
                    <div class="grow min0"><div class="small truncate"><b><?= e($cn) ?></b></div><div class="xs faint"><?= e(time_ago($c['last_at'])) ?></div></div>
                    <span class="badge-count"><?= e(fa_num($c['cnt'])) ?></span></a>
            <?php endforeach; ?></div></div>
        <?php endif; ?>

        <?php if ($w['colleagues']): ?>
        <div class="dash-sec"><div class="dash-sec-head"><b><i class="fa-solid fa-user-plus"></i> درخواست همکاری</b></div>
            <div class="list"><?php foreach ($w['colleagues'] as $r): ?>
                <div class="item" id="dash-cr-<?= e(pid('colleague_requests', $r)) ?>">
                    <?php $this->partial('avatar', ['name' => full_name($r), 'src' => avatar_url($r['avatar'] ?? null), 'size' => 'sm']); ?>
                    <div class="grow min0"><div class="small truncate"><b><?= e(full_name($r)) ?></b> می‌خواهد همکار شما شود</div><div class="xs faint"><?= e(time_ago($r['created_at'])) ?></div></div>
                    <div class="item-actions"><button class="btn btn-sm btn-primary" data-post="<?= e(url('/colleagues/requests/' . pid('colleague_requests', $r) . '/accept')) ?>" data-after="reload">پذیرفتن</button><button class="btn btn-sm" data-post="<?= e(url('/colleagues/requests/' . pid('colleague_requests', $r) . '/reject')) ?>" data-after="reload">رد</button></div></div>
            <?php endforeach; ?></div></div>
        <?php endif; ?>

        <?php if ($w['invites']): ?>
        <div class="dash-sec"><div class="dash-sec-head"><b><i class="fa-solid fa-envelope-open-text"></i> دعوت به پروژه</b></div>
            <div class="list"><?php foreach ($w['invites'] as $r): ?>
                <div class="item">
                    <span class="avatar sm sq"><?php if ($r['profile_image']): ?><img loading="lazy" decoding="async" src="<?= e(project_image_url($r['profile_image'])) ?>" alt=""><?php else: ?><?= e(initial($r['title'])) ?><?php endif; ?></span>
                    <div class="grow min0"><div class="small truncate">عضویت در <b>«<?= e($r['title']) ?>»</b></div><div class="xs faint">دعوت از <?= e(full_name($r)) ?> • <?= e(time_ago($r['created_at'])) ?></div></div>
                    <div class="item-actions"><button class="btn btn-sm btn-primary" data-post="<?= e(url('/projects/requests/' . pid('project_join_requests', $r) . '/respond')) ?>" data-data='{"action":"accept"}' data-after="reload">پذیرفتن</button><button class="btn btn-sm" data-post="<?= e(url('/projects/requests/' . pid('project_join_requests', $r) . '/respond')) ?>" data-data='{"action":"reject"}' data-after="reload">رد</button></div></div>
            <?php endforeach; ?></div></div>
        <?php endif; ?>
    </div>
    