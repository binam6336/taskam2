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


final class SupportManagementController extends AdminController
{
    private function desk(?array $ticket): void
    {
        $this->view('support/desk', SupportDesk::data(true, $this->uid(), $this->request, $ticket) + ['supportUnread' => SupportModel::unreadForAdmin()],
            ['title' => $ticket ? 'تیکت #' . pid('support_tickets', $ticket) : 'پشتیبانی', 'page' => 'admin-support', 'bodyClass' => 'page-desk'], 'admin');
    }

    private function ticket(string $id): array
    {
        $t = SupportModel::find((int) $id);
        if ($t === null) {
            $this->abort(404, 'تیکت یافت نشد.', 'NOT_FOUND');
        }
        return $t;
    }

    public function support()
    {
        $this->need('support_view');
        $this->desk(null);
    }

    public function supportShow(string $id)
    {
        $this->need('support_view');
        $this->desk($this->ticket($id));
    }

    public function supportReply(string $id)
    {
        $this->need('support_reply');
        $t = $this->ticket($id);
        [$ok, $msg] = SupportModel::addMessage($t, $this->uid(), 'admin', $this->request->str('message', SupportModel::MSG_MAX), $this->request->file('attachment'));
        $this->respond($ok, $msg, '/admin/support/' . pid('support_tickets', $id));
    }

    public function supportStatus(string $id)
    {
        $this->need('support_manage');
        $t = $this->ticket($id);
        $s = Validate::enum($this->request->input('status'), ['open', 'in_progress', 'answered', 'closed'], '');
        if ($s === '') {
            $this->respond(false, 'وضعیت نامعتبر است.', '/admin/support/' . pid('support_tickets', $id));
        }
        DB::run('UPDATE support_tickets SET status = ?, closed_at = ' . ($s === 'closed' ? 'NOW()' : 'NULL') . ' WHERE id = ?', [$s, (int) $t['id']]);
        $labels = ['open' => 'تیکت دوباره باز شد.', 'in_progress' => 'تیکت «در حال انجام» شد.', 'answered' => 'وضعیت تیکت تغییر کرد.', 'closed' => 'تیکت بسته شد.'];
        $this->respond(true, $labels[$s], '/admin/support/' . pid('support_tickets', $id));
    }

    public function supportDelete(string $id)
    {
        $this->need('support_manage');
        SupportModel::delete((int) $this->ticket($id)['id']);
        $this->respond(true, 'تیکت حذف شد.', '/admin/support');
    }

}
