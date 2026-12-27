<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__,2).'/laravel/bootstrap/app.php';
use KarlixLaravel\Shared\Database\DB;
if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);
$a=json_decode($argv[1]??'{}',true);
if(($a['action']??'')==='promote'){
 $id=KarlixLaravel\Shared\Core\Pid::id('users',$a['pid']);
 if(DB::value('SELECT first_name FROM users WHERE id=?',[$id])!=='آزمون برند')exit(1);
 DB::update('users',['role'=>'admin','admin_role'=>'internal','admin_permissions'=>'["view_users","add_user","edit_user","toggle_status"]'],'id=?',[$id]);echo '{}';
}elseif(($a['action']??'')==='state'){
 if(!preg_match('/^099[0-9]{8}$/D',$a['mobile']??''))exit(1);
 $u=DB::one('SELECT id,pid,mobile,first_name,last_name,role,admin_role,status,task_quota_tier FROM users WHERE mobile=?',[$a['mobile']]);
 if($u&&!str_starts_with($u['first_name'],'معماری آزمایشی'))exit(1);
 echo json_encode($u);
}
