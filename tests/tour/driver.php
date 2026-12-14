<?php
require __DIR__.'/../../app/Services/TourProgress.php';
$d=json_decode($argv[1],true);
if($d['action']==='config')echo json_encode(['pages'=>require __DIR__.'/../../config/tour_pages.php','texts'=>array_map(fn($v)=>$v[2],require __DIR__.'/../../config/tour_texts.php')]);
else echo json_encode(App\Services\TourProgress::apply($d['old']??null,$d['action'],$d['page']));
