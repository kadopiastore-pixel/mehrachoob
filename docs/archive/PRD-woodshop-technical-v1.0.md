# PRD — فروشگاه اینترنتی محصولات چوبی (B2C + B2B)

> **نسخه:** 1.0 · **تاریخ:** ۱۹ آبان ۱۴۰۵ (2026-11-10) · **مالک محصول:** مونا
> **مخاطب:** خودم + Mo0one Tavakol (توسعه‌دهنده) · **وضعیت:** Draft برای شروع توسعه

این فایل سه PRD را در یک جا دارد:

| PRD | نام | محدوده |
| --- | --- | --- |
| **PRD-1** | Storefront & Retail | برند، theme، صفحات، catalog، product page و variations، checkout تکی، SEO، e-commerce tracking، محتوا |
| **PRD-2** | Wholesale & Lead Generation | ثبت‌نام همکار با OTP، lead management، wholesale pricing visibility، tiering، quote (پیش‌فاکتور) flow |
| **PRD-3** | Back-office, Automation & AI | suppliers، SKU، pricing engine، inventory و reservation، Excel import، notification engine، dashboard، marketplace sync، AI agents |

بخش‌های مشترک (stack، RBAC، NFR، milestones) قبل و بعد از PRDها آمده‌اند.

---

## 0. نحوه استفاده در توسعه

- این فایل را در ریپو در `docs/PRD.md` بگذار و در `docs/DEV-RULES.md` به آن ارجاع بده (نمونه در Appendix A).
- هر requirement یک ID دارد: `FR-<prd>.<n>` و هر معیار پذیرش `AC-<prd>.<n>`. در commit و PR به ID ارجاع بده.
- ترتیب ساخت: بخش ۸ (Milestones). هر milestone یک branch و یک PR.
- قبل از شروع هر milestone، سؤال‌های باز مربوط (بخش ۱۰) را جواب بده یا default را صریح قبول کن.
- منطق محاسباتی (قیمت، موجودی، tier) **deterministic** است و unit test دارد. LLM فقط برای تولید محتوا، خلاصه و توضیح anomaly استفاده می‌شود؛ هیچ عددی را LLM تعیین نمی‌کند.

---

## 1. Context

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
| SEO | Rank Math | نسخه رایگان |
| Tracking | GTM4WP + Microsoft Clarity | رایگان |
| فاکتور فروش تکی | PDF Invoices & Packing Slips | پیش‌فاکتور B2B را `woodshop-core` می‌سازد |
| Cache | LiteSpeed Cache | با قوانین vary برای partner |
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
│   ├── Notifications/           # EventBus, SmsGatewayInterface, Kavenegar|IPPanel adapters, Templates, Log
│   ├── ImportExport/            # Templates, Validator (dry-run), BatchImporter, Exporter
│   ├── Reports/                 # Dashboard, Kpis, Exports
│   ├── Integrations/            # Torob, Digikala, SnappShop glue (filters), Gtm dataLayer
│   ├── Agents/                  # LlmClient, ContentAgent, PriceLabelAgent, InventoryAgent, ReviewQueue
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
- **چک سازگاری با `woodshop-core` در M2 (قبل از ساخت صفحه‌ها):** نمایش قیمت همکاری در product box، single product، quick view، mini-cart و off-canvas cart؛ دکمه «درخواست پیش‌فاکتور»؛ badges و labels موجودی در product box؛ fragments سبد؛ vary کش برای `ws_partner`.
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
- Components: header (logo، search، cart، ورود همکار)، footer (نماد اعتماد، تماس، آدرس بازار شوش)، product card، badges (از PRD-3 labels).

**FR-1.2 Base pages**
صفحه اصلی، فروشگاه، درباره ما، تماس (نقشه و آدرس)، قوانین خرید و مرجوعی، سؤالات متداول، **راهنمای خرید عمده** (لندینگ جذب همکار با CTA ثبت‌نام → PRD-2).
- Home sections: hero slider (3 بنر، نسخه desktop و mobile جدا)، دسته‌ها با تصویر، پرفروش‌ها، جدیدها، بنر دعوت به همکاری، بنر فروش ویژه، اعتمادسازی.

**FR-1.3 Catalog & categories**
- دسته‌های اولیه (از یادداشت کارفرما؛ لیست نهایی open question): آبکش چوبی، آینه قدی، مجسمه چوبی، جاسوییچی، ساعت دیواری، ظروف پذیرایی چوبی، جعبه چوبی، عسلی و جلومبلی، میز تلویزیون، کنسول و آینه، اکسسوری‌ها.
- هر category: تصویر اختصاصی، متن معرفی SEO (~300 کلمه، بالا کوتاه و پایین کامل)، ترتیب نمایش.
- Category slugs انگلیسی و پایدار (مثلاً `wooden-colander`).

**FR-1.4 Global attributes و variations**

| Attribute | slug | نوع نمایش | مثال مقادیر |
| --- | --- | --- | --- |
| جنس چوب | `pa_wood_type` | image/label swatch | راش، گردو، نراد، بامبو `[TBD]` |
| قطر چوب | `pa_wood_thickness` | label | ۱۸ میلی‌متر، ۲۵ میلی‌متر `[TBD]` |
| رنگ | `pa_color` | color swatch | طبیعی، قهوه‌ای، مشکی |
| سایز و ابعاد | `pa_size` | label | کوچک ۳۰×۲۰، بزرگ ۴۵×۳۰ |
| جنس آینه | `pa_mirror_material` | label | آینه ساده، دودی، برنز (فقط دسته‌های آینه‌دار) |

- محصولات variable؛ هر variation: SKU یکتا (PRD-3)، regular price (از pricing engine)، stock، تصویر اختصاصی، ابعاد و وزن.
- Attribute values در یک صفحه تنظیمات مرکزی مدیریت می‌شوند تا ایجنت محتوا (PRD-3) فقط از مقادیر مجاز استفاده کند.
- Swatchها با امکان داخلی Flatsome (variation swatches) نمایش داده می‌شوند؛ تصویر swatch برای `pa_wood_type` و رنگ برای `pa_color` در term meta.

**FR-1.5 Product page**
- گالری با zoom و lightbox، ویدیوی اختیاری، تعویض عکس با انتخاب variation.
- Variation selector با swatch؛ قیمت، label موجودی (PRD-3 FR-3.9) و SKU با انتخاب variation به‌روز می‌شود.
- جدول مشخصات (attributes + ابعاد + وزن + نگهداری و شستشو).
- توضیح کوتاه بالای صفحه، توضیح کامل پایین.
- Related و upsell، breadcrumbs، share.
- برای guest و customer: CTA «همکار هستید؟ قیمت عمده را ببینید» → ثبت‌نام همکار (PRD-2).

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
- LiteSpeed Cache: **cache vary بر اساس نقش**؛ برای `ws_partner` صفحات قیمت‌دار cache عمومی نمی‌گیرند (ESI یا private cache). جزئیات در PRD-2 FR-2.4.

**FR-1.11 E-commerce tracking**
- GTM container + GA4 property + Microsoft Clarity + Google Search Console.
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

### 4.6 Acceptance criteria

- **AC-1.1** روی موبایل 360px، همه صفحات پایه بدون horizontal scroll و با RTL صحیح نمایش داده می‌شوند.
- **AC-1.2** انتخاب هر ترکیب attribute در یک محصول variable، قیمت، تصویر، SKU و label موجودی همان variation را نشان می‌دهد؛ ترکیب ناموجود غیرفعال است.
- **AC-1.3** فیلتر هم‌زمان wood type + size + price range نتیجه درست می‌دهد و URL آن `noindex` است.
- **AC-1.4** خرید تکی end-to-end (Playwright) با درگاه در حالت sandbox موفق است، order با وضعیت `processing` ساخته می‌شود و پیامک ثبت سفارش ارسال (log) می‌شود.
- **AC-1.5** در GA4 DebugView یک خرید کامل همه eventهای جدول FR-1.11 را به ترتیب و با `transaction_id` یکتا نشان می‌دهد؛ رفرش thank-you page `purchase` تکراری نمی‌فرستد.
- **AC-1.6** Rich Results Test برای یک product page، schema معتبر `Product` با retail price نشان می‌دهد.
- **AC-1.7** PageSpeed Insights (mobile) برای home، category و product: LCP < 2.5s در field یا lab data.
- **AC-1.8** order meta برای یک خرید با لینک UTM، `utm_source/medium/campaign` را دارد.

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

### 5.3 Non-goals
- KYC و آپلود مدارک
- MOQ و مضرب کارتن
- Quantity tier discount
- Credit و چک (فاز بعد)
- دانلود لیست قیمت PDF/Excel برای همکار (فاز بعد)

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
قیمت tier در هیچ‌یک از این‌ها برای غیرهمکار نباید ظاهر شود:
- HTML صفحات (guest/customer)
- Page cache: LiteSpeed Cache با vary بر اساس role (`ws_partner` → private/ESI یا no-cache روی صفحات قیمت‌دار)؛ cart fragments و mini-cart.
- WooCommerce REST (`/wc/v3/*`) و Store API (`/wc/store/v1/*`) برای requestهای غیرهمکار
- Schema و Open Graph (همیشه retail)
- Torob feed، Digikala و SnappShop sync (همیشه retail یا channel price)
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
- برای `ws_partner`، دکمه checkout با «درخواست پیش‌فاکتور» جایگزین می‌شود (default؛ open question: پرداخت مستقیم همکار هم مجاز باشد؟). ثبت درخواست بدون پرداخت، با آدرس و یادداشت.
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

---

## 6. PRD-3 — Back-office, Automation & AI

### 6.1 Goal
مدیریت 1,000 SKU از چند vendor با کمترین کار دستی: قیمت فرمولی و تغییر گروهی، موجودی شفاف با رزرو، import اکسل امن، پیامک‌ها و گزارش‌های خودکار، داشبورد مدیریتی، همگام‌سازی با ترب و دیجی‌کالا و اسنپ‌شاپ، و سه ایجنت هوش مصنوعی با تأیید انسانی.

### 6.2 Scope
Suppliers، product-supplier mapping، SKU، pricing engine، bulk price change، price history، inventory و reservations، availability labels، Excel import/export، notification engine، management dashboard، marketplace sync، AI agents، audit log.

### 6.3 Non-goals
- Scheduled/seasonal pricing
- اتصال به نرم‌افزار حسابداری (فاز بعد)
- Multi-warehouse (یک انبار فیزیکی)
- Purchase order کامل برای vendor (فقط reorder suggestion)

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
| `daily_sales_report` | مدیر | SMS (خلاصه + لینک) | هر روز 21:00 |
| `low_stock_digest` | انبار + مدیر | SMS/admin | هر روز 09:00 |
| `stale_price_digest` | مدیر | admin + SMS | هفتگی |
| `weekly_inventory_report` | مدیر + انبار | admin + SMS لینک | شنبه 09:00 |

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
- LLM: گزارش فارسی خوانا با اولویت‌بندی + جدول؛ ذخیره در admin، لینک با پیامک.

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
  price_digikala BIGINT UNSIGNED NULL, price_snappshop BIGINT UNSIGNED NULL,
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

- **AC-3.1** تغییر cost یک variation، retail، `price_t1..t3` و channel priceها را طبق فرمول و rounding به‌روز می‌کند و 6 ردیف price history با `source=engine` ثبت می‌شود (unit test).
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
- **AC-3.12** خروجی ترب و payload sync دیجی‌کالا/اسنپ‌شاپ هیچ `price_t*` ندارد و قیمت کانال = `price_digikala`/`price_snappshop`.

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

---

## 8. Milestones (ترتیب ساخت)

| # | Milestone | محتوا | Definition of Done |
| --- | --- | --- | --- |
| M0 | Environment | LocalWP یا Docker، git، staging، نصب WP/WC/Flatsome + child/Persian WC، HPOS، اسکریپت‌های sync تنظیمات (بخش 2.4) | سایت local و staging بالا؛ README راه‌اندازی |
| M1 | Plugin skeleton | bootstrap، composer، module registry، migrations همه جدول‌ها، roles و caps، audit log | activate/deactivate تمیز؛ AC-0.1 |
| M2 | Storefront config | brand kit، صفحات، categories، attributes، product template، filters، checkout، shipping | AC-1.1 تا AC-1.4 |
| M3 | Catalog & pricing | suppliers، mapping، SKU، pricing engine، bulk change، history، stale alert | AC-3.1 تا AC-3.3 |
| M4 | Import/export | templates، dry-run، batch، export؛ import 200 محصول | AC-3.4 |
| M5 | Inventory | availability، labels، reservations، low stock | AC-3.5، AC-3.6 |
| M6 | Wholesale core | OTP، partner registration، leads، price visibility، tiering | AC-2.1 تا AC-2.5، AC-2.9 |
| M7 | Quotes | statuses، admin، PDF، pay link، receipt، reminders، expiry، partner account | AC-2.6 تا AC-2.8 |
| M8 | Notifications | event bus، SMS adapter، templates، matrix کامل | AC-3.7 |
| M9 | Dashboard | KPIs، charts، exports | AC-3.8 |
| M10 | AI agents | LlmClient، review queue، 3 agent، budget cap | AC-3.9 تا AC-3.11 |
| M11 | Integrations, SEO & tracking | ترب، دیجی‌کالا، اسنپ‌شاپ، Rank Math، GTM/GA4/Clarity/GSC، UTM | AC-1.5، AC-1.6، AC-1.8، AC-3.12 |
| M12 | QA & launch | E2E، performance، security review، آموزش، انتقال به production | AC-1.7 + launch checklist |

---

## 9. Out of scope (این قرارداد) و ایده‌های فاز بعد

- اتصال به نرم‌افزار حسابداری
- فروش اعتباری و چکی برای همکاران
- دانلود کاتالوگ و لیست قیمت همکاری (PDF/Excel، همیشه به‌روز)
- پرداخت اقساطی (اسنپ‌پی و مشابه)
- Sync اختصاصی با API رسمی دیجی‌کالا و اسنپ‌شاپ (اگر pluginها hook کافی نداشتند)
- اپلیکیشن یا PWA همکاران
- Multi-warehouse
- ماژول‌های کوچک ظاهری که Flatsome ندارد و در صورت نیاز در `woodshop-core` نوشته می‌شوند: دکمه افزودن به سبد چسبان در موبایل، نوار «تا ارسال رایگان چقدر مانده»، تاریخ تقریبی تحویل از روی `lead_time`، راهنمای ابعاد برای آینه و مبلمان، «معمولاً با هم خریده می‌شوند»
- هزینه‌های جاری با کارفرما: هاست، دامنه، قالب و pluginهای پولی، پنل پیامک، مصرف API هوش مصنوعی، کمیسیون بازارها

---

## 10. Open questions

| # | سؤال | Default پیشنهادی | لازم برای |
| --- | --- | --- | --- |
| Q1 | `T2_THRESHOLD` و `T3_THRESHOLD` (تومان، 180 روز) | از کارفرما | M6 |
| Q2 | سیاست downgrade tier | grace period 30 روز | M6 |
| Q3 | همکار فقط quote ثبت کند یا پرداخت مستقیم هم داشته باشد؟ | فقط quote | M7 |
| Q4 | اعتبار پیش‌فاکتور | 3 روز | M7 |
| Q5 | روش‌های پرداخت همکار | آنلاین + کارت‌به‌کارت با رسید | M7 |
| Q6 | پنل پیامک | Kavenegar یا IPPanel (pattern) | M6 |
| Q7 | درگاه پرداخت | زرین‌پال | M2 |
| Q8 | سرویس‌دهنده LLM (سازگار با OpenAI API، با vision) | `[TBD]` | M10 |
| Q9 | لیست نهایی categories و کد 3 حرفی هر کدام | از یادداشت کارفرما | M2 |
| Q10 | مقادیر مجاز هر attribute (انواع چوب، قطرها، رنگ‌ها، سایزها، جنس آینه) | از کارفرما | M2 |
| Q11 | margin پیش‌فرض و multiplierهای tier و markup کانال‌ها | از کارفرما | M3 |
| Q12 | قوانین هزینه ارسال و آستانه ارسال رایگان | `[TBD]` | M2 |
| Q13 | نام برند و دامنه | بعد از برندینگ | M2 |

---

## Appendix A — نمونه `docs/DEV-RULES.md`

```markdown
# Project: woodshop (WooCommerce + woodshop-core)

- Spec: docs/PRD.md. Always reference FR/AC IDs in commits and PRs.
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
| ۱۵ آموزش، پشتیبانی و تحویل | M12 |
