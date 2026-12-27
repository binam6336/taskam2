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


final class ContentController extends AdminController
{
    public function contentSidebar()
    {
        $this->need('edit_sidebar');
        $pages = [];
        foreach (SidebarModel::pages() as $k => [$path, $icon, $label]) {
            $pages[] = ['key' => $k, 'path' => $path, 'icon' => $icon, 'label' => $label];
        }
        $this->view('admin/content_sidebar', [
            'menu' => SidebarModel::currentWithDesc(), 'pages' => $pages, 'custom' => SidebarModel::isCustom(),
            'options' => SidebarModel::options(), 'maxDesc' => SidebarModel::MAX_DESC, 'defaultDesc' => SidebarModel::descriptions(),
            'linkIcon' => SidebarModel::LINK_ICON, 'supportUnread' => SupportModel::unreadForAdmin(),
        ], ['title' => 'سایدبار', 'page' => 'admin-content-sidebar'], 'admin');
    }

    public function contentSidebarSave()
    {
        $this->need('edit_sidebar');
        $data = json_decode((string) $this->request->input('menu', ''), true);
        if (!is_array($data)) {
            $this->respond(false, 'داده‌ی سایدبار نامعتبر است.', '/admin/content/sidebar');
        }
        [$menu, $err] = SidebarModel::normalize($data);
        if ($err !== null) {
            $this->respond(false, $err, '/admin/content/sidebar');
        }
        if (!$menu) {
            $this->respond(false, 'سایدبار نمی‌تواند خالی باشد.', '/admin/content/sidebar');
        }
        SidebarModel::save($menu, $this->uid());
        SidebarModel::saveOptions(['show_desc' => $this->request->input('show_desc', '1') === '1'], $this->uid());
        Audit::log($this->uid(), 'content_updated', ['key' => 'sidebar.user']);
        $this->respond(true, 'سایدبار پنل کاربران ذخیره شد.', '/admin/content/sidebar');
    }

    public function contentSidebarReset()
    {
        $this->need('edit_sidebar');
        SidebarModel::reset();
        Audit::log($this->uid(), 'content_updated', ['key' => 'sidebar.user', 'reset' => true]);
        $this->respond(true, 'سایدبار به چیدمان پیش‌فرض برگشت.', '/admin/content/sidebar');
    }

    public function contentPlaceholders()
    {
        $this->need('edit_placeholders');
        $this->view('admin/content_placeholders', ['groups' => PlaceholderText::forAdmin(), 'supportUnread' => SupportModel::unreadForAdmin()],
            ['title' => 'Placeholder', 'page' => 'admin-content-ph'], 'admin');
    }

    public function contentPlaceholderSave(string $id)
    {
        $this->need('edit_placeholders');
        $err = PlaceholderText::save($id, (string) $this->request->input('body', ''), $this->uid());
        if ($err !== null) {
            $this->respond(false, $err, '/admin/content/placeholders');
        }
        Audit::log($this->uid(), 'content_updated', ['key' => PlaceholderText::PREFIX . $id]);
        $this->respond(true, 'متن «' . $id . '» ذخیره شد.', '/admin/content/placeholders');
    }

    public function contentErrors()
    {
        $this->need('edit_errors');
        $this->view('admin/content_errors', ['groups' => ErrorText::forAdmin(), 'supportUnread' => SupportModel::unreadForAdmin()],
            ['title' => 'خطاها', 'page' => 'admin-content-errors'], 'admin');
    }

    public function contentErrorSave(string $id)
    {
        $this->need('edit_errors');
        $err = ErrorText::save($id, (string) $this->request->input('body', ''), $this->uid());
        if ($err !== null) {
            $this->respond(false, $err, '/admin/content/errors');
        }
        Audit::log($this->uid(), 'content_updated', ['key' => ErrorText::PREFIX . $id]);
        $this->respond(true, 'متن خطای «' . $id . '» ذخیره شد.', '/admin/content/errors');
    }

    public function contentTour()
    {
        $this->need('edit_tour');
        $this->view('admin/content_tour', ['groups' => ContentModel::tourForAdmin(), 'supportUnread' => SupportModel::unreadForAdmin()],
            ['title' => 'تور آموزشی', 'page' => 'admin-content-tour'], 'admin');
    }

    public function contentBoard()
    {
        $this->need('edit_board');
        $this->view('admin/content_board', ['custom' => \KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::templateIsCustom(), 'supportUnread' => SupportModel::unreadForAdmin()],
            ['title' => 'بورد پیش‌فرض', 'page' => 'admin-content-board'], 'admin');
    }

    public function contentBoardData()
    {
        $this->need('edit_board');
        $this->ok('', \KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::editorData(\KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::template()));
    }

    public function contentBoardSave()
    {
        $this->need('edit_board');
        $cfg = json_decode((string) $this->request->input('config', ''), true);
        $reset = (string) $this->request->input('reset', '') === '1';
        if (!$reset && !is_array($cfg)) {
            $this->respond(false, 'داده‌ی بورد نامعتبر است.', '/admin/content/board');
        }
        [$ok, $msg] = \KarlixLaravel\Shared\Domain\Workflows\Services\BoardConfig::saveTemplate($this->uid(), is_array($cfg) ? $cfg : [], $reset);
        $this->respond($ok, $msg, '/admin/content/board');
    }

    public function contentTourSave(string $id)
    {
        $this->need('edit_tour');
        if (!array_key_exists($id, ContentModel::tourDefs())) {
            $this->respond(false, 'متن یافت نشد.', '/admin/content/tour');
        }
        $body = trim(str_replace("\r\n", "\n", (string) $this->request->input('body', '')));
        if ($body === '') {
            $this->respond(false, 'متن نمی‌تواند خالی باشد.', '/admin/content/tour');
        }
        if (mb_strlen($body) > ContentModel::MAX_LEN) {
            $this->respond(false, 'متن حداکثر ' . fa_num(ContentModel::MAX_LEN) . ' نویسه است.', '/admin/content/tour');
        }
        ContentModel::setTour($id, $body, $this->uid());
        Audit::log($this->uid(), 'content_updated', ['key' => 'tour.' . $id]);
        $this->respond(true, 'متن «' . $id . '» ذخیره شد.', '/admin/content/tour');
    }

    public function sidePanels()
    {
        $this->needSidePanels();
        $this->view('admin/side_panels', ['panels' => \KarlixLaravel\Modules\Admin\Services\SidePanels::listing(), 'cryptoReady' => \KarlixLaravel\Shared\Core\ContentCipher::enabled(),
            'supportUnread' => SupportModel::unreadForAdmin()], ['title' => 'پنل‌های جانبی', 'page' => 'admin-side-panels'], 'admin');
    }

    public function sidePanelSave(string $panel = '')
    {
        $this->needSidePanels();
        $this->rateLimit('admin_side_panels_write', 30);
        $data = [];
        foreach (['title', 'url', 'description', 'username', 'password'] as $field) {
            $data[$field] = $this->request->input($field, '');
        }
        foreach (['username', 'password'] as $field) { $data['clear_' . $field] = $this->request->input('clear_' . $field) === '1'; }
        $id = \KarlixLaravel\Modules\Admin\Services\SidePanels::save($panel === '' ? null : $panel, $data, $this->uid());
        Audit::log($this->uid(), 'side_panel_saved', ['panel' => $id]);
        $this->respond(true, 'پنل جانبی ذخیره شد.', '/admin/side-panels');
    }

    public function sidePanelCredentials(string $panel)
    {
        $this->needSidePanels();
        $this->rateLimit('admin_side_panels_reveal', 20);
        $credentials = \KarlixLaravel\Modules\Admin\Services\SidePanels::credentials($panel);
        Audit::log($this->uid(), 'side_panel_revealed', ['panel' => $panel]);
        header('Cache-Control: no-store, private');
        \KarlixLaravel\Shared\Http\Response::json(['status' => 'success', 'data' => $credentials]);
    }

    public function sidePanelDelete(string $panel)
    {
        $this->needSidePanels();
        $this->rateLimit('admin_side_panels_write', 30);
        \KarlixLaravel\Modules\Admin\Services\SidePanels::delete($panel);
        Audit::log($this->uid(), 'side_panel_deleted', ['panel' => $panel]);
        $this->respond(true, 'پنل جانبی حذف شد.', '/admin/side-panels');
    }

    private function needSidePanels(): void
    {
        if (!Auth::isSuperAdmin()) { $this->fail('فقط مدیر کل به پنل‌های جانبی دسترسی دارد.', 403); }
        $this->denyImpersonation('/admin');
    }

}
