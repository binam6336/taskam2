<?php
declare(strict_types=1);

use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflow;

require_once dirname(__DIR__) . '/laravel/app/Shared/Domain/Workflows/Services/RoleWorkflow.php';

function check(bool $valid, string $message): void
{
    if (!$valid) throw new RuntimeException($message);
    echo "PASS $message\n";
}

$base = RoleWorkflow::defaults();
check(array_column(array_slice($base['statuses'], 0, 5), 'label') ===
    ['برنامه‌ریزی', 'صف تسک‌ها', 'در حال انجام', 'بررسی مبدأ (درخواست‌دهنده)', 'تکمیل'], 'ترتیب و عنوان‌های مسیر پیش‌فرض');
$preview = RoleWorkflow::preview($base, ['planning' => 3, 'old_queue' => 4, 'done' => 1]);
check(!array_filter($preview['draft']['statuses'], static fn(array $status): bool => array_key_exists('color', $status)), 'وضعیت‌ها بدون رنگ اختصاصی ذخیره می‌شوند');
check($preview['affected_tasks'] === 4 && (array) $preview['mapping_required'] === ['old_queue' => 4], 'نگاشت فقط برای وضعیت حذف‌شده');
check(array_filter($preview['diagnostics']) === [], 'فرآیند پیش‌فرض قابل پیمایش است');
$review = array_values(array_filter($preview['draft']['transitions'], static fn($edge) => $edge['from'] === 'review' && $edge['to'] === 'done'))[0];
check($review['requester_only'] && in_array('expert', $review['roles'], true), 'تأیید نهایی در الگوی پیش‌فرض فقط برای درخواست‌دهنده است');

$branch = $base;
$branch['statuses'][] = ['id' => 'triage', 'label' => 'ارزیابی', 'column' => 'todo', 'color' => '#AABBCC'];
$branch['statuses'][] = ['id' => 'side', 'label' => 'جانبی'];
$branch['statuses'][] = ['id' => 'loop', 'label' => 'مسیر بسته'];
$branch['statuses'][] = ['id' => 'old', 'label' => 'قدیمی', 'enabled' => false];
$branch['transitions'][] = ['from' => 'todo', 'to' => 'triage', 'roles' => ['guest'], 'assignee_only' => true];
$branch['transitions'][] = ['from' => 'triage', 'to' => 'todo', 'roles' => ['supervisor'], 'reason_required' => true];
$branch['transitions'][] = ['from' => 'triage', 'to' => 'loop', 'roles' => ['expert']];
$preview = RoleWorkflow::preview($branch, ['old' => 2]);
check($preview['diagnostics']['unreachable'] === ['side'] && $preview['diagnostics']['without_terminal_path'] === ['side', 'loop'], 'شناسایی شاخهٔ دسترس‌ناپذیر و بن‌بست');
check($preview['affected_tasks'] === 2, 'وضعیت غیرفعال نیازمند نگاشت است');
$transition = array_values(array_filter($preview['draft']['transitions'], static fn($edge) => $edge['to'] === 'triage'))[0];
check($transition['roles'] === ['guest'] && $transition['assignee_only'], 'محدودهٔ مسئول و نقش انتقال حفظ می‌شوند');

$independent = $base;
$independent['statuses'][] = ['id' => 'independent', 'label' => 'مستقل', 'independent' => true];
$preview = RoleWorkflow::preview($independent, []);
check(end($preview['draft']['statuses'])['independent'] === true &&
    !in_array('independent', $preview['diagnostics']['unreachable'], true), 'وضعیت مستقل بدون یال ورودی قابل‌دسترسی است');
$independent['transitions'][] = ['from' => 'todo', 'to' => 'independent', 'roles' => ['ceo']];
try {
    RoleWorkflow::preview($independent, []);
    throw new RuntimeException('یال ورودی برای وضعیت مستقل پذیرفته شد.');
} catch (DomainException $error) {
    check($error->getMessage() === 'وضعیت مستقل نمی‌تواند اتصال ورودی داشته باشد.', 'رد یال ورودی وضعیت مستقل');
}

foreach ([
    ['from' => 'todo', 'to' => 'missing', 'roles' => ['expert']],
    ['from' => 'todo', 'to' => 'doing', 'roles' => ['expert']],
    ['from' => 'done', 'to' => 'todo', 'roles' => ['unknown']],
    ['from' => 'done', 'to' => 'todo', 'roles' => []],
    ['from' => 'done', 'to' => 'todo', 'roles' => ['ceo'], 'assignee_only' => 'false'],
] as $edge) {
    $invalid = $base;
    $invalid['transitions'][] = $edge;
    try {
        RoleWorkflow::preview($invalid, []);
        throw new RuntimeException('انتقال نامعتبر پذیرفته شد.');
    } catch (DomainException) {
        echo "PASS رد انتقال نامعتبر\n";
    }
}

$routed = $base;
$routed['transitions'][0]['routing'] = ['source'=>'bottom','target'=>'top','bend'=>['x'=>23.4,'y'=>190.8]];
$normal = RoleWorkflow::preview($routed, [])['draft'];
check($normal['transitions'][0]['routing'] === ['source'=>'bottom','target'=>'top','bend'=>['x'=>23.0,'y'=>191.0]], 'ذخیرهٔ مسیر و نقاط اتصال با مختصات نرمال‌شده');
foreach ([['source'=>'bad'],['target'=>[]],['bend'=>['x'=>-1,'y'=>1]],['bend'=>['x'=>INF,'y'=>2]],['bend'=>['x'=>1,'y'=>24001]],['bend'=>['x'=>'12','y'=>2]],['unexpected'=>true]] as $routing) {
    $bad=$base;$bad['transitions'][0]['routing']=$routing;$rejected=false;
    try { RoleWorkflow::preview($bad, []); } catch (DomainException $e) { $rejected=$e->getMessage()==='تنظیم مسیر اتصال معتبر نیست.'; }
    check($rejected, 'رد مسیر اتصال نامعتبر');
}
