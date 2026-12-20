# MenuMania Free — Self-host deployment profile

> وضعیت: احراز هویت مدیر، API پنل، منوی عمومی مهمان و build رابط مشترک Core به Composer v0.1.0 متصل شده‌اند. ارائهٔ رسانه، backup/restore عملیاتی، retention scheduler و updater میزبان هنوز باقی‌اند.
> وضعیت مخزن: Public بودن فعلی با اقدام مستقیم مالک انجام شده است؛ این موضوع به معنی تأیید امنیتی، انتشار Release یا مجوز استقرار نیست.

این پروژه برای اجرای MenuMania Core روی هاست مستقل هر کافه آماده می‌شود: یک کافه در هر نصب، PHP 8 و ذخیره‌سازی فایل‌محور بدون دیتابیس.

## مرز مسئولیت‌ها

### MenuMania Core
- Domain و قواعد Menu، Category و MenuItem.
- Application/use cases و read models مدیریت منو.
- پنل مشترک کافه و منوی عمومی مهمان.
- FileMenuRepository، FileMediaStorage و FileMenuBackupManager.
- قراردادها و workflowهای retention و updater.

### این مخزن (Self-host deployment profile)
- نصب و bootstrap میزبان و HTTP entrypoint.
- احراز هویت، session، authorization، CSRF و اتصال امن UI به Application.
- انتشار فایل/JSON عمومی منو و ارائهٔ امن رسانه.
- دریافت و اعتبارسنجی آپلود رسانه.
- اجرای زمان‌بندی‌شدهٔ پاک‌سازی retention و enforcement واقعی maintenance روی همهٔ writeها.
- پیکربندی مسیرهای خصوصی، backup/restore و updater برای هاست هدف.

منطق یا UI مشترک Core در این مخزن دوباره پیاده‌سازی نمی‌شود. بستهٔ menumania/free-core از مخزن Core با نسخهٔ دقیق 0.1.0 و tag ثابت v0.1.0 دریافت می‌شود؛ وابستگی شناور به main مجاز نیست.

## اصول قطعی

- یک کافه در هر نصب؛ نصب در ریشه یا زیرشاخهٔ دامنه.
- بدون MySQL، MariaDB، SQLite یا هر دیتابیس دیگر.
- مسیر داده، رسانه و backup خارج از web root و خصوصی.
- یادداشت سفارش مهمان فقط محلی است و به سرور ارسال نمی‌شود.
- قابلیت‌های Cloud مانند OTP provider، چندمستاجری اجرایی، بررسی جواز و super-admin خارج از این پروفایل‌اند.
- هیچ کد، فایل، snippet، تاریخچه یا منطق اجرایی از محصول پولی MenuMania استفاده یا بررسی نمی‌شود؛ هیچ کد Core نیز کپی نمی‌شود و فقط dependency نسخه‌دار مجاز است.

## نصب پایهٔ فعلی

1. PHP 8.0 یا جدیدتر و Composer 2 لازم است.
2. روش ترجیحی، تنظیم Document Root روی پوشه public است.
3. در اولین اجرا، مسیر /install را باز کنید و مدیر اولیه بسازید.
4. نام کاربری ۳ تا ۶۴ نویسه از حروف لاتین، عدد، underscore یا خط تیره است. گذرواژه باید حداقل ۱۲ بایت باشد.
5. پس از ساخت مدیر، نصب‌کننده بسته می‌شود. برای ورود به پنل به /login بروید؛ پنل در /admin و منوی عمومی در /menu قرار دارد.

اطلاعات مدیر و شناسهٔ پایدار منو در مسیر خصوصی فایل‌محور نگه‌داری می‌شوند. مسیر پیش‌فرض var/ است و با MENUMANIA_DATA_DIR می‌توان مسیر مطلق خارج از public تعیین کرد. نشست مدیر host-only، HttpOnly و SameSite=Lax است؛ عملیات نوشتن API به نشست معتبر و CSRF نیاز دارند.

## اجرای تست‌ها

~~~bash
composer install
composer test
composer lint
~~~

CI پروژه تست PHP 8.0 تا 8.3 و typecheck/build رابط مشترک Core را اجرا می‌کند. build فرانت‌اند از سورس داخل Composer package استفاده می‌کند و خروجی آن به‌صورت artifact در CI نگه‌داری می‌شود. تست‌های خودکار جایگزین تست نصب روی هاست واقعی نیستند.

## امنیت و انتشار

- نشست نصب host-only، HttpOnly و SameSite=Lax است؛ CSRF token بررسی می‌شود و Secure روی HTTPS فعال است.
- CI شامل تست PHP 8.0 تا 8.3 و secret-scan موجود است.
- طبق دستور مالک در 2026-12-20، اجرای محلی Gitleaks برای دورهٔ فعلی توسعه موقتاً معاف شده است؛ secret-scan در GitHub Actions فعال می‌ماند.
- پنل مشترک Core از طریق API میزبان متصل است؛ منوی مهمان فقط سند عمومی فعال را می‌خواند و یادداشت‌ها در مرورگر باقی می‌مانند.
- endpoint رسانه هنوز پیاده‌سازی نشده و imageUrl مهمان فعلاً null است. build artifact در CI است؛ بسته‌بندی نهایی برای هاست و تست واقعی هنوز انجام نشده است.
- پیش از هر Release یا انتشار عمومی جدید، کار متوقف می‌شود تا مالک روش بازبینی امنیتی نهایی را تعیین کند.
- هیچ tag، Release، deployment، DNS یا هزینه‌ای بدون تأیید جداگانهٔ مالک انجام نمی‌شود.

جزئیات adapterها و ترتیب اتصال در سند اتصال Core (docs/CORE-INTEGRATION-fa.md) آمده است.

برنامه و تصمیم‌های الزام‌آور در Issue مادر Self-host و نقشهٔ معماری Core ثبت شده‌اند.
