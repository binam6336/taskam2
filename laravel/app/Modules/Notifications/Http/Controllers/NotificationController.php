<?php
declare(strict_types=1);

namespace KarlixLaravel\Modules\Notifications\Http\Controllers;

use KarlixLaravel\Shared\Http\Controllers\Controller;
use KarlixLaravel\Shared\Domain\Notifications\Services\NotificationCenter;

/** تنظیمات اطلاع‌رسانی حساب؛ مسیرهای قدیمی فهرست برای سازگاری حفظ شده‌اند. */
final class NotificationController extends Controller
{
    public function preferences(): void
    {
        $uid=(int)$this->user()['id'];
        $this->json(['status'=>'success','preferences'=>\KarlixLaravel\Shared\Domain\Notifications\Services\NotificationPreferences::get($uid)]);
    }
    public function savePreferences(): void
    {
        $key=$this->request->str('key',30);$value=$this->request->str('enabled',8);
        if(!array_key_exists($key,\KarlixLaravel\Shared\Domain\Notifications\Services\NotificationPreferences::DEFAULTS)||!in_array($value,['0','1'],true))$this->json(['status'=>'error','message'=>'تنظیم اطلاع‌رسانی معتبر نیست.'],422);
        $this->json(['status'=>'success','preferences'=>\KarlixLaravel\Shared\Domain\Notifications\Services\NotificationPreferences::set((int)$this->user()['id'],$key,$value==='1')]);
    }

    /** GET /notifications/feed?before=<pid> */
    public function feed(): void
    {
        $uid = (int) $this->user()['id'];
        $this->json(['status' => 'success'] + NotificationCenter::feed($uid, substr((string) ($this->request->query['before'] ?? ''), 0, 16)));
    }

    /** POST /notifications/read — id=<pid> یک اعلان، all=1 همه */
    public function read(): void
    {
        $uid = (int) $this->user()['id'];
        $all = $this->request->str('all', 2) === '1';
        $id = $this->request->str('id', 16);
        if (!$all && $id === '') {
            $this->json(['status' => 'error', 'message' => 'اعلان مشخص نشده است.'], 422);
        }
        $n = NotificationCenter::markRead($uid, $all ? null : $id);
        $this->json(['status' => 'success', 'changed' => $n, 'unread' => NotificationCenter::unread($uid)]);
    }
}
