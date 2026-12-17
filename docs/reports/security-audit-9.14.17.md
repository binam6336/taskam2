# اعمال موارد ۱ تا ۶ گزارش امنیتی — 9.14.17

مبنا: main در `5a8234f` (همان مبنای گزارش پیوست)، ۱۷ دسامبر ۲۰۲۶ / ۱۴۰۵/۰۹/۲۶. بررسی و تست‌ها روی نسخهٔ محلی واقعی برنامه انجام شد؛ هیچ سرویس AI پولی یا دیتابیس هاست استفاده نشد. موارد ۷ و ۸ خارج از درخواست حاضرند و تغییر نکردند.

| یافته | بازبینی و راه‌حل | وضعیت |
|---|---|---|
| KX-01 | audit واقعی Composer همان ۵۰ advisory در ۱۰ بسته را تأیید کرد. ارتقای سازگار در Laravel 12، با platform PHP 8.2 و production vendor آماده؛ فایل قفل و vendor همگام شدند. audit نهایی صفر advisory است. | انجام‌شده |
| KX-02 | پاسخ‌های ذخیره‌شده فقط برای بعضی جدول‌ها بازاعتبارسنجی می‌شدند. اکنون مهر دامنهٔ سروری در blocks پیام‌های کاربر و دستیار ثبت می‌شود. سیاست فعلی پروژه/عضویت و قابل‌مشاهده‌بودن منابع هنگام transcript، status و history بررسی می‌شود؛ عنوان گفتگو نیز محافظت می‌شود. fallback خواندن عنوان تسک غیرقابل‌مشاهده در bulk و استفاده از ردیف خام برای undo حذف شد. | انجام‌شده |
| KX-03 | امضای قبلی فقط مالک/انقضا را پوشش می‌داد. امضا اکنون دامنهٔ پروژه و منابع را نیز پوشش می‌دهد؛ دانلود مجوز جاری بورد، مالک نشست، منابع، امضا و انقضا را دوباره بررسی می‌کند. | انجام‌شده |
| KX-04 | دانلود تیکت فقط isAdmin را بررسی می‌کرد. هر دو کنترلر native/legacy به support_view نیاز دارند؛ صاحب تیکت مجاز است و impersonation امتیاز مدیر نمی‌گیرد. فایل پشتیبانی ناموجود و غیرمجاز هر دو ۴۰۴ دارند. | انجام‌شده |
| KX-05 | لاگ محتوا و استثنا با scrub الگو محور کافی نبود. لاگ مشترک جدید فقط allowlist فرادادهٔ عددی و کد خطا دارد؛ متن prompt/context/response/model/message/exception حذف شده و شاخهٔ KX_DEBUG_RAW حذف شد. لاگ AI فایل 0600/پوشه 0700 و نگهداری پیش‌فرض ۷ روز مستقل از لاگ عمومی دارد. | انجام‌شده |
| KX-06 | DOMPurify 3.1.4 قدیمی بود. Swagger UI 5.36.0 آماده نیز DOMPurify 3.4.17 و دو advisory داشت، پس باندل از سورس با DOMPurify 3.5.1 و minimatch 11.0.13 بازسازی شد. audit گراف production نهایی صفر advisory است. نمایش Swagger و sanitizer در مرورگر واقعی تست شد. | انجام‌شده |

## نسخه‌های PHP متأثر

| بسته | قبل | بعد |
|---|---|---|
| guzzlehttp/guzzle | 7.17.0 | 7.19.1 |
| laravel/framework | 12.73.0 | 12.77.0 |
| league/commonmark | 2.10.7 | 2.10.13 |
| nesbot/carbon | 3.15.1 | 3.15.2 |
| symfony/error-handler | 7.4.22 | 7.4.27 |
| symfony/http-foundation | 7.4.23 | 7.4.27 |
| symfony/http-kernel | 7.4.23 | 7.4.27 |
| symfony/mailer | 7.4.22 | 7.4.27 |
| symfony/mime | 7.4.22 | 7.4.27 |
| symfony/routing | 7.4.23 | 7.4.27 |

Composer در مجموع ۲۶ بسته را ارتقا داد؛ ۷۴ بستهٔ production با قفل تطبیق دارند. وابستگی‌های dev روی هاست اضافه نشده‌اند. نسخهٔ اصلی Laravel تغییر نکرد. check-platform-reqs روی PHP 8.4.27 موفق بود؛ اجرای واقعی روی PHP 8.2 یا همهٔ ترکیب‌های هاست آزمایش نشده است. شرط سازگاری Composer همچنان PHP 8.2 است.

## قواعد سازگاری داده‌های AI

`App\Services\Karlix\StoredAccess` سیاست مشترک دو معماری است. مهر شامل هویت و پروژه، سیاست/عضویت جاری، اعضای فعال و شناسهٔ منابع قابل‌مشاهدهٔ زمان ساخت است. پاسخ تاریخی در صورت حذف هر منبع از دامنه یا تغییر سیاست پنهان می‌شود؛ افزایش منابع مجاز به‌تنهایی تاریخچهٔ قبلی را نامعتبر نمی‌کند. این سیاست محافظه‌کارانه است و ممکن است کل یک پاسخ تجمیعی را پنهان کند، حتی اگر بخشی از آن همچنان مجاز باشد. دادهٔ مشتق‌شدهٔ قدیمی که منشأ آن قابل اثبات نیست بدون backfill حدسی پنهان می‌شود.

هیچ دادهٔ واقعی پاک، بازنشانی یا به صورت خودکار به مجوز تازه منتسب نشد. ساختار دیتابیس تغییر نکرد؛ blocks از همان MEDIUMTEXT موجود استفاده می‌کند. توضیح کاربرد ستون و فلوی خروجی در schema و مستندات PDF به‌روز شد. کاربر برای گزارش قدیمی یا دامنهٔ تغییریافته باید خروجی تازه بسازد؛ امضاهای قدیمی عمداً معتبر نیستند. دادهٔ قبلاً دانلودشده در دستگاه کاربر قابل پس‌گرفتن نیست.

لاگ‌های حساس قدیمی با این تغییر بازنویسی نشده‌اند؛ طبق دورهٔ نگهداری حذف می‌شوند. تنظیم تازهٔ `AI_LOG_RETENTION_DAYS` بین ۱ تا ۳۰، پیش‌فرض ۷ روز است. دسترسی واقعی فایل‌سیستم/پنل هاست وابسته به استقرار است؛ مجوزها در محیط محلی بررسی شدند.

## تست‌های واقعاً اجراشده

محیط: PHP 8.4.27، MariaDB محلی با دیتابیس `_test`، Chromium و Playwright. تمام رکوردهای مصنوعی تست حذف یا transaction آن‌ها rollback شد. تست‌ها روی سرویس عملیاتی کاربر اجرا نشدند.

- `composer audit --locked --no-dev`: قبل ۵۰ advisory؛ بعد صفر. `composer check-platform-reqs --no-dev`: موفق.
- `bin/check-dependencies.php`: ۷۴ بسته، ۴۰۸۳ کلاس mapشده، helpers و اجرای مستقل Laravel/Eloquent/Symfony/Carbon/UUID و کنترلرهای native موفق.
- `bin/test-security-audit.php`: ۴۲ assertion موفق با کد واقعی و DB آزمایشی در هر دو معماری؛ محتوا و بلوک‌های متن، جدول، KPI، پیش‌نمایش، نتیجه و خروجی قبل/بعد از محرمانگی، context/history و poll، عنوان گفتگو، خروجی CSV واقعی و امضا/انقضا/مالک، لغو عضویت، bulk/undo بدون عنوان/PID/token غیرمجاز و سیاست فایل پشتیبانی. سیاست خصوصی کنترلر فایل از طریق reflection و هویت نشست واقعی اجرا شد؛ این قسمت تست HTTP میراثی نیست.
- `bin/test-security-audit-http.js`: موفق؛ ورود واقعی، transcript/poll و CSV قبل/بعد از محرمانگی، لغو عضویت، HTTP 404 برای فایل پشتیبانی بدون مجوز و ناموجود، HTTP 200 با بایت‌های واقعی برای مدیر مجاز، رندر Swagger جدید و پاک‌سازی HTML/اسکریپت/handler مخرب ساختگی در توضیحات OpenAPI.
- `bin/test-ai-log-privacy.php`: ۷ بررسی موفق؛ secret نشان‌دار در prompt/context/model/response/message/exception در هیچ لاگ نوشته نشد؛ تشخیص کد و فراداده حفظ شد؛ مجوز فایل/پوشه و حذف لاگ قدیمی با نگهداری عمومی نامحدود تأیید شد؛ هر دو مسیر خام حذف شده‌اند.
- `npm audit --omit=dev` برای سورس باندل Swagger اصلاح‌شده: صفر advisory production؛ پرس‌وجوی مستقیم npm برای DOMPurify 3.5.1 نیز advisory برنگرداند. این نتیجه شامل ابزارهای dev ساخت یا سایر باندل‌های JavaScript کارلیکس نیست.
- `bin/test-ai-workflow.php`: ۱۲ بررسی موفق با مدل mock و سرویس واقعی Assistant؛ فراخوانی پولی انجام نشد.
- `bin/test-role-workflow-release.php`: موفق؛ انتشار، نقش‌ها، انتقال، نگاشت و دادهٔ قدیمی.
- `bin/test-workflow-file-access.js`: موفق؛ HTTP فایل صاحب پروژه ۲۰۰، نقش محدود و غریبه ۴۰۳، جزئیات غیرمجاز ۴۰۴ و CSRF نشست ۴۱۹.
- workload در PHP و JavaScript: چهار fixture هرکدام موفق.
- lint فایل‌های PHP تغییرکردهٔ برنامه، node --check، sh -n و diff check کد برنامه موفق؛ PDF دیتابیس با ۴۸ جدول/۴۸۶ ستون ساخته شد.

بررسی کامل diff فقط در مجوزهای دست‌نخوردهٔ بالادستی هشدار قالب داد: خط ======= زیر عنوان xml.xsd در مجوز Symfony به‌عنوان conflict marker تشخیص داده می‌شود و چند خط مجوز تولیدشدهٔ Swagger فاصلهٔ انتهایی دارند. این‌ها تعارض کد نیستند؛ متن مجوزهای upstream عمداً عیناً حفظ شده است.

این تست‌ها اثبات نبود همهٔ آسیب‌پذیری‌ها در کل محصول نیستند. سرویس AI واقعی، استقرار هاست، تمام نسخه‌های PHP/مرورگر و وضعیت فایل‌های قبلاً کش/دانلودشده تأیید نشده‌اند.

## فایل‌ها و استقرار

- وابستگی‌های آمادهٔ PHP: `laravel/composer.lock` و `laravel/vendor/`.
- سیاست مشترک ذخیره: `app/Services/Karlix/StoredAccess.php`؛ تغییرات `BoardContext/BoardAgent/BoardOps/Export/Assistant/AiLog` در هر دو مسیر `app/Services/Karlix` و `laravel/app/Services/Karlix`.
- فایل پشتیبانی: `app/Controllers/FileController.php` و `laravel/app/Http/Controllers/FileController.php`.
- لاگ: `app/Core/Log.php`، `.env.example` و `app/Services/PanelDocs.php`.
- Swagger: باندل، stylesheet، مجوزها و `build-info.json` در `public/assets/vendor/swagger-ui`؛ ساخت مجدد با `sh bin/build-swagger-ui.sh` و manifest/lock در `bin/vendor/swagger-ui/` روی ماشین ساخت. روی هاست Node/Composer لازم نیست.
- تست‌های جدید: `bin/test-security-audit.php`، `bin/test-ai-log-privacy.php`، `bin/test-security-audit-http.js` و `tests/security/audit-driver.php`.
- نسخه/مستندات: `VERSION`، `docs/changes.md`، `database/schema.sql` (فقط توضیح)، `bin/db-docs/describe.py` و `docs/database.pdf`.

Graphify به علت محدودیت حجم پلن ایندکس مخزن را در دسترس نداشت؛ Context Mode در ابزارهای نشست موجود نبود. Elis فقط برای برآورد اولیه بدون رزرو هزینه استفاده شد. بررسی و اجرای تست‌ها مستقیم انجام شدند.
