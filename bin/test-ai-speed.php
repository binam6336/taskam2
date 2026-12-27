<?php
declare(strict_types=1);
require dirname(__DIR__).'/laravel/bootstrap/app.php';require BASE_PATH.'/laravel/bootstrap/app.php';
function speedCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
use KarlixLaravel\Shared\Core\TaskCompletionIntent as I;
$targets=[['key'=>'done']];
speedCheck(I::plan('اکی شده، ببند تسک رو',$targets)!==null,'explicit completion recognized');
speedCheck(I::plan('تکمیل کن تسک رو',$targets)!==null&&I::plan('تکمیل کن تسک رو',[])===null,'explicit complete obeys workflow targets');
foreach(['ببندش','اکی نشده ببند تسک رو','اکی شده ببند تسک رو ولی اول تاریخش رو عوض کن','اکی شده ببند تسک رو؟','متن رو بنویس: اکی شده ببند تسک رو']as$ask)speedCheck(I::plan($ask,$targets)===null,'ambiguous/compound/quoted text uses model: '.$ask);
speedCheck(I::plan('اکی شده ببند تسک رو',[])===null,'no fast completion without allowed done');
foreach(['App','KarlixLaravel']as$ns){
 $class=$ns.'\\Services\\Karlix\\BoardContext';$ids=range(100,20099);$session=['refs'=>json_encode(['t'=>$ids,'u'=>[2,2,5],'l'=>[]])];$ctx=new $class(2,null,['id'=>1],$session);
 speedCheck($ctx->ref('u',2)==='U1'&&$ctx->ref('u',8)==='U4','stable existing and duplicate refs '.$ns);
 $t=hrtime(true);foreach($ids as$i=>$id)if($ctx->ref('t',$id)!=='T'.($i+1))throw new RuntimeException('ref mismatch');$mapped=(hrtime(true)-$t)/1e6;
 $t=hrtime(true);foreach($ids as$id)$old='T'.(array_search($id,$ids,true)+1);$linear=(hrtime(true)-$t)/1e6;
 speedCheck($ctx->idOf('t','T20000')===20099&&$ctx->ref('t',20100)==='T20001','round-trip and new refs '.$ns);
 printf("BENCH %s 20000 refs: linear %.2fms -> indexed %.2fms\n",$ns,$linear,$mapped);
 $prompt=(new ReflectionMethod($ns.'\\Services\\Karlix\\BoardAgent','systemPrompt'))->invoke(null);
 if(!KarlixLaravel\Shared\Domain\Projects\Services\WorkloadService::enabled())speedCheck(!str_contains($prompt,'- workload_by_assignee {')&&!str_contains($prompt,'- suggest_rebalance {')&&str_contains($prompt,'preview_schedule {'),'inactive schemas omitted, schedule retained '.$ns);
}
