<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Core;

/** مسیر محلی فقط برای دستور مستقل و صریح تکمیل؛ اجرا همچنان تابع مجوز و فرآیند سرویس است. */
final class TaskCompletionIntent
{
    public static function plan(string $text, array $targets): ?array
    {
        $text = strtr($text, ['ي'=>'ی','ك'=>'ک',"\u{200C}"=>' ']);
        $text = preg_replace('/[،,.!؛]+/u', ' ', $text) ?? '';
        $text = trim(preg_replace('/\s+/u', ' ', trim($text, " \t\n\r*")) ?? '');
        if (!in_array($text, ['تکمیل کن','تکمیلش کن','تکمیل کن تسک رو','تسک رو تکمیل کن','اکی شده ببند تسک رو','اوکی شده ببند تسک رو','اوکی شده تسک رو ببند','اکی شده تسک رو ببند'], true)
            || !in_array('done', array_column($targets, 'key'), true)) return null;
        return ['reply_type'=>'actions','actions'=>[['type'=>'change_status','status'=>'done']],'message'=>''];
    }
}
