<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Http\Controllers;
use KarlixLaravel\Shared\Http\Response;
use KarlixLaravel\Shared\Core\Pid;
use KarlixLaravel\Shared\Core\Request;

/** پایه‌ی کنترلرهای API: قالب یکسان پاسخ { success, status, message?, data? , error_code? } */
abstract class ApiController extends \Illuminate\Routing\Controller
{
    protected int $uid;

    protected Request $request;

    public function __construct(Request $request)
    {
        $this->request = $request;
        $this->uid = (int) ($request->params['_api_user'] ?? 0);
    }

    protected function ok($data = null, string $message = '', int $http = 200, array $meta = [])
    {
        $out = $meta + ['success' => true, 'status' => 'success'];
        if ($message !== '') {
            $out['message'] = $message;
        }
        if ($data !== null) {
            $out['data'] = $data;
        }
        Response::json($out, $http);
    }

    protected function err(string $message, int $http = 400, string $code = '')
    {
        $out = ['success' => false, 'status' => 'error', 'message' => $message];
        if ($code !== '') {
            $out['error_code'] = $code;
        }
        Response::json($out, $http);
    }

    /** تبدیل نتیجه‌ی Service به پاسخ API (اعتبارسنجی = 400 مطابق قرارداد نسخه‌ی ۱). */
    protected function fromService(array $res, ?callable $map = null)
    {
        if (!$res['ok']) {
            $http = $res['http'] === 422 ? 400 : $res['http'];
            $this->err($res['message'], $http, $res['code']);
        }
        $data = $res['data'];
        if ($map !== null && $data !== null) {
            $data = $map($data);
        }
        $this->ok($data, $res['message'], $res['http'] === 201 ? 200 : $res['http']);
    }

    /** جدول شناسه‌ی پارامتر id این کنترلر (شناسه‌ی عمومی؛ v5.0) */
    protected const TABLE = '';

    /** پارامتر id (شناسه‌ی عمومی ۱۲ نویسه‌ای) → id داخلی؛ عدد یا شناسه‌ی ناموجود = INVALID_ID / NOT_FOUND */
    protected function id(?string $table = null): int
    {
        return $this->resolveId($this->request->query['id'] ?? $this->request->input('id', ''), $table);
    }

    /** حل شناسه از منبع صریح؛ اندپوینت JSON نباید به query fallback کند. */
    protected function resolveId(mixed $raw, ?string $table = null): int
    {
        if ($raw !== null && !is_string($raw) && !is_int($raw)) {
            $this->err('پارامتر id نامعتبر است؛ شناسه‌ها رشته‌ی ۱۲ نویسه‌ای‌اند (نه عدد).', 400, 'INVALID_ID');
        }
        $raw = (string) $raw;
        if (trim($raw) === '') {
            $this->err('پارامتر id الزامی است.', 400, 'INVALID_ID');
        }
        if (!Pid::valid(strtolower(trim($raw)))) {
            $this->err('پارامتر id نامعتبر است؛ شناسه‌ها رشته‌ی ۱۲ نویسه‌ای‌اند (نه عدد).', 400, 'INVALID_ID');
        }
        $id = Pid::id($table ?? static::TABLE, $raw);
        if ($id === null) {
            $this->err('موردی با این شناسه یافت نشد.', 404, 'NOT_FOUND');
        }
        return $id;
    }

    protected function paging(int $defaultLimit = 100): array
    {
        $q = $this->request->query;
        return [min(200, max(1, (int) ($q['limit'] ?? $defaultLimit))), max(0, (int) ($q['offset'] ?? 0))];
    }

    protected function body(): array
    {
        return $this->request->all();
    }
}
