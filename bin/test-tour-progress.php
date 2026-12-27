<?php
declare(strict_types=1);
require_once __DIR__.'/../laravel/app/Shared/Domain/Users/Services/TourProgress.php';
use KarlixLaravel\Shared\Domain\Users\Services\TourProgress as P;
$checks=0;
function check(bool $ok): void {global $checks; $checks++;if(!$ok)throw new RuntimeException('check '.$checks);}
$s = P::NEW_ACCOUNT;
check(P::decode($s)['automatic']);
foreach (array_reverse(P::PAGES) as $page) {
    check(!P::seen(P::decode($s), $page));
    $next = P::apply($s, 'show', $page);
    check($s !== $next && strlen($next) <= 20);
    check(P::seen(P::decode($next), $page));
    check(P::apply($next, 'show', $page) === $next);
    $s = $next;
}
check($s === 'done');
foreach (['skip', 'done', '2', 'p2:0:1'] as $old) {
    check(!P::decode($old)['automatic']);
    check(P::apply($old, 'show', 'tasks') === $old);
}
$s = P::apply(P::NEW_ACCOUNT, 'show', 'tasks');
check(!P::seen(P::decode($s), 'projects'));
check(P::apply($s, 'skip', 'tasks') === $s);
$skipped=P::apply(P::NEW_ACCOUNT,'skip','projects');check(!P::seen(P::decode($skipped),'dashboard'));check(P::seen(P::decode($skipped),'projects'));check(P::decode(null)['automatic']);check(P::apply(null,'show','dashboard')==='p3:1');
check(P::page('projects','/projects/abc/workflow')==='workflow');check(P::page('projects','/projects/abc/analysis')==='project-analysis');check(P::page('profile','/profile/storage/abc')==='storage-files');
echo 'PASS '.$checks." tour progress assertions (pure state; no database)\n";
