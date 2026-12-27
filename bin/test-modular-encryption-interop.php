<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Core\{Crypto,ContentCipher,Env};
if (!str_ends_with((string)env('DB_NAME'),'_test')) exit(1);
// الگوریتم نسخهٔ مبدأ فقط در فرآیند تست مستقل و با کلید عمومیِ ساختگی بارگذاری می‌شود.
$source=shell_exec('git show c983250:app/Core/Crypto.php');
if(!is_string($source)||!str_contains($source,'namespace App\\Core;'))throw new RuntimeException('Baseline cipher source missing');
$source=str_replace('namespace App\\Core;','namespace KarlixMigrationCipherBaseline; use KarlixLaravel\\Shared\\Core\\Env;',$source);
$file=tempnam(STORAGE_PATH.'/cache','cipher-baseline-');$config=tempnam(STORAGE_PATH.'/cache','cipher-test-config-');
try {
 file_put_contents($file,$source);require $file;
 $key='Karlix-Migration-Fixture-Only-2026';$plain="متن رمزگذاری‌شدهٔ آزمایشی\n- [x] نمونه";
 $old=\KarlixMigrationCipherBaseline\Crypto::encode($plain,$key,'karlix-content-v1');
 if(Crypto::decode($old,$key,'karlix-content-v1')!==$plain)throw new RuntimeException('Old ciphertext unreadable');
 $new=Crypto::encode($plain,$key,'karlix-content-v1');
 if(\KarlixMigrationCipherBaseline\Crypto::decode($new,$key,'karlix-content-v1')!==$plain)throw new RuntimeException('Rollback ciphertext unreadable');
 echo "PASS baseline/modular cipher format interoperates in both directions\n";
 file_put_contents($config,"ENCODE_PASSWORD=$key\ndecode_key=$key\n");Env::load($config);
 if(ContentCipher::open('data:v1:'.$old)!==$plain)throw new RuntimeException('Legacy field envelope incompatible');
 echo "PASS existing encrypted field envelope decoded; no database row or deployment key changed\n";
} finally { @unlink($file);@unlink($config); }
