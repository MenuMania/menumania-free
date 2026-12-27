# تاریخچهٔ تغییرات

## Unreleased

- رفع خطای 503 در نصب تازه (پوشهٔ `var` با دسترسی 755 از Git).
- رفع نبود استایل دکمه‌های پنل و روی‌هم‌افتادن کادرهای میزبان.
- فشرده‌سازی عکس آپلودی (حداکثر ۸۰۰ پیکسل و حدود ۸۰ کیلوبایت) و حذف EXIF؛ نیازمند افزونهٔ GD در PHP.

- افزودن `SelfHostDataSchemaVersionProvider` فقط‌خواندنی برای inventory نسخهٔ schema منوی نصب‌شده؛ خواندن با قفل shared Core و اعتبارسنجی aggregate، با ردکردن resource/نسخه/فایل ناامن. اتصال فقط خصوصی به runtime انجام شده و هیچ migration، backup/restore یا مسیر update/recovery فعال نشده است.

- افزودن allowlist ثابت package برای مسیرهای `public/`، `src/` و `vendor/`، انتقال bootstrap مشترک به `src/bootstrap.php` و health checker فقط‌خواندنی برای بررسی نسخه و فایل‌های ضروری release؛ هیچ Coordinator یا مسیر update/recovery فعال نشده است.

- اتصال کلید عمومی trusted از پیکربندی محیط میزبان به Ed25519 verifier نسخهٔ Core و ساخت runtime فقط‌آماده‌سازی برای lock، journal، maintenance، release و ZIP؛ هیچ update یا recovery قابل اجرا/دسترسی نشده است.

- افزودن front controller پایدار برای resolve نسخهٔ فعال با fail-closed، حفظ نصب زیرشاخه‌ای و ارائهٔ امن assetهای نسخه‌دار؛ اجرای update همچنان غیرفعال است.

- افزودن layout خصوصی نسخه‌دار Updater و preflight فقط‌خواندنی برای بررسی قابلیت symlink/rename اتمیک؛ اجرای update همچنان غیرفعال است.

- اتصال Maintenance Gate نسخهٔ Core به تمام درخواست‌های تغییردهندهٔ HTTP با قفل shared/exclusive برای توقف writeهای جدید و drain کردن درخواست‌های درحال اجرا؛ رفتار fail-closed و تست‌های یکپارچهٔ میزبان.

- اتصال Core FileMenuBackupManager به Self-host با پوشهٔ خصوصی، فهرست‌نگار امن شناسه‌ها، endpointهای مدیر/CSRF و رابط فارسی ساخت/بازیابی؛ backup فقط aggregate منوی جاری و media referenceها را شامل می‌شود.

- افزودن آپلود امن تصویر با نشست مدیر/CSRF، allowlist نوع واقعی، محدودیت حجم و ابعاد و ارائهٔ عمومی فقط برای تصاویر ارجاع‌شده در آیتم فعال.
- افزودن دستور CLI اجرای MediaRetentionCleanup با repository و media storage مشترک Core.
- اتصال مستقیم پنل کافه و منوی مهمان Core از Composer به build میزبان Vite؛ بدون کپی سورس UI.
- افزودن host adapter برای MerchantPanelAdapter و API امن مدیریت دسته‌ها، آیتم‌ها، ترتیب و وضعیت موجودی.
- افزودن endpoint عمومی `/menu.json` با خروجی Guest UI و فیلتر سمت سرور برای محتوای فعال.
- افزودن نشست مدیر، ورود/خروج، CSRF و محدودکنندهٔ تلاش ورود؛ اتصال مسیرهای `/login` و `/admin`.
- ایجاد شناسهٔ پایدار منو در نصب اولیه و bootstrap سرویس‌های MenuManagement/MenuQueries روی FileMenuRepository.
- افزودن CI برای typecheck/build رابط مشترک Core و نگه‌داری artifactهای build و npm lockfile.

- ثبت composer.lock تولیدشده و تأییدشده توسط Composer CI برای pin شدن دقیق Core روی v0.1.0.
- اتصال Composer به بستهٔ menumania/free-core با نسخهٔ دقیق 0.1.0 (tag ثابت v0.1.0).
- بارگذاری Composer autoloader در bootstrap میزبان و افزودن تست خودکار برای autoload کلاس‌های اصلی Core.
- هم‌راستاسازی Self-host به‌عنوان deployment profile و host adapter برای Core؛ جلوگیری از بازپیاده‌سازی منطق و UI مشترک.
- افزودن اسکلت مستقل PHP 8 با autoload سازگار با PSR-4.
- افزودن Request، Response و Router با پشتیبانی از نصب در زیرشاخه و headerهای امنیتی پایه.
- افزودن صفحهٔ پایهٔ فارسی RTL و قواعد Apache برای محافظت از فایل‌های داخلی.
- افزودن نصب‌کنندهٔ یک‌باره با CSRF، نشست host-only، ساخت مدیر اولیه، هش گذرواژه و ذخیره‌سازی اتمیک در مسیر خصوصی.
- محدودکردن مجوز پوشه و فایل داده و رد مسیر داده‌ای که داخل public قرار می‌گیرد.
- افزودن تست‌های خودکار پایه و CI برای PHP 8.0 تا 8.3.
- ثبت استثنای موقت Gitleaks به دستور مالک؛ secret-scan در GitHub Actions فعال می‌ماند.

## 0.0.2 — ۱۴ آذر ۱۴۰۵

- شعار به «منومانیا، اتوماسیون کافه؛ از سلام تا خداحافظی» یکدست شد، مطابق تغییر دستی صابر.

## 0.0.1 — ۱۴ آذر ۱۴۰۵

- راه‌اندازی مخزن: فقط مستندات، اسکن راز (gitleaks) و قوانین مشارکت. هنوز کدی وجود ندارد.
