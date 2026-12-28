<?php
declare(strict_types=1);

namespace KarlixLaravel\Shared\Domain;

/** کمک‌کننده‌ی صفحات مستندات: هایلایت JSON، استخراج جدول فیلدها، ساخت نمونه‌ی درخواست/خطا. */
final class DocsHelper
{
    private const NOT_FOUND = [
        'tasks'      => ['TASK_NOT_FOUND', 'تسک یافت نشد.'],
        'texts'      => ['TEXT_NOT_FOUND', 'متن یافت نشد.'],
        'colleagues' => ['COLLEAGUE_NOT_FOUND', 'همکار یافت نشد.'],
        'projects'   => ['PROJECT_NOT_FOUND', 'پروژه یافت نشد یا دسترسی ندارید.'],
    ];

    public static function pretty($data): string
    {
        return (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function slug(array $ep): string
    {
        if ($ep['method'] === 'POST' && $ep['path'] === '/projects/{project}/meetings') return 'create';
        $parts = array_values(array_filter(explode('/', (string) $ep['path']), static fn($p) => $p !== ''));
        return $parts ? (string) end($parts) : 'index';
    }

    public static function url(string $group, array $ep): string
    {
        return url('/docs/' . $group . '/' . self::slug($ep));
    }

    /** JSON → HTML هایلایت‌شده؛ هر خط یک <span class="l"> (شماره‌ی خط با CSS counter). */
    public static function highlight(string $json): string
    {
        $out = '';
        foreach (explode("\n", $json) as $line) {
            $h = '';
            $pos = 0;
            if (preg_match_all('/("(?:\\\\.|[^"\\\\])*")(\s*:)?|\b(true|false|null)\b|(-?\b\d+(?:\.\d+)?\b)/u', $line, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($m as $t) {
                    $full = $t[0][0];
                    $off = $t[0][1];
                    $h .= e(substr($line, $pos, $off - $pos));
                    if (isset($t[1]) && $t[1][1] !== -1 && $t[1][0] !== '') {
                        $isKey = isset($t[2]) && $t[2][1] !== -1 && $t[2][0] !== '';
                        $h .= '<span class="' . ($isKey ? 'tok-k' : 'tok-s') . '">' . e($t[1][0]) . '</span>' . ($isKey ? e($t[2][0]) : '');
                    } elseif (isset($t[3]) && $t[3][1] !== -1 && $t[3][0] !== '') {
                        $h .= '<span class="tok-b">' . e($t[3][0]) . '</span>';
                    } else {
                        $h .= '<span class="tok-n">' . e($t[4][0]) . '</span>';
                    }
                    $pos = $off + strlen($full);
                }
            }
            $h .= e(substr($line, $pos));
            $out .= '<span class="l">' . ($h === '' ? ' ' : $h) . '</span>';
        }
        return $out;
    }

    /** بلوک کد با شماره‌ی خط، برچسب زبان و دکمه‌ی کپی. */
    public static function codeBox(string $json, string $lang = 'json'): string
    {
        return '<div class="codebox"><div class="code-bar"><span class="code-lang">' . e($lang) . '</span><button type="button" class="btn btn-xs" data-copy-raw><i class="fa-regular fa-copy"></i> کپی</button></div>'
            . '<pre class="code" data-raw="' . e($json) . '">' . self::highlight($json) . '</pre></div>';
    }

    /** @return array<int,array{0:string,1:string}> ردیف‌های [مسیر فیلد، نوع] */
    public static function flatten($v, string $path = '', array &$rows = []): array
    {
        if (!is_array($v)) {
            return $rows;
        }
        $isList = $v === [] || array_keys($v) === range(0, count($v) - 1);
        if ($isList) {
            if ($path !== '') {
                $rows[] = [$path, 'array'];
            }
            if ($v !== [] && is_array($v[0])) {
                self::flatten($v[0], $path . '[]', $rows);
            }
            return $rows;
        }
        if ($path !== '') {
            $rows[] = [$path, 'object'];
        }
        foreach ($v as $k => $c) {
            $p = $path === '' ? (string) $k : $path . '.' . $k;
            if (is_array($c)) {
                self::flatten($c, $p, $rows);
            } else {
                $rows[] = [$p, self::type($c)];
            }
        }
        return $rows;
    }

    private static function type($v): string
    {
        if (is_bool($v)) {
            return 'boolean';
        }
        if (is_int($v)) {
            return 'integer';
        }
        if (is_float($v)) {
            return 'number';
        }
        if ($v === null) {
            return 'null';
        }
        return 'string';
    }

    public static function describe(array $fields, string $group, string $path): string
    {
        $last = (string) preg_replace('/\[\]$/', '', (string) substr(strrchr('.' . $path, '.'), 1));
        return (string) ($fields['groups'][$group][$last] ?? $fields['common'][$last] ?? '—');
    }

    private static function sampleValue(array $p)
    {
        $n = $p['name'];
        if (array_key_exists('example', $p)) return $p['example'];
        if (($p['default'] ?? null) !== null) return $p['default'];
        if ($n === 'id' || $n === 'row_id' || in_array($n, ['project','meeting','before','after'],true) || str_ends_with($n, '_id')) return 'k7m2x9qa4rtd';
        if (in_array($n, ['ids','invitees','user_ids'], true)) return ['k7m2x9qa4rtd'];
        $map = [
            'mobile' => '09123456789', 'email' => 'user@example.com', 'due_date' => '2026-11-05', 'due_time' => '14:30', 'priority' => 'medium',
            'title' => 'عنوان نمونه', 'description' => 'توضیحات نمونه', 'first_name' => 'سارا', 'last_name' => 'محمدی', 'store' => 'فروشگاه نمونه',
            'website' => 'https://example.com', 'content' => 'متن نمونه', 'note' => 'یادداشت نمونه', 'max_members' => 10, 'sort_order' => 0,
            'status'=>'todo', 'mode'=>'audio', 'reason_category'=>'unclear', 'return_to'=>'todo', 'raised'=>'1', 'accept'=>'1', 'action'=>'accept', 'client_ref'=>'example_message_0123456789', 'ref'=>'0123456789abcdef0123456789abcdef', 'body'=>'پیام نمونه',
        ];
        if (array_key_exists($n, $map)) {
            return $map[$n];
        }
        if ($p['type'] === 'object') return (object)[];
        if ($p['type'] === 'integer') {
            return 1;
        }
        if ($p['type'] === 'boolean') {
            return true;
        }
        if ($p['type'] === 'array') {
            return [];
        }
        return 'مقدار نمونه';
    }

    /** بدنه‌ی JSON نمونه‌ی درخواست (فقط پارامترهای body). */
    public static function sampleBody(array $ep): array
    {
        $out = [];
        $extra = 0;
        foreach ($ep['params'] as $p) {
            if ($p['in'] !== 'body') {
                continue;
            }
            if ($p['required'] || $extra < 2) {
                $out[$p['name']] = self::sampleValue($p);
                if (!$p['required']) {
                    $extra++;
                }
            }
        }
        return $out;
    }

    /** query-string نمونه: پارامترهای الزامی + limit. */
    public static function sampleQuery(array $ep): array
    {
        $q = [];
        foreach ($ep['params'] as $p) {
            if ($p['in'] === 'query' && ($p['required'] || $p['name'] === 'limit')) {
                $q[$p['name']] = $p['name'] === 'limit' ? 20 : self::sampleValue($p);
            }
        }
        return $q;
    }

    /** نمونه‌های پاسخ خطا مرتبط با endpoint. @return array<int,array{0:string,1:array}> */
    public static function errors(array $ep, string $group): array
    {
        $env = static fn(string $msg, string $code): array => ['success' => false, 'status' => 'error', 'message' => $msg, 'error_code' => $code];
        $out = [['401', $env('توکن نامعتبر یا غیرفعال است.', 'TOKEN_INVALID')],
            ['429', $env('تعداد درخواست‌ها بیش از حد مجاز است.', 'RATE_LIMITED')]];
        if ($ep['method'] === 'POST') {
            if (empty($ep['read_only'])) $out[] = ['403', $env('این توکن فقط خواندنی است و اجازه‌ی تغییر داده ندارد.', 'TOKEN_READ_ONLY')];
            $out[] = ['419', $env('توکن CSRF نامعتبر است (برای نشست مرورگر هدر X-CSRF-Token لازم است).', 'CSRF_MISMATCH')];
        }
        // نمونه‌های اعتبارسنجی از قرارداد اجراشده می‌آیند؛ نام فیلد مبنای ساخت کد خطای فرضی نیست.
        foreach ($ep['errors'] ?? [] as $error) $out[] = [(string)$error['http'], $env($error['message'], $error['code']) + (isset($error['data']) ? ['data'=>$error['data']] : [])];
        return $out;
    }

    /** نوع OpenAPI پارامتر: شناسه‌ها از v5.0 رشته‌اند (شناسه‌ی عمومی ۱۲ نویسه‌ای) */
    private static function oaType(array $p): array
    {
        $n = $p['name'];
        if ($n === 'id' || str_ends_with($n, '_id')) {
            return ['type' => 'string', 'example' => 'k7m2x9qa4rtd'];
        }
        if ($p['type'] === 'array') {
            return ['type' => 'array', 'items' => ['type' => in_array($n, ['members', 'user_ids', 'view_users', 'ids'], true) ? 'string' : 'string']];
        }
        $t = ['integer' => 'integer', 'boolean' => 'boolean', 'number' => 'number', 'object' => 'object'][$p['type']] ?? 'string';
        $o = ['type' => $t];
        $ex = self::sampleValue($p);
        if (!is_array($ex)) {
            $o['example'] = $ex;
        }
        foreach (['minimum','maximum','enum'] as $constraint) if (array_key_exists($constraint, $p)) $o[$constraint] = $p[$constraint];
        return $o;
    }

    /** پوشش مشترک نمونهٔ پاسخ برای مستندات و Swagger. */
    public static function success(array $ep): array
    {
        return ($ep['response_meta'] ?? []) + ['success'=>true,'status'=>'success','data'=>$ep['example']];
    }

    /**
     * سند OpenAPI 3.0 از config/api_spec.php (+ توضیح فیلدها از api_fields.php) برای «تست API» (Swagger، v7.8).
     * همان منبع صفحه‌های /docs؛ هر تغییر API فقط در api_spec.php لازم است.
     */
    public static function openapi(array $spec, array $fields, string $baseUrl): array
    {
        $paths = [];
        $tags = [];
        foreach ($spec['groups'] as $g) {
            $tags[] = ['name' => $g['title'], 'description' => $g['desc'] ?? ''];
            foreach ($g['endpoints'] as $ep) {
                $op = ['tags' => [$g['title']], 'summary' => mb_strimwidth((string) $ep['summary'], 0, 120, '…'), 'description' => (string) ($ep['description'] ?? $ep['summary']) . "\n\n" . ($ep['authentication'] ?? '') . "\n" . ($ep['authorization'] ?? ''),
                    'operationId' => strtolower($ep['method']) . '_' . trim((string) preg_replace('/[^a-z0-9]+/i', '_', $ep['path']), '_') ?: 'root'];
                $params = [];
                $props = [];
                $req = [];
                foreach ($ep['params'] as $p) {
                    $schema = self::oaType($p);
                    $desc = (string) $p['desc'] . ($p['default'] !== null ? ' (پیش‌فرض: ' . $p['default'] . ')' : '');
                    if (in_array($p['in'], ['query', 'path'], true)) {
                        $params[] = ['name' => $p['name'], 'in' => $p['in'], 'required' => (bool) $p['required'], 'description' => $desc, 'schema' => $schema];
                    } else {
                        $props[$p['name']] = $schema + ['description' => $desc];
                        if ($p['required']) {
                            $req[] = $p['name'];
                        }
                    }
                }
                if ($params) {
                    $op['parameters'] = $params;
                }
                if ($props) {
                    $body = ['type' => 'object', 'properties' => $props];
                    if ($req) {
                        $body['required'] = $req;
                    }
                    $op['requestBody'] = ['required' => (bool) $req, 'content' => ['application/json' => ['schema' => $body, 'example' => (object) self::sampleBody($ep)]]];
                }
                $op['responses'] = ['200' => ['description' => 'موفق', 'content' => ['application/json' => ['example' => self::success($ep)]]]];
                if (isset($ep['response_meta'])) {
                    $op['responses']['200']['content']['application/json']['schema'] = ['type'=>'object','required'=>['pages','currentpage','success','status','data'],'properties'=>[
                        'pages'=>['type'=>'integer','minimum'=>0,'description'=>$fields['common']['pages']],
                        'currentpage'=>['type'=>'integer','minimum'=>1,'description'=>$fields['common']['currentpage']],
                        'success'=>['type'=>'boolean'],'status'=>['type'=>'string'],'data'=>['type'=>'object'],
                    ]];
                }
                foreach (self::errors($ep, $g['id']) as [$code, $json]) {
                    if (!isset($op['responses'][$code])) $op['responses'][$code] = ['description' => 'خطای درخواست', 'content' => ['application/json' => ['examples' => []]]];
                    $exampleKey = $json['error_code'];
                    while (isset($op['responses'][$code]['content']['application/json']['examples'][$exampleKey])) $exampleKey .= '_example';
                    $op['responses'][$code]['content']['application/json']['examples'][$exampleKey] = ['summary' => $json['message'], 'value' => $json];
                }
                $paths[$ep['path']][strtolower($ep['method'])] = $op;
            }
        }
        return [
            'openapi' => '3.0.3',
            'info' => ['title' => (string) ($spec['meta']['title'] ?? 'Karlix API'), 'version' => (string) ($spec['meta']['version'] ?? 'v1'),
                'description' => 'تست زنده‌ی API کارلیکس. بالای صفحه توکن را وارد کنید یا با موبایل و رمز پنل یک توکن موقت بسازید؛ بعد هر endpoint را باز کنید و «Try it out» را بزنید.'],
            'servers' => [['url' => $baseUrl]],
            'tags' => $tags,
            'components' => ['securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'توکن API (پنل ← توکن‌های API)']]],
            'security' => [['bearerAuth' => []]],
            'paths' => $paths,
        ];
    }
}
