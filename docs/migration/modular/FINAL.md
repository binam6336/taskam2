# نتیجهٔ مهاجرت Karlix

شاخه: `karlix-laravel-modular-monolith`؛ مبدأ main: `c983250`. هیچ merge به main انجام نشده است.

## معماری و فایل‌ها

قبل: Router اختصاصی و ادمین MVC در کنار Laravel کاربر/API و سرویس‌های کپی‌شده.
بعد: یک ورودی Laravel 12، Kernel و Route/Guard/Session مشترک. ۳۳۹ handler بومی و تمام ۲۹۷ قرارداد قدیمی method/path/middleware حفظ شده‌اند. ماژول‌های Admin، Auth، Users، Projects، Tasks، Workflows، Boards، Notes، Chat، Meetings، Notifications، AI و Support در laravel/app/Modules هستند. زیرساخت/persistence و هستهٔ دامنهٔ تراکنشی در Shared است.

```mermaid
flowchart TD
  A[Admin / User / API] --> K[Laravel Kernel]
  K --> M[Module Controllers + FormRequests + Policies]
  M --> D[Canonical Domain Services]
  D --> P[Shared Persistence / Laravel Database Manager]
  M --> S[Shared Guard / Session / Storage / Logging]
  M --> V[Compatible PHP Views / Laravel Response]
```

AdminController به ۹ کنترلر مسئولیتی و پایهٔ مشترک تقسیم شد. عملیات تغییر کاربر در Admin/Services/UserMutations است. Routeها مستقیم در Laravel ثبت‌اند. ۴۷ سرویس درهم‌تنیدهٔ تسک/بورد/پروژه/فرآیند و AI/اعلان به Shared/Domain منتقل شدند تا تراکنش‌ها و قواعد کپی نشوند؛ این هسته هنوز coupling داخلی دارد و ادعای جداسازی کامل دامنه‌ها نداریم. گراف وابستگی مستقیم ماژول‌ها بدون حلقه تست شد.

پوشه‌های قدیمی app/Core، Controllers، Models، Services، Middleware، Views و config/routes.php حذف شدند. تنها app/bootstrap.php یک ورودی سازگاری برای ابزارهای خارجی است. ۳۶۰ alias نام قدیمی را به پیاده‌سازی واحد Laravel می‌رسانند؛ هیچ فایل MVC قدیمی در اجرای Laravel بارگذاری نمی‌شود. نام‌های سازگار، implementation دوم نیستند. قالب‌های ادمین به laravel/resources/views منتقل شدند و assetهای فرانت نسبت به مبدأ تغییر نکردند.

## تست‌های اجراشده

- حفظ SHA256 ساختار دیتابیس، تمام قراردادهای قدیمی، ۳۳۹ handler و نبود بارگذاری MVC؛ تمام aliasها و گراف ماژول‌ها: موفق.
- ۷۱ مقایسهٔ واقعی HTTP/هدر با checkout مستقل مبدأ و جریان نوشتن API: موفق.
- ۶۳۷ assertion ممیزی API نقش‌های بین پروژه، IDOR، mass assignment، توکن فقط‌خواندنی و مرزهای احراز هویت؛ ۱۳۷ assertion چرخهٔ API/کانبان پیش‌فرض و سفارشی: موفق.
- محرمانگی پاسخ/تاریخچه/poll/export پس از لغو دسترسی، فایل پشتیبانی و XSS ساختگی: موفق.
- نشست ساخته‌شده توسط مبدأ در وب/API جدید و logout دوطرفه؛ پنجرهٔ مدیر ساخته‌شده توسط مبدأ در نسخهٔ جدید: موفق. نام/پارامتر SID و کلیدهای قبلی حفظ شدند.
- cipher قدیمی/جدید با کلید مستقل ساختگی و envelope data:v1 در هر دو جهت؛ Creator env، تراکنش/Eloquent/Policy و Store: موفق.
- مرورگر کاربر: ۹ صفحه و یادداشت/آپلود/دانلود/اعتبارسنجی؛ مرورگر ادمین: سهمیه، مجوز، ایجاد/ویرایش/وضعیت/step-up رمز و سایدبار: موفق.
- نقش/قالب/دسترسی Workflow، tour progress، سهمیهٔ تسک/همکار/فضا، چک‌لیست، اعلان و محرمانگی لاگ AI: موفق. یک wrapper لاگ AI هنگام ادغام خودارجاع شده بود؛ با انتقال پیاده‌سازی واقعی رفع و بازآزمایی شد.
- دامنهٔ Meetings با دیتابیس واقعی و Cloud ساختگی: موفق؛ assertion رمزگذاری ذخیرهٔ جلسه به‌دلیل نبود کلید محلی SKIP شد. سازگاری cipher جداگانه تست شده است.
- بستهٔ git archive مستقل بدون Composer و بدون MVC قدیمی، با تنظیمات محلیِ موقت و DB آزمایشی: نتیجه در package-test.json ثبت می‌شود.

نتیجهٔ جزئی اجراها در baseline.json، stage2-tests.json، stage5-tests.json، final-unit-tests.json و لاگ‌های محلی artifacts/modular است. داده‌های تغییردهنده فقط روی DB با پسوند _test ساخته و پاک‌سازی شدند؛ دادهٔ واقعی حذف/بازنشانی نشد. برخی تست‌های قدیمی به ترتیب آرایه یا مسیر فایل حذف‌شده وابسته بودند و به قراردادهای واقعی/پیاده‌سازی واحد تطبیق یافتند.

## کارایی و محدودیت‌ها

performance.json بنچمارک واقعی پنج درخواست بعد از warm-up، روی همان ماشین/DB و PHP 8.4 بدون OPcache است. تعداد SQL شش مسیر نمونه نسبت به مبدأ افزایش ندارد؛ query اضافهٔ هویت Guard حذف شد. startup ادمین در این محیط از حدود ۲۹/۳۹ به ۱۵۳/۱۴۵ میلی‌ثانیه افزایش دارد؛ این مورد پاسِ معیار «عدم افت سرعت» نیست و پیش از استقرار باید با OPcache/تنظیمات هاست واقعی دوباره اندازه‌گیری و در صورت لزوم بهینه شود. latency سایر صفحات نیز در performance.json است؛ اعداد محلی SLA تولید نیستند.

هاست واقعی/Apache/PHP 8.2، ارسال واقعی AI/Push، انتقال رسانهٔ LiveKit و CRUD پنل جانبیِ رمزدار با کلید استقرار تأیید نشده‌اند. محیط محلی کلید رمزگذاری استقرار ندارد؛ کلید آن دستکاری نشد. Scheduler فقط list شد؛ صف‌های واقعی کاربران برای تست تخلیه نشدند. آزمون package جای تست خود هاست را نمی‌گیرد.

Graphify فراخوانی شد ولی ایندکس مخزن plan_limit دارد؛ Elis در مهلت بررسی پاسخ نداد؛ Context Mode در نشست عرضه نشده بود. بررسی مستقیم و تست‌ها مبنای گزارش‌اند.

## استقرار، بازگشت و کامیت‌ها

راهنما: DEPLOY.md. هیچ migration دیتابیس جدید لازم نیست؛ .env، کلیدها، storage و نشست‌ها باید حفظ شوند. rollback کد به c983250 با حفظ داده و پاک‌کردن cacheهای اختصاصی Laravel است.

1. 59dee58 — ثبت مبدأ/قراردها
2. 30bad36 — زیرساخت و هویت مشترک
3. 46cfd52 — مهاجرت ادمین
4. baedf8b — ماژول‌ها، ادغام سرویس‌ها و حذف MVC
5. 67a4381 — API، نشست و سازگاری
6. مرحلهٔ نهایی — تکمیل سرویس تغییر کاربران، اصلاح لاگ AI، تست و استقرار؛ هش در Git log همین شاخه است.
