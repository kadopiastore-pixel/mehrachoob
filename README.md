# مهرا وود — mehrachoob.com (بعداً mehrachoob.ir)

فروشگاه اینترنتی محصولات چوبی با WordPress، WooCommerce و قالب Flatsome، به‌اضافه‌ی پلاگین اختصاصی `woodshop-core`.

| سند | محتوا |
| --- | --- |
| [docs/PRD.md](docs/PRD.md) | سند کامل محصول: فازبندی، نیازمندی‌ها، معیارهای پذیرش |
| [docs/CATEGORIES.md](docs/CATEGORIES.md) | درخت دسته‌ها، slugها، کدها و ویژگی‌ها |
| [docs/OPEN-QUESTIONS.md](docs/OPEN-QUESTIONS.md) | سؤال‌های باز و جواب‌ها |
| [docs/DEV-RULES.md](docs/DEV-RULES.md) | قواعد توسعه |

## راه‌اندازی محیط لوکال (M0)

دو راه دارد: **بدون Docker** که الان روی همین سیستم فعال است، یا **با Docker**.

### راه فعلی: بدون Docker و بدون نیاز به ادمین

PHP 8.2، MariaDB 10.11، WP-CLI و Composer به‌صورت portable در پوشه‌ی `tools/` گذاشته شده‌اند. وردپرس هم در `.local/wordpress` نصب است. هر دو پوشه در git ثبت نمی‌شوند. پلاگین، child theme و mu-plugins با junction به همین ریپو وصل شده‌اند، پس هر تغییری در کد فوراً روی سایت دیده می‌شود.

در Git Bash، از ریشه‌ی پروژه:

```bash
bash bin/local.sh start
```

| کار | دستور |
| --- | --- |
| روشن کردن (دیتابیس و سایت) | `bash bin/local.sh start` |
| خاموش کردن | `bash bin/local.sh stop` |
| وضعیت | `bash bin/local.sh status` |
| اجرای WP-CLI | `bash bin/local.sh wp <command>` |
| اجرای تست‌های پلاگین | `bash bin/local.sh test` |
| نصب از صفر (قابل تکرار) | `bash bin/local.sh setup` |

- سایت: http://localhost:8080 و پنل مدیریت: http://localhost:8080/wp-admin
- نام کاربری و رمز ادمین در فایل `.env` است.
- دیتابیس روی پورت **3307** است تا با MySQL دیگری روی سیستم تداخل نکند.
- ایمیل‌ها ارسال نمی‌شوند و در فایل `.local/wordpress/wp-content/mail.log` ثبت می‌شوند.

### راه Docker

#### پیش‌نیازها (یک بار)
1. **Docker Desktop** برای ویندوز (با WSL2): https://www.docker.com/products/docker-desktop/
2. **Git for Windows** (که Git Bash را هم دارد). این مورد نصب است.
3. **Flatsome**: نسخه‌ی راست‌چین (rtl-theme.com، لایسنس روی دامنه‌ی mehrachoob.com، فعال در «مدیریت هوشمند راست‌چین»). فایل `flatsome.zip` (فقط قالب parent) و بسته‌ی کامل در `private/flatsome-package/` است. این نسخه ionCube رمزگذاری‌شده است و روی این کامپیوتر اجرا نمی‌شود؛ تست ظاهری روی هاست. این پوشه هیچ‌وقت در git ثبت نمی‌شود.

#### نصب
در Git Bash، از ریشه‌ی پروژه:

```bash
cp .env.example .env      # بعد پسوردهای داخل .env را عوض کنید
bash bin/setup.sh
```

بعد از اجرای این دو دستور:
- سایت: http://localhost:8080
- پنل مدیریت: http://localhost:8080/wp-admin
- ایمیل‌های تستی (Mailpit): http://localhost:8025
- phpMyAdmin (اختیاری): `docker compose --profile tools up -d`، بعد http://localhost:8081

#### دستورهای روزمره (Docker)

| کار | دستور |
| --- | --- |
| روشن کردن | `docker compose up -d` |
| خاموش کردن | `docker compose down` |
| اجرای WP-CLI | `docker compose --profile cli run --rm wpcli wp <command>` |
| ذخیره‌ی تنظیمات Customizer یا Flatsome در git | `bash bin/export-theme-mods.sh` |
| ذخیره‌ی صفحه‌ها و UX Blockها در git | `bash bin/export-content.sh` |
| برگرداندن صفحه‌ها از git | `bash bin/import-content.sh` |

> بعد از هر تغییری که از داخل پنل وردپرس انجام می‌شود (Customizer یا UX Builder)، export بگیرید و commit کنید. در غیر این صورت، آن تغییر فقط در دیتابیس لوکال می‌ماند.

## ساختار

```
docs/                       PRD، دسته‌ها، سؤال‌ها، فایل‌های پروپوزال
docker/ + docker-compose.yml محیط لوکال (PHP 8.2، MariaDB 10.11، Redis، Mailpit)
bin/                        اسکریپت‌های نصب و همگام‌سازی
config/theme-mods.json      تنظیمات قالب (نسخه‌بندی‌شده)
content/pages|blocks/       محتوای UX Builder (نسخه‌بندی‌شده)
wp-content/plugins/woodshop-core/  همه‌ی منطق اختصاصی
wp-content/themes/woodshop-child/  فقط ظاهر
wp-content/mu-plugins/      ابزارهای محیط لوکال
private/                    فایل‌های لایسنس‌دار (در git نیست)
```
