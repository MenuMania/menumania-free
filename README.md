# منومانیا رایگان (MenuMania Free)

> وضعیت: برنامه‌ریزی و طراحی؛ پیاده‌سازی هنوز شروع نشده است.
> این مخزن خصوصی می‌ماند تا بازبینی امنیتی دستی کامل و مالک صریحاً انتشار عمومی را تأیید کند.

منومانیا رایگان یک منوی آنلاین مستقل با هویت بصری MenuMania است؛ برای نصب توسط هر کافه روی هاست خودش.

## امکانات Self-host

- نصب در زیرشاخهٔ دامنهٔ مشتری؛ یک کافه در هر نصب
- بدون هر نوع دیتابیس؛ ذخیره‌سازی کاملاً فایل‌محور
- پنل مدیریت دسته‌ها، محصولات، قیمت، توضیحات، وضعیت موجودی و تصاویر
- منوی عمومی واکنش‌گرا، فارسی و راست‌به‌چپ (RTL)
- QR برای منو
- یادداشت سفارش فقط به‌صورت محلی در مرورگر بازدیدکننده؛ این نسخه سفارش را به سرور ارسال نمی‌کند
- پشتیبان‌گیری، بازیابی، خروجی/ورودی داده و به‌روزرسانی امن با امکان بازگشت

## معماری

پروژه از یک Core مستقل و کاملاً بازنویسی‌شده از صفر استفاده می‌کند. قراردادهای Core امکان استفاده از دو آداپتور را می‌دهند:
- Self-host: ذخیره‌سازی فایل‌محور و بدون دیتابیس
- Cloud: آداپتور ذخیره‌سازی/دیتابیس مستقل در مخزن جداگانه MenuMania/menumania-free-cloud

قابلیت‌های مختص Cloud مانند OTP، چندمستاجری، بررسی جواز و تیکتینگ وارد بستهٔ Self-host نمی‌شوند.

## قوانین استقلال و امنیت

- هیچ کد، فایل، snippet، تاریخچهٔ Git، commit، patch، dependency config یا منطق اجرایی از محصول پولی MenuMania کپی یا منتقل نمی‌شود.
- سورس محصول پولی برای مقایسه یا مهندسی معکوس بررسی نمی‌شود. فقط مشخصات مکتوب مالک و مرجع بصری/تمی مجاز است.
- تمام کد، تست و مستندات این پروژه از صفر نوشته می‌شود.
- هیچ secret یا اطلاعات زیرساختی در مخزن ثبت نمی‌شود.
- این مخزن تا بازبینی امنیتی و تأیید صریح مالک خصوصی می‌ماند.

## مجوز و برند

مجوز کد و شرایط استفاده از نام/لوگوی MenuMania در فایل‌های LICENSE و TRADEMARK توضیح داده می‌شود. نام و لوگو به‌خودی‌خود تحت مجوز کد آزاد نمی‌شوند.

## مشارکت و پیگیری

برنامهٔ کامل و تصمیم‌های الزام‌آور در [Issue مادر](https://github.com/MenuMania/menumania-free/issues/8) ثبت شده‌اند. هر مرحلهٔ توسعه باید در Issue مربوطه همراه با فایل‌های تغییرکرده، تست‌ها، نتیجه و گام بعد گزارش شود.

---

## English summary

MenuMania Free is an independently written, self-hosted online menu for one cafe per installation. It runs without any database and stores data in validated files. It includes a cafe admin panel, a public RTL-friendly menu, QR support, local-only order notes, backups, restore, and a secure signed updater.

The repository remains private until a manual security review and the owner's explicit approval. No code, files, Git history, patches, snippets, or implementation logic from MenuMania's paid product may be copied, inspected, or reused.