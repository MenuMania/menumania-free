# منومانیا رایگان (MenuMania Free)

> **وضعیت: در حال طراحی، هنوز کدی ندارد.**
> این مخزن فعلاً **خصوصی** است. فقط پس از بازبینی امنیتی دستی و تأیید صریح صابر عمومی می‌شود.

**منومانیا** یک سیستم اتوماسیون کافه است: «منومانیا، اتوماسیون کافه؛ از نشستن تا خداحافظی».
**منومانیا رایگان** همان منوی آنلاین ساده است، با لوگوی منومانیا و یک بج کوچک «رایگان». برند جدا ندارد.

## این پروژه چیست؟

نسخهٔ **انفرادی و متن‌باز** منوی آنلاین برای **یک کافه**. هر کسی می‌تواند آن را دانلود کند، روی هاست خودش نصب کند و تغییر بدهد.

- منوی دسته‌بندی‌شده، آیتم‌ها، عکس، نشان‌ها
- یک QR برای کل منو
- فارسی و راست‌به‌چپ (RTL)
- خروجی و ورودی JSON
- آپدیت امضاشده از Releaseهای گیت‌هاب (سیستم آپدیت از صفر نوشته می‌شود)

## رابطه با لایهٔ ابری (هستهٔ باز)

یک کد پایه، دو لایه:

| لایه | کجا | چه می‌دهد |
|---|---|---|
| **هستهٔ باز** (همین مخزن) | عمومی (بعداً) | منوی یک کافه، قابل نصب روی هر هاست، AGPL-3.0 |
| **لایهٔ ابری** (`menumania-free-cloud`) | خصوصی | چندکافه‌ای، ثبت‌نام با پیامک، پنل ادمین، محدودیت‌های ضد سوءاستفاده؛ روی `free.menumania.ir` |

لایهٔ ابری هسته را **بدون تغییر** برمی‌دارد و از «نقاط اتصال» (hooks) رویش سوار می‌شود. هر اصلاح هسته، اینجا انجام می‌شود. جزئیات در [docs/ARCHITECTURE-fa.md](docs/ARCHITECTURE-fa.md).

## مجوز، نام و لوگو

- کد: **GNU AGPL-3.0** (فایل [LICENSE](LICENSE)). هر کس نسخهٔ تغییریافته را روی سرور عمومی اجرا کند، باید کد آن را هم بدهد.
- نام و لوگوی «منومانیا» **علامت تجاری** است و جزو مجوز آزاد نیست. قوانین در [TRADEMARK.md](TRADEMARK.md).
- لوگوی منومانیا و خط «ساخته‌شده با منومانیا / Built with MenuMania» به‌صورت پیش‌فرض نمایش داده می‌شود.
- فورک‌ها نمی‌توانند خود را «منومانیای رسمی» معرفی کنند.

## پشتهٔ برنامه‌ریزی‌شده

PHP 8 + MySQL/MariaDB، با SQLite به‌عنوان گزینهٔ اختیاری برای نصب‌های کوچک. قابل اجرا روی هاست‌های اشتراکی معمول (cPanel).

## کجا کار می‌کنیم؟

- بورد پروژه: [منومانیا رایگان](https://github.com/orgs/MenuMania/projects/1) (پروژهٔ سازمان MenuMania)
- ایشوها: همین مخزن، برگهٔ Issues
- مشارکت: [CONTRIBUTING.md](CONTRIBUTING.md) — امنیت: [SECURITY.md](SECURITY.md)

---

## English summary

**MenuMania Free** is the planned open-source, self-hostable online menu for a **single cafe** (PHP 8, MySQL/MariaDB with optional SQLite, AGPL-3.0). It is the *open core*: a private SaaS layer (`menumania-free-cloud`, served at `free.menumania.ir`) runs this core unmodified and adds multi-tenant signup, SMS OTP, admin panel and anti-abuse limits.

**Status: design phase, no code yet.** This repository is private and will be made public only after a manual security review and the owner's explicit approval.

The code is AGPL-3.0. The MenuMania name and logo are trademarks and are not licensed under the AGPL; see [TRADEMARK.md](TRADEMARK.md). A "Built with MenuMania" attribution line is planned as an additional term (pending legal review).
