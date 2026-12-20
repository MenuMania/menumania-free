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

1. **Installer/bootstrap:** ایجاد مسیرهای خصوصی و ساخت identity اولیه؛ فایل مدیر فعلی صرفاً bootstrap موقت است و باید به adapter هویت/احراز هویت میزبان متصل شود.
2. **Identity/session/access:** login/logout، session host-only، CSRF، authorization و scope نصب تک‌کافه.
3. **HTTP adapter:** اتصال routeها به Application use cases و Queryها؛ مهمان فقط read عمومی دارد.
4. **Public menu publisher:** تولید/انتشار schema عمومی مورد انتظار Guest UI، بدون write از مسیر مهمان.
5. **Media ingress/delivery:** allowlist MIME و تشخیص نوع واقعی، محدودیت حجم، نام‌گذاری opaque، ذخیرهٔ خصوصی و ارائهٔ امن رسانه از طریق route کنترل‌شده.
6. **Retention scheduler:** اجرای دوره‌ای MediaRetentionCleanup::run() با همان FileMenuRepository و FileMediaStorage مشترک.
7. **Maintenance enforcement:** بررسی maintenance marker روی همهٔ مسیرهای تغییردهنده، quiescence و منع writerهای خارج از repository.
8. **Operations:** پیکربندی backup/restore، updater، health checks و logging بدون افشای مسیر/secret.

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

### محدودیت‌های باقی‌مانده
- media upload و media delivery route هنوز وجود ندارد؛ در سند مهمان `imageUrl` فعلاً null است.
- اجرای زمان‌بندی‌شدهٔ MediaRetentionCleanup، backup/restore عملیاتی و enforcement کامل maintenance هنوز باقی‌اند.
- build artifact و تست CI، تست دستی روی هاست واقعی یا مجوز انتشار محسوب نمی‌شوند.

### رسانه و retention — وضعیت فعلی
- آپلود مدیر از مسیر `POST /api/merchant/media` با نشست مدیر و CSRF انجام می‌شود.
- فقط JPEG/PNG/WebP با MIME واقعی تأییدشده، حداکثر ۵ مگابایت و ابعاد محدود پذیرفته می‌شود؛ Core FileMediaStorage دوباره نوع واقعی و اندازه را بررسی می‌کند.
- فایل‌ها در مسیر خصوصی خارج از web root ذخیره می‌شوند؛ مرجع رسانه opaque است.
- `GET /media?ref=...` فقط رسانه‌ای را ارائه می‌کند که به آیتم فعال در دستهٔ فعال منوی جاری ارجاع داشته باشد؛ دسترسی مستقیم به media reference استفاده‌نشده یا غیرفعال 404 می‌دهد.
- پنل یک ابزار کوچک بارگذاری تصویر دارد؛ شناسهٔ تولیدشده را می‌توان در فیلد شناسهٔ رسانهٔ آیتم منو وارد کرد.
- دستور `php bin/cleanup-media.php`، Core `MediaRetentionCleanup::run()` را با همان FileMenuRepository و FileMediaStorage اجرا می‌کند. اجرای روزانه باید توسط cron میزبان پیکربندی شود؛ در این مرحله cron واقعی ایجاد نشده است.
- تست `tests/media-flow.php` مسیر CSRF، upload، MIME، URL مهمان، public delivery، عدم دسترسی به رسانهٔ بدون ارجاع و حفظ رسانه در پنجرهٔ retention را پوشش می‌دهد.
