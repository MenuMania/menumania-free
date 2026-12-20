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
