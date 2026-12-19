-- تنظیمات کانال اطلاع‌رسانی هر کاربر؛ پیام‌ها و تنظیمات کاربران قبلی حفظ می‌شوند.
ALTER TABLE users ADD COLUMN notification_preferences TEXT NULL DEFAULT NULL AFTER tour;
