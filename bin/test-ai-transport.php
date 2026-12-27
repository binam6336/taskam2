<?php
declare(strict_types=1);
namespace {
    if (PHP_SAPI !== 'cli') exit(1);
    // Isolated fixture: no application .env, database, or live provider credentials.
    function env(string $key, mixed $default = null): mixed
    {
        return ['AGNES_API_KEY' => 'fixture-only', 'AGNES_API_URL' => 'https://fixture.invalid/v1/chat/completions'][$key] ?? $default;
    }
    require dirname(__DIR__) . '/laravel/vendor/autoload.php';
    foreach (['CURLOPT_URL','CURLOPT_POST','CURLOPT_ENCODING','CURLOPT_POSTFIELDS','CURLOPT_RETURNTRANSFER','CURLOPT_HTTPHEADER','CURLOPT_CONNECTTIMEOUT','CURLOPT_TIMEOUT','CURLOPT_FOLLOWLOCATION','CURLOPT_SSL_VERIFYPEER','CURLOPT_SSL_VERIFYHOST','CURLOPT_PROTOCOLS','CURLOPT_MAXFILESIZE','CURLOPT_HEADERFUNCTION','CURLPROTO_HTTPS','CURLINFO_RESPONSE_CODE','CURLE_OPERATION_TIMEDOUT'] as $i => $name) {
        if (!defined($name)) define($name, 1000 + $i);
    }
    final class TransportFixture
    {
        public static int $inits = 0;
        public static array $requests = [], $responses = [];
        public static function init(): object
        {
            self::$inits++;
            return (object)['options' => [], 'response' => []];
        }
        public static function options(object $h, array $o): bool
        {
            $h->options = $o;
            self::$requests[] = $o;
            return true;
        }
        public static function exec(object $h): string|false
        {
            if (!self::$responses) throw new \RuntimeException('Unexpected provider call');
            $h->response = array_shift(self::$responses);
            foreach ($h->response['headers'] ?? [] as $header) ($h->options[CURLOPT_HEADERFUNCTION])($h, $header);
            return $h->response['body'] ?? '{}';
        }
    }
}
namespace KarlixLaravel\Shared\Domain\AI\Services {
    // The production transport resolves these namespaced functions; no socket is opened.
    function curl_init() { return \TransportFixture::init(); }
    function curl_setopt_array($h, $o) { return \TransportFixture::options($h, $o); }
    function curl_exec($h) { return \TransportFixture::exec($h); }
    function curl_errno($h) { return $h->response['errno'] ?? 0; }
    function curl_getinfo($h, $k) { return $h->response['http'] ?? 200; }
}
namespace {
    use KarlixLaravel\Shared\Domain\AI\Services\Agnes;
    function transportCheck(bool $ok, string $message): void
    {
        if (!$ok) throw new \RuntimeException($message);
        echo "PASS $message\n";
    }
    $post = new ReflectionMethod(Agnes::class, 'post');
    TransportFixture::$responses = [
        ['headers' => ["Retry-After: 3\r\n"]],
        ['headers' => ["Content-Type: application/json\r\n"]],
        ['http' => 401], ['http' => 403],
        ['http' => 429, 'headers' => ["Retry-After: 999\r\n"]],
        ['http' => 503], ['http' => 302],
        ['http' => 0, 'body' => false, 'errno' => CURLE_OPERATION_TIMEDOUT],
        ['http' => 0, 'body' => false, 'errno' => 7],
    ];
    $a = $post->invoke(null, '{"step":1}');
    $b = $post->invoke(null, '{"step":2}');
    $o = TransportFixture::$requests;
    transportCheck(TransportFixture::$inits === 1 && $a['retry_after'] === 3 && $b['retry_after'] === 0 && $o[1][CURLOPT_POSTFIELDS] === '{"step":2}', 'canonical transport reuses one handle and resets body / Retry-After per call');
    transportCheck(in_array('Expect:', $o[1][CURLOPT_HTTPHEADER], true) && in_array('Authorization: Bearer fixture-only', $o[1][CURLOPT_HTTPHEADER], true) && $o[1][CURLOPT_URL] === 'https://fixture.invalid/v1/chat/completions' && $o[1][CURLOPT_ENCODING] === '' && $o[1][CURLOPT_SSL_VERIFYHOST] === 2 && $o[1][CURLOPT_SSL_VERIFYPEER] && $o[1][CURLOPT_FOLLOWLOCATION] === false && $o[1][CURLOPT_PROTOCOLS] === CURLPROTO_HTTPS, 'fixture-only URL/key, compression and TLS/redirect safeguards retained');
    foreach (['auth','auth','rate_limited','server','bad_response','timeout','network'] as $expected) {
        $result = $post->invoke(null, '{}');
        transportCheck($result['error'] === $expected, 'provider failure mapped: ' . $expected);
        if ($expected === 'rate_limited') transportCheck($result['retry_after'] === 120, 'Retry-After bounded to 120 seconds');
    }
    transportCheck(TransportFixture::$inits === 1 && count(TransportFixture::$requests) === 9 && TransportFixture::$responses === [], 'all requests intercepted by canonical fixture; no real provider call');
    $usage = new ReflectionMethod(Agnes::class, 'usage');
    transportCheck($usage->invoke(null, ['usage'=>['prompt_tokens'=>7,'completion_tokens'=>3]]) === ['input'=>7,'output'=>3,'total'=>10], 'usage fallback computes total from input and output');
    transportCheck($usage->invoke(null, ['usage'=>['input_tokens'=>4,'output_tokens'=>2,'total_tokens'=>6]]) === ['input'=>4,'output'=>2,'total'=>6], 'alternative usage field names retained');
    transportCheck($usage->invoke(null, ['usage'=>['total_tokens'=>-1]]) === null && $usage->invoke(null, []) === null, 'invalid or missing usage rejected');
}
