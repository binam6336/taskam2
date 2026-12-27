<?php
declare(strict_types=1);
namespace KarlixLaravel\Shared\Domain\Workflows\Services;

/** مسیرهای شروع پیشنهادی؛ مجوزهای عملیاتی و داده‌های پروژه را جایگزین نمی‌کنند. */
final class WorkflowTemplates
{
    public static function all(): array
    {
        $definitions = [
            'travel' => ['آژانس مسافرتی', 'fa-plane', 'از درخواست مسافر تا رزرو، مدارک و کنترل نهایی سفر', [
                'inquiry'=>'دریافت درخواست سفر','research'=>'بررسی مقصد و نیازها','proposal'=>'پیشنهاد و برآورد هزینه',
                'booking'=>'رزرو خدمات','documents'=>'آماده‌سازی مدارک','review'=>'کنترل نهایی سفر']],
            'marketing' => ['دیجیتال مارکتینگ', 'fa-bullhorn', 'از بریف تا تولید، تأیید، انتشار و تحلیل کمپین', [
                'brief'=>'دریافت بریف','strategy'=>'برنامه‌ریزی کمپین','production'=>'تولید محتوا',
                'review'=>'بازبینی و تأیید','publishing'=>'انتشار و اجرای کمپین','analysis'=>'تحلیل و بهینه‌سازی']],
            'website' => ['طراحی و توسعه سایت', 'fa-code', 'از نیازسنجی تا طراحی، توسعه، آزمون و تحویل', [
                'discovery'=>'نیازسنجی','design'=>'طراحی رابط','development'=>'توسعه',
                'testing'=>'آزمون و رفع ایراد','review'=>'تأیید نهایی','launch'=>'استقرار و تحویل']],
            'store' => ['فروشگاه آنلاین', 'fa-cart-shopping', 'از ثبت سفارش تا کنترل موجودی، آماده‌سازی و تحویل', [
                'order'=>'ثبت سفارش','verification'=>'بررسی پرداخت و موجودی','picking'=>'آماده‌سازی کالا',
                'packing'=>'بسته‌بندی','shipping'=>'ارسال و رهگیری','review'=>'تأیید تحویل']],
            'support' => ['پشتیبانی مشتریان', 'fa-headset', 'از دریافت درخواست تا تشخیص، پیگیری و تأیید راه‌حل', [
                'intake'=>'دریافت درخواست','triage'=>'بررسی و اولویت‌بندی','handling'=>'رسیدگی',
                'waiting'=>'منتظر پاسخ مشتری','review'=>'تأیید راه‌حل']],
        ];
        $templates=[];$managers=['supervisor','unit_manager','ceo'];$workers=['expert',...$managers];
        $colors=['#8b5cf6','#3b82f6','#06b6d4','#f59e0b','#ec4899','#14b8a6'];
        foreach($definitions as $key=>[$title,$icon,$description,$stages]){
            $keys=array_keys($stages);$statuses=[];$edges=[];
            foreach($keys as $index=>$id){
                $statuses[]=['id'=>$id,'label'=>$stages[$id],'column'=>$id,'enabled'=>true,'color'=>$colors[$index%count($colors)],'x'=>(count($keys)-$index)*224+24,'y'=>48];
                $to=$keys[$index+1]??'done';
                $edges[]=['from'=>$id,'to'=>$to,'roles'=>$id==='review'?$managers:$workers];
                if($index>0)$edges[]=['from'=>$id,'to'=>$keys[$index-1],'roles'=>$managers,'reason_required'=>true];
                $edges[]=['from'=>$id,'to'=>'cancelled','roles'=>$managers,'reason_required'=>true];
            }
            $statuses[]=['id'=>'done','label'=>'تکمیل‌شده','column'=>'done','enabled'=>true,'color'=>'#10b981','x'=>24,'y'=>48];
            $statuses[]=['id'=>'cancelled','label'=>'کنسل‌شده','column'=>'cancelled','enabled'=>true,'color'=>'#ef4444','x'=>24,'y'=>192];
            $templates[]=['id'=>$key,'title'=>$title,'icon'=>$icon,'description'=>$description,
                'draft'=>['start'=>$keys[0],'statuses'=>$statuses,'transitions'=>$edges]];
        }
        return $templates;
    }
}
