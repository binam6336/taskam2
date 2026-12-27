<?php
declare(strict_types=1);
namespace KarlixLaravel\Modules\Admin\Http\Controllers;
use KarlixLaravel\Shared\Core\Audit;
use KarlixLaravel\Shared\Auth\Authentication as Auth;

use KarlixLaravel\Shared\Core\Crypto;
use KarlixLaravel\Shared\Database\DB;
use KarlixLaravel\Shared\Core\Impersonation;
use KarlixLaravel\Shared\Http\Response;
use KarlixLaravel\Shared\Core\ErrorText;
use KarlixLaravel\Shared\Core\PlaceholderText;
use KarlixLaravel\Shared\Core\Session;
use KarlixLaravel\Shared\Core\Validate;
use KarlixLaravel\Shared\Persistence\Repositories\ContentModel;
use KarlixLaravel\Shared\Persistence\Repositories\SidebarModel;
use KarlixLaravel\Shared\Persistence\Repositories\SupportModel;
use KarlixLaravel\Shared\Persistence\Repositories\UserModel;
use KarlixLaravel\Shared\Domain\Projects\Services\ProjectService;
use KarlixLaravel\Modules\Support\Services\SupportDesk;


final class SecurityController extends AdminController
{
    public function security()
    {
        $this->need('view_security');
        $this->rateLimit('admin_list', 60);
        $r = $this->request->query;
        $per = (int) ($r['per'] ?? self::USERS_PER_PAGE[0]);
        $per = in_array($per, self::USERS_PER_PAGE, true) ? $per : self::USERS_PER_PAGE[0];
        $adminId = (int) \KarlixLaravel\Shared\Core\Pid::id('users', (string) ($r['admin'] ?? ''));
        $userId = (int) \KarlixLaravel\Shared\Core\Pid::id('users', (string) ($r['u'] ?? ''));
        $kinds = ['all' => 'همه', 'enter' => 'ورود', 'exit' => 'خروج', 'change' => 'تغییرها'];
        $kind = isset($kinds[$r['kind'] ?? '']) ? (string) $r['kind'] : 'all';
        $w = ['1'];
        $p = [];
        if ($adminId > 0) {
            $w[] = 'l.admin_id = ?';
            $p[] = $adminId;
        }
        if ($userId > 0) {
            $w[] = 'l.target_id = ?';
            $p[] = $userId;
        }
        if ($kind !== 'all') {
            $w[] = $kind === 'change' ? "l.action IN ('create','update','delete')" : 'l.action = ?';
            if ($kind !== 'change') {
                $p[] = $kind;
            }
        }
        $where = ' WHERE ' . implode(' AND ', $w);
        $total = (int) DB::value('SELECT COUNT(*) FROM admin_logs l' . $where, $p);
        $pages = max(1, (int) ceil($total / $per));
        $page = min($pages, max(1, (int) ($r['page'] ?? 1)));
        $rows = DB::all('SELECT l.* FROM admin_logs l' . $where . ' ORDER BY l.created_at DESC, l.id DESC LIMIT ? OFFSET ?', array_merge($p, [$per, ($page - 1) * $per]));
        $opt = static fn(string $col) => array_map(static fn($u) => ['id' => pid('users', $u), 'name' => full_name($u), 'mobile' => $u['mobile']],
            DB::all("SELECT u.id, u.pid, u.first_name, u.last_name, u.mobile FROM users u WHERE u.id IN (SELECT DISTINCT $col FROM admin_logs) ORDER BY u.first_name, u.last_name"));
        $this->view('admin/security', [
            'items' => \KarlixLaravel\Shared\Core\AdminLog::present($rows), 'total' => $total, 'pg' => $page, 'pages' => $pages, 'per' => $per, 'perOptions' => self::USERS_PER_PAGE,
            'kinds' => $kinds, 'kind' => $kind, 'admins' => $opt('admin_id'), 'targets' => $opt('target_id'),
            'adminSel' => $adminId ? pid('users', $adminId) : '', 'userSel' => $userId ? pid('users', $userId) : '', 'supportUnread' => SupportModel::unreadForAdmin(),
        ], ['title' => 'امنیت', 'page' => 'admin-security'], 'admin');
    }

    public function encryptData()
    {
        $this->need('chat_encrypt');
        $this->rateLimit('encrypt_data', 5);
        if ($error = \KarlixLaravel\Shared\Core\ContentCipher::configurationError()) {
            \KarlixLaravel\Shared\Core\Log::warning('content_crypto.configuration_failed', \KarlixLaravel\Shared\Core\ContentCipher::diagnostics());
            $this->fail($error);
        }
        $queue = (new \KarlixLaravel\Shared\Domain\ContentEncryptionQueue())->start();
        $this->ok('صف رمزگذاری شروع شد.', ['queue' => $queue]);
    }

    public function encryptionStatus()
    {
        $this->need('chat_encrypt');
        $this->ok('', ['queue' => (new \KarlixLaravel\Shared\Domain\ContentEncryptionQueue())->status()]);
    }

    public function encryptionTick()
    {
        $this->need('chat_encrypt');
        $this->rateLimit('encrypt_tick', 30);
        \KarlixLaravel\Shared\Core\Session::release();
        $this->ok('', ['queue' => (new \KarlixLaravel\Shared\Domain\ContentEncryptionQueue())->tick()]);
    }

    public function chatEncrypt()
    {
        $this->need('chat_encrypt');
        if (!Crypto::configured()) {
            $this->fail('ENCODE_PASSWORD در .env تنظیم نشده یا کمتر از ۱۲ نویسه است (یا OpenSSL فعال نیست).');
        }
        $pending = "(message <> '' AND message NOT LIKE 'enc:v1:%') OR (attachment_name IS NOT NULL AND attachment_name <> '' AND attachment_name NOT LIKE 'enc:v1:%')";
        $start = time();
        $done = 0;
        while (time() - $start < 20) {
            $rows = DB::all("SELECT id, sender_id, receiver_id, message, attachment_name FROM chat_messages WHERE $pending ORDER BY id ASC LIMIT 300");
            if (!$rows) {
                break;
            }
            DB::transaction(static function () use ($rows, &$done): void {
                foreach ($rows as $r) {
                    $set = [];
                    if ($r['message'] !== '' && !Crypto::isEncoded($r['message'])) {
                        $set['message'] = \KarlixLaravel\Shared\Persistence\Repositories\ChatModel::seal($r['message'], (int) $r['sender_id'], (int) $r['receiver_id']);
                    }
                    if ($r['attachment_name'] !== null && $r['attachment_name'] !== '' && !Crypto::isEncoded($r['attachment_name'])) {
                        $set['attachment_name'] = \KarlixLaravel\Shared\Persistence\Repositories\ChatModel::seal($r['attachment_name'], (int) $r['sender_id'], (int) $r['receiver_id']);
                    }
                    if ($set) {
                        DB::update('chat_messages', $set, 'id = ?', [(int) $r['id']]);
                        $done++;
                    }
                }
            });
        }
        $left = (int) DB::value("SELECT COUNT(*) FROM chat_messages WHERE $pending");
        Audit::log($this->uid(), 'chat_encrypt_existing', ['done' => $done, 'left' => $left]);
        $this->respond(true, $left > 0 ? "$done پیام رمزگذاری شد؛ $left پیام باقی مانده است — دوباره بزنید." : "$done پیام رمزگذاری شد؛ همه‌ی پیام‌ها اکنون رمزشده‌اند.", '/admin/analysis');
    }

}
