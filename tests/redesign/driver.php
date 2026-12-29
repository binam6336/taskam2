<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__,2).'/laravel/bootstrap/app.php';
require BASE_PATH.'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
$in=json_decode($argv[1]??'{}',true);
$u=DB::one('SELECT id,pid,mobile,tour FROM users WHERE mobile=?',[(string)($in['mobile']??'')]);
if(!$u || !str_starts_with($u['mobile'],'09987'))throw new RuntimeException('test account required');
if(($in['action']??'')==='activate'){
 DB::update('users',['status'=>'active','task_quota_tier'=>'professional'],'id=?',[$u['id']]);
 $p=DB::one('SELECT id,pid FROM projects WHERE user_id=? ORDER BY id LIMIT 1',[$u['id']]);
 echo json_encode(['user'=>$u['pid'],'tour'=>$u['tour'],'project'=>$p['pid']??null]);
}elseif(($in['action']??'')==='restrict-board'){
 DB::update('users',['task_quota_tier'=>'normal'],'id=?',[$u['id']]);echo '{}';
}elseif(($in['action']??'')==='cleanup'){DB::run('DELETE FROM users WHERE id=?',[$u['id']]);echo '{}';}
else echo json_encode(['tour'=>$u['tour']]);
