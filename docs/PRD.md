# PRD — فروشگاه اینترنتی محصولات چوبی (B2C + B2B)

> **نسخه:** 1.1 · **تاریخ:** ۲۱ آبان ۱۴۰۵ (2026-11-12) · **مالک محصول:** مونا
> **مخاطب:** خودم + Mo0one Tavakol (توسعه‌دهنده) · **وضعیت:** Draft برای شروع توسعه
> **تغییرات 1.1:** فازبندی جدید (اول B2C فقط با دسته آینه، B2B در فاز آخر)، ایجنت دریافت و استخراج دیتای محصول، باسلام، کاتالوگ PDF همکار با واترمارک، قیمت همکاری با AJAX بدون کش، پرداخت مستقیم همکار زیر سقف، Matomo، ربات بله/تلگرام برای مدیر، اینماد در M0، مالیات و سامانه مودیان. نسخه قبلی: `archive/PRD-woodshop-technical-v1.0.md`. سؤال‌های باز: `OPEN-QUESTIONS.md`.

این فایل سه PRD را در یک جا دارد:

| PRD | نام | محدوده |
| --- | --- | --- |
| **PRD-1** | Storefront & Retail | برند، theme، صفحات، catalog، product page و variations، checkout تکی، SEO، e-commerce tracking، محتوا |
| **PRD-2** | Wholesale & Lead Generation | ثبت‌نام همکار با OTP، lead management، wholesale pricing visibility، tiering، quote (پیش‌فاکتور) flow |
| **PRD-3** | Back-office, Automation & AI | suppliers، SKU، pricing engine، inventory و reservation، Excel import، notification engine، dashboard، marketplace sync، AI agents |

بخش‌های مشترک (stack، RBAC، NFR، milestones) قبل و بعد از PRDها آمده‌اند.

> **مهم:** ترتیب ساخت **ترتیب بخش‌های این سند نیست**. ترتیب ساخت در بخش 0.1 (فازبندی) و بخش 8 (Milestones) آمده است.

---

## 0.1 فازبندی (Phasing) — تصمیم کارفرما، نسخه 1.1

سایت به‌صورت تدریجی بالا می‌آید: اول فروش تکی با یک دسته کامل، بعد دیتای بقیه محصولات کم‌کم با ایجنت وارد می‌شود، و فروش عمده در آخر.

| فاز | نام | محتوا | خروجی |
| --- | --- | --- | --- |
| **P1** | **لانچ B2C با دسته آینه** | محیط، اینماد، پلاگین پایه، برند و طراحی، **درخت کامل دسته‌ها و زیردسته‌ها (طراحی‌شده)**، فقط محصولات **دسته آینه** منتشر می‌شوند، صفحه محصول، فیلتر، سبد و checkout تکی، درگاه، ارسال، پیامک سفارش | سایت زنده با فروش تکی آینه |
| **P2** | **ایجنت دریافت و استخراج دیتای محصول** | کانال‌های دریافت (trigger)، استخراج ساختاریافته با AI، اعتبارسنجی، Review Queue، ذخیره در دیتابیس؛ suppliers، SKU، pricing engine (فقط retail)، import/export اکسل، موجودی و labelها | دیتای بقیه دسته‌ها کم‌کم کامل و منتشر می‌شود |
| **P3** | **سئو** | Rank Math، schema، متن دسته‌ها، redirect، performance و Core Web Vitals، Content Agent برای عنوان و توضیح | AC-1.6، AC-1.7 |
| **P4** | **ایکامرس ترکینگ** | GTM، GA4، Clarity، Search Console، **Matomo self-hosted**، UTM و attribution | AC-1.5، AC-1.8 |
| **P5** | **اتصال به بازارها** | **باسلام**، ترب، دیجی‌کالا، اسنپ‌شاپ؛ channel price | AC-3.12 |
| **P6** | **فروش عمده (B2B)** | احراز هویت و لاگین همکار با OTP، جمع‌آوری و مدیریت لید، tiering، قیمت همکاری، پیش‌فاکتور، **کاتالوگ PDF محصولات عمده با واترمارک**، **ایجنت‌های سفارش کالا** | PRD-2 کامل |
| **P7** | **عملیات و گزارش** | notification matrix کامل، ربات بله/تلگرام مدیر، داشبورد مدیریتی، Price & Label Agent، Inventory Report Agent | AC-3.7 تا AC-3.11 |

قواعد فازبندی:
- در P1 تا P5، **هیچ‌چیز از B2B روی سایت دیده نمی‌شود** (نه دکمه ورود همکار، نه CTA قیمت عمده، نه صفحه راهنمای خرید عمده). فقط کد و جدول‌ها از M1 آماده‌اند تا بعداً migration سنگین لازم نشود.
- نقش‌های `ws_partner` و `ws_sales` در M1 تعریف می‌شوند ولی تا P6 کاربری با این نقش‌ها ساخته نمی‌شود.
- هر فاز روی سایت زنده (production) منتشر می‌شود؛ قبل از هر انتشار، تست روی staging.

---

## 0. نحوه استفاده در توسعه

- این فایل را در ریپو در `docs/PRD.md` بگذار و در `docs/DEV-RULES.md` به آن ارجاع بده (نمونه در Appendix A).
- هر requirement یک ID دارد: `FR-<prd>.<n>` و هر معیار پذیرش `AC-<prd>.<n>`. در commit و PR به ID ارجاع بده.
- ترتیب ساخت: بخش ۸ (Milestones). هر milestone یک branch و یک PR.
- قبل از شروع هر milestone، سؤال‌های باز مربوط (بخش ۱۰) را جواب بده یا default را صریح قبول کن.
- منطق محاسباتی (قیمت، موجودی، tier) **deterministic** است و unit test دارد. LLM فقط برای تولید محتوا، خلاصه و توضیح anomaly استفاده می‌شود؛ هیچ عددی را LLM تعیین نمی‌کند.

---

## 1. Context

- **برند:** مهرا وود (Mehra Wood) · **دامنه فعلی: `mehrachoob.com`** (خرید از صباهاست، ۱۴۰۵/۰۸). **هدف نهایی: `mehrachoob.ir`** بعد از تکمیل ثبت در ایرنیک (احراز هویت هدا)؛ آن موقع سایت به `.ir` منتقل و `.com` با 301 (مسیر حفظ‌شده) به آن ریدایرکت می‌شود (برنامه‌ی انتقال: OPEN-QUESTIONS N21).
- **کسب‌وکار:** پخش و عمده‌فروشی محصولات چوبی (آشپزخانه و دکوراسیون) در بازار شوش تهران.
- **کاتالوگ:** حدود 1,000 SKU، تأمین از چند vendor (تولیدکننده). یک محصول ممکن است از چند vendor تأمین شود.
- **قیمت:** فصلی و وابسته به قیمت خرید از vendor تغییر می‌کند.
- **دو هدف سایت:**
  1. **B2C retail:** فروش تکی آنلاین به مصرف‌کننده.
  2. **B2B wholesale + lead gen:** جمع‌کردن lead همکاران (فروشگاه‌دار، پخش‌کننده) با کمترین friction و تبدیل lead به سفارش عمده از طریق پیش‌فاکتور.
- **تصمیم‌های قطعی کارفرما:**
  - احراز هویت با مدارک (KYC) لازم نیست؛ فقط تأیید شماره موبایل.
  - حداقل سفارش (MOQ) نداریم.
  - تخفیف پله‌ای بر اساس تعداد (quantity tier discount) فعلاً نداریم.
  - زمان‌بندی قیمت فصلی (scheduled pricing) نداریم.

### 1.1 Success metrics (اهداف قابل اندازه‌گیری)

| Metric | تعریف | Target |
| --- | --- | --- |
| Partner sign-ups | تعداد همکار با OTP تأییدشده در ماه | `[TBD]` |
| Lead → first order | درصد leadها که در 60 روز اولین سفارش پرداخت‌شده دارند | `[TBD]` |
| Quote → paid | درصد پیش‌فاکتورهای ارسال‌شده که پرداخت می‌شوند | `[TBD]` |
| Quote response time | میانه زمان از `quote requested` تا `quote sent` | < 4 ساعت کاری |
| Retail conversion rate | سفارش پرداخت‌شده / sessions | `[TBD]` |
| Price update time | زمان به‌روزرسانی قیمت همه کالاهای یک vendor | < 5 دقیقه |
| Content completeness | درصد محصولات منتشرشده با عکس + توضیح + همه attributes | ≥ 95% |

---

## 2. Tech stack & architecture

### 2.1 Stack

| لایه | انتخاب |
| --- | --- |
| CMS / Commerce | WordPress 6.8+، WooCommerce 9+ با **HPOS فعال** |
| Runtime | PHP 8.2+، MariaDB 10.6+ (یا MySQL 8)، Redis object cache |
| Web server | LiteSpeed یا OpenLiteSpeed + LiteSpeed Cache |
| Theme | Flatsome 3.20+ (parent، هرگز ویرایش نشود) + child theme `woodshop-child`؛ page builder: UX Builder خود Flatsome (بدون Elementor) |
| Custom code | plugin اختصاصی `woodshop-core` (همه منطق اختصاصی اینجاست؛ هیچ تغییری در core، WooCommerce یا theme اصلی) |
| Async jobs | Action Scheduler (همراه WooCommerce) |
| Excel | `openspout/openspout` (streaming XLSX/CSV، مصرف حافظه کم) |
| PDF | `dompdf/dompdf` یا `mpdf/mpdf` (پشتیبانی RTL و فونت فارسی؛ mPDF ترجیح دارد) |
| Hosting | سرور ابری ایرانی، حداقل 4 vCPU / 8GB RAM / 60GB NVMe، backup روزانه offsite |

### 2.2 Third-party plugins

| کاربرد | Plugin | نکته |
| --- | --- | --- |
| فارسی‌سازی، تاریخ شمسی، استان/شهر | Persian WooCommerce | رایگان |
| درگاه پرداخت | plugin رسمی درگاه (زرین‌پال یا بانک) | رایگان |
| ترب | plugin رسمی ترب | فقط retail price |
| دیجی‌کالا | plugin sync پنل فروشندگان (مثل دیجیکسل) | پولی؛ channel price از `woodshop-core` |
| اسنپ‌شاپ | plugin sync اسنپ‌شاپ | پولی؛ channel price از `woodshop-core` |
| باسلام | API/plugin رسمی باسلام برای غرفه‌داران | channel price از `woodshop-core`؛ وضعیت API در P5 بررسی شود |
| SEO | Rank Math | نسخه رایگان |
| Tracking | GTM4WP + Microsoft Clarity | رایگان |
| Analytics داخلی (پشتیبان) | Matomo self-hosted روی سرور ایران | در اختلال اینترنت بین‌الملل، داده از دست نمی‌رود؛ بدون PII |
| فاکتور فروش تکی | PDF Invoices & Packing Slips | پیش‌فاکتور B2B را `woodshop-core` می‌سازد |
| Cache | LiteSpeed Cache | بدون vary نقش؛ قیمت همکاری با AJAX (FR-2.4) |
| Backup / Security | UpdraftPlus، Wordfence | 2FA برای نقش‌های مدیریتی |

**لازم نیست:** B2BKing، Wholesale Suite، WP All Import. کارشان را `woodshop-core` انجام می‌دهد.

### 2.3 ساختار `woodshop-core`

```
woodshop-core/
├── woodshop-core.php            # bootstrap, constants, HPOS compatibility declaration
├── composer.json                # PSR-4: Woodshop\Core\ → src/
├── src/
│   ├── Plugin.php               # module registry
│   ├── Install/Migrations.php   # dbDelta, versioned schema (option ws_db_version)
│   ├── Roles/Capabilities.php
│   ├── Catalog/                 # Suppliers, ProductSupplier, Sku, Attributes
│   ├── Pricing/                 # PricingEngine, BulkPriceChange, PriceHistory, ChannelPrices
│   ├── Inventory/               # Availability, Reservations, Labels, LowStock
│   ├── Wholesale/               # Otp, PartnerRegistration, PriceVisibility, Tiers, PartnerAccount
│   ├── Leads/                   # LeadRepository, LeadAdmin, Attribution (UTM)
│   ├── Quotes/                  # QuoteStatuses, QuoteAdmin, QuotePdf, QuotePayLink, Expiry
│   ├── Notifications/           # EventBus, SmsGatewayInterface, Kavenegar|IPPanel adapters, MessengerBot (Bale|Telegram), Templates, Log
│   ├── ImportExport/            # Templates, Validator (dry-run), BatchImporter, Exporter
│   ├── Reports/                 # Dashboard, Kpis, Exports
│   ├── Integrations/            # Torob, Digikala, SnappShop glue (filters), Gtm dataLayer
│   ├── Intake/                  # Channels (Bot, Upload, Email), Extractor, Normalizer, IntakeQueue (P2)
│   ├── Catalogs/                # PartnerCatalogPdf, Watermark, DownloadLog (P6)
│   ├── Agents/                  # LlmClient, ContentAgent, PriceLabelAgent, InventoryAgent, OrderAgent, ReviewQueue
│   └── Audit/AuditLog.php
├── prompts/                     # versioned agent prompts (*.md)
├── templates/                   # PDF, admin views, my-account tabs
├── assets/                      # admin JS/CSS (RTL)
├── languages/                   # text domain: woodshop-core
└── tests/                       # PHPUnit + Playwright E2E
```

- Namespace: `Woodshop\Core\…`، prefix توابع و hookها: `ws_`، prefix جدول‌ها: `{$wpdb->prefix}ws_`.
- REST API: namespace `woodshop/v1`، همه endpointها با `permission_callback` و capability.
- Secrets (SMS API key، LLM API key) در `wp-config.php` به‌صورت constant، نه در دیتابیس.
- همه متن‌های UI فارسی با `__()` و text domain `woodshop-core`. تاریخ‌ها در UI شمسی، اعداد در UI فارسی.
- ارز: تومان (IRT در Persian WooCommerce). همه مبالغ در دیتابیس به **تومان و integer**.

### 2.4 Flatsome و روال توسعه

- **Parent theme دست‌نخورده.** همه تغییرات ظاهری در `woodshop-child` (CSS، `functions.php`، template override فقط در صورت ضرورت). منطق کسب‌وکار فقط در `woodshop-core`، نه در child theme.
- **تنظیمات قالب و header builder** در theme mods (دیتابیس) ذخیره می‌شوند. برای نسخه‌بندی:
  - export: `wp theme mod list --format=json > config/theme-mods.json`
  - import: اسکریپت `bin/import-theme-mods.php` (اجرا با `wp eval-file`) که فایل JSON را با `set_theme_mod()` برمی‌گرداند.
  - بعد از هر تغییر دستی در Customizer، export گرفته و commit شود.
- **صفحه‌ها و UX Blocks** با UX Builder ساخته می‌شوند و به‌صورت shortcode در `post_content` ذخیره می‌شوند (`[section] [row] [col] [ux_image] …`).
  - توسعه‌دهنده layout را مستقیم با shortcode می‌نویسد و با `wp post update <id> --post_content="$(cat …)"` اعمال می‌کند؛ بازبینی نهایی در UX Builder.
  - نسخه هر صفحه و UX Block در `content/pages/<slug>.txt` و `content/blocks/<slug>.txt` نگه داشته می‌شود (اسکریپت `bin/export-content.sh` / `bin/import-content.sh`).
- **امکانات داخلی Flatsome که استفاده می‌شود:** variation swatches (از 3.14؛ برای `pa_color` و `pa_wood_type` تصویری/رنگی)، AJAX برای filter widgetها و sorting (گزینه از 3.18)، live search، quick view، off-canvas cart، mega menu.
- **چک سازگاری با `woodshop-core` در M2 (قبل از ساخت صفحه‌ها):** badges و labels موجودی در product box؛ fragments سبد؛ نقطه‌های قلاب (selector/data-attribute) در product box، single product، quick view، mini-cart و off-canvas cart تا در P6 قیمت همکاری با AJAX جایگزین شود و دکمه «درخواست پیش‌فاکتور» اضافه شود.
- **لایسنس:** Regular license برای یک سایت؛ خرید از Envato یا فروشنده معتبر؛ هرگز نسخه nulled.
- **امکاناتی که Flatsome ندارد** (مثل برخی امکانات Woodmart) در صورت نیاز به‌صورت ماژول کوچک در `woodshop-core` نوشته می‌شوند، نه با افزونه سنگین. فهرست پیشنهادی در بخش 9.

---

## 3. Roles & permissions (RBAC)

| Role | slug | دسترسی |
| --- | --- | --- |
| مدیر (Owner) | `administrator` | همه‌چیز |
| مدیر فروش | `ws_sales` | leads، partners، quotes، سفارش‌های عمده، tier override، گزارش فروش. **بدون** دیدن cost و تنظیمات قیمت |
| انبار | `ws_warehouse` | موجودی انبار، موجودی vendor، import موجودی، گزارش انبار. **بدون** دیدن cost و قیمت‌ها |
| همکار | `ws_partner` | دیدن wholesale price سطح خودش، ثبت quote، حساب همکار |
| مشتری | `customer` | خرید تکی |

Custom capabilities: `ws_manage_pricing`, `ws_view_cost`, `ws_manage_suppliers`, `ws_manage_inventory`, `ws_manage_leads`, `ws_manage_quotes`, `ws_override_tier`, `ws_view_reports`, `ws_manage_agents`, `ws_review_agent_output`, `ws_import_export`.

**AC-0.1:** کاربر `ws_warehouse` در هیچ صفحه admin، REST response یا export، فیلد cost یا margin را نمی‌بیند (test با REST و صفحه ویرایش محصول).

---

## 4. PRD-1 — Storefront & Retail

### 4.1 Goal
مشتری تکی محصول را سریع پیدا کند، variation درست را انتخاب کند و بدون تماس تلفنی آنلاین بخرد؛ سایت در گوگل و ترب دیده شود و هر مرحله خرید قابل اندازه‌گیری باشد.

### 4.2 Scope
- Brand application و design system در theme
- صفحات پایه، catalog و categories
- Product page با variable products و 5 attribute
- Filters و search
- Retail checkout، shipping، my account، coupons
- On-page SEO، performance
- E-commerce tracking (GA4، GTM، Clarity، Search Console، UTM)
- ورودی‌های محتوایی: logo، banners، category images، 200 محصول، 600 عکس، AI photo editing

### 4.3 Non-goals
- Headless یا Next.js
- Multi-language
- Marketplace چندفروشنده‌ای (سایت فقط فروشگاه خود کارفرماست)
- اپ موبایل

### 4.4 User stories
- **US-1.1** به‌عنوان مشتری، می‌خواهم روی موبایل دسته‌ها را ببینم و با فیلتر جنس چوب و سایز، محصول مناسب را پیدا کنم.
- **US-1.2** به‌عنوان مشتری، می‌خواهم با انتخاب رنگ و سایز، قیمت، موجودی و عکس همان variation را ببینم.
- **US-1.3** به‌عنوان مشتری، می‌خواهم بدانم کالا فوری ارسال می‌شود یا چند روز طول می‌کشد.
- **US-1.4** به‌عنوان مشتری، می‌خواهم با درگاه بانکی پرداخت کنم و کد رهگیری ارسال را پیامک بگیرم.
- **US-1.5** به‌عنوان مدیر، می‌خواهم بدانم مشتری‌ها در کدام مرحله خرید را رها می‌کنند و کدام کانال تبلیغاتی فروش آورده.

### 4.5 Functional requirements

**FR-1.1 Brand & design system**
- Global colors و typography در Flatsome Theme Options (Customizer) و CSS در child theme، از brand kit (خروجی row 1 پیش‌فاکتور).
- فونت فارسی self-hosted (WOFF2) با `font-display: swap`.
- RTL کامل؛ همه breakpointها (mobile-first، 360px به بالا).
- Components: header (logo، search، cart؛ «ورود همکار» از P6)، footer (نماد اعتماد، تماس، آدرس بازار شوش)، product card، badges (از PRD-3 labels).

**FR-1.2 Base pages**
صفحه اصلی، فروشگاه، درباره ما، تماس (نقشه و آدرس)، قوانین خرید و مرجوعی، سؤالات متداول، حریم خصوصی. **راهنمای خرید عمده** (لندینگ جذب همکار با CTA ثبت‌نام → PRD-2) در **P6**.
- Home sections (P1): hero slider (3 بنر، نسخه desktop و mobile جدا)، دسته‌ها با تصویر، پرفروش‌ها، جدیدها، بنر فروش ویژه، اعتمادسازی. بنر دعوت به همکاری در P6 اضافه می‌شود.

**FR-1.3 Catalog & categories**
- **درخت دسته‌ها: `CATEGORIES.md`** — ۸ دسته اصلی (آینه، پذیرایی، آشپزخانه، قهوه و چای، دکوراسیون، جعبه، مبلمان، اسباب‌بازی) و ۵۲ زیردسته، حداکثر ۲ سطح، با slug و کد ۳ حرفی. مبنا: ساختار mano-store.com + یادداشت کارفرما، بازطراحی‌شده (حذف تکرار، آینه به‌عنوان دسته اصلی، سبک و سطح کیفیت به‌صورت attribute نه زیردسته).
- **منبع اولیه فهرست محصولات:** mano-store.com (فقط ساختار و نوع محصول؛ عکس و متن کپی نمی‌شود، دیتای اصلی از تأمین‌کننده).
- کالکشن‌های سئو (جهیزیه چوبی، هدیه چوبی، پذیرایی یلدا/نوروز، کافه و رستوران) به‌صورت لندینگ جدا، نه دسته.
- هر category: تصویر اختصاصی، متن معرفی SEO (~300 کلمه، بالا کوتاه و پایین کامل)، ترتیب نمایش.
- Category slugs انگلیسی و پایدار (مثلاً `wooden-colander`).
- **P1: درخت کامل دسته‌ها و زیردسته‌ها** ساخته و طراحی می‌شود (تصویر، متن، ترتیب، mega menu)، ولی **فقط دسته آینه و زیردسته‌هایش محصول منتشرشده دارند**.
- رفتار دسته‌های بدون محصول (default): در منو و صفحه اصلی نمایش داده **نمی‌شوند** و `noindex` هستند تا اولین محصولشان منتشر شود؛ سپس خودکار نمایش و index می‌شوند (تنظیم per-category: «نمایش با برچسب به‌زودی» به‌عنوان گزینه). جلوگیری از صفحه خالی و soft-404 در گوگل.
- زیردسته‌های دسته آینه: لیست نهایی از کارفرما (پیشنهاد اولیه: آینه قدی، آینه کنسول، آینه دیواری/دکوراتیو، آینه گرد، آینه سرویس بهداشتی) `[TBD]`.

**FR-1.4 Global attributes و variations**

| Attribute | slug | نوع نمایش | مثال مقادیر |
| --- | --- | --- | --- |
| جنس چوب | `pa_wood_type` | image/label swatch | راش، گردو، نراد، بامبو `[TBD]` |
| قطر چوب | `pa_wood_thickness` | label | ۱۸ میلی‌متر، ۲۵ میلی‌متر `[TBD]` |
| رنگ | `pa_color` | color swatch | طبیعی، قهوه‌ای، مشکی |
| سایز و ابعاد | `pa_size` | label | کوچک ۳۰×۲۰، بزرگ ۴۵×۳۰ |
| جنس آینه | `pa_mirror_material` | label | آینه ساده، دودی، برنز (فقط دسته‌های آینه‌دار) |
| سبک (جدید) | `pa_style` | label | روستیک، دفرمه، دفرمه موج‌دار، گنبدی، پنجره‌ای، مستطیل، مینیمال، کلاسیک، منبت |
| سطح کیفیت (جدید) | `pa_grade` | label | اقتصادی، استاندارد، لوکس |
| سازنده (جدید، اختیاری) | `pa_maker` | label | مثلاً دماوند |

- `pa_style`، `pa_grade` و `pa_maker` معمولاً ویژگی **غیر variation** (فقط برای فیلتر و نمایش) هستند. جزئیات و مقادیر دیده‌شده: `CATEGORIES.md`.

- محصولات variable؛ هر variation: SKU یکتا (PRD-3)، regular price (از pricing engine)، stock، تصویر اختصاصی، ابعاد و وزن.
- Attribute values در یک صفحه تنظیمات مرکزی مدیریت می‌شوند تا ایجنت محتوا (PRD-3) فقط از مقادیر مجاز استفاده کند.
- Swatchها با امکان داخلی Flatsome (variation swatches) نمایش داده می‌شوند؛ تصویر swatch برای `pa_wood_type` و رنگ برای `pa_color` در term meta.

**FR-1.5 Product page**
- گالری با zoom و lightbox، ویدیوی اختیاری، تعویض عکس با انتخاب variation.
- Variation selector با swatch؛ قیمت، label موجودی (PRD-3 FR-3.9) و SKU با انتخاب variation به‌روز می‌شود.
- جدول مشخصات (attributes + ابعاد + وزن + نگهداری و شستشو).
- توضیح کوتاه بالای صفحه، توضیح کامل پایین.
- Related و upsell، breadcrumbs، share.
- برای guest و customer (از P6): CTA «همکار هستید؟ قیمت عمده را ببینید» → ثبت‌نام همکار (PRD-2).
- راهنمای ابعاد (size guide) برای آینه و مبلمان: تصویر ابعاد + جدول، در P1 برای دسته آینه.

**FR-1.6 Filters & search**
- AJAX layered navigation با filter widgetهای ووکامرس و گزینه AJAX خود Flatsome، در sidebar off-canvas روی موبایل: category، wood type، thickness، color، size، mirror material، price range، availability.
- URLهای فیلترشده `noindex,follow`.
- Search: AJAX با نمایش تصویر و قیمت، جست‌وجو در title و SKU.

**FR-1.7 Retail checkout**
- Classic checkout (shortcode) برای سازگاری با Flatsome و درگاه‌های ایرانی.
- فیلدها: نام، موبایل (الزامی، normalize به `09xxxxxxxxx`)، استان و شهر (Persian WooCommerce)، آدرس، کدپستی.
- Guest checkout مجاز؛ ساخت حساب با OTP اختیاری.
- My account: سفارش‌ها، آدرس‌ها، order again (native WooCommerce).
- Coupons (native).
- **روش پرداخت در P1 (تصمیم کارفرما: درگاه فعلاً کنار گذاشته شد؛ روش موقت تأیید شد، N23):** انتخاب درگاه و اتصالش به بعد موکول شد. تا آن موقع: (۱) **کارت‌به‌کارت با آپلود رسید** (order در `on-hold` ← تأیید ادمین ← `processing`؛ همان مکانیزم رسید FR-2.6، زودتر ساخته می‌شود)، (۲) **پرداخت در محل** فقط برای پیک تهران. ساختار checkout طوری ساخته می‌شود که اضافه کردن درگاه بعداً فقط نصب plugin باشد.
- Order statuses: native + `shipped` (ثبت کد رهگیری و ارسال پیامک → PRD-3).

**FR-1.8 Shipping**
- روش‌ها: پست پیشتاز، تیپاکس، پیک تهران (فقط شهر تهران). باربری فقط برای quote عمده (PRD-2).
- قوانین هزینه: `[TBD]` (ثابت بر اساس zone یا بر اساس وزن). آستانه ارسال رایگان: `[TBD]`.

**FR-1.9 On-page SEO (Rank Math)**
- URL: `/product/<slug>/`، `/product-category/<slug>/`؛ slugهای انگلیسی.
- Title/meta templates برای product، category، page. فیلدها توسط Content Agent (PRD-3) پیشنهاد می‌شوند.
- Schema: `Product` با `offers` (فقط **retail price**، `availability` از label)، `BreadcrumbList`، `Organization`، `LocalBusiness` (آدرس بازار شوش).
- Sitemap، robots.txt، canonical. Variation URLs و فیلترها canonical به محصول والد.
- Alt خودکار عکس‌ها: `{product name} – {attribute values}` (قابل override).
- Internal linking: لینک category در توضیحات محصول، related products.
- Redirect manager (301) برای تغییر slug.
- **ممنوع:** wholesale price در schema، feed یا هر خروجی عمومی.

**FR-1.10 Performance**
- Core Web Vitals روی موبایل (4G): LCP < 2.5s، CLS < 0.1، INP < 200ms در صفحه اصلی، category و product.
- WebP/AVIF، lazy load، critical CSS، حداقل JS third-party.
- LiteSpeed Cache: page cache یکسان برای همه (HTML همیشه retail)؛ قیمت همکاری با AJAX خصوصی جایگزین می‌شود و cart/checkout cache نمی‌شوند. جزئیات در PRD-2 FR-2.4.

**FR-1.11 E-commerce tracking**
- GTM container + GA4 property + Microsoft Clarity + Google Search Console.
- **Matomo self-hosted** (روی همان سرور ایران یا سرور جدا) با همان eventهای ecommerce به‌عنوان منبع پشتیبان؛ در اختلال اینترنت بین‌الملل داده قطع نمی‌شود.
- **Resilience:** همه اسکریپت‌های خارجی (GTM، Clarity، فونت، CDN) `async/defer` و بدون block کردن render؛ اگر لود نشوند، سایت و checkout کامل کار می‌کنند (تست با block کردن دامنه‌های خارجی).
- dataLayer (GA4 ecommerce schema) از طریق `woodshop-core/Integrations/Gtm` یا GTM4WP:

| Event | کجا | پارامترهای کلیدی |
| --- | --- | --- |
| `view_item_list` | category، search، home rails | `item_list_name`, items |
| `select_item` | کلیک روی product card | item |
| `view_item` | product page | item + variation |
| `add_to_cart` / `remove_from_cart` | cart actions | items، value |
| `view_cart` | cart | items، value |
| `begin_checkout` | checkout | items، value، `coupon` |
| `add_shipping_info` | انتخاب روش ارسال | `shipping_tier` |
| `add_payment_info` | انتخاب درگاه | `payment_type` |
| `purchase` | thank-you (فقط یک بار، dedupe با order id) | `transaction_id`, value، shipping، items |
| `sign_up` | OTP تأییدشده (PRD-2) | `method: phone_otp`, `user_type: partner` |
| `generate_lead` | ثبت lead (حتی unverified) | `lead_source` |
| `request_quote` | ثبت درخواست پیش‌فاکتور | value، items |
| `quote_paid` | پرداخت پیش‌فاکتور | `transaction_id`, value |

- User properties: `customer_type` (retail | partner)، `partner_tier` (1|2|3).
- **ارز:** GA4 فقط کد ISO 4217 می‌پذیرد و تومان کد ندارد → `currency: "IRR"` و `value = toman × 10`. پشتیبانی IRR را در DebugView چک کن.
- **PII ممنوع:** هیچ شماره موبایل، نام یا آدرس به GA4 یا Clarity نمی‌رود. Clarity با masking فیلدهای فرم.
- **Attribution:** `utm_*`، `gclid`، referrer و landing page در cookie first-party (first-touch و last-touch، 90 روز) ذخیره می‌شوند و روی order meta و lead record (PRD-2) کپی می‌شوند.
- گزارش‌های GA4 که باید ساخته شوند: funnel exploration (view_item → add_to_cart → begin_checkout → purchase)، source/medium برای revenue و `sign_up`، item performance (views در برابر purchases)، quote funnel.
- راهنمای ساخت لینک UTM برای کمپین‌ها (Google Sheet یا صفحه admin).

**FR-1.12 Content inputs (خدمات غیرکدنویسی، dependency)**
- Logo و brand kit (3 concept، 3 revision، فایل vector/PNG/تک‌رنگ).
- Hero banners: 3 عدد × (desktop + mobile)؛ 2 بنر داخلی؛ تصویر برای هر category.
- 200 محصول با attributes کامل (import از Excel → PRD-3 FR-3.10).
- عکاسی: 3 عکس برای هر محصول (600 عکس)؛ قوانین ادیت با هوش مصنوعی: یکدست‌سازی پس‌زمینه، نور و رنگ، crop یکسان (1:1، 1600px)، **بدون تغییر فرم، رنگ و بافت چوب**؛ 50 عکس lifestyle.
- نام‌گذاری فایل عکس: `{SKU}-{n}.webp`.
- **P1 فقط دسته آینه:** محصولات آینه (که اطلاعاتشان کامل است) با اکسل ساده (template محصولات FR-3.10 در حالت حداقلی، یا CSV importer خود WooCommerce) وارد می‌شوند. بقیه دسته‌ها در P2 از طریق ایجنت دریافت دیتا (FR-3.16).

**FR-1.13 Compliance و پیش‌نیازهای قانونی (شروع در M0)**
- **اینماد (enamad.ir):** درخواست در M0، بلافاصله بعد از خرید دامنه و بالا آمدن صفحه «درباره ما/تماس». درگاه پرداخت بدون اینماد فعال نمی‌شود و فرایند چند هفته طول می‌کشد. چون درگاه فعلاً کنار گذاشته شده، اینماد دیگر جلوی لانچ P1 را نمی‌گیرد، ولی همچنان از M0 شروع شود تا وقتی درگاه لازم شد آماده باشد؛ نماد اعتماد روی اعتماد مشتری هم اثر دارد.
- **ساماندهی (samandehi.ir):** ثبت در صورت الزام.
- **مالیات بر ارزش افزوده:** نحوه نمایش (قیمت‌ها شامل VAT یا جدا) و نرخ از حسابدار کارفرما؛ در فاکتور و پیش‌فاکتور جدا نمایش داده شود `[TBD]`.
- **سامانه مؤدیان:** بررسی الزام صدور صورتحساب الکترونیکی برای فروش تکی و عمده با حسابدار کارفرما؛ در صورت الزام، خروجی اکسل/API فاکتورها در P6 `[TBD]`.

### 4.6 Acceptance criteria

- **AC-1.1** روی موبایل 360px، همه صفحات پایه بدون horizontal scroll و با RTL صحیح نمایش داده می‌شوند.
- **AC-1.2** انتخاب هر ترکیب attribute در یک محصول variable، قیمت، تصویر، SKU و label موجودی همان variation را نشان می‌دهد؛ ترکیب ناموجود غیرفعال است.
- **AC-1.3** فیلتر هم‌زمان wood type + size + price range نتیجه درست می‌دهد و URL آن `noindex` است.
- **AC-1.4** خرید تکی end-to-end (Playwright) با روش پرداخت فعال (P1: کارت‌به‌کارت + رسید؛ بعداً درگاه در حالت sandbox) موفق است، order با وضعیت `processing` ساخته می‌شود و پیامک ثبت سفارش ارسال (log) می‌شود.
- **AC-1.5** در GA4 DebugView یک خرید کامل همه eventهای جدول FR-1.11 را به ترتیب و با `transaction_id` یکتا نشان می‌دهد؛ رفرش thank-you page `purchase` تکراری نمی‌فرستد.
- **AC-1.6** Rich Results Test برای یک product page، schema معتبر `Product` با retail price نشان می‌دهد.
- **AC-1.7** PageSpeed Insights (mobile) برای home، category و product: LCP < 2.5s در field یا lab data.
- **AC-1.8** order meta برای یک خرید با لینک UTM، `utm_source/medium/campaign` را دارد.
- **AC-1.9** (P1) دسته‌ای بدون محصول منتشرشده در منو، صفحه اصلی و sitemap نیست و `noindex` است؛ با انتشار اولین محصول، بدون دخالت دستی ظاهر و index می‌شود.
- **AC-1.10** (P1) هیچ المان B2B (ورود همکار، CTA قیمت عمده، صفحه راهنمای عمده) قبل از فعال شدن فلگ `ws_b2b_enabled` در HTML دیده نمی‌شود.
- **AC-1.11** با block کردن همه دامنه‌های خارجی (Google، Clarity)، خرید تکی end-to-end موفق است و LCP بدتر نمی‌شود.

---

## 5. PRD-2 — Wholesale & Lead Generation

### 5.1 Goal
هر فروشگاه‌دار یا پخش‌کننده‌ای که به سایت می‌آید، با **فقط شماره موبایل** به lead تبدیل شود، قیمت همکاری را ببیند و بدون تماس تلفنی پیش‌فاکتور بگیرد و پرداخت کند. تیم فروش هر lead و منبعش را ببیند و پیگیری کند.

### 5.2 Scope
- Partner registration و login با OTP
- Lead record، attribution و lead management (CRM-lite)
- Wholesale price visibility و جلوگیری از leak
- Partner tiering بر اساس خرید 6 ماه اخیر
- Quote (پیش‌فاکتور) flow: request → review → PDF → pay link → reminder → expiry
- Partner account area
- **کاتالوگ PDF محصولات عمده با واترمارک اختصاصی هر همکار** (FR-2.8) — الزامی
- **ایجنت‌های سفارش کالا** (FR-3.15-D)
- همه امکانات B2B پشت فلگ `ws_b2b_enabled` (پیش‌فرض خاموش تا P6)

### 5.3 Non-goals
- KYC و آپلود مدارک
- MOQ و مضرب کارتن
- Quantity tier discount
- Credit و چک (فاز بعد)
- لیست قیمت Excel برای همکار (فقط PDF واترمارک‌دار در این قرارداد است، FR-2.8)

### 5.4 User stories
- **US-2.1** به‌عنوان فروشگاه‌دار، می‌خواهم فقط با شماره موبایل و یک کد پیامکی ثبت‌نام کنم و قیمت همکاری را فوراً ببینم.
- **US-2.2** به‌عنوان همکار، می‌خواهم سبدم را بسازم و پیش‌فاکتور بخواهم و لینک پرداخت را پیامکی بگیرم.
- **US-2.3** به‌عنوان همکار، می‌خواهم ببینم چقدر دیگر خرید کنم تا به سطح بعد برسم.
- **US-2.4** به‌عنوان مدیر فروش، می‌خواهم لیدهای جدید، منبعشان و وضعیت پیگیری را در یک لیست ببینم و به اکسل بدهم.
- **US-2.5** به‌عنوان مدیر فروش، می‌خواهم درخواست پیش‌فاکتور را بررسی، اصلاح و با یک کلیک ارسال کنم.

### 5.5 Partner journey

```
Guest ──► صفحه «راهنمای خرید عمده» / CTA در product page
   └─► فرم: موبایل ──► OTP SMS ──► (lead status=unverified ثبت می‌شود)
          └─► کد صحیح ──► user role=ws_partner, tier=1, lead status=new, auto-login
                 └─► قیمت همکاری tier 1 در کل سایت
                        └─► سبد ──► «درخواست پیش‌فاکتور» ──► order status=ws-quote-req
                               └─► مدیر فروش بررسی/اصلاح ──► «ارسال» ──► ws-quote-sent + PDF + SMS pay link
                                      ├─► پرداخت آنلاین ──► processing ──► باربری ──► completed
                                      ├─► کارت‌به‌کارت + آپلود رسید ──► on-hold ──► تأیید مدیر ──► processing
                                      └─► انقضا ──► ws-quote-expired (آزادسازی رزرو)
```

### 5.6 Functional requirements

**FR-2.1 Partner registration با OTP**
- فیلدها: موبایل (الزامی)، نام، نام فروشگاه، استان و شهر، نوع کسب‌وکار (`retail_shop`, `distributor`, `online_shop`, `export`, `other`)، «از کجا با ما آشنا شدید؟» (`instagram`, `google`, `torob`, `referral`, `ads`, `bazaar_visit`, `other`).
- فقط موبایل در مرحله اول الزامی است؛ بقیه فیلدها بعد از تأیید OTP در یک مرحله کوتاه (قابل skip، با یادآوری در حساب همکار).
- OTP: 5 رقمی، TTL 120 ثانیه، resend بعد از 60 ثانیه، حداکثر 5 درخواست در ساعت برای هر شماره و 20 در ساعت برای هر IP، حداکثر 5 تلاش اشتباه سپس قفل 15 دقیقه. کد hash شده (`wp_hash_password` یا HMAC) ذخیره می‌شود.
- ارسال با SMS pattern (template تأییدشده در پنل پیامک).
- بعد از تأیید: اگر کاربر وجود ندارد → ساخت user با role `ws_partner`؛ اگر `customer` وجود دارد → افزودن role `ws_partner`. Tier = 1. Auto-login.
- Login همکار passwordless با OTP (همان endpoint).
- Event `sign_up` به dataLayer (PRD-1).

**FR-2.2 Lead record و attribution**
- جدول `ws_leads` (بخش 5.7). Lead در لحظه **درخواست OTP** با status `unverified` ساخته می‌شود (تا شماره‌هایی که ثبت‌نام را تمام نکردند هم جمع شوند)، و با تأیید به `new` تغییر می‌کند.
- Attribution از cookie (PRD-1 FR-1.11) + انتخاب خوداظهاری «از کجا آشنا شدید».
- Status lifecycle: `unverified → new → contacted → qualified → converted → lost`. `converted` خودکار با اولین quote پرداخت‌شده.
- Admin list (`ws_manage_leads`): جست‌وجو (موبایل، نام، فروشگاه)، فیلتر (status، source، شهر، نوع کسب‌وکار، tier، تاریخ)، bulk assign به فروشنده، تغییر status، یادداشت‌ها (thread با تاریخ و نویسنده)، `last_activity_at`.
- Export XLSX/CSV از نتیجه فیلتر.
- Lead detail: اطلاعات، attribution، سفارش‌ها و quoteها، مجموع خرید 180 روز، tier، یادداشت‌ها.
- Event `generate_lead` به dataLayer.

**FR-2.3 Wholesale pricing (منبع قیمت)**
- قیمت‌های tier توسط Pricing Engine (PRD-3 FR-3.4) محاسبه و در `ws_prices` ذخیره می‌شوند.
- برای کاربر با role `ws_partner`، قیمت نمایشی و قیمت سبد = قیمت tier همان کاربر (filterهای `woocommerce_product_get_price`, `woocommerce_product_variation_get_price` و معادل‌های `get_regular_price`, `get_sale_price` + `woocommerce_get_variation_prices_hash` برای cache درست variation prices).
- نمایش برای partner: قیمت همکاری + قیمت تکی خط‌خورده (قابل خاموش‌کردن در تنظیمات).

**FR-2.4 جلوگیری از leak قیمت همکاری**

**معماری انتخاب‌شده (نسخه 1.1): HTML همیشه retail، قیمت همکاری با AJAX بدون کش.**
- HTML همه صفحات (حتی برای همکار لاگین‌شده) فقط retail price دارد ← page cache برای همه یکسان است و vary بر اساس نقش لازم نیست.
- برای همکار لاگین‌شده، یک endpoint خصوصی `GET /woodshop/v1/partner-prices?ids=…` (nonce + `ws_partner` capability، header `Cache-Control: private, no-store`) قیمت tier همان کاربر را برای product/variationهای صفحه برمی‌گرداند و JS سبک آن‌ها را در product box، single product، quick view و variation form جایگزین می‌کند.
- سبد، mini-cart، cart fragments و checkout برای همکار از filterهای قیمت (FR-2.3) استفاده می‌کنند و این صفحات به‌صورت پیش‌فرض در LiteSpeed cache نمی‌شوند.
- مزیت: ریسک نشت از page cache تقریباً صفر، سرعت صفحات برای همه بالا، تنظیمات cache ساده.

قیمت tier در هیچ‌یک از این‌ها برای غیرهمکار نباید ظاهر شود:
- HTML صفحات (guest/customer)
- Page cache: LiteSpeed Cache با vary بر اساس role (`ws_partner` → private/ESI یا no-cache روی صفحات قیمت‌دار)؛ cart fragments و mini-cart.
- WooCommerce REST (`/wc/v3/*`) و Store API (`/wc/store/v1/*`) برای requestهای غیرهمکار
- Schema و Open Graph (همیشه retail)
- Torob feed، Digikala، SnappShop و Basalam sync (همیشه retail یا channel price)
- کاتالوگ PDF فقط برای خود همکار با tier خودش (FR-2.8)
- Exportهای قابل دسترس `ws_warehouse`

**FR-2.5 Partner tiering**
- تنظیمات (`ws_manage_pricing`):

| Tier | نام | شرط ارتقا (خودکار) | منبع قیمت |
| --- | --- | --- | --- |
| 1 | همکار جدید | بلافاصله بعد از تأیید OTP | `price_t1` |
| 2 | همکار فعال | `spend_180d ≥ T2_THRESHOLD` | `price_t2` |
| 3 | همکار ویژه / پخش‌کننده | `spend_180d ≥ T3_THRESHOLD` یا override مدیر | `price_t3` |

- `spend_180d` = جمع مبلغ (بدون هزینه ارسال) سفارش‌های عمده با status `processing` یا `completed` در 180 روز گذشته (rolling window).
- محاسبه: event-driven روی `woocommerce_order_status_processing/completed/refunded/cancelled` + job روزانه (Action Scheduler، 03:00) برای کل همکاران.
- Upgrade خودکار. Downgrade: پیشنهاد default = **grace period 30 روز** بعد از افتادن زیر آستانه (open question).
- Manual override (`ws_override_tier`): انتخاب tier + `ws_tier_locked=1` + دلیل (الزامی)؛ job روزانه tier قفل‌شده را تغییر نمی‌دهد.
- هر تغییر tier در `ws_tier_log` و Audit log ثبت می‌شود؛ پیامک اطلاع‌رسانی ارتقا (قابل خاموش‌کردن).

**FR-2.6 Quote (پیش‌فاکتور) flow**
- Custom order statuses (HPOS-compatible، از طریق `wc_order_statuses` و `register_post_status`):
  - `wc-ws-quote-req` درخواست پیش‌فاکتور
  - `wc-ws-quote-sent` پیش‌فاکتور ارسال‌شده
  - `wc-ws-quote-expired` منقضی
- برای `ws_partner`:
  - **سبد زیر سقف `PARTNER_DIRECT_PAY_CAP`** (تومان، تنظیم‌پذیر؛ default پیشنهادی `[TBD]`): هر دو دکمه «پرداخت مستقیم» (checkout عادی با قیمت tier، order با `_ws_is_wholesale=1`) و «درخواست پیش‌فاکتور» نمایش داده می‌شوند.
  - **سبد بالای سقف:** فقط «درخواست پیش‌فاکتور». ثبت درخواست بدون پرداخت، با آدرس و یادداشت.
  - هدف: سفارش‌های کوچک و تکراری همکار منتظر بررسی دستی نمانند.
- Line items با قیمت tier در لحظه درخواست snapshot می‌شوند (رفتار native order items) و cost snapshot (`_ws_cost`) هم ذخیره می‌شود.
- Admin (`ws_manage_quotes`): لیست quoteها با فیلتر status، بررسی، ویرایش qty و قیمت هر ردیف، افزودن هزینه باربری (fee)، تعیین validity (default 3 روز، تنظیم‌پذیر)، دکمه «ارسال پیش‌فاکتور».
- «ارسال پیش‌فاکتور»:
  1. status → `ws-quote-sent`، `_ws_quote_expires_at` ثبت می‌شود.
  2. شماره پیش‌فاکتور: `PF-{jalali_year}-{seq:4}` (مثلاً `PF-1405-0001`)، sequence اتمیک.
  3. PDF (mPDF، RTL، فونت فارسی، لوگو، تاریخ شمسی، اطلاعات همکار، ردیف‌ها، جمع، هزینه باربری، اعتبار تا تاریخ، روش‌های پرداخت، شماره کارت/شبا).
  4. رزرو موجودی (PRD-3 FR-3.8) تا زمان انقضا.
  5. پیامک به همکار با لینک پرداخت (`$order->get_checkout_payment_url()`) و لینک PDF (signed URL با expiry).
- پرداخت:
  - آنلاین: پرداخت از order-pay → `processing` → event `quote_paid`.
  - کارت‌به‌کارت: آپلود تصویر رسید در حساب همکار → `on-hold` → تأیید مدیر فروش → `processing`.
- Price lock: Pricing Engine هیچ‌وقت line itemهای order/quote موجود را تغییر نمی‌دهد.
- Reminder و expiry (Action Scheduler):
  - 24 ساعت قبل از انقضا: پیامک یادآوری به همکار.
  - 24 ساعت بعد از ارسال و پرداخت‌نشده: پیامک به مدیر فروش مسئول lead.
  - رسیدن به `_ws_quote_expires_at`: status → `ws-quote-expired`، آزادسازی رزرو، پیامک اطلاع به همکار.
  - تمدید: مدیر می‌تواند quote منقضی را «ارسال مجدد» کند (قیمت‌ها با قیمت روز recalc و تأیید دستی).
- همکار از حساب خود می‌تواند «درخواست تغییر» بدهد (پیام متنی → یادداشت روی order + اطلاع به فروش).

**FR-2.7 Partner account area (My Account tabs)**
- **پیش‌فاکتورها:** لیست با status، مبلغ، تاریخ انقضا، دانلود PDF، دکمه پرداخت، آپلود رسید، درخواست تغییر.
- **سفارش‌ها:** native + order again.
- **پروفایل فروشگاه:** تکمیل فیلدهای FR-2.1.
- **سطح همکاری:** tier فعلی، `spend_180d` و progress bar تا tier بعد («۱۲ میلیون تومان دیگر تا همکار ویژه»).
- **کاتالوگ و لیست قیمت:** دانلود کاتالوگ PDF واترمارک‌دار (FR-2.8).

**FR-2.8 کاتالوگ PDF محصولات عمده با واترمارک (الزامی)**
- محتوا: جلد با لوگو و تاریخ شمسی تولید، فهرست دسته‌ها، برای هر محصول: عکس اصلی، نام، SKU، variationها (ویژگی‌ها و ابعاد)، **قیمت tier همان همکار**، label موجودی؛ صفحه آخر: تماس، شرایط خرید عمده، روش‌های پرداخت.
- فیلتر قبل از تولید: کل کاتالوگ یا دسته‌های انتخابی؛ فقط محصولات موجود یا همه.
- **واترمارک اختصاصی هر همکار (اجباری، غیرقابل خاموش‌کردن برای همکار):**
  - واترمارک قابل‌مشاهده مورب و کم‌رنگ روی هر صفحه: نام فروشگاه + شماره موبایل ماسک‌شده (`0912***4567`) + تاریخ.
  - footer هر صفحه: «تهیه‌شده برای {shop_name} — {date} — معتبر تا {date+N}».
  - شناسه یکتای دانلود (`CAT-{user_id}-{download_id}`) به‌صورت متن ریز و در metadata فایل PDF (Author/Subject/Keywords) برای ردیابی منبع اگر فایل پخش شد.
  - واترمارک روی **عکس‌ها هم** کشیده شود (نه فقط لایه متن جدا) تا با ویرایشگر PDF ساده حذف نشود.
- تولید async (Action Scheduler) با mPDF؛ لینک دانلود signed با expiry (default 24 ساعت)؛ ارسال لینک با پیامک (و در صورت فعال بودن، ربات بله/تلگرام).
- محدودیت: حداکثر `CATALOG_DOWNLOADS_PER_DAY` (default 3) دانلود در روز برای هر همکار.
- جدول `ws_catalog_downloads` (user_id، download_id، filters JSON، tier، ip، created_at) و نمایش در lead detail («آخرین دانلود کاتالوگ»).
- ادمین (`ws_manage_leads`) می‌تواند از روی شناسه یکتا، صاحب یک فایل پخش‌شده را پیدا کند (جست‌وجو با `CAT-…`).
- مدیر فروش می‌تواند کاتالوگ را برای یک همکار یا lead مشخص تولید و ارسال کند (با واترمارک همان همکار).
- اعتبار قیمت‌ها: N روز (default 7)؛ متن «قیمت‌ها تا تاریخ … معتبر است و پس از آن از سایت استعلام بگیرید».

### 5.7 Data model (PRD-2)

```sql
CREATE TABLE {prefix}ws_leads (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  phone VARCHAR(11) NOT NULL,              -- normalized 09xxxxxxxxx
  name VARCHAR(190) NULL,
  shop_name VARCHAR(190) NULL,
  province VARCHAR(64) NULL,
  city VARCHAR(64) NULL,
  business_type VARCHAR(32) NULL,
  source_self VARCHAR(32) NULL,            -- «از کجا آشنا شدید»
  ft_utm_source VARCHAR(100) NULL, ft_utm_medium VARCHAR(100) NULL, ft_utm_campaign VARCHAR(150) NULL,
  lt_utm_source VARCHAR(100) NULL, lt_utm_medium VARCHAR(100) NULL, lt_utm_campaign VARCHAR(150) NULL,
  referrer VARCHAR(255) NULL,
  landing_page VARCHAR(255) NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'unverified',
  assigned_to BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  verified_at DATETIME NULL,
  last_activity_at DATETIME NULL,
  UNIQUE KEY phone (phone), KEY status (status), KEY assigned_to (assigned_to)
);

CREATE TABLE {prefix}ws_lead_notes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_id BIGINT UNSIGNED NOT NULL, author_id BIGINT UNSIGNED NOT NULL,
  note TEXT NOT NULL, created_at DATETIME NOT NULL, KEY lead_id (lead_id)
);

CREATE TABLE {prefix}ws_otp (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  phone VARCHAR(11) NOT NULL, code_hash VARCHAR(255) NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, ip VARBINARY(16) NULL,
  expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL, KEY phone (phone)
);

CREATE TABLE {prefix}ws_catalog_downloads (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  download_id CHAR(12) NOT NULL, user_id BIGINT UNSIGNED NOT NULL, tier TINYINT NOT NULL,
  filters JSON NULL, file_path VARCHAR(255) NULL, generated_by BIGINT UNSIGNED NULL,
  ip VARBINARY(16) NULL, created_at DATETIME NOT NULL,
  UNIQUE KEY download_id (download_id), KEY user_id (user_id)
);

CREATE TABLE {prefix}ws_tier_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL, old_tier TINYINT NULL, new_tier TINYINT NOT NULL,
  reason VARCHAR(255) NOT NULL, changed_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL
);
```

User meta: `ws_tier`, `ws_tier_locked`, `ws_spend_180d`, `ws_tier_below_since`, `ws_lead_id`.
Order meta: `_ws_is_wholesale`, `_ws_quote_no`, `_ws_quote_expires_at`, `_ws_quote_pdf_path`, `_ws_payment_receipt_id`, `_ws_attribution` (JSON).

### 5.8 Acceptance criteria

- **AC-2.1** ثبت‌نام با شماره جدید: درخواست OTP یک lead `unverified` می‌سازد؛ کد صحیح user `ws_partner` با tier 1 می‌سازد، lead را `new` می‌کند و کاربر login است.
- **AC-2.2** rate limits FR-2.1 اعمال می‌شوند (تست ششمین درخواست در یک ساعت → خطای فارسی واضح).
- **AC-2.3** guest، customer و درخواست REST/Store API بدون نشست همکار، در هیچ پاسخی `price_t*` نمی‌گیرند (test خودکار روی HTML، `/wc/store/v1/products`، `/wc/v3/products`، feed ترب).
- **AC-2.4** همکار tier 2 و همکار tier 3 هم‌زمان (دو مرورگر) قیمت‌های متفاوت درست می‌بینند و cache قیمت یکی را به دیگری نشان نمی‌دهد.
- **AC-2.5** پرداخت سفارش عمده‌ای که `spend_180d` را از `T2_THRESHOLD` عبور می‌دهد، tier را در همان لحظه به 2 می‌برد و log ثبت می‌شود؛ tier قفل‌شده تغییر نمی‌کند.
- **AC-2.6** quote flow end-to-end (Playwright): request → admin edit + باربری → send → PDF معتبر با شماره `PF-…` → SMS log با pay link → پرداخت sandbox → `processing`.
- **AC-2.7** تغییر قیمت کالا بعد از `ws-quote-sent` مبلغ quote را تغییر نمی‌دهد.
- **AC-2.8** quote پرداخت‌نشده در زمان انقضا `ws-quote-expired` می‌شود و رزرو آزاد می‌شود.
- **AC-2.9** export لیدها با فیلتر source=instagram فقط همان ردیف‌ها را با ستون‌های attribution می‌دهد.
- **AC-2.10** HTML صفحه محصول برای همکار لاگین‌شده هیچ `price_t*` ندارد؛ قیمت tier فقط از endpoint خصوصی با header `no-store` می‌آید؛ درخواست همان endpoint بدون نشست همکار 403 می‌دهد.
- **AC-2.11** همکار با سبد زیر `PARTNER_DIRECT_PAY_CAP` می‌تواند مستقیم پرداخت کند؛ بالای سقف فقط دکمه پیش‌فاکتور دارد (تست سمت سرور، نه فقط UI).
- **AC-2.12** کاتالوگ PDF برای دو همکار با tier متفاوت، قیمت‌های متفاوت و واترمارک (نام فروشگاه، موبایل ماسک‌شده، شناسه یکتا) روی همه صفحات و روی عکس‌ها دارد؛ جست‌وجوی شناسه در admin صاحب فایل را نشان می‌دهد؛ دانلود چهارم در یک روز رد می‌شود.

---

## 6. PRD-3 — Back-office, Automation & AI

### 6.1 Goal
مدیریت 1,000 SKU از چند vendor با کمترین کار دستی: قیمت فرمولی و تغییر گروهی، موجودی شفاف با رزرو، import اکسل امن، پیامک‌ها و گزارش‌های خودکار، داشبورد مدیریتی، همگام‌سازی با ترب و دیجی‌کالا و اسنپ‌شاپ، و سه ایجنت هوش مصنوعی با تأیید انسانی.

### 6.2 Scope
Suppliers، product-supplier mapping، SKU، pricing engine، bulk price change، price history، inventory و reservations، availability labels، Excel import/export، **Product Data Intake Agent (P2)**، notification engine (SMS + ربات بله/تلگرام)، management dashboard، marketplace sync (با باسلام)، AI agents (با Order Agents)، audit log.

### 6.3 Non-goals
- Scheduled/seasonal pricing
- اتصال به نرم‌افزار حسابداری (فاز بعد)
- Multi-warehouse (یک انبار فیزیکی)
- Purchase order کامل با حسابداری vendor (فقط پیش‌نویس سفارش خرید و دریافت کالا، FR-3.15-D1)

### 6.4 User stories
- **US-3.1** به‌عنوان مدیر، وقتی vendor «ارس» قیمت‌هایش را 15% گران کرد، می‌خواهم با یک عملیات، cost همه کالاهای او و قیمت‌های تکی، همکاری و کانال‌ها را به‌روز کنم و قبل از اعمال، تغییرات را ببینم.
- **US-3.2** به‌عنوان انبار، می‌خواهم فایل موجودی vendor را آپلود کنم و قبل از اعمال، خطاها را ببینم.
- **US-3.3** به‌عنوان مدیر، می‌خواهم ۵۰ محصول جدید را فقط با عکس و یک ردیف مشخصات وارد کنم و ایجنت عنوان و توضیح و تگ و SEO را پیشنهاد بدهد و من تأیید کنم.
- **US-3.4** به‌عنوان مدیر، می‌خواهم هر شب پیامک گزارش فروش روز و هر هفته گزارش انبار و پیشنهاد سفارش مجدد بگیرم.
- **US-3.5** به‌عنوان مدیر، می‌خواهم در یک داشبورد فروش تکی و عمده، سود، لیدها و عملکرد vendorها را ببینم.

### 6.5 Functional requirements

**FR-3.1 Suppliers (vendors)**
- CRUD در admin (`ws_manage_suppliers`): نام، کد 3 حرفی (`ARS`)، تلفن، شهر، `default_margin`، `lead_time_days`، `stale_after_days` (default 7)، یادداشت، فعال/غیرفعال.
- غیرفعال‌کردن vendor: گزینه «همه کالاهای این vendor را ناموجود کن» یا «به vendor جایگزین منتقل کن».

**FR-3.2 Product–supplier mapping**
- هر product/variation می‌تواند چند ردیف در `ws_product_suppliers` داشته باشد: `supplier_sku`، `cost`، `supplier_stock`، `lead_time_days`، `is_primary`، `updated_at`.
- Meta box در صفحه محصول (فقط `ws_view_cost`).
- قانون cost مبنا: primary supplier (default)؛ گزینه تنظیمات: «ارزان‌ترین vendor با موجودی تازه».

**FR-3.3 SKU scheme**
- فرمت: `{CAT}-{SUP}-{MODEL}-{VAR}` مثل `KIT-ARS-012-L`. کد category در term meta (`ws_cat_code`)، کد vendor از FR-3.1، MODEL سه‌رقمی ترتیبی در هر cat+sup، VAR از attribute values (mapping تنظیم‌پذیر).
- Generator خودکار + validator یکتایی (product و variation) در save و import.

**FR-3.4 Pricing engine (deterministic)**
- ورودی: `cost` (FR-3.2).
- Margin resolution (اولویت): product override → supplier `default_margin` → category margin → global margin.
- خروجی‌ها:

| قیمت | فرمول |
| --- | --- |
| retail (`_regular_price`) | `round(cost × retail_margin)` |
| `price_t1` | `round(cost × t1_multiplier)` |
| `price_t2` | `round(cost × t2_multiplier)` |
| `price_t3` | `round(cost × t3_multiplier)` |
| `price_digikala` | `round(retail × (1 + digikala_markup))` |
| `price_snappshop` | `round(retail × (1 + snappshop_markup))` |
| `price_basalam` | `round(retail × (1 + basalam_markup))` |

- Multipliers در تنظیمات global و قابل override در category. Invariant: `price_t3 ≤ price_t2 ≤ price_t1 ≤ retail`؛ نقض → خطای validation و flag.
- Rounding: به نزدیک‌ترین 1,000 تومان (تنظیم‌پذیر: 1,000 / 5,000 / 10,000؛ گزینه پایان روانی مثل 9,000).
- Manual override per product برای هر خروجی (`_ws_price_override_*`)؛ override باعث می‌شود engine آن فیلد را بازنویسی نکند.
- Trigger: تغییر cost، margin یا multiplier → job async (Action Scheduler، batch 100) → نوشتن قیمت‌ها → `wc_delete_product_transients()` → price history → sync کانال‌ها.
- Sale price (تخفیف کمپین) دستی و native باقی می‌ماند.

**FR-3.5 Bulk price change**
- Scope: یک vendor، یک یا چند category، یا selection دستی.
- عملیات: `cost ± x%` یا `cost ± مبلغ ثابت`.
- Preview: تعداد کالا، میانگین/کمینه/بیشینه تغییر retail، 20 نمونه، هشدار invariantها → Confirm → اجرای async با progress bar → گزارش.
- همه تغییرات با یک `batch_id`؛ دکمه **Undo batch** (بازگرداندن از price history، تا 7 روز).

**FR-3.6 Price history**
- جدول `ws_price_history` برای هر تغییر cost، retail، tier و channel price با منبع (`manual`, `import`, `bulk`, `engine`, `agent_suggestion`)، `batch_id`، `user_id`.
- نمایش timeline در صفحه محصول و export.

**FR-3.7 Stale price alert**
- کالاهایی که cost آن‌ها بیش از `stale_price_days` (default 60) به‌روز نشده، در داشبورد و گزارش هفتگی flag می‌شوند.

**FR-3.8 Inventory و reservations**
- `warehouse_stock` = موجودی native WooCommerce (manage stock فعال).
- `supplier_stock_fresh` = جمع `supplier_stock` ردیف‌هایی که `updated_at` آن‌ها از `stale_after_days` vendor جدیدتر است.
- `reserved` = جمع `ws_reservations` فعال برای آن کالا.
- `available = warehouse_stock + supplier_stock_fresh − reserved`.
- Reservation:
  - ساخت: quote در `ws-quote-sent` (تا expiry).
  - تبدیل: پرداخت quote یا سفارش → WooCommerce stock کم می‌شود و reservation به `consumed` می‌رود.
  - آزادسازی: expiry، cancel، refund.
- اگر `warehouse_stock` کافی نیست و کسری از vendor تأمین می‌شود، order note «تأمین از vendor X» و task برای انبار.
- Low stock: threshold per product/category (default 3)؛ daily digest به `ws_warehouse` و مدیر.

**FR-3.9 Availability labels و badges**

| شرط | Label | قابل خرید تکی؟ | قابل درخواست در quote؟ |
| --- | --- | --- | --- |
| `warehouse_stock − reserved > 0` | «موجود — ارسال فوری» | ✅ | ✅ |
| بالا نه، `supplier_stock_fresh > 0` | «تأمین ظرف {lead_time} روز» | ✅ (backorder) | ✅ |
| هیچ‌کدام، داده vendor کهنه | «استعلام بگیرید» | ❌ | ✅ |
| هیچ‌کدام، داده تازه و صفر | «ناموجود» | ❌ | ❌ |

Badges (توسط Price & Label Agent، FR-3.15-B): «جدید» (کمتر از 30 روز)، «پرفروش» (top 10% فروش 30 روز)، «تخفیف» (sale price فعال)، «تأمین چندروزه».

**FR-3.10 Excel import/export**
- Templates (XLSX، هدرهای فارسی + کلید انگلیسی پنهان):
  1. **Products:** create/update محصول و variation (SKU کلید)، category، attributes، ابعاد، وزن، توضیح کوتاه، نام فایل عکس‌ها.
  2. **Supplier price list:** `supplier_code`, `supplier_sku`, `cost`, `supplier_stock`.
  3. **Warehouse stock:** `sku`, `warehouse_stock`.
- Flow: upload → **dry-run validation** (خطا در سطح ردیف: SKU تکراری یا ناموجود، عدد نامعتبر، category/attribute value ناشناخته، تغییر قیمت بیش از ±30% به‌عنوان warning) → جدول نتیجه (OK / warning / error) → apply فقط ردیف‌های OK (و warningهای تأییدشده) → async batch 100 → گزارش نهایی و فایل خطاها.
- Export: هر لیست فیلترشده (محصولات با قیمت‌ها بر اساس capability، موجودی، لیدها، quoteها).
- همه importها با `batch_id` در price history و audit log.

**FR-3.11 Notification engine**
- Event bus داخلی: `do_action('ws_event', $event, $payload)`.
- `SmsGatewayInterface` با adapter پنل پیامک انتخابی (Kavenegar یا IPPanel؛ pattern-based)، retry با backoff، log در `ws_notification_log`.
- **`MessengerBotInterface` با adapter ربات بله (اولویت، در دسترس داخل ایران) و تلگرام:** کانال پیش‌فرض برای اعلان‌های **داخلی** (مدیر، فروش، انبار): گزارش روزانه، lead جدید، درخواست پیش‌فاکتور، low stock، anomaly قیمت. پیام غنی (جدول، لینک، دکمه inline مثل «باز کردن در پنل»). هزینه تقریباً صفر؛ پیامک فقط fallback برای این گیرنده‌ها. اعلان‌های مشتری و همکار همچنان SMS.
- اتصال حساب بله/تلگرام کاربر داخلی با کد یک‌بارمصرف از صفحه پروفایل admin (بدون ذخیره شماره در ربات).
- Quiet hours برای مشتری و همکار: 22:00–08:00 (صف تا 08:00)، به‌جز OTP.
- ماتریس:

| Event | گیرنده | کانال | زمان |
| --- | --- | --- | --- |
| `otp_requested` | همکار/مشتری | SMS | فوری |
| `retail_order_paid` | مشتری | SMS | فوری |
| `order_shipped` (کد رهگیری) | مشتری/همکار | SMS | فوری |
| `partner_registered` | همکار (خوش‌آمد) + مدیر فروش | SMS | فوری |
| `quote_requested` | مدیر فروش | SMS + admin notice | فوری |
| `quote_sent` | همکار | SMS (pay link + PDF) | فوری |
| `quote_expiry_reminder` | همکار | SMS | 24h قبل از انقضا |
| `quote_unpaid_alert` | مدیر فروش مسئول | SMS | 24h بعد از ارسال |
| `quote_paid` / `receipt_uploaded` | مدیر فروش | SMS | فوری |
| `quote_expired` | همکار | SMS | لحظه انقضا |
| `tier_upgraded` | همکار | SMS | فوری (قابل خاموش) |
| `abandoned_cart` | مشتری/همکار با موبایل معلوم | SMS | 2h بعد، یک بار |
| `daily_sales_report` | مدیر | ربات بله/تلگرام (fallback SMS) | هر روز 21:00 |
| `low_stock_digest` | انبار + مدیر | ربات + admin | هر روز 09:00 |
| `stale_price_digest` | مدیر | ربات + admin | هفتگی |
| `weekly_inventory_report` | مدیر + انبار | ربات + admin | شنبه 09:00 |
| `intake_ready_for_review` | مدیر محتوا | ربات + admin | فوری (P2) |
| `catalog_ready` | همکار | SMS (signed link) | فوری (P6) |

- Templates در admin قابل ویرایش (متغیرها: `{name}`, `{order_no}`, `{quote_no}`, `{amount}`, `{link}`, `{tracking}`).

**FR-3.12 Management dashboard**
- صفحه admin «داشبورد مدیریتی» (`ws_view_reports`)، بازه تاریخ شمسی (امروز، 7 روز، 30 روز، دلخواه)، مقایسه با بازه قبل.
- KPIs و نمودارها:
  - درآمد تکی و عمده (جدا)، تعداد سفارش، AOV
  - **سود ناخالص** = revenue − Σ(`_ws_cost` × qty) (cost snapshot روی line item در زمان سفارش)
  - Top products، slow movers (موجودی > 0 و فروش صفر در 60 روز)
  - عملکرد vendor: فروش، margin، درصد دادهٔ کهنه، تعداد کالا
  - Leads: جدید بر اساس source، نرخ تبدیل به اولین سفارش، توزیع tier
  - Quote funnel: requested → sent → paid، میانه زمان پاسخ
  - ارزش موجودی به قیمت خرید
- Chart.js، export CSV هر ویجت. Queryها با cache (transient 15 دقیقه) و مناسب HPOS (`wc_get_orders` یا جدول‌های HPOS).

**FR-3.13 Marketplace sync**
- **ترب:** plugin رسمی؛ قیمت = retail، availability از FR-3.9. AC: هیچ `price_t*` در خروجی.
- **دیجی‌کالا و اسنپ‌شاپ:** plugin sync منتخب؛ mapping با SKU؛ قیمت از `price_digikala` / `price_snappshop` از طریق filter/hook plugin (قبل از خرید plugin، وجود hook قیمت و stock را بررسی کن؛ در غیر این صورت، فاز بعد: sync اختصاصی با API رسمی فروشندگان)؛ stock = `available` با safety buffer تنظیم‌پذیر (مثلاً −1).
- **باسلام:** محصولات چوبی و دست‌ساز از دسته‌های اصلی باسلام هستند؛ اولویت بالا در P5. mapping با SKU، قیمت از `price_basalam` (فرمول مثل سایر کانال‌ها: `round(retail × (1 + basalam_markup))`)، stock = `available` با safety buffer. قبل از شروع P5، API رسمی غرفه‌داران و وجود plugin آماده بررسی شود؛ اگر نبود، sync اختصاصی با API.
- تأخیر sync بعد از تغییر قیمت/موجودی: هدف < 15 دقیقه.

**FR-3.14 Audit log**
- جدول `ws_audit_log`: actor، action، object type/id، before/after (JSON)، IP، زمان. برای قیمت، tier، موجودی، تنظیمات، import، تأیید خروجی ایجنت.

**FR-3.15 AI Agents (human-in-the-loop)**

اصول مشترک:
- `LlmClient` با endpoint سازگار با OpenAI API (`base_url`, `api_key`, `model` در `wp-config.php`) تا بتوان از سرویس‌دهنده داخلی یا خارجی استفاده کرد؛ مدل vision برای عکس.
- Prompts نسخه‌دار در `prompts/*.md`، خروجی **JSON schema** معتبر (validate قبل از ذخیره).
- همه خروجی‌ها به **Review Queue** می‌روند (`ws_agent_suggestions`)؛ apply فقط با تأیید کاربر دارای `ws_review_agent_output` (تأیید تکی یا bulk). هیچ ایجنتی مستقیم publish نمی‌کند.
- Budget cap روزانه (تعداد درخواست/توکن)، retry، log هزینه، kill switch.
- Brand tone guide (فارسی، رسمی-صمیمی، بدون اغراق) در prompt.

**A) Content Agent (ایجنت محتوای محصول)**
- ورودی: عکس‌های محصول + ردیف مشخصات (import یا فرم) + لیست attribute valueهای مجاز + category.
- خروجی پیشنهادی: عنوان (الگو: `{نوع محصول} {جنس چوب} {ویژگی شاخص} مدل {کد مدل}`)، توضیح کوتاه (2–3 خط)، توضیح کامل (کاربرد، جنس، نگهداری)، tags، attribute values (فقط از لیست مجاز)، alt عکس‌ها، SEO title و meta description (طول استاندارد)، category پیشنهادی.
- Guardrails: ابعاد، وزن و جنس **فقط از ورودی**؛ اگر در ورودی نیست، خالی و flag. لیست ادعاهای ممنوع (مثلاً «ضدآب ۱۰۰٪» بدون داده).
- Batch: انتخاب N محصول draft → اجرا → صف بررسی با diff کنار هم.

**B) Price & Label Agent (ایجنت قیمت و لیبل)**
- Trigger: import لیست قیمت vendor، bulk change، تغییر موجودی، job روزانه.
- محاسبات قیمت و label = Pricing Engine و FR-3.9 (deterministic). ایجنت:
  - anomalyها را پیدا می‌کند: تغییر cost بیش از ±30%، نقض invariant، cost صفر، retail زیر cost، داده کهنه.
  - badgeها را به‌روز می‌کند (FR-3.9).
  - با LLM یک **خلاصه فارسی تغییرات** می‌سازد («امروز ۴۲ کالای ارس ۱۵٪ گران شد؛ ۳ کالا قیمت خرید صفر دارند») برای داشبورد و پیامک مدیر.
- Anomalyها به Review Queue؛ قیمت‌های flagشده تا تأیید منتشر نمی‌شوند (قیمت قبلی باقی می‌ماند).

**C) Inventory Report Agent (ایجنت گزارش انبار)**
- زمان: هفتگی (شنبه 09:00) و on-demand.
- داده deterministic: کم‌موجود، ناموجود با تقاضا (views و add_to_cart در 14 روز از event log داخلی)، slow movers، دادهٔ vendor کهنه، **پیشنهاد سفارش مجدد** = `max(0, ceil(avg_daily_sales_30d × (lead_time + safety_days)) − available)`.
- LLM: گزارش فارسی خوانا با اولویت‌بندی + جدول؛ ذخیره در admin، لینک با ربات/پیامک.

**D) Order Agents (ایجنت‌های سفارش کالا) — P6**
> تعریف اولیه؛ دامنه دقیق باز است و نزدیک P6 تصمیم‌گیری می‌شود (`OPEN-QUESTIONS.md`، سؤال N20). تا آن زمان هیچ کدی برای D1/D2 نوشته نمی‌شود.
- **D1. سفارش خرید از vendor (Purchase Order draft):** از خروجی reorder (FR-3.15-C)، برای هر vendor یک پیش‌نویس سفارش خرید می‌سازد (کالا، supplier_sku، تعداد پیشنهادی، آخرین cost، جمع). مدیر ویرایش و تأیید می‌کند ← PDF/پیام متنی آماده ارسال به vendor (کپی برای پیام‌رسان یا ارسال مستقیم در صورت داشتن شماره). وضعیت: `draft → approved → sent → received`؛ با `received`، موجودی انبار از طریق فرم دریافت کالا افزایش می‌یابد. اعداد deterministic؛ LLM فقط متن پیام به vendor را می‌نویسد.
- **D2. دریافت سفارش همکار از پیام‌رسان (اختیاری):** همکار لیست کالا (متن، عکس یادداشت یا فایل) را به ربات بله/تلگرام فروشگاه می‌فرستد ← ایجنت با Intake (FR-3.16) کالاها را با SKU match می‌کند ← یک quote در وضعیت `ws-quote-req` برای همان همکار ساخته می‌شود ← بررسی مدیر فروش ← flow عادی پیش‌فاکتور. هیچ quote بدون تأیید ارسال نمی‌شود.

**FR-3.16 Product Data Intake Agent (ایجنت دریافت و استخراج دیتای محصول) — P2**

> به‌روزرسانی ۱۴۰۵/۰۸/۲۷: طراحی دقیق کارفرما (تریگر روزانه‌ی صبح روی تلگرام، انواع ورودی، و **FR-3.17 Image Agent** برای بازسازی عکس کاور با Gemini) در `AUTOMATION-INTAKE.md`؛ هرجا با این بخش فرق دارد، آن فایل ملاک است.

هدف: دیتای محصولات که از vendorها و تیم به شکل‌های مختلف می‌رسد، بدون تایپ دستی به داده ساختاریافته تبدیل و پس از تأیید در دیتابیس بارگذاری شود تا کاتالوگ کم‌کم کامل شود.

- **مدل trigger (تأیید کارفرما، N1):** یک **کانال/گروه خصوصی در بله (و/یا تلگرام)** به‌عنوان «صندوق ورودی دیتا». تیم دیتای محصول را از منابع مختلف (عکس، PDF، اکسل، متن دستی، فوروارد از vendor) در این کانال می‌گذارد؛ ربات فروشگاه **عضو ادمین کانال** است و **به محض ورود هر پیام جدید** (`channel_post` / پیام گروه) اتوماسیون را شروع می‌کند. هیچ دکمه یا دستور جداگانه‌ای لازم نیست.
  - چند پیام پشت‌سرهم از یک فرستنده (مثلاً آلبوم ۱۰ عکس + یک کپشن) در یک پنجره ۶۰ ثانیه‌ای به‌عنوان **یک بسته** پردازش می‌شوند.
  - ربات نتیجه را به‌صورت **reply روی همان پیام** در کانال می‌دهد («۱۲ ردیف استخراج شد، ۲ ردیف نیاز به بررسی — لینک صف»).
  - فقط پیام‌های کانال‌های مجاز (whitelist شناسه کانال) پردازش می‌شوند.
- **کانال‌های ورودی (triggerها):**
  1. **کانال/گروه خصوصی بله** (مدل بالا؛ اصلی و تأییدشده، N24؛ تلگرام فقط به‌عنوان adapter اختیاری بعدی): عکس محصول، عکس لیست قیمت یا کاتالوگ vendor، PDF، فایل اکسل، متن آزاد، پیام صوتی (اختیاری، تبدیل به متن). کپشن اختیاری برای راهنمایی (مثلاً «vendor ارس، دسته آینه»)؛ hashtag هم پشتیبانی می‌شود (`#آینه #دماوند`).
  2. **صفحه آپلود در admin** (drag & drop چند فایل + انتخاب vendor/دسته).
  3. **پوشه یا ایمیل اختصاصی** (اختیاری، فاز بعد) `[TBD]`.
- **Pipeline:**
  1. دریافت ← ذخیره فایل خام + hash (جلوگیری از تکرار) ← `ws_intake_items` با status `received`.
  2. **Classify:** نوع محتوا (عکس محصول / لیست قیمت / کاتالوگ / مشخصات / اکسل).
  3. **Extract:** اکسل/CSV مستقیم parse (بدون LLM)؛ عکس و PDF با مدل vision ← JSON schema (نام، vendor، supplier_sku، cost، ابعاد، جنس چوب، قطر، رنگ، جنس آینه، موجودی vendor، …) با **confidence برای هر فیلد**.
  4. **Normalize:** اعداد فارسی به لاتین، تبدیل ریال/تومان، واحدها (سانتی‌متر/میلی‌متر)، map کردن مقادیر به attribute valueهای مجاز (FR-1.4)؛ مقدار ناشناخته ← flag (نه حدس).
  5. **Match:** با محصولات موجود (supplier_sku، SKU، شباهت نام و عکس) ← «به‌روزرسانی محصول X» یا «محصول جدید».
  6. **Review Queue** (همان `ws_agent_suggestions` + صفحه Intake): کنار هم، فایل خام و داده استخراج‌شده؛ ویرایش inline؛ تأیید تکی یا bulk؛ فیلدهای کم‌confidence هایلایت.
  7. **Apply** (فقط بعد از تأیید): ساخت محصول draft یا به‌روزرسانی `ws_product_suppliers` (cost، stock) ← trigger pricing engine ← (اختیاری) ارسال به Content Agent برای عنوان و توضیح ← انتشار با تأیید.
- **Guardrails:** هیچ عددی (cost، ابعاد، موجودی) بدون منبع در فایل خام ثبت نمی‌شود؛ تغییر cost بیش از ±30% ← flag (FR-3.15-B)؛ همه applyها با `batch_id` در price history و audit log؛ پاسخ ربات به فرستنده: «۱۲ ردیف دریافت شد، ۲ ردیف نیاز به بررسی دارد» + لینک صف.
- **عکس‌ها:** عکس‌های محصول به media library با نام `{SKU}-{n}.webp` (بعد از تعیین SKU)، تبدیل به WebP، ادیت AI طبق قواعد FR-1.12 به‌عنوان پیشنهاد (نسخه اصلی همیشه نگه داشته می‌شود).
- **داشبورد تکمیل کاتالوگ:** درصد محصولات هر دسته با عکس + توضیح + همه attributes + قیمت (هدف ≥ 95%، metric «Content completeness»)؛ لیست «کمبودها» برای هر محصول.

### 6.6 Data model (PRD-3)

```sql
CREATE TABLE {prefix}ws_suppliers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code CHAR(3) NOT NULL, name VARCHAR(190) NOT NULL, phone VARCHAR(20) NULL, city VARCHAR(64) NULL,
  default_margin DECIMAL(6,3) NULL, lead_time_days SMALLINT UNSIGNED NOT NULL DEFAULT 3,
  stale_after_days SMALLINT UNSIGNED NOT NULL DEFAULT 7, notes TEXT NULL, active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY code (code)
);

CREATE TABLE {prefix}ws_product_suppliers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,          -- product or variation id
  supplier_id BIGINT UNSIGNED NOT NULL,
  supplier_sku VARCHAR(64) NULL,
  cost BIGINT UNSIGNED NOT NULL,                -- toman
  supplier_stock INT NULL,
  lead_time_days SMALLINT UNSIGNED NULL,
  is_primary TINYINT(1) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL, updated_by BIGINT UNSIGNED NULL,
  UNIQUE KEY prod_sup (product_id, supplier_id), KEY supplier_id (supplier_id)
);

CREATE TABLE {prefix}ws_prices (
  product_id BIGINT UNSIGNED PRIMARY KEY,
  price_t1 BIGINT UNSIGNED NULL, price_t2 BIGINT UNSIGNED NULL, price_t3 BIGINT UNSIGNED NULL,
  price_digikala BIGINT UNSIGNED NULL, price_snappshop BIGINT UNSIGNED NULL, price_basalam BIGINT UNSIGNED NULL,
  computed_at DATETIME NOT NULL
);

CREATE TABLE {prefix}ws_price_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL, field VARCHAR(24) NOT NULL,
  old_value BIGINT NULL, new_value BIGINT NULL,
  source VARCHAR(24) NOT NULL, batch_id CHAR(36) NULL, user_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL, KEY product_id (product_id), KEY batch_id (batch_id)
);

CREATE TABLE {prefix}ws_reservations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL, qty INT UNSIGNED NOT NULL,
  source_type VARCHAR(16) NOT NULL, source_id BIGINT UNSIGNED NOT NULL,   -- quote|order
  status VARCHAR(12) NOT NULL DEFAULT 'active',                           -- active|consumed|released
  expires_at DATETIME NULL, created_at DATETIME NOT NULL,
  KEY product_status (product_id, status), KEY source (source_type, source_id)
);

CREATE TABLE {prefix}ws_notification_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event VARCHAR(48) NOT NULL, recipient VARCHAR(20) NOT NULL, channel VARCHAR(8) NOT NULL,
  payload JSON NULL, status VARCHAR(12) NOT NULL, provider_ref VARCHAR(64) NULL,
  error VARCHAR(255) NULL, created_at DATETIME NOT NULL, sent_at DATETIME NULL, KEY event (event)
);

CREATE TABLE {prefix}ws_agent_jobs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  agent VARCHAR(24) NOT NULL, input JSON NOT NULL, status VARCHAR(12) NOT NULL,
  tokens_in INT UNSIGNED NULL, tokens_out INT UNSIGNED NULL, error TEXT NULL,
  created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, finished_at DATETIME NULL
);

CREATE TABLE {prefix}ws_agent_suggestions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  job_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NULL,
  field VARCHAR(48) NOT NULL, current_value LONGTEXT NULL, proposed_value LONGTEXT NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pending',       -- pending|approved|rejected|applied
  reviewer_id BIGINT UNSIGNED NULL, reviewed_at DATETIME NULL,
  KEY job_id (job_id), KEY status (status)
);

CREATE TABLE {prefix}ws_intake_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  channel VARCHAR(16) NOT NULL,                      -- bale|telegram|admin_upload|email
  sender_id BIGINT UNSIGNED NULL, file_path VARCHAR(255) NULL, file_hash CHAR(64) NULL,
  mime VARCHAR(64) NULL, caption TEXT NULL, supplier_id BIGINT UNSIGNED NULL,
  content_type VARCHAR(24) NULL,                     -- product_photo|price_list|catalog|spec|spreadsheet|text
  extracted JSON NULL, status VARCHAR(16) NOT NULL DEFAULT 'received', -- received|extracting|review|applied|rejected|failed
  job_id BIGINT UNSIGNED NULL, batch_id CHAR(36) NULL, error TEXT NULL,
  created_at DATETIME NOT NULL, applied_at DATETIME NULL,
  UNIQUE KEY file_hash (file_hash), KEY status (status)
);

CREATE TABLE {prefix}ws_purchase_orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  po_no VARCHAR(20) NOT NULL, supplier_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'draft',       -- draft|approved|sent|received|cancelled
  items JSON NOT NULL, total BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NULL, approved_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL, sent_at DATETIME NULL, received_at DATETIME NULL,
  UNIQUE KEY po_no (po_no), KEY supplier_status (supplier_id, status)
);

CREATE TABLE {prefix}ws_audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_id BIGINT UNSIGNED NULL, action VARCHAR(48) NOT NULL,
  object_type VARCHAR(24) NOT NULL, object_id BIGINT UNSIGNED NULL,
  before_json JSON NULL, after_json JSON NULL, ip VARBINARY(16) NULL, created_at DATETIME NOT NULL,
  KEY object (object_type, object_id)
);
```

Term meta: `ws_cat_code`, `ws_margin`, `ws_t1_multiplier`, `ws_t2_multiplier`, `ws_t3_multiplier`, `ws_low_stock_threshold`.
Product meta: `_ws_price_override_{field}`, `_ws_low_stock_threshold`, `_ws_badges`.
Order item meta: `_ws_cost`.

### 6.7 Acceptance criteria

- **AC-3.1** تغییر cost یک variation، retail، `price_t1..t3` و channel priceها را طبق فرمول و rounding به‌روز می‌کند و 7 ردیف price history با `source=engine` ثبت می‌شود (unit test).
- **AC-3.2** نقض invariant (مثلاً `t1_multiplier > retail_margin`) در تنظیمات ذخیره نمی‌شود و خطای فارسی می‌دهد.
- **AC-3.3** bulk change «ارس +15%» روی 300 کالا: preview درست؛ اجرا بدون timeout (async)؛ Undo batch همه را به مقدار قبل برمی‌گرداند.
- **AC-3.4** import فایل قیمت با 3 ردیف خطادار: dry-run دقیقاً همان 3 ردیف را با دلیل نشان می‌دهد و apply فقط ردیف‌های سالم را اعمال می‌کند.
- **AC-3.5** `available` و label در 4 سناریوی جدول FR-3.9 درست است (unit test با داده تازه و کهنه vendor).
- **AC-3.6** quote ارسال‌شده موجودی را رزرو می‌کند و `available` کم می‌شود؛ انقضا و cancel آن را برمی‌گرداند.
- **AC-3.7** هر event ماتریس FR-3.11 در `ws_notification_log` با status `sent` ثبت می‌شود (provider در حالت sandbox/mock)؛ پیامک مشتری در quiet hours صف می‌شود.
- **AC-3.8** داشبورد برای 30 روز با 10,000 order تستی زیر 3 ثانیه لود می‌شود؛ سود ناخالص با محاسبه دستی روی نمونه برابر است.
- **AC-3.9** Content Agent برای محصولی بدون ابعاد در ورودی، فیلد ابعاد را خالی و flag می‌کند و هیچ خروجی بدون تأیید روی محصول نمی‌نشیند.
- **AC-3.10** Price & Label Agent تغییر cost بالای 30% را flag می‌کند و تا تأیید، قیمت قبلی روی سایت می‌ماند.
- **AC-3.11** گزارش هفتگی انبار برای داده تستی، reorder suggestion مطابق فرمول FR-3.15-C دارد.
- **AC-3.12** خروجی ترب و payload sync دیجی‌کالا/اسنپ‌شاپ/باسلام هیچ `price_t*` ندارد و قیمت کانال = `price_digikala`/`price_snappshop`/`price_basalam`.
- **AC-3.13** (P2) یک عکس از لیست قیمت دست‌نویس/چاپی vendor که از ربات ارسال می‌شود، به ردیف‌های ساختاریافته در Intake Queue تبدیل می‌شود؛ ردیف‌های با SKU ناشناخته یا confidence پایین flag می‌شوند و **هیچ ردیفی بدون تأیید در دیتابیس محصول نمی‌نشیند**.
- **AC-3.14** (P2) ارسال دوباره همان فایل/عکس (hash یکسان) item تکراری نمی‌سازد.
- **AC-3.15** (P6) Order Agent برای داده تستی، پیش‌نویس سفارش خرید هر vendor را مطابق فرمول reorder می‌سازد و بدون تأیید مدیر برای vendor ارسال نمی‌شود.

---

## 7. Non-functional requirements

| حوزه | الزام |
| --- | --- |
| Security | nonce و capability check در همه actionها؛ `sanitize_*`/`esc_*`؛ `$wpdb->prepare`؛ rate limit OTP؛ signed URL برای PDF؛ 2FA برای administrator/ws_sales/ws_warehouse؛ secrets در `wp-config.php` |
| Privacy | بدون PII در analytics؛ masking در Clarity؛ صفحه حریم خصوصی؛ امکان حذف lead به درخواست |
| Performance | admin lists < 2s با 1,000 محصول و 10,000 سفارش؛ همه عملیات گروهی async؛ هیچ request کاربر بیش از 30s نمی‌گیرد |
| Compatibility | HPOS؛ classic cart/checkout؛ PHP 8.2/8.3؛ آخرین نسخه پایدار WP/WC در زمان تحویل |
| i18n / RTL | text domain؛ همه UI فارسی و RTL؛ تاریخ شمسی؛ اعداد فارسی در UI و لاتین در داده |
| Reliability | Action Scheduler برای cron (نه WP-Cron خام؛ real cron سرور هر 1 دقیقه)؛ retry در SMS و LLM؛ backup روزانه offsite + تست restore |
| Code quality | WPCS (phpcs)، PHPStan level 6، PHPUnit برای Pricing/Inventory/Tiers/Quotes، Playwright E2E برای 3 flow اصلی (خرید تکی، ثبت‌نام همکار، quote تا پرداخت) |
| Observability | `wc_get_logger()` با source `woodshop-core`؛ صفحه «وضعیت سیستم» (آخرین اجرای jobها، صف SMS، مصرف LLM، خطاها) |
| Resilience (اینترنت ایران) | سایت و checkout بدون سرویس‌های خارجی کامل کار کنند (AC-1.11)؛ فونت و assetها self-hosted؛ سرویس‌دهنده LLM و vision از سرور ایران در دسترس باشد یا از طریق gateway قابل اتکا؛ صف‌ها (SMS، LLM، sync) در قطعی موقت retry شوند و داده از دست نرود؛ Matomo به‌عنوان analytics پشتیبان |
| Feature flags | `ws_b2b_enabled`، `ws_intake_enabled`، `ws_agents_enabled`، فلگ هر کانال بازار؛ انتشار فازها بدون deploy کد جدید قابل روشن/خاموش |
| Compliance | اینماد قبل از فعال‌سازی درگاه؛ VAT و سامانه مؤدیان طبق نظر حسابدار (FR-1.13) |

---

## 8. Milestones (ترتیب ساخت)

ترتیب نسخه 1.1 بر اساس فازبندی بخش 0.1. هر milestone یک branch و یک PR؛ هر فاز با یک انتشار روی production بسته می‌شود.

| # | فاز | Milestone | محتوا | Definition of Done |
| --- | --- | --- | --- | --- |
| M0 | P1 | Environment & compliance | Docker یا LocalWP، git، staging، نصب WP/WC/Flatsome + child/Persian WC، HPOS، اسکریپت‌های sync تنظیمات (بخش 2.4)؛ **دامنه (فعلاً mehrachoob.com؛ بعداً mehrachoob.ir اصلی و .com ریدایرکت) و هاست، شروع درخواست اینماد** (درگاه بعداً) | سایت local و staging بالا؛ README راه‌اندازی؛ درخواست اینماد ثبت‌شده |
| M1 | P1 | Plugin skeleton | bootstrap، composer، module registry، migrations همه جدول‌ها (حتی B2B)، roles و caps، audit log، feature flagها | activate/deactivate تمیز؛ AC-0.1 |
| M2 | P1 | Brand & design | brand kit، design system، header/footer، صفحات پایه، **درخت کامل دسته‌ها و زیردسته‌ها با طراحی**، mega menu، product template، filters | AC-1.1، AC-1.9، AC-1.10 |
| M3 | P1 | Mirror catalog & retail checkout | attributes آینه، ورود محصولات دسته آینه (import ساده)، عکس‌ها، checkout، shipping، پرداخت کارت‌به‌کارت + رسید و پرداخت در محل (درگاه بعداً)، پیامک ثبت سفارش و ارسال (حداقلی از FR-3.11) | AC-1.2 تا AC-1.4، AC-1.11 |
| **🚀** | **P1** | **Launch 1** | انتشار production، Search Console، backup | **فروش تکی آینه زنده** |
| M4 | P2 | Catalog core & pricing | suppliers، mapping، SKU، pricing engine (retail)، bulk change، history، stale alert | AC-3.1 تا AC-3.3 |
| M5 | P2 | Import/export | templates، dry-run، batch، export | AC-3.4 |
| M6 | P2 | Intake Agent | LlmClient، review queue، ربات بله/تلگرام داخلی، pipeline استخراج FR-3.16، داشبورد تکمیل کاتالوگ | AC-3.13، AC-3.14 |
| M7 | P2 | Inventory | availability، labels، low stock (reservation در P6) | AC-3.5 |
| M8 | P3 | SEO | Rank Math، schema، متن دسته‌ها، redirect، performance، Content Agent | AC-1.6، AC-1.7، AC-3.9 |
| M9 | P4 | E-commerce tracking | GTM، GA4، Clarity، GSC، Matomo، UTM و attribution | AC-1.5، AC-1.8 |
| M10 | P5 | Marketplaces | باسلام، ترب، دیجی‌کالا، اسنپ‌شاپ؛ channel prices | AC-3.12 |
| M11 | P6 | Wholesale core | OTP، احراز هویت و لاگین همکار، جمع‌آوری و مدیریت lead، قیمت همکاری با AJAX، tiering | AC-2.1 تا AC-2.5، AC-2.9، AC-2.10 |
| M12 | P6 | Quotes & catalog | statuses، admin، PDF پیش‌فاکتور، pay link، پرداخت مستقیم زیر سقف، رسید، reminders، expiry، reservations، partner account، **کاتالوگ PDF با واترمارک** | AC-2.6 تا AC-2.8، AC-2.11، AC-2.12، AC-3.6 |
| M13 | P6 | Order Agents | D1 پیش‌نویس سفارش خرید vendor، D2 سفارش همکار از ربات | AC-3.15 |
| **🚀** | **P6** | **Launch B2B** | روشن کردن `ws_b2b_enabled`، صفحه راهنمای خرید عمده، کمپین جذب همکار | **فروش عمده زنده** |
| M14 | P7 | Notifications & dashboard | notification matrix کامل، داشبورد مدیریتی، Price & Label Agent، Inventory Report Agent | AC-3.7، AC-3.8، AC-3.10، AC-3.11 |
| M15 | P7 | QA & handover | E2E کامل، security review، آموزش تیم، مستندات | launch checklist |

---

## 9. Out of scope (این قرارداد) و ایده‌های فاز بعد

- اتصال به نرم‌افزار حسابداری
- فروش اعتباری و چکی برای همکاران
- لیست قیمت همکاری به‌صورت Excel (PDF واترمارک‌دار در قرارداد است، FR-2.8)
- پرداخت اقساطی (اسنپ‌پی و مشابه)
- Sync اختصاصی با API رسمی دیجی‌کالا، اسنپ‌شاپ و باسلام (اگر pluginها hook کافی نداشتند)
- کانال ایمیل/پوشه مشترک برای Intake Agent
- اپلیکیشن یا PWA همکاران
- Multi-warehouse
- ماژول‌های کوچک ظاهری که Flatsome ندارد و در صورت نیاز در `woodshop-core` نوشته می‌شوند: دکمه افزودن به سبد چسبان در موبایل، نوار «تا ارسال رایگان چقدر مانده»، تاریخ تقریبی تحویل از روی `lead_time`، «معمولاً با هم خریده می‌شوند» (راهنمای ابعاد آینه به P1 منتقل شد)
- هزینه‌های جاری با کارفرما: هاست، دامنه، قالب و pluginهای پولی، پنل پیامک، مصرف API هوش مصنوعی، کمیسیون بازارها

---

## 10. Open questions

فهرست کامل، به‌روز و مرتب‌شده بر اساس فاز در فایل جدا: **`OPEN-QUESTIONS.md`**. جواب هر سؤال بعد از دریافت، در بخش مربوط همین PRD اعمال و از آن فایل علامت می‌خورد.

---

## Appendix A — نمونه `docs/DEV-RULES.md`

```markdown
# Project: woodshop (WooCommerce + woodshop-core)

- Spec: docs/PRD.md. Always reference FR/AC IDs in commits and PRs.
- Build order = phases in PRD §0.1 and milestones in §8, NOT section order. B2B features stay behind the ws_b2b_enabled flag until P6.
- All custom logic lives in wp-content/plugins/woodshop-core. Never edit WP core, WooCommerce, or the parent theme.
- Theme: Flatsome parent (never edit) + woodshop-child. Theme mods live in config/theme-mods.json and UX Builder content in content/; after any change made in the UI, run bin/export-* and commit.
- PHP 8.2, PSR-4 namespace Woodshop\Core, prefix ws_, text domain woodshop-core.
- HPOS only: use wc_get_order()/wc_get_orders(), never query wp_posts for orders.
- Money is integer toman. Never use floats for prices.
- Pricing, inventory and tier logic must be deterministic and unit-tested. LLM output never sets prices.
- Wholesale prices (price_t1..t3) must never leak to guests, REST/Store API, feeds, schema, or page cache. Add a test for every new output surface.
- Long operations go through Action Scheduler in batches of 100.
- UI strings in Persian via __(); dates in Jalali in UI; RTL admin CSS.
- Before finishing a task: run composer lint (phpcs), composer stan (phpstan), composer test (phpunit); for checkout/quote changes also run the Playwright E2E suite.
- Use WP-CLI for setup and data tasks (wp plugin, wp wc, wp option, wp db export).
```

## Appendix B — نگاشت با ردیف‌های پیش‌فاکتور

| ردیف پیش‌فاکتور | PRD / FR |
| --- | --- |
| ۱ لوگو و برندینگ | PRD-1 FR-1.1، FR-1.12 |
| ۲ ظاهر سایت و صفحات پایه | PRD-1 FR-1.1، FR-1.2، FR-1.3 |
| ۳ صفحه محصول و وریانت‌ها | PRD-1 FR-1.4، FR-1.5، FR-1.6 |
| ۴ فروش تکی | PRD-1 FR-1.7، FR-1.8 |
| ۵ فروش عمده و جذب لید | PRD-2 FR-2.1، FR-2.2، FR-2.3، FR-2.4، FR-2.6، FR-2.7 |
| ۶ سطح‌بندی همکاران | PRD-2 FR-2.5 |
| ۷ محصول، SKU و تأمین‌کننده | PRD-3 FR-3.1 تا FR-3.6، FR-3.10 |
| ۸ ایجنت‌های هوش مصنوعی | PRD-3 FR-3.15 |
| ۹ اتوماسیون‌ها | PRD-3 FR-3.7، FR-3.8، FR-3.11 |
| ۱۰ پنل گزارش مدیریتی | PRD-3 FR-3.12، بخش 3 (RBAC) |
| ۱۱ اتصال به بازارها | PRD-3 FR-3.13 |
| ۱۲ ایکامرس ترکینگ | PRD-1 FR-1.11 |
| ۱۳ سئو داخلی | PRD-1 FR-1.9، FR-1.10 |
| ۱۴ محتوا و عکاسی | PRD-1 FR-1.12 + PRD-3 FR-3.15-A |
| ۱۵ آموزش، پشتیبانی و تحویل | M15 |
