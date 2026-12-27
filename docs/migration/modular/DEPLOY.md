# استقرار و بازگشت

## پیش‌نیاز و حفظ داده

- PHP 8.2+ با pdo_mysql، mbstring، ctype، tokenizer، fileinfo، OpenSSL و GD؛ برای امکانات XML/PDF همان افزونه‌های فعلی حفظ شوند. تست این محیط با PHP 8.4.27 انجام شد، نه PHP 8.2 یا Apache هاست واقعی.
- vendor تولیدی Laravel 12 در بسته هست؛ روی هاست Composer لازم نیست. DocumentRoot همچنان public است و تنظیم subfolder/APP_URL قبلی باید حفظ شود.
- پیش از جایگزینی کد، نسخهٔ کد و پشتیبان معمول دیتابیس/فایل‌ها را نگه دارید. .env، storage، فایل‌های آپلود، VAPID و کلیدهای APP_KEY / ENCODE_PASSWORD / decode_key / CREATOR_* را حفظ کنید؛ هیچ کلید یا نشست را از محیط دیگری کپی نکنید.
- هیچ SQL migration، migrate:fresh، seed یا reset لازم نیست. database/schema.sql بدون تغییر است. برای نصب موجود SCHEMA_AUTO=false نگه دارید تا استقرار صرفاً کد باشد.
- فقط پوشهٔ کد را اتمیک جایگزین کنید. cache/sessions یا کل storage/cache را پاک نکنید؛ شناسه و دادهٔ نشست موجود همان نام و ذخیره‌سازی قبلی را دارند.

## فرمان‌های Laravel

با PHP صحیح هاست از ریشهٔ پروژه:

```sh
php laravel/artisan route:clear
php laravel/artisan config:clear
php laravel/artisan schedule:list
```

Cacheهای اختصاصی Laravel را پاک کنید، نه نشست‌ها یا فایل‌های داده. OPcache روی هاست برای زمان راه‌اندازی مهم است؛ بنچمارک محلی بدون OPcache انجام شده و کندشدن startup ادمین را نشان می‌دهد. پیش از پذیرش کارایی روی هاست اصلی دوباره اندازه‌گیری کنید. route/config cache فقط بعد از بررسی تنظیمات همان هاست ساخته شود؛ cache ساخته‌شده روی ماشین دیگر را منتقل نکنید.

## صف و cron روی هاست اشتراکی

جدول jobs جدید نداریم. صف SQL موجود AI و یادآوری‌ها زیر فرمان‌های Laravel اجرا می‌شوند. در صورت امکان اجرای Process، یک cron دقیقه‌ای برای `php /path/karlix/laravel/artisan schedule:run` کافی است؛ Scheduler فرمان‌های recurring، reminders و AI worker را اجرا می‌کند.

اگر proc_open روی هاست بسته است، به‌جای Scheduler همان فرمان‌ها را با cron جدا اجرا کنید (بدون ایجاد subprocess در AI):

```sh
php /path/karlix/laravel/artisan karlix:recurring
php /path/karlix/laravel/artisan karlix:reminders
php /path/karlix/laravel/artisan karlix:ai-worker --seconds=50 --procs=1
```

فقط یکی از این دو روش را فعال کنید. مسیرهای bin/ai-worker.php، bin/push-cron.php و bin/recurring-tasks.php نیز ورودی سازگارِ همین فرمان‌ها هستند. USER_ROUTER دیگر انتخاب‌گر اجرا نیست.

## بررسی پس از استقرار

ورود و نشست موجود، خروج، کاربر/ادمین، جزئیات کاربران و سهمیه، یک تسک و بورد، فایل خصوصی و یک پنجرهٔ impersonation را بررسی کنید. سپس سرویس‌های بیرونی LiveKit و Push و ارسال واقعی AI را در حساب آزمایشی همان استقرار آزمایش کنید؛ تست محلی با Fake یا بدون ارسال بیرونی، تأیید آن سرویس‌ها نیست.

## Rollback

این شاخه به main ادغام نشده است. نسخهٔ مبدأ c983250 است. در صورت نیاز، cacheهای Laravel نسخهٔ جدید را پاک کنید، کد همان نسخه را اتمیک برگردانید و .env و تمام storage/دیتابیس را نگه دارید. داده و cipher format تغییر نکرده و rollback دیتابیس لازم نیست. به USER_ROUTER=legacy تکیه نکنید؛ در نسخهٔ جدید اصلاً Router قدیمی وجود ندارد. تست رمزگذاری دوطرفه و پذیرش نشست قدیمی اجرا شده؛ بازگشت عملیاتی روی هاست واقعی باید با پشتیبان همان هاست کنترل شود.
