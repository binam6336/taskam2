<?php
declare(strict_types=1);
require __DIR__.'/../app/Services/TourProgress.php';
use App\Services\TourProgress as P;
$checks=0;
function check(bool $ok): void {global $checks; $checks++;if(!$ok)throw new RuntimeException('check '.$checks);}
$s=null;
foreach(P::PAGES as $page){check(!P::seen(P::decode($s),$page));$s=P::apply($s,'finish',$page);check(strlen($s)<=20);check(P::seen(P::decode($s),$page));}
foreach(['skip','done'] as $old)foreach(P::PAGES as $page)check(P::seen(P::decode($old),$page));
$s=P::apply(null,'skip','dashboard');check(!P::seen(P::decode($s),'tasks'));check(P::seen(P::decode($s),'dashboard'));
$s=P::apply($s,'begin','dashboard');
foreach(P::GLOBAL as $i=>$page){check(P::decode($s)['global']===$i);$s=P::apply($s,'finish',$page);$copy=P::apply($s,'finish',$page);check($copy===$s);}
check(P::decode($s)['global']===null);
$s=P::apply($s,'begin','dashboard');$s=P::apply($s,'skip','dashboard');check(P::decode($s)['global']===null);
check(P::page('projects','/projects/abc/workflow')==='workflow');check(P::page('projects','/projects/abc/analysis')==='project-analysis');check(P::page('profile','/profile/storage/abc')==='storage-files');
echo 'PASS '.$checks." tour progress assertions (pure state; no database)\n";
