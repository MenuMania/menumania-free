# اتصال Self-host به MenuMania Core

## اصل معماری

این مخزن یک deployment profile برای نصب مستقل MenuMania Core است، نه محصول موازی. Core مالک Domain، Application، پنل کافه، Guest UI، repositoryهای منو/رسانه و workflowهای مشترک است. این مخزن فقط adapterهای وابسته به محیط اجرا را نگه می‌دارد.

## اتصال نسخه‌دار Composer

- بستهٔ menumania/free-core از مخزن عمومی Core و با نسخهٔ دقیق 0.1.0 مصرف می‌شود.
- این نسخه به tag ثابت v0.1.0 اشاره دارد؛ tag روی commit aae39d9ae27c9e5c1feffedc7ccbcc4a4b56095f ایجاد و از طریق GitHub Actions تأیید شده است.
- وابستگی به main، dev-main یا branch شناور ممنوع است.
- هیچ source copy یا vendor کردن دستی کد Core انجام نمی‌شود؛ Composer مسئول دریافت dependency است.
- bootstrap.php ابتدا Composer autoloader را بارگذاری می‌کند و سپس autoloader محلی میزبان را ثبت می‌کند.
- تست tests/core-integration.php وجود و autoload شدن کلاس‌های اصلی Application و file adapterهای Core را بررسی می‌کند.

## نیازمندی‌های میزبان

1. **Installer/bootstrap:** ایجاد مسیرهای خصوصی، شناسهٔ پایدار منو و مدیر اولیه؛ این بخش و منوی اولیه به Core متصل شده‌اند.
2. **Identity/session/access:** ورود/خروج، نشست host-only، CSRF و rate limit پیاده‌سازی شده‌اند؛ تست خودکار دارند.
3. **HTTP adapter:** routeهای پنل به MenuManagement/MenuQueries متصل‌اند؛ تمام writeها سمت سرور احراز هویت و CSRF می‌شوند.
4. **Public menu publisher:** سند Guest UI از مسیر فقط‌خواندنی منتشر می‌شود؛ مهمان هیچ write endpoint ندارد.
5. **Media ingress/delivery:** آپلود JPEG/PNG/WebP با MIME واقعی، محدودیت حجم/ابعاد، ذخیرهٔ خصوصی و ارائه فقط برای رسانهٔ ارجاع‌شده به آیتم فعال پیاده‌سازی شده است.
6. **Retention scheduler:** دستور CLI اجرای MediaRetentionCleanup آماده است؛ پیکربندی cron روزانه توسط میزبان هنوز باقی است.
7. **Maintenance enforcement:** بررسی maintenance marker روی همهٔ مسیرهای تغییردهنده، quiescence و منع writerهای خارج از repository هنوز باقی است.
8. **Operations:** اتصال backup/restore منوی جاری به Core پیاده‌سازی شده است؛ Maintenance Gate روی تمام writeها enforce می‌شود. برش اولیهٔ layout نسخه‌دار Updater و preflight capability نیز افزوده شده، اما bootstrap نسخه‌دار، adapterهای migration/backup مخصوص Updater و اجرای update هنوز باقی‌اند.

## ذخیره‌سازی فایل‌محور

Core پیاده‌سازی‌های FileMenuRepository، FileMediaStorage و FileMenuBackupManager را دارد. میزبان باید پوشه‌های جدا و از قبل ساخته‌شده، خارج از web root، خصوصی و محدود به کاربر سیستم‌عامل فراهم کند. تمام نویسنده‌ها باید همان instance/مسیر repository را مصرف کنند؛ نوشتن مستقیم فایل‌های Menu پشتیبانی نمی‌شود.

## خارج از محدوده

OTP provider، tenant provisioning/isolation اجرایی، جواز و بررسی انسانی، super-admin و زیرساخت Cloud.

## وضعیت پیاده‌سازی فعلی — 2026-12-20

### اتصال HTTP و احراز هویت
- `/login` ورود مدیر را با AdminAuthenticator، نشست امن، CSRF و محدودکنندهٔ تلاش‌های ناموفق انجام می‌دهد.
- `/admin` فقط برای نشست مدیر قابل دسترسی است.
- `GET /api/merchant/menu` snapshot پنل را فقط برای مدیر برمی‌گرداند.
- `POST /api/merchant/action` عملیات تغییر منو را فقط با نشست معتبر و CSRF token اجرا می‌کند.
- `GET /menu.json` سند عمومی مهمان را بدون نشست ارائه می‌کند؛ فقط دسته‌ها و آیتم‌های فعال را برمی‌گرداند. یادداشت مهمان همچنان محلی است.
- منوی اولیه با شناسهٔ تصادفی پایدار در زمان نصب ساخته می‌شود و تمام عملیات از MenuManagement/MenuQueries و FileMenuRepository نسخهٔ Core استفاده می‌کنند.

### اتصال UI مشترک
- `frontend/src/host-main.tsx` مستقیماً App و GuestMenu را از مسیر Composer vendor import می‌کند؛ هیچ سورس Core در این مخزن کپی نشده است.
- `frontend/src/host-adapter.ts` قرارداد دقیق MerchantPanelAdapter را به API میزبان متصل می‌کند.
- build با Vite در CI انجام می‌شود و manifest در `public/assets/build/.vite/manifest.json` قرار می‌گیرد؛ PHP manifest را می‌خواند تا asset URLها را با base path نصب تولید کند.
- Node روی هاست هدف لازم نیست؛ فقط خروجی build باید در بستهٔ نصب قرار بگیرد.
- npm lockfile در CI تولید و به‌صورت artifact نگه‌داری می‌شود؛ commit lockfile نهایی هنوز باز است.

### Backup/Restore — پیاده‌سازی در حال بازبینی
- میزبان پوشهٔ `var/backups/` را خارج از web root با مجوز `0700` provision می‌کند و Core `FileMenuBackupManager` را با همان `FileMenuRepository` و `RandomIdGenerator` متصل می‌کند.
- Core تنها مسئول ایجاد، checksum/ساختار validation و restore است؛ adapter میزبان فقط شناسه‌های opaque را در `catalog.json` نگه می‌دارد تا backupها قابل فهرست‌کردن باشند. مسیر فایل یا محتوای backup از API افشا نمی‌شود.
- فایل‌های backup و catalog/lock با مجوز `0600` نگه‌داری می‌شوند؛ catalog از symlink، hardlink و شناسهٔ خارج از قالب ۳۲ رقم hex رد می‌شود.
- `GET /api/merchant/backups` فهرست metadata را فقط برای مدیر می‌دهد؛ `POST /api/merchant/backups/create` و `POST /api/merchant/backups/restore` نشست معتبر و CSRF می‌خواهند.
- Restore فقط backup متعلق به menu ID همین نصب را می‌پذیرد و از compare-and-save revision در Core استفاده می‌کند؛ conflict با HTTP 409 گزارش می‌شود. UI پیش از بازیابی تأیید صریح می‌گیرد.
- backup per-menu است: aggregate منو و media referenceها ذخیره می‌شوند، نه بایت تصاویر، ticketها، session یا secret. پس از restore ممکن است فایل تصویر وجود نداشته باشد؛ رفتار placeholder از Guest UI مشترک Core استفاده می‌کند.
- Core در نسخهٔ ثابت v0.1.0 فهرست‌کردن backupها را ارائه نمی‌کند؛ catalog میزبان فقط نگاشت شناسه‌هاست و هیچ منطق backup/restore را بازنویسی نمی‌کند.

### Updater — برش اولیهٔ layout
- دستور `php bin/updater-preflight.php` فقط layout خصوصی `var/updater/releases`، `var/updater/staging`، `var/updater/active` و `var/updater-control` را provision/بررسی می‌کند؛ مسیر واقعی از `MENUMANIA_DATA_DIR` می‌آید و باید خارج از web root باشد.
- `public/index.php` نقش front controller پایدار دارد: در نبود active pointer به اجرای flat فعلی ادامه می‌دهد؛ در صورت وجود pointer، آن را با Core `FileReleaseManager` اعتبارسنجی کرده و فقط `public/index.php` داخل release تغییرناپذیر را dispatch می‌کند. pointer خراب، release tree ناامن یا entrypoint نامعتبر fail-closed و HTTP 503 است.
- درخواست‌های `/assets/*` از front controller عبور می‌کنند تا assetها از release فعال خوانده شوند؛ resolver فقط فایل‌های regular زیر `public/assets` و پسوندهای صریح CSS/JS/JSON/image/font را می‌پذیرد، traversal و symlink رد می‌شود. قبل از فعال‌سازی، assetهای flat فعلی از همان مسیر stable ارائه می‌شوند.
- dispatch نسخه‌دار، path/base path درخواست را تغییر نمی‌دهد؛ `Request::fromGlobals()` همچنان `SCRIPT_NAME` ورودی پایدار را می‌بیند و نصب در زیرشاخه حفظ می‌شود. هیچ route update یا activation ایجاد نشده است.
- preflight قابلیت ایجاد و جایگزینی atomic symlink را با فایل‌های موقت آزمایش و پاک‌سازی می‌کند؛ pointer فعال واقعی را نمی‌سازد یا تغییر نمی‌دهد.
- کلید عمومی trusted از متغیر محیطی `MENUMANIA_UPDATER_PUBLIC_KEY` به‌صورت Base64 فقط از نظر شکل/طول بررسی می‌شود؛ این مرحله هنوز آن را به verifier متصل نمی‌کند.
- اجرای update عمداً در دسترس نیست؛ bootstrap فقط release pointer موجود را resolve/dispatch می‌کند. نصب flat تا زمان activation مجاز و امن باقی می‌ماند؛ adapterهای کامل migration/backup/health و trust هنوز لازم‌اند.

### محدودیت‌های باقی‌مانده
- زمان‌بندی واقعی روزانه برای MediaRetentionCleanup هنوز باید توسط cron میزبان تنظیم شود.
- enforcement کامل maintenance و updater میزبان هنوز باقی‌اند.
- build artifact و تست CI، تست دستی روی هاست واقعی یا مجوز انتشار محسوب نمی‌شوند.

### رسانه و retention — وضعیت فعلی
- آپلود مدیر از مسیر `POST /api/merchant/media` با نشست مدیر و CSRF انجام می‌شود.
- فقط JPEG/PNG/WebP با MIME واقعی تأییدشده، حداکثر ۵ مگابایت و ابعاد محدود پذیرفته می‌شود؛ Core FileMediaStorage دوباره نوع واقعی و اندازه را بررسی می‌کند.
- فایل‌ها در مسیر خصوصی خارج از web root ذخیره می‌شوند؛ مرجع رسانه opaque است.
- `GET /media?ref=...` فقط رسانه‌ای را ارائه می‌کند که به آیتم فعال در دستهٔ فعال منوی جاری ارجاع داشته باشد؛ دسترسی مستقیم به media reference استفاده‌نشده یا غیرفعال 404 می‌دهد.
- پنل یک ابزار کوچک بارگذاری تصویر دارد؛ شناسهٔ تولیدشده را می‌توان در فیلد شناسهٔ رسانهٔ آیتم منو وارد کرد.
- دستور `php bin/cleanup-media.php`، Core `MediaRetentionCleanup::run()` را با همان FileMenuRepository و FileMediaStorage اجرا می‌کند. اجرای روزانه باید توسط cron میزبان پیکربندی شود؛ در این مرحله cron واقعی ایجاد نشده است.
- تست `tests/media-flow.php` مسیر CSRF، upload، MIME، URL مهمان، public delivery، عدم دسترسی به رسانهٔ بدون ارجاع و حفظ رسانه در پنجرهٔ retention را پوشش می‌دهد.
