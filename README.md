# MenuMania Free — Self-host deployment profile

> وضعیت: احراز هویت مدیر، API پنل، منوی عمومی مهمان، build رابط مشترک Core، مسیر امن رسانه و Backup/Restore منوی جاری به Core v0.1.0 متصل شده‌اند. راه‌اندازی زمان‌بندی واقعی retention و adapter اجرایی migration و backup/restore ویژهٔ Updater همچنان باقی‌اند؛ inventory فقط‌خواندنی schema منوی جاری اضافه شده است.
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
- پیکربندی مسیرهای خصوصی، اتصال Backup/Restore منوی جاری به Core و updater برای هاست هدف.

منطق یا UI مشترک Core در این مخزن دوباره پیاده‌سازی نمی‌شود. بستهٔ menumania/free-core از مخزن Core با نسخهٔ دقیق 0.1.0 و tag ثابت v0.1.0 دریافت می‌شود؛ وابستگی شناور به main مجاز نیست.

## نصب پایهٔ فعلی

1. PHP 8.0 یا جدیدتر (با افزونهٔ GD) و Composer 2 لازم است.
2. روش ترجیحی، تنظیم Document Root روی پوشه public است.
3. در اولین اجرا، مسیر /install را باز کنید و مدیر اولیه بسازید.
4. نام کاربری ۳ تا ۶۴ نویسه از حروف لاتین، عدد، underscore یا خط تیره است. گذرواژه باید حداقل ۱۲ بایت باشد.
5. پس از ساخت مدیر، نصب‌کننده بسته می‌شود. برای ورود به پنل به /login بروید؛ پنل در /admin و منوی عمومی در /menu قرار دارد.

اطلاعات مدیر و شناسهٔ پایدار منو در مسیر خصوصی فایل‌محور نگه‌داری می‌شوند. مسیر پیش‌فرض var/ است و با MENUMANIA_DATA_DIR می‌توان مسیر مطلق خارج از public تعیین کرد. نشست مدیر host-only، HttpOnly و SameSite=Lax است؛ عملیات نوشتن API به نشست معتبر و CSRF نیاز دارند.

## اجرای تست‌ها

```bash
composer install
composer test
composer lint
```

CI پروژه تست PHP 8.0 تا 8.3 و typecheck/build رابط مشترک Core را اجرا می‌کند. وابستگی‌های فرانت‌اند با `frontend/package-lock.json` قفل شده و CI از `npm ci` استفاده می‌کند. build فرانت‌اند از سورس داخل Composer package استفاده می‌کند و خروجی آن به‌صورت artifact در CI نگه‌داری می‌شود. برای build محلی، ابتدا Composer را نصب کنید و سپس در پوشهٔ `frontend` دستورهای `npm ci` و `npm run build` را اجرا کنید. تست‌های خودکار جایگزین تست نصب روی هاست واقعی نیستند.

## امنیت و عملیات

- نشست نصب host-only، HttpOnly و SameSite=Lax است؛ CSRF token بررسی می‌شود و Secure روی HTTPS فعال است.
- CI شامل تست PHP 8.0 تا 8.3 و secret-scan موجود است.
- طبق دستور مالک در 2026-12-20، اجرای محلی Gitleaks برای دورهٔ فعلی توسعه موقتاً معاف شده است؛ secret-scan در GitHub Actions فعال می‌ماند.
- پنل مشترک Core از طریق API میزبان متصل است؛ منوی مهمان فقط سند عمومی فعال را می‌خواند و یادداشت‌ها در مرورگر باقی می‌مانند.
- آپلود تصویر با allowlist نوع واقعی، سقف ۵ مگابایت و کنترل ابعاد انجام می‌شود؛ تصویر فقط وقتی از مسیر عمومی ارائه می‌شود که به آیتم فعال منوی جاری ارجاع داشته باشد.
- پاک‌سازی retention فقط از CLI و با دستور `php bin/cleanup-media.php` اجرا می‌شود؛ هیچ endpoint وبی برای آن وجود ندارد. Core رسانهٔ بدون ارجاع را پس از گذشت حداقل هفت روز حذف می‌کند.
- همهٔ درخواست‌های تغییردهندهٔ HTTP پیش از اجرای route از Maintenance Gate نسخهٔ Core عبور می‌کنند. در زمان maintenance، writeهای جدید با پاسخ موقت 503 متوقف می‌شوند؛ درخواست‌های read-only ادامه می‌یابند. marker و قفل هماهنگی در مسیر خصوصی `updater-control/` قرار دارند و خرابی marker/lock به‌صورت fail-closed مدیریت می‌شود. این اتصال به‌تنهایی به معنی فعال بودن Updater یا امکان اجرای update نیست.
- برای اجرای روزانه، در پنل Cron هاست یک job روزانه (برای نمونه ساعت ۰۳:۱۵) بسازید و دستور زیر را با مسیر واقعی PHP و مسیر مطلق نصب خود جایگزین کنید:

  ```cron
  15 3 * * * /usr/bin/php /path/to/menumania/bin/cleanup-media.php
  ```

  مسیر `/usr/bin/php` در بعضی هاست‌ها متفاوت است؛ از مسیر PHP اعلام‌شده در پنل هاست استفاده کنید. مسیر داده باید همچنان خارج از `public` بماند. اجرای واقعی cron بر عهدهٔ مدیر هاست است و این مخزن آن را خودکار فعال نمی‌کند.
- زیرساخت اولیهٔ layout نسخه‌دار Updater در مسیر خصوصی و خارج از web root با دستور `php bin/updater-preflight.php` قابل بررسی است. این دستور فقط capabilityهای فایل‌سیستم، وجود ext-sodium و پیکربندی کلید عمومی trusted را گزارش می‌کند؛ هیچ package را نصب یا pointer فعال را تغییر نمی‌دهد.
- front controller پایدار اکنون active pointer را فقط‌خواندنی resolve می‌کند؛ در نبود pointer معتبر، نصب flat فعلی بدون تغییر ادامه می‌یابد. pointer خراب یا release ناقص به‌جای fallback با 503 متوقف می‌شود. فایل‌های asset نیز از release فعال و با allowlist پسوندی سرو می‌شوند؛ مسیر نصب در زیرشاخه حفظ می‌شود. این قابلیت فقط dispatch نسخهٔ موجود است و هیچ update یا activation را اجرا نمی‌کند.
- `UpdaterRuntimeFactory` کلید عمومی trusted را فقط از `MENUMANIA_UPDATER_PUBLIC_KEY` (Base64 canonical، دقیقاً ۳۲ بایت Ed25519) می‌خواند و verifier امضای Core را به ZIP reader، archive validator، release manager، updater lock، journal، Maintenance Gate، health checker، provider فقط‌خواندنی نسخهٔ schema منو و allowlist ثابت مسیر package متصل می‌کند. ساخت runtime فقط آماده‌سازی وابستگی‌هاست؛ provider نسخهٔ schema فقط‌خواندنی است، هیچ lock/journal/marker ساخته نمی‌شود و Coordinator، update یا recovery در دسترس قرار نگرفته‌اند.
- بستهٔ release فقط می‌تواند فایل‌های زیر `public/`، `src/` و `vendor/` داشته باشد؛ `bootstrap.php` پایدار به `src/bootstrap.php` منتقل شده تا بسته بدون مجوز نوشتن در ریشهٔ نصب قابل اعتبارسنجی باشد. داده، config، backup، logs و updater-control خارج از allowlist هستند.
- `SelfHostReleaseHealthChecker` فقط ساختار release و فایل‌های ضروری bootstrap/Composer را بررسی می‌کند؛ کد release را اجرا نمی‌کند و به دادهٔ کافه دست نمی‌زند.
- provider نسخهٔ داده فقط resource منو را با schemaهای ذخیره‌سازی Core نسخهٔ ۱ و ۲ گزارش می‌کند؛ resource ناشناخته یا دادهٔ ناسالم fail-closed است و هیچ فایل یا داده‌ای را تغییر نمی‌دهد. پنل مدیر امکان ساخت، مشاهدهٔ وضعیت و بازیابی نسخه‌های پشتیبان منوی جاری را دارد؛ بازیابی نیازمند تأیید صریح مدیر است. فایل‌ها در `var/backups/` با دسترسی خصوصی نگه‌داری می‌شوند. backupها شامل رسانه، تیکت، session یا secret نیستند؛ پس از بازیابی ممکن است تصویر قدیمی در دسترس نباشد و UI باید placeholder نشان دهد.
- build artifact در CI است؛ بسته‌بندی نهایی برای هاست و تست واقعی هنوز انجام نشده است.
- پیش از هر Release یا انتشار عمومی جدید، کار متوقف می‌شود تا مالک روش بازبینی امنیتی نهایی را تعیین کند.
- هیچ tag، Release، deployment، DNS یا هزینه‌ای بدون تأیید جداگانهٔ مالک انجام نمی‌شود.

جزئیات adapterها و ترتیب اتصال در سند اتصال Core (docs/CORE-INTEGRATION-fa.md) آمده است.

برنامه و تصمیم‌های الزام‌آور در Issue مادر Self-host و نقشهٔ معماری Core ثبت شده‌اند.
