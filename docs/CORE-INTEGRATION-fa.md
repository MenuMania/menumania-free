# اتصال Self-host به MenuMania Core

## اصل معماری

این مخزن یک deployment profile برای نصب مستقل MenuMania Core است، نه محصول موازی. Core مالک Domain، Application، پنل کافه، Guest UI، repositoryهای منو/رسانه و workflowهای مشترک است. این مخزن فقط adapterهای وابسته به محیط اجرا را نگه می‌دارد.

## نیازمندی‌های میزبان

1. **Composer dependency:** مصرف `menumania/free-core` از یک tag ثابت نسخه‌دار؛ وابستگی به `dev-main` یا branch شناور ممنوع است.
2. **Installer/bootstrap:** ایجاد مسیرهای خصوصی و ساخت identity اولیه؛ فایل مدیر فعلی صرفاً bootstrap موقت است و باید به adapter هویت/احراز هویت میزبان متصل شود.
3. **Identity/session/access:** login/logout، session host-only، CSRF، authorization و scope نصب تک‌کافه.
4. **HTTP adapter:** اتصال routeها به Application use cases و Queryها؛ مهمان فقط read عمومی دارد.
5. **Public menu publisher:** تولید/انتشار schema عمومی مورد انتظار Guest UI، بدون write از مسیر مهمان.
6. **Media ingress/delivery:** allowlist MIME و تشخیص نوع واقعی، محدودیت حجم، نام‌گذاری opaque، ذخیرهٔ خصوصی و ارائهٔ امن رسانه از طریق route کنترل‌شده.
7. **Retention scheduler:** اجرای دوره‌ای `MediaRetentionCleanup::run()` با همان `FileMenuRepository` و `FileMediaStorage` مشترک.
8. **Maintenance enforcement:** بررسی maintenance marker روی همهٔ مسیرهای تغییردهنده، quiescence و منع writerهای خارج از repository.
9. **Operations:** پیکربندی backup/restore، updater، health checks و logging بدون افشای مسیر/secret.

## ذخیره‌سازی فایل‌محور

Core پیاده‌سازی‌های `FileMenuRepository`، `FileMediaStorage` و `FileMenuBackupManager` را دارد. میزبان باید پوشه‌های جدا و از قبل ساخته‌شده، خارج از web root، خصوصی و محدود به کاربر سیستم‌عامل فراهم کند. تمام نویسنده‌ها باید همان instance/مسیر repository را مصرف کنند؛ نوشتن مستقیم فایل‌های Menu پشتیبانی نمی‌شود.

## دروازهٔ نسخه‌گذاری

سیاست Core مصرف tag ثابت را لازم می‌داند و tagها فقط با تأیید صریح مالک ساخته می‌شوند. در وضعیت فعلی Core هنوز tag/Release مجاز ندارد. بنابراین:
- dependency به branch شناور اضافه نمی‌شود؛
- هیچ source copy/vendor یا کپی کلاس از Core انجام نمی‌شود؛
- پیاده‌سازی endpoint/UI وابسته به API تا تعیین نسخهٔ ثابت متوقف می‌ماند؛
- پس از تأیید مالک برای نخستین tag، Composer integration و تست contract در همین پروفایل انجام می‌شود.

## خارج از محدوده

OTP provider، tenant provisioning/isolation اجرایی، جواز و بررسی انسانی، super-admin و زیرساخت Cloud.
