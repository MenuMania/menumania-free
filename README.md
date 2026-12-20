# MenuMania Free — Self-host deployment profile

> وضعیت: نصب‌کننده و پایهٔ HTTP میزبان آماده‌اند. این مخزن پروفایل استقرار و adapterهای Self-host برای پلتفرم اصلی MenuMania Core است؛ پنل کافه، منوی مهمان و persistence مشترک در Core توسعه می‌یابند.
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

منطق یا UI مشترک Core در این مخزن دوباره پیاده‌سازی نمی‌شود. Core از طریق Composer و نسخه/tag ثابت مصرف خواهد شد؛ وابستگی شناور به شاخهٔ main مجاز نیست. تا زمان ایجاد نخستین tag نسخه‌دار Core با تأیید مالک، اتصال Composer و تغییرات وابسته به API Core انجام نمی‌شود.

## اصول قطعی

- یک کافه در هر نصب؛ نصب در ریشه یا زیرشاخهٔ دامنه.
- بدون MySQL، MariaDB، SQLite یا هر دیتابیس دیگر.
- مسیر داده، رسانه و backup خارج از web root و خصوصی.
- یادداشت سفارش مهمان فقط محلی است و به سرور ارسال نمی‌شود.
- قابلیت‌های Cloud مانند OTP provider، چندمستاجری اجرایی، بررسی جواز و super-admin خارج از این پروفایل‌اند.
- هیچ کد، فایل، snippet، تاریخچه یا منطق اجرایی از محصول پولی MenuMania استفاده یا بررسی نمی‌شود؛ هیچ کد Core نیز کپی نمی‌شود و فقط dependency نسخه‌دار مجاز است.

## نصب پایهٔ فعلی

1. PHP 8.0 یا جدیدتر و Composer 2 لازم است.
2. روش ترجیحی، تنظیم Document Root روی پوشه `public` است.
3. در اولین اجرا، مسیر `/install` را باز کنید و مدیر اولیه بسازید.
4. نام کاربری ۳ تا ۶۴ نویسه از حروف لاتین، عدد، underscore یا خط تیره است. گذرواژه باید حداقل ۱۲ بایت باشد.
5. پس از ساخت مدیر، نصب‌کننده بسته می‌شود و اجرای دوبارهٔ آن ممکن نیست.

دادهٔ مدیر اولیه در مسیر خصوصی فایل‌محور نگه‌داری می‌شود. مسیر پیش‌فرض `var/` است و با `MENUMANIA_DATA_DIR` می‌توان مسیر مطلق خارج از public تعیین کرد. این دادهٔ نصب هنوز جایگزین identity/session adapter نهایی میزبان نیست.

## اجرای تست‌ها

~~~bash
composer install
composer test
composer lint
~~~

CI پروژه تست PHP 8.0 تا 8.3 را اجرا می‌کند. تست‌های خودکار فعلی جایگزین تست نصب روی هاست واقعی نیستند.

## امنیت و انتشار

- نشست نصب host-only، HttpOnly و SameSite=Lax است؛ CSRF token بررسی می‌شود و Secure روی HTTPS فعال است.
- CI شامل تست PHP 8.0 تا 8.3 و secret-scan موجود است.
- طبق دستور مالک در 2026-12-20، اجرای محلی Gitleaks برای دورهٔ فعلی توسعه موقتاً معاف شده است؛ secret-scan در GitHub Actions فعال می‌ماند.
- پنل و منوی عمومی از Core مصرف می‌شوند؛ تا زمان pin شدن نسخهٔ Core، این اتصال هنوز انجام نشده است.
- پیش از هر Release یا انتشار عمومی جدید، کار متوقف می‌شود تا مالک روش بازبینی امنیتی نهایی را تعیین کند.
- هیچ tag، Release، deployment، DNS یا هزینه‌ای بدون تأیید جداگانهٔ مالک انجام نمی‌شود.

جزئیات adapterها و ترتیب اتصال در [سند اتصال Core](docs/CORE-INTEGRATION-fa.md) آمده است.

برنامه و تصمیم‌های الزام‌آور در [Issue مادر Self-host](https://github.com/MenuMania/menumania-free/issues/8) و [نقشهٔ معماری Core](https://github.com/MenuMania/menumania-free-core/issues/16) ثبت شده‌اند.
