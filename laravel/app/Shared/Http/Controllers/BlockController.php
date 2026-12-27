<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Http\Controllers;

use KarlixLaravel\Shared\Http\Controllers\Controller;
use KarlixLaravel\Shared\Domain\BlockService;

/**
 * «مسدود کردن» به‌جای حذف (تسک، پروژه) و پنجره‌ی «مسدودشده‌ها» — منطق در BlockService.
 * آدرس‌ها: POST /block/{kind}/{id}، POST /unblock/{kind}/{id}، GET /blocked/{kind} (kind: tasks|projects)
 */
final class BlockController extends Controller
{
    /** سقف مسدود/رفع مسدودی برای هر کاربر در دقیقه (مستندات پنل) */
    public const PER_MIN = 60;
    private const URL = ['tasks' => 'task', 'projects' => 'project'];
    private const BACK = ['task' => '/tasks', 'project' => '/projects'];
    private const TABLE = ['task' => 'tasks', 'project' => 'projects'];

    /** شناسه‌ی عمومی مسیر → id داخلی (ناموجود = ۴۰۴) */
    private function rid(string $kind, string $id): int
    {
        $n = \KarlixLaravel\Shared\Core\Pid::id(self::TABLE[$kind], $id);
        if ($n === null) {
            $this->fail('مورد یافت نشد.', 404);
        }
        return $n;
    }

    private function kind(string $k): string
    {
        $kind = self::URL[$k] ?? null;
        if ($kind === null) {
            $this->fail('نوع نامعتبر است.', 404);
        }
        return $kind;
    }

    public function block(string $k, string $id)
    {
        $kind = $this->kind($k);
        $this->rateLimit('block', self::PER_MIN);
        $res = BlockService::block($kind, $this->uid(), $this->rid($kind, $id));
        $this->respond($res['ok'], $res['message'], self::BACK[$kind], $res['ok'] ? ['data' => \KarlixLaravel\Shared\Core\Pid::tag((array) $res['data'], self::TABLE[$kind])] : []);
    }

    public function unblock(string $k, string $id)
    {
        $kind = $this->kind($k);
        $this->rateLimit('block', self::PER_MIN);
        $res = BlockService::unblock($kind, $this->uid(), $this->rid($kind, $id));
        $this->respond($res['ok'], $res['message'], self::BACK[$kind], $res['ok'] ? ['data' => \KarlixLaravel\Shared\Core\Pid::tag((array) $res['data'], self::TABLE[$kind])] : []);
    }

    public function index(string $k)
    {
        $kind = $this->kind($k);
        $this->ok('', BlockService::list($kind, $this->uid()));
    }
}
