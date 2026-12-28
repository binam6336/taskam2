<?php
return [
 ['dashboard','/dashboard','fa-house','پیشخوان'],
 ['tasks','/tasks','fa-list-check','وظایف'],
 ['board','/board','fa-table-columns','بورد'],
 ['projects','/projects','fa-folder','پروژه‌ها'],
 ['colleagues','/colleagues','fa-users','همکاران'],
 ['profile','/profile','fa-user','پروفایل و تنظیمات'],
 ['group'=>'planning','icon'=>'fa-calendar-days','label'=>'برنامه‌ریزی','items'=>[
  ['calendar','/calendar','fa-calendar-days','تقویم'],['texts','/notes','fa-note-sticky','یادداشت‌ها'],['subjects','/labels','fa-tag','لیبل‌ها'],['chat','/chat','fa-comments','گفتگو']]],
 ['group'=>'connect','icon'=>'fa-code','label'=>'اتصال و راهنما','items'=>[
  ['tokens','/tokens','fa-key','توکن API'],['docs','/docs','fa-book','مستندات API'],['support','/support','fa-life-ring','پشتیبانی']]],
];
