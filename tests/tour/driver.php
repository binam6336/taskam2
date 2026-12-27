<?php
require_once __DIR__.'/../../laravel/app/Shared/Domain/Users/Services/TourProgress.php';
$d=json_decode($argv[1],true);
if($d['action']==='config')echo json_encode(['pages'=>require_once __DIR__.'/../../config/tour_pages.php','texts'=>array_map(fn($v)=>$v[2],require_once __DIR__.'/../../config/tour_texts.php')]);
else echo json_encode(KarlixLaravel\Shared\Domain\Users\Services\TourProgress::apply($d['old']??null,$d['action'],$d['page']));
