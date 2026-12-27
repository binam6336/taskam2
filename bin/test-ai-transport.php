<?php
declare(strict_types=1);
namespace {
require dirname(__DIR__).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
foreach(['CURLOPT_URL','CURLOPT_POST','CURLOPT_ENCODING','CURLOPT_POSTFIELDS','CURLOPT_RETURNTRANSFER','CURLOPT_HTTPHEADER','CURLOPT_CONNECTTIMEOUT','CURLOPT_TIMEOUT','CURLOPT_FOLLOWLOCATION','CURLOPT_SSL_VERIFYPEER','CURLOPT_SSL_VERIFYHOST','CURLOPT_PROTOCOLS','CURLOPT_MAXFILESIZE','CURLOPT_HEADERFUNCTION','CURLPROTO_HTTPS','CURLINFO_RESPONSE_CODE','CURLE_OPERATION_TIMEDOUT']as$i=>$name)if(!defined($name))define($name,1000+$i);
final class TransportFixture{
 public static int $inits=0;public static array $requests=[];
 public static function init():object{self::$inits++;return (object)['n'=>0,'options'=>[]];}
 public static function options(object $h,array $o):bool{$h->options=$o;self::$requests[]=$o;return true;}
 public static function exec(object $h):string{$h->n++;($h->options[CURLOPT_HEADERFUNCTION])($h,$h->n===1?"Retry-After: 3\r\n":"Content-Type: application/json\r\n");return '{}';}
}
}
namespace App\Services\Karlix {
function curl_init(){return \TransportFixture::init();}function curl_setopt_array($h,$o){return \TransportFixture::options($h,$o);}function curl_exec($h){return \TransportFixture::exec($h);}function curl_errno($h){return 0;}function curl_getinfo($h,$k){return 200;}
}
namespace KarlixLaravel\Services\Karlix {
function curl_init(){return \TransportFixture::init();}function curl_setopt_array($h,$o){return \TransportFixture::options($h,$o);}function curl_exec($h){return \TransportFixture::exec($h);}function curl_errno($h){return 0;}function curl_getinfo($h,$k){return 200;}
}
namespace {
foreach(['App','KarlixLaravel']as$ns){$post=new ReflectionMethod($ns.'\\Services\\Karlix\\Agnes','post');$n=TransportFixture::$inits;$a=$post->invoke(null,'{"step":1}');$b=$post->invoke(null,'{"step":2}');$o=array_slice(TransportFixture::$requests,-2);
 if(TransportFixture::$inits!==$n+1||$a['retry_after']!==3||$b['retry_after']!==0||$o[1][CURLOPT_POSTFIELDS]!=='{"step":2}'||!in_array('Expect:',$o[1][CURLOPT_HTTPHEADER],true)||$o[1][CURLOPT_ENCODING]!==''||$o[1][CURLOPT_SSL_VERIFYHOST]!==2||!$o[1][CURLOPT_SSL_VERIFYPEER]||$o[1][CURLOPT_FOLLOWLOCATION]!==false||$o[1][CURLOPT_PROTOCOLS]!==CURLPROTO_HTTPS)throw new RuntimeException('transport regression');
 echo "PASS $ns: one handle for two model steps, fresh body and Retry-After per call, compressed response accepted, TLS and redirect safeguards retained (transport fixture, no network)\n";
}
}
