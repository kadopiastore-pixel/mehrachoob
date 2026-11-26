// Builds an editable PowerPoint version of the Mehrachoob brand book.
// Run: NODE_PATH=<dir with pptxgenjs> node build-pptx.js   -> mehrachoob-brandbook-v01.pptx
// Canvas is designed in 1600x900 "px" (same as the HTML deck) and converted to inches.
const pptxgen = require('pptxgenjs');
const path = require('path');
const fs = require('fs');

const A = (p) => path.join(__dirname, 'assets', p);
const SIZES = JSON.parse(fs.readFileSync(A('ppt/sizes.json'), 'utf8'));

const C = {
  walnut: '61351C', deep: '3E2212', night: '1E0D05', cream: 'F4EFE5', paper: 'FBF8F2', white: 'FFFFFF',
  forest: '354A3E', forestDeep: '283D31', terra: 'B0491F', sage: '97AD87', ink: '343631', muted: '6E6A62', line: 'E3D9C9',
};
const FH = 'Estedad', FB = 'Vazirmatn', FE = 'Jost';
const U = (px) => px / 120;           // 1600px canvas -> 13.333in
const PT = (px) => Math.round(px * 0.6 * 10) / 10;

const pres = new pptxgen();
pres.layout = 'LAYOUT_WIDE';
pres.title = 'Mehrachoob Brand Book v01';
pres.author = 'Mehrachoob';
pres.rtlMode = true;
pres.theme = { headFontFace: FH, bodyFontFace: FB };

let slideNo = 0;
function newSlide(bg = C.cream, section) {
  slideNo++;
  if (section) pres.addSection({ title: section });
  const s = pres.addSlide({ sectionTitle: section ? section : undefined });
  s.background = { color: bg };
  return s;
}
// text: fa (rtl) by default
function T(s, text, x, y, w, h, o = {}) {
  const lat = o.lat;
  s.addText(text, {
    x: U(x), y: U(y), w: U(w), h: U(h), margin: 0, isTextBox: true,
    fontFace: o.font || (lat ? FE : FB), fontSize: PT(o.size || 20), color: o.color || C.ink,
    bold: !!o.bold, align: o.align || (lat ? 'left' : 'right'), valign: o.valign || 'top',
    rtlMode: !lat, charSpacing: o.cs, lineSpacingMultiple: o.lh || (lat ? 1.0 : 1.35),
    objectName: o.name, transparency: o.tr,
  });
}
function H2(s, text, color = C.deep, x = 80, y = 110, w = 1000) { T(s, text, 1600 - x - w, y, w, 90, { font: FH, size: 56, bold: true, color }); }
function EB(s, no, label, x = 80, dark = false) {
  T(s, [{ text: no + '   ', options: { color: dark ? C.sage : C.terra } }, { text: label.toUpperCase(), options: { color: dark ? 'D9D2C4' : C.walnut } }], x, 52, 800, 24, { lat: true, size: 14, cs: 4 });
}
function FT(s, no, dark = false, x = 80, w = 1440) {
  T(s, w < 700 ? 'MEHRACHOOB — V01' : 'MEHRACHOOB — BRAND BOOK V01', x, 852, w / 2, 20, { lat: true, size: 12, cs: 3, color: dark ? 'CFC6B6' : C.muted });
  T(s, String(no).padStart(2, '0'), x + w / 2, 852, w / 2, 20, { lat: true, size: 12, cs: 3, color: dark ? 'CFC6B6' : C.muted, align: 'right' });
}
function R(s, x, y, w, h, fill, o = {}) {
  s.addShape(o.shape || pres.ShapeType.rect, { x: U(x), y: U(y), w: U(w), h: U(h), fill: { color: fill, transparency: o.tr || 0 }, line: o.line ? { color: o.line, width: o.lw || 0.75, dashType: o.dash } : { type: 'none' }, rotate: o.rot, objectName: o.name });
}
function L(s, x1, y1, x2, y2, color = C.line, w = 0.75) {
  s.addShape(pres.ShapeType.line, { x: U(x1), y: U(y1), w: U(Math.max(x2 - x1, 0.01)), h: U(Math.max(y2 - y1, 0.01)), line: { color, width: w } });
}
// image cropped to box (object-fit: cover) with focal point
function IMG(s, file, x, y, w, h, fx = 0.5, fy = 0.5, name) {
  const [iw, ih] = SIZES[file];
  const sc = Math.max(w / iw, h / ih);
  const dw = iw * sc, dh = ih * sc;
  s.addImage({ path: A(file), x: U(x), y: U(y), w: U(dw), h: U(dh), sizing: { type: 'crop', x: U((dw - w) * fx), y: U((dh - h) * fy), w: U(w), h: U(h) }, altText: name || file, objectName: name });
}
// image contained at width w (keeps aspect)
function LOGO(s, file, x, y, w, name) {
  const [iw, ih] = SIZES[file];
  s.addImage({ path: A(file), x: U(x), y: U(y), w: U(w), h: U(w * ih / iw), altText: name || 'Mehrachoob logo', objectName: name || 'logo' });
  return w * ih / iw;
}

// Wood dots motif: three diamonds in a row (the dots of «چ»), the middle one terracotta, centred on cx
function DOTS(s, cx, y, d, color) {
  const gap = 1.25 * d, tot = 3 * d + 2 * gap, b = d * 1.3;
  for (let k = 0; k < 3; k++) {
    const x = cx - tot / 2 + k * (d + gap);
    s.addShape(pres.ShapeType.diamond, { x: U(x - (b - d) / 2), y: U(y - (b - d) / 2), w: U(b), h: U(b), fill: { color: k === 1 ? C.terra : color }, line: { type: 'none' }, objectName: 'wood dot' });
  }
}

// 01 COVER --------------------------------------------------------------
{
  const s = newSlide(C.cream, 'Cover');
  IMG(s, 'photos/living.jpg', 0, 0, 1600, 900, 0.5, 0.5, 'Cover photo');
  R(s, 900, 0, 700, 900, 'FAF4EA', { tr: 30 });
  LOGO(s, 'ppt/mark-walnut.png', 1486, 50, 34, 'Symbol');
  T(s, 'MEHRACHOOB', 1150, 58, 320, 24, { lat: true, size: 14, cs: 7, color: C.deep, align: 'right' });
  T(s, 'IDENTITY GUIDELINES', 900, 240, 610, 24, { lat: true, size: 15, cs: 6, color: C.walnut, align: 'right' });
  T(s, 'Brand\nBook', 860, 280, 650, 360, { lat: true, size: 184, color: C.deep, align: 'right', lh: 0.85 });
  T(s, 'راهنمای هویت برند مهرآچوب', 900, 660, 610, 44, { font: FH, size: 26, bold: true, color: C.walnut });
  T(s, 'CRAFTED FOR LIVING', 80, 830, 500, 22, { lat: true, size: 14, cs: 6, color: C.white });
  T(s, 'v01   —   05/09', 1120, 830, 400, 22, { lat: true, size: 15, cs: 4, color: C.deep, align: 'right' });
}

// 02 CONTENTS -----------------------------------------------------------
{
  const s = newSlide(C.paper, 'Contents');
  R(s, 1180, 0, 420, 900, C.walnut);
  LOGO(s, 'ppt/mark-cream.png', 1408, 80, 120);
  T(s, 'فهرست', 1252, 640, 276, 110, { font: FH, size: 72, bold: true, color: C.cream });
  T(s, 'CONTENTS', 1252, 760, 276, 24, { lat: true, size: 14, cs: 6, color: 'D9C4A8', align: 'right' });
  const groups = [
    ['برند', 'BRAND', 'ppt/arch-brand.png', [['بنیان برند', 3], ['جوهره و وعده', 4], ['ارزش‌ها', 5], ['مخاطب', 6], ['شخصیت', 7], ['لحن کلامی', 8]]],
    ['لوگو', 'LOGO', 'ppt/arch-logo.png', [['لوگوی تأییدشده', 9], ['حریم و اندازه', 10], ['حالت‌ها و رنگ‌ها', 11], ['لوگو روی عکس', 12], ['حک لیزری', 13], ['سردر CNC', 14]]],
    ['سیستم بصری', 'VISUAL', 'ppt/arch-visual.png', [['پالت رنگ', 15], ['کاربرد رنگ', 16], ['جهت عکاسی', 17], ['انواع عکس', 18], ['هدایت هنری', 19], ['تایپوگرافی', 20], ['زبان گرافیکی', 21]]],
    ['کاربردها', 'APPLICATIONS', 'ppt/arch-apps.png', [['وب‌سایت', 22], ['اینستاگرام', 23], ['بسته‌بندی', 24], ['بایدها و نبایدها', 25]]],
  ];
  const colW = 238, gap = 36;
  groups.forEach((g, i) => {
    const x = 1100 - (i + 1) * colW - i * gap;
    s.addImage({ path: A(g[2]), x: U(x), y: U(80), w: U(colW), h: U(colW * 640 / 500 * 0.82), sizing: { type: 'crop', x: 0, y: 0, w: U(colW), h: U(colW * 640 / 500 * 0.82) }, altText: g[0] });
    const y0 = 80 + colW * 640 / 500 * 0.82 + 20;
    T(s, g[0], x, y0, colW, 34, { font: FH, size: 24, bold: true, color: C.deep });
    T(s, g[1], x, y0 + 8, colW, 20, { lat: true, size: 11, cs: 3, color: C.terra });
    L(s, x, y0 + 44, x + colW, y0 + 44, C.walnut, 1.2);
    g[3].forEach((it, j) => {
      const y = y0 + 56 + j * 40;
      T(s, it[0], x + 40, y, colW - 40, 30, { size: 17, color: C.ink });
      T(s, String(it[1]).padStart(2, '0'), x, y + 2, 40, 26, { lat: true, size: 14, color: C.muted });
      L(s, x, y + 34, x + colW, y + 34, C.line, 0.5);
    });
  });
  FT(s, 2, false, 80, 1020);
}

// 03 FOUNDATION ---------------------------------------------------------
{
  const s = newSlide(C.cream, 'Brand');
  IMG(s, 'photos/coffeebar.jpg', 0, 0, 640, 900, 0.28, 0.5, 'Home coffee bar');
  EB(s, '03', 'Brand Foundation', 720);
  T(s, 'برند سبک زندگی چوبی', 760, 150, 760, 90, { font: FH, size: 56, bold: true, color: C.deep });
  T(s, 'مهرآچوب آینه و اکسسوری‌های چوبی برای خانه‌ی مدرن می‌سازد؛ قطعه‌هایی دکوراتیو که دیده می‌شوند، هر روز به کار می‌آیند و به فضای مینیمال امروز، گرمای چوب طبیعی می‌دهند.', 760, 270, 760, 260, { size: 30, color: C.ink, lh: 1.5 });
  L(s, 760, 680, 1520, 680, C.walnut, 1.5);
  const facts = [['FLAGSHIP', 'آینه با قاب چوبی', 'محصول شاخص برند'], ['CHANNELS', 'خرده و عمده، هم‌زمان', 'هر دو در جریان است'], ['ROLE', 'دکوراتیو و کاربردی', 'گرما برای خانه‌ی مدرن']];
  facts.forEach((f, i) => {
    const x = 1520 - (i + 1) * 253;
    T(s, f[0], x, 700, 240, 20, { lat: true, size: 12, cs: 4, color: C.terra, align: 'right' });
    T(s, f[1], x, 726, 240, 40, { font: FH, size: 23, bold: true, color: C.deep });
    T(s, f[2], x, 770, 240, 28, { size: 16, color: C.muted });
  });
  FT(s, 3, false, 720, 800);
}

// 04 ESSENCE ------------------------------------------------------------
{
  const s = newSlide(C.deep);
  IMG(s, 'photos/hallway.jpg', 1040, 0, 560, 900, 0.5, 0.5, 'Arched mirror in hallway');
  EB(s, '04', 'Essence & Promise', 80, true);
  T(s, 'Crafted for Living', 80, 120, 900, 110, { lat: true, size: 92, color: C.cream });
  T(s, 'ساخته‌شده برای زندگی', 80, 240, 880, 50, { size: 34, color: 'D9C4A8' });
  const rows = [
    ['جوهره', 'ESSENCE', 'گرمای چوب طبیعی، در خانه‌ی مدرن'],
    ['وعده', 'PROMISE', 'قطعه‌های چوبی دکوراتیو و کاربردی که فضای مدرن را گرم و زنده می‌کنند؛ ساخته برای استفاده‌ی هر روز و ماندگار در گذر زمان.'],
    ['جایگاه', 'POSITIONING', 'برای خانه‌های مدرن و مینیمالی که گرما کم دارند، مهرآچوب برند سبک زندگی چوبی است: آینه و اکسسوری دکوراتیو که زیبایی، کاربرد و کیفیت ساخت را با هم به خانه می‌آورد.'],
    ['نام', 'NAME', 'مهر، یعنی گرما و محبت. مهرآچوب، چوبی است که این گرما را به خانه می‌آورد.'],
  ];
  let y = 360;
  rows.forEach((r, i) => {
    const h = i === 0 ? 60 : (i === 2 ? 130 : 100);
    L(s, 80, y, 960, y, '6B5444', 0.75);
    T(s, r[0], 780, y + 16, 180, 30, { size: 18, bold: true, color: C.sage });
    T(s, r[1], 780, y + 44, 180, 18, { lat: true, size: 11, cs: 3, color: 'A99887', align: 'right' });
    T(s, r[2], 80, y + 14, 670, h - 10, { size: 21, color: 'EDE4D3', lh: 1.45 });
    y += h;
  });
  FT(s, 4, true, 80, 880);
}

// 05 VALUES ---------------------------------------------------------------
{
  const s = newSlide(C.paper);
  EB(s, '05', 'Values');
  H2(s, 'چهار اصل، در هر قطعه');
  const vals = [
    ['Warmth', 'گرما به خانه', 'چوب طبیعی، سردی فضای مدرن را می‌شکند.', 'هر محصول در فضای واقعی خانه معرفی می‌شود.'],
    ['Design', 'دکوراتیو و مدرن', 'هر قطعه برای دیده شدن طراحی می‌شود، نه برای پنهان ماندن.', 'فرم مینیمال، هماهنگ با دکور معاصر.'],
    ['Use', 'ساخته برای استفاده', 'زیبایی‌ای که هر روز به کار می‌آید.', 'ابعاد، جنس و کاربرد دقیق در هر معرفی.'],
    ['Craft', 'جزئیات و دوام', 'لبه، اتصال و پرداخت؛ چوبی که با زمان پخته‌تر می‌شود.', 'عکس نزدیک از جزئیات و راهنمای نگهداری.'],
  ];
  const cw = 1440 / 4;
  vals.forEach((v, i) => {
    const x = 1520 - (i + 1) * cw;
    if (i > 0) L(s, x + cw, 300, x + cw + 0.01, 790, C.line, 0.75);
    T(s, v[0], x + 24, 300, cw - 48, 70, { lat: true, size: 58, color: C.walnut, align: 'right' });
    T(s, v[1], x + 24, 400, cw - 48, 40, { font: FH, size: 27, bold: true, color: C.deep });
    T(s, v[2], x + 24, 452, cw - 48, 110, { size: 19, color: C.ink, lh: 1.5 });
    L(s, x + 24, 690, x + cw - 24, 690, C.line, 0.75);
    T(s, [{ text: 'در عمل: ', options: { bold: true, color: C.terra } }, { text: v[3], options: { color: C.muted } }], x + 24, 704, cw - 48, 80, { size: 16, lh: 1.45 });
  });
  FT(s, 5);
}

// 06 AUDIENCE -------------------------------------------------------------
{
  const s = newSlide(C.cream);
  EB(s, '06', 'Audience');
  H2(s, 'دو مخاطب، هم‌زمان');
  const aud = [
    ['photos/coffeebar.jpg', 'خرده‌فروشی', 'خانه‌ها', 'RETAIL · B2C', [['چه کسی', 'کسانی که خانه‌شان را با سلیقه‌ی معاصر می‌چینند و گرمای چوب طبیعی را می‌خواهند.'], ['چه می‌خواهد', 'قطعه‌ی شیک و ماندگار، عکس واقعی، ابعاد دقیق، ارسال امن.'], ['کجا', 'اینستاگرام، وب‌سایت، فروشگاه.']], 0.45],
    ['photos/mugs.jpg', 'عمده‌فروشی', 'کسب‌وکارها', 'WHOLESALE · B2B', [['چه کسی', 'فروشگاه‌های دکور و لوازم خانه، کافه‌ها، طراحان داخلی و پروژه‌ها.'], ['چه می‌خواهد', 'کیفیت یکسان در تعداد بالا، موجودی قابل اتکا، قیمت پلکانی.'], ['کجا', 'فروش مستقیم، بخش عمده‌ی وب‌سایت.']], 0.55],
  ];
  aud.forEach((a, i) => {
    const w = 696, x = 1520 - (i + 1) * w - i * 48;
    IMG(s, a[0], x, 240, w, 220, 0.5, a[5], a[1]);
    R(s, x + w - 130, 258, 112, 34, C.cream);
    T(s, a[1], x + w - 126, 262, 104, 26, { size: 14, bold: true, color: C.deep, align: 'center' });
    T(s, a[2], x + 200, 476, w - 200, 46, { font: FH, size: 32, bold: true, color: C.deep });
    T(s, a[3], x, 490, 300, 22, { lat: true, size: 13, cs: 4, color: C.terra });
    L(s, x, 530, x + w, 530, C.walnut, 1.5);
    a[4].forEach((d, j) => {
      const y = 540 + j * 74;
      T(s, d[0], x + w - 120, y + 10, 120, 30, { size: 17, color: C.muted });
      T(s, d[1], x, y + 10, w - 140, 60, { size: 18, color: C.ink, lh: 1.4 });
      L(s, x, y + 72, x + w, y + 72, C.line, 0.5);
    });
  });
  FT(s, 6);
}

// 07 PERSONALITY --------------------------------------------------------
{
  const s = newSlide(C.paper);
  EB(s, '07', 'Personality');
  H2(s, 'شخصیت برند');
  T(s, 'در ظاهر مدرن و خوش‌سلیقه، در رفتار گرم و صمیمی.', 520, 200, 1000, 40, { size: 24, color: C.muted });
  R(s, 656, 300, 864, 110, C.deep, { name: 'Modern 60%' });
  R(s, 80, 300, 576, 110, C.sage, { name: 'Warm 40%' });
  T(s, 'MODERN & REFINED', 1180, 370, 320, 24, { lat: true, size: 15, cs: 4, color: C.cream, align: 'right' });
  T(s, '60%', 680, 340, 200, 60, { lat: true, size: 52, color: C.cream });
  T(s, 'WARM & ORGANIC', 340, 370, 300, 24, { lat: true, size: 15, cs: 4, color: C.night, align: 'right' });
  T(s, '40%', 104, 340, 200, 60, { lat: true, size: 52, color: C.night });
  const sl = [['سنتی', 'مدرن', 70], ['شلوغ', 'مینیمال', 78], ['خنک', 'گرم', 66], ['پرهیجان', 'آرام', 75], ['صنعتی', 'دست‌ساز', 62], ['رسمی', 'صمیمی', 55]];
  sl.forEach((v, i) => {
    const col = i % 2, row = Math.floor(i / 2);
    const x = col === 0 ? 840 : 80, w = 680, y = 520 + row * 100;
    T(s, v[0], x + w - 100, y - 14, 100, 30, { size: 20, color: C.ink });
    T(s, v[1], x, y - 14, 100, 30, { size: 20, bold: true, color: C.deep, align: 'left' });
    const tx = x + 120, tw = w - 240;
    L(s, tx, y, tx + tw, y, C.line, 1.5);
    const px = tx + tw * (1 - v[2] / 100);
    R(s, px - 11, y - 11, 22, 22, C.walnut, { shape: pres.ShapeType.diamond, name: 'slider' });
  });
  FT(s, 7);
}

// 08 TONE ---------------------------------------------------------------
{
  const s = newSlide(C.cream);
  EB(s, '08', 'Tone of Voice');
  H2(s, 'لحن کلامی');
  const pr = [['01', 'دقیق', 'جنس، ابعاد و قیمت را صریح می‌گوییم.'], ['02', 'گرم، نه خودمانی', '«شما» خطاب می‌کنیم؛ محترم و نزدیک.'], ['03', 'مطمئن، بی‌اغراق', 'کیفیت را نشان می‌دهیم، فریاد نمی‌زنیم.']];
  const w = (1440 - 56) / 3;
  pr.forEach((p, i) => {
    const x = 1520 - (i + 1) * w - i * 28;
    R(s, x, 240, w, 190, C.deep);
    T(s, p[0], x + 28, 262, w - 56, 20, { lat: true, size: 13, cs: 4, color: C.sage, align: 'right' });
    T(s, p[1], x + 28, 290, w - 56, 46, { font: FH, size: 30, bold: true, color: C.cream });
    T(s, p[2], x + 28, 346, w - 56, 60, { size: 18, color: 'E3D8C5' });
  });
  const rows = [['معرفی محصول', 'آینه‌ی طاقی، قاب گردو، ۶۰ در ۹۰ سانتی‌متر.', 'لاکچری‌ترین آینه‌ی بازار!!!'], ['کپشن', 'رگه‌های این قاب، فقط مال همین قطعه است.', 'محصولی بی‌نظیر که زندگی‌تان را متحول می‌کند.'], ['پیام سفارش', 'سفارش شما بسته‌بندی شد و فردا ارسال می‌شود.', 'سفارشت اوکی شد عزیزم!'], ['پاسخ به عمده', 'برای سفارش بالای ۵۰ عدد، قیمت پلکانی دارید.', 'قیمت عمده؟ دایرکت بده.']];
  T(s, 'می‌نویسیم', 760, 480, 520, 30, { size: 19, bold: true, color: C.forest });
  T(s, 'نمی‌نویسیم', 80, 480, 640, 30, { size: 19, bold: true, color: C.terra });
  L(s, 80, 522, 1520, 522, C.walnut, 1.5);
  rows.forEach((r, i) => {
    const y = 522 + i * 70;
    T(s, r[0], 1320, y + 22, 200, 30, { size: 16, bold: true, color: C.muted });
    T(s, r[1], 760, y + 20, 520, 34, { size: 19, color: C.deep });
    T(s, r[2], 80, y + 20, 640, 34, { size: 19, color: C.muted });
    L(s, 80, y + 70, 1520, y + 70, C.line, 0.5);
  });
  FT(s, 8);
}

// 09 LOGO ---------------------------------------------------------------
{
  const s = newSlide(C.cream, 'Logo');
  R(s, 0, 0, 760, 900, C.white);
  LOGO(s, 'ppt/full-walnut.png', 190, 196, 380, 'Primary logo');
  [[178, 290, '1'], [365, 205, '2'], [357, 420, '3'], [178, 600, '4']].forEach((p) => {
    R(s, p[0], p[1], 30, 30, C.terra, { shape: pres.ShapeType.ellipse });
    T(s, p[2], p[0], p[1] + 5, 30, 20, { lat: true, size: 14, color: C.white, align: 'center' });
  });
  EB(s, '09', 'Logo', 840);
  T(s, 'آینه‌ای از چوب،\nدرختی در دل آن', 840, 110, 680, 180, { font: FH, size: 56, bold: true, color: C.deep, lh: 1.25 });
  const an = [['قاب آینه', 'آینه‌ای طاقی با قاب چوبی؛ همان محصول شاخص برند.'], ['رگه‌ها', 'موج‌های بالای قاب، رگه‌ی چوب و تاج درخت‌اند.'], ['درخت و M', 'تنه از پایین قاب بالا می‌آید و حرف M را می‌سازد.'], ['لوگوتایپ', 'دست‌نویس؛ هرگز با فونت بازسازی نمی‌شود.']];
  an.forEach((a, i) => {
    const y = 340 + i * 110;
    R(s, 1490, y + 6, 30, 30, C.terra, { shape: pres.ShapeType.ellipse });
    T(s, String(i + 1), 1490, y + 11, 30, 20, { lat: true, size: 14, color: C.white, align: 'center' });
    T(s, a[0], 840, y, 630, 36, { font: FH, size: 22, bold: true, color: C.deep });
    T(s, a[1], 840, y + 40, 630, 40, { size: 18, color: C.ink });
    L(s, 840, y + 96, 1520, y + 96, C.line, 0.5);
  });
  FT(s, 9, false, 840, 680);
}

// 10 CLEAR SPACE --------------------------------------------------------
{
  const s = newSlide(C.paper);
  EB(s, '10', 'Clear Space & Size');
  H2(s, 'حریم و حداقل اندازه');
  R(s, 800, 260, 720, 540, C.white);
  R(s, 1027, 330, 266, 400, 'F7E7DE', { line: C.terra, dash: 'dash', lw: 1 });
  R(s, 1055, 358, 210, 344, C.white);
  LOGO(s, 'ppt/full-walnut.png', 1055, 358 + (344 - 280) / 2, 210);
  T(s, 'x = ضخامت قاب بیرونی آینه', 820, 754, 680, 30, { size: 16, color: C.muted, align: 'center' });
  R(s, 80, 260, 680, 540, C.white);
  const mins = [['ppt/full-walnut.png', 84, 'کامل', '96px · 25mm'], ['ppt/mark-walnut.png', 40, 'نشانه', '24px · 8mm'], ['ppt/lockup-walnut.png', 170, 'افقی', '120px · 35mm']];
  let mx = 680;
  mins.forEach((m) => {
    const h = LOGO(s, m[0], mx - m[1] / 2 - 60, 560 - (m[0].includes('full') ? 112 : m[0].includes('mark') ? 50 : 40), m[1]);
    T(s, m[2], mx - 150, 580, 180, 30, { font: FH, size: 19, bold: true, color: C.deep, align: 'center' });
    T(s, m[3], mx - 150, 614, 180, 24, { lat: true, size: 14, color: C.muted, align: 'center' });
    mx -= 210;
  });
  FT(s, 10);
}

// 11 VARIATIONS ---------------------------------------------------------
{
  const s = newSlide(C.cream);
  EB(s, '11', 'Logo Variations');
  H2(s, 'حالت‌ها و رنگ‌ها');
  const v = [
    [C.white, 'ppt/full-walnut.png', 'اصلی', 'PRIMARY', C.ink],
    [C.walnut, 'ppt/full-cream.png', 'معکوس', 'REVERSED', C.cream],
    [C.forest, 'ppt/full-cream.png', 'روی جنگلی', 'ON FOREST', C.cream],
    [C.white, 'ppt/full-black.png', 'تک‌رنگ', 'MONO', C.ink],
    [C.cream, 'ppt/mark-walnut.png', 'نشانه', 'SYMBOL', C.ink],
    [C.paper, 'ppt/lockup-walnut.png', 'افقی', 'HORIZONTAL', C.ink],
    [C.sage, 'ppt/fa-deep.png', 'لوگوتایپ', 'WORDMARK', C.night],
    [C.night, 'ppt/mark-cream.png', 'نشانه و نام لاتین', 'SYMBOL + LATIN', C.cream],
  ];
  const cw = (1440 - 54) / 4, ch = (554 - 18) / 2;
  v.forEach((t, i) => {
    const col = i % 4, row = Math.floor(i / 4);
    const x = 1520 - (col + 1) * cw - col * 18, y = 250 + row * (ch + 18);
    R(s, x, y, cw, ch, t[0], { line: t[0] === C.white ? C.line : undefined });
    const lw = t[1].includes('full') ? cw * 0.3 : t[1].includes('lockup') ? cw * 0.66 : t[1].includes('fa-') ? cw * 0.56 : cw * 0.22;
    const [iw, ih] = SIZES[t[1]]; const lh = lw * ih / iw;
    const yy = i === 7 ? y + (ch - lh - 30) / 2 - 10 : y + (ch - lh) / 2 - 10;
    LOGO(s, t[1], x + (cw - lw) / 2, yy, lw);
    if (i === 7) LOGO(s, 'ppt/en-cream.png', x + cw * 0.27, yy + lh + 16, cw * 0.46);
    T(s, t[2], x + cw - 200, y + ch - 34, 182, 22, { size: 14, color: t[4] });
    T(s, t[3], x + 18, y + ch - 32, 180, 20, { lat: true, size: 11, cs: 2, color: t[4] });
  });
  FT(s, 11);
}

// 12 ON PHOTO -----------------------------------------------------------
{
  const s = newSlide(C.cream);
  IMG(s, 'photos/kitchen.jpg', 653, 0, 947, 900, 0.5, 0.8, 'Kitchen photo');
  IMG(s, 'photos/closing.jpg', 0, 0, 653, 900, 0.6, 0.5, 'Wall photo');
  LOGO(s, 'ppt/lockup-white.png', 1276, 760, 260, 'Logo white on photo');
  R(s, 1180, 690, 356, 40, C.night, { tr: 28 });
  T(s, 'روی بخش تیره و آرام: کاهگلی یا سفید', 1190, 698, 336, 26, { size: 15, color: C.cream });
  LOGO(s, 'ppt/full-walnut.png', 261, 150, 130, 'Logo walnut on photo');
  R(s, 300, 770, 330, 40, C.night, { tr: 28 });
  T(s, 'روی بخش روشن: گردویی', 310, 778, 310, 26, { size: 15, color: C.cream });
  EB(s, '12', 'Logo on Photography');
}

// 13 LASER --------------------------------------------------------------
{
  const s = newSlide(C.paper);
  IMG(s, 'photos/board-engraved.jpg', 0, 0, 1000, 900, 0.6, 0.5, 'Engraved walnut board, corner');
  // detail crop around the engraving
  const k = 1.7, dw = 1536 * k, dh = 1024 * k;
  s.addImage({ path: A('photos/board-engraved.jpg'), x: U(48), y: U(48), w: U(dw), h: U(dh), sizing: { type: 'crop', x: U(932 * k - 165), y: U(738 * k - 125), w: U(330), h: U(250) }, altText: 'Engraving detail', objectName: 'Detail' });
  s.addShape(pres.ShapeType.rect, { x: U(48), y: U(48), w: U(330), h: U(250), fill: { type: 'none' }, line: { color: C.paper, width: 3 } });
  T(s, 'DETAIL · 55 MM', 48, 312, 330, 18, { lat: true, size: 12, cs: 4, color: C.white, align: 'center' });
  EB(s, '13', 'Laser Engraving', 1060);
  T(s, 'حک لیزری', 1060, 130, 460, 80, { font: FH, size: 56, bold: true, color: C.deep });
  // placement guide
  const pl = [['پشت آینه', 'گوشه‌ی پایین قاب'], ['ماگ و ظروف', 'کفِ زیر محصول'], ['محصولات تخت', 'گوشه‌ی کناری تخته']];
  const cw = (460 - 24) / 3;
  pl.forEach((q, i) => {
    const x = 1520 - (i + 1) * cw - i * 12, y = 240;
    R(s, x, y, cw, 190, C.white);
    const cx = x + cw / 2;
    if (i === 0) {
      s.addShape(pres.ShapeType.flowChartDelay, { x: U(cx - 38), y: U(y + 22 + 0), w: U(76), h: U(52), rotate: 270, fill: { color: 'EFE4D3' }, line: { color: C.walnut, width: 2.5 } });
      R(s, cx + 6, y + 82, 12, 12, C.terra, { shape: pres.ShapeType.diamond });
    } else if (i === 1) {
      R(s, cx - 38, y + 18, 76, 76, 'EFE4D3', { shape: pres.ShapeType.ellipse, line: C.walnut, lw: 2.5 });
      R(s, cx - 6, y + 50, 12, 12, C.terra, { shape: pres.ShapeType.diamond });
    } else {
      R(s, cx - 10, y + 12, 20, 22, 'EFE4D3', { shape: pres.ShapeType.roundRect, line: C.walnut, lw: 2.5 });
      R(s, cx - 34, y + 30, 68, 66, 'EFE4D3', { shape: pres.ShapeType.roundRect, line: C.walnut, lw: 2.5 });
      R(s, cx + 14, y + 76, 12, 12, C.terra, { shape: pres.ShapeType.diamond });
    }
    T(s, q[0], x + 6, y + 118, cw - 12, 26, { font: FH, size: 16, bold: true, color: C.deep, align: 'center' });
    T(s, q[1], x + 6, y + 148, cw - 12, 24, { size: 13, color: C.muted, align: 'center' });
  });
  const sp = [['محتوا', 'فقط نشانه و MEHRACHOOB با خطوط کناری. بدون فارسی.'], ['اندازه', 'پشت آینه 60 mm · گوشه‌ی تخته 50–60 mm · کف ماگ و ظرف 25–35 mm، فقط نشانه.'], ['فاصله', '15 mm از لبه‌ها؛ هم‌راستا با لبه‌ی محصول.'], ['عمق و فایل', '0.2–0.4 mm، بدون رنگ داخل حک؛ وکتور تک‌رنگ.']];
  let y = 450;
  sp.forEach((r) => {
    T(s, r[0], 1400, y + 12, 120, 30, { size: 16, bold: true, color: C.deep });
    T(s, r[1], 1060, y + 12, 330, 66, { size: 15, color: C.ink, lh: 1.35 });
    y += 84; L(s, 1060, y, 1520, y, C.line, 0.5);
  });
  FT(s, 13, false, 1060, 460);
}

// 14 CNC ----------------------------------------------------------------
{
  const s = newSlide(C.deep);
  IMG(s, 'photos/wall.jpg', 0, 0, 1030, 900, 0.5, 0.4, 'CNC wooden logo on wall');
  EB(s, '14', 'CNC Storefront', 1094, true);
  T(s, 'سردر چوبی CNC', 1094, 120, 442, 80, { font: FH, size: 50, bold: true, color: C.cream });
  const sp = [['اجرا', 'نشانه و حروف، برش‌خورده و جدا از هم روی دیوار'], ['متریال', 'گردو یا ترموود، ضخامت 30 mm'], ['رگه‌ها', 'فرز 3 mm داخل نشانه، لبه‌ها سنباده و روغن'], ['نصب', 'پایه‌ی پنهان، 20 mm فاصله از دیوار برای سایه'], ['اندازه', 'ارتفاع نشانه 60 cm · عرض کل حدود 120 cm'], ['نور', 'هاله‌ی گرم 3000K پشت حروف یا نور خطی از بالا'], ['دیوار', 'کاهگل یا گچ کرم مات']];
  let y = 230;
  sp.forEach((r) => {
    T(s, r[0], 1436, y + 12, 100, 28, { size: 16, bold: true, color: C.sage });
    T(s, r[1], 1094, y + 12, 330, 56, { size: 16, color: 'E9DFCD', lh: 1.35 });
    y += 76; L(s, 1094, y, 1536, y, '5A4334', 0.5);
  });
}

// 15 PALETTE ------------------------------------------------------------
{
  const s = newSlide(C.paper, 'Visual system');
  EB(s, '15', 'Color Palette');
  H2(s, 'پالت پنج‌رنگ');
  const pal = [[C.cream, 'کاهگلی', 'KAHGEL', '#F4EFE5\nRGB 244 239 229\nCMYK 3 5 10 0', 'زمینه، فضای تنفس، بسته‌بندی', C.deep, 2.4], [C.walnut, 'گردویی', 'WALNUT', '#61351C\nRGB 97 53 28\nCMYK 30 70 90 40', 'لوگو، تیتر، دکمه‌ی خرید', C.cream, 1.7], [C.forest, 'جنگلی', 'FOREST', '#354A3E\nRGB 53 74 62', 'فوتر، نوار، بخش عمده', C.cream, 1.1], [C.sage, 'مریمی', 'SAGE', '#97AD87', 'بنر نرم', '22301F', 0.85], [C.terra, 'سفالی', 'TERRA', '#B0491F', 'حراج', C.white, 0.7]];
  const tot = pal.reduce((a, p) => a + p[6], 0);
  let x = 1600;
  pal.forEach((p) => {
    const w = 1600 * p[6] / tot; x -= w;
    R(s, x, 250, w, 650, p[0], { name: p[2] });
    T(s, p[1], x + 24, 560, w - 48, 44, { font: FH, size: 30, bold: true, color: p[5] });
    T(s, p[2], x + 24, 606, w - 48, 20, { lat: true, size: 12, cs: 4, color: p[5], align: 'right' });
    T(s, p[3], x + 24, 640, w - 48, 70, { lat: true, size: 13, color: p[5], align: 'right', lh: 1.25 });
    T(s, p[4], x + 24, 740, w - 48, 60, { size: 15, color: p[5] });
  });
}

// 16 USAGE --------------------------------------------------------------
{
  const s = newSlide(C.cream);
  EB(s, '16', 'Color Usage');
  H2(s, 'نسبت و ترکیب رنگ‌ها');
  const r = [[60, C.paper, '60%', 'کاهگلی · زمینه', C.walnut], [22, C.walnut, '22%', 'گردویی · لوگو و تیتر', C.cream], [10, C.forest, '10%', 'جنگلی', C.cream], [5, C.sage, '5', '', '22301F'], [3, C.terra, '3', '', C.white]];
  let x = 1520;
  r.forEach((q) => {
    const w = 1440 * q[0] / 100; x -= w;
    R(s, x, 270, w, 180, q[1], { line: q[1] === C.paper ? C.line : undefined });
    T(s, q[2], x + 16, 360, w - 32, 50, { lat: true, size: 44, color: q[4], align: 'right' });
    if (q[3]) T(s, q[3], x + 16, 414, w - 32, 26, { size: 15, color: q[4] });
  });
  T(s, 'ترکیب‌های مجاز متن و زمینه', 900, 500, 620, 34, { font: FH, size: 20, bold: true, color: C.deep });
  const pairs = [[C.cream, C.walnut, 'متن', '9.0 : 1'], [C.walnut, C.cream, 'متن', '9.0 : 1'], [C.forest, C.cream, 'متن', '8.3 : 1'], [C.terra, C.white, 'حراج', '5.5 : 1'], [C.cream, C.terra, '٪۲۰−', '4.8 : 1'], [C.sage, C.deep, 'تیتر', '5.6 : 1']];
  const pw = (1440 - 70) / 6;
  pairs.forEach((p, i) => {
    const px = 1520 - (i + 1) * pw - i * 14;
    R(s, px, 600, pw, 200, p[0]);
    T(s, p[2], px + 20, 620, pw - 40, 44, { font: FH, size: 30, bold: true, color: p[1] });
    T(s, p[3], px + 20, 764, pw - 40, 20, { lat: true, size: 13, color: p[1] });
  });
  FT(s, 16);
}

// 17 PHOTOGRAPHY --------------------------------------------------------
{
  const s = newSlide(C.paper);
  EB(s, '17', 'Photography · inspired by Tikamoon');
  H2(s, 'جهت عکاسی');
  const pr = [['photos/living.jpg', 'A · REAL SPACES', 'فضای واقعی', 'محصول در خانه‌ای که می‌شود در آن زندگی کرد.', 1.3, 0.3], ['photos/shelf.jpg', 'B · CONSIDERED STYLING', 'استایلینگ حساب‌شده', 'هر شیء کنار محصول دلیلی دارد و از آن جلو نمی‌زند.', 1, 0.5], ['photos/detail.jpg', 'C · HONEST LIGHT', 'متریال و نور صادق', 'رنگ واقعی چوب، نور طبیعی، بدون فیلتر.', 1, 0.5]];
  const tot = 3.3, avail = 1440 - 56;
  let x = 1520;
  pr.forEach((p) => {
    const w = avail * p[4] / tot; x -= w;
    IMG(s, p[0], x, 260, w, 400, p[5], 0.5, p[2]);
    T(s, p[1], x, 680, w, 20, { lat: true, size: 12, cs: 4, color: C.terra, align: 'right' });
    T(s, p[2], x, 706, w, 40, { font: FH, size: 26, bold: true, color: C.deep });
    T(s, p[3], x, 750, w, 56, { size: 17, color: C.ink });
    x -= 28;
  });
  FT(s, 17);
}

// 18 PHOTO TYPES --------------------------------------------------------
{
  const s = newSlide(C.cream);
  EB(s, '18', 'Photo Types');
  H2(s, 'چهار نوع عکس');
  const ty = [['photos/mirror-cat.jpg', 'کاتالوگی', 'زمینه‌ی یکدست کاهگلی، محصول کامل و روبه‌رو.', '1:1'], ['photos/hallway.jpg', 'لایف‌استایل', 'فضای واقعی با نور پنجره؛ محصول یک‌سوم کادر.', '4:5'], ['photos/craft.jpg', 'جزئیات و ساخت', 'رگه، اتصال، پرداخت و دست سازنده؛ از نزدیک.', '4:5'], ['photos/mirror-hands.jpg', 'کاربردی', 'محصول در حال استفاده؛ مقیاس و کارکرد.', '4:5']];
  const w = (1440 - 72) / 4;
  ty.forEach((t, i) => {
    const x = 1520 - (i + 1) * w - i * 24;
    IMG(s, t[0], x, 250, w, 420, 0.5, 0.5, t[1]);
    R(s, x + 12, 262, 54, 24, C.paper, { tr: 10 });
    T(s, t[3], x + 12, 265, 54, 18, { lat: true, size: 11, color: C.deep, align: 'center' });
    T(s, t[1], x, 690, w, 38, { font: FH, size: 24, bold: true, color: C.deep });
    T(s, t[2], x, 734, w, 60, { size: 16, color: C.ink });
  });
  FT(s, 18);
}

// 19 ART DIRECTION ------------------------------------------------------
{
  const s = newSlide(C.paper);
  EB(s, '19', 'Art Direction');
  H2(s, 'نور، دکور، زاویه، ادیت');
  const ad = [['LIGHT', 'نور', ['نور روز از پنجره‌ی کناری، زاویه‌ی ۴۵ درجه', '5000–5500K؛ صبح یا عصر', 'بدون فلاش و نور زرد لامپ']], ['STYLING', 'دکور', ['کتان، سرامیک مات، شاخه‌ی خشک، کتاب ساده', 'حداکثر سه شیء همراه، همه در پالت برند', 'ممنوع: پلاستیک براق، گل مصنوعی، رنگ جیغ']], ['ANGLE', 'زاویه', ['هم‌تراز برای آینه', 'سه‌رخ ۳۰ درجه برای عمق قاب', 'از بالا فقط برای اشیای تخت']], ['EDIT', 'ادیت', ['تراز سفیدی 5200K', 'کنتراست −10 · هایلایت −20 · سایه +15', 'اشباع −5 · وینیت 0؛ رنگ چوب همان رنگ واقعی']]];
  const w = (1440 - 72) / 4;
  ad.forEach((a, i) => {
    const x = 1520 - (i + 1) * w - i * 24;
    R(s, x, 250, w, 554, C.white);
    T(s, a[0], x + 26, 276, w - 52, 20, { lat: true, size: 12, cs: 4, color: C.terra, align: 'right' });
    T(s, a[1], x + 26, 302, w - 52, 40, { font: FH, size: 26, bold: true, color: C.deep });
    a[2].forEach((li, j) => {
      R(s, x + w - 36, 384 + j * 110, 8, 8, C.walnut, { shape: pres.ShapeType.diamond });
      T(s, li, x + 26, 372 + j * 110, w - 72, 90, { size: 16, color: C.ink, lh: 1.45 });
    });
  });
  FT(s, 19);
}

// 20 TYPOGRAPHY ---------------------------------------------------------
{
  const s = newSlide(C.cream);
  EB(s, '20', 'Typography');
  H2(s, 'تایپوگرافی');
  T(s, 'چوب', 1060, 240, 460, 200, { font: FH, size: 170, bold: true, color: C.walnut });
  T(s, 'تیتر · Estedad Bold', 1060, 470, 460, 40, { font: FH, size: 26, bold: true, color: C.deep });
  T(s, 'بولد و هندسی، هم‌خانواده‌ی «پیدا»؛ فقط برای تیتر.', 1060, 520, 460, 60, { size: 19, color: C.muted });
  L(s, 1030, 250, 1030.01, 800, C.line, 0.75);
  T(s, 'متن', 560, 250, 440, 190, { font: FB, size: 150, color: C.walnut });
  T(s, 'متن · Vazirmatn', 560, 470, 440, 40, { font: FH, size: 26, bold: true, color: C.deep });
  T(s, 'خوانا در اندازه‌ی کوچک؛ برای متن، کپشن و فرم.', 560, 520, 440, 60, { size: 19, color: C.muted });
  T(s, 'Latin · Jost 300–500', 560, 600, 440, 30, { lat: true, size: 20, color: C.muted, align: 'right' });
  L(s, 530, 250, 530.01, 800, C.line, 0.75);
  const ts = [['56 / 800', 'خانه‌ای از چوب', FH, 50, true], ['40 / 700', 'آینه‌های طاقی', FH, 36, true], ['26 / 700', 'مشخصات و ابعاد', FH, 26, true], ['17 / 400', 'قاب از چوب گردوی طبیعی با روغن گیاهی', FB, 17, false], ['14 / 600', 'ارسال رایگان · موجود', FB, 14, true]];
  let y = 250;
  ts.forEach((t) => {
    const h = Math.max(t[3] * 1.6, 44);
    T(s, t[0], 80, y + h / 2 - 8, 90, 18, { lat: true, size: 12, color: C.muted });
    T(s, t[1], 180, y, 320, h, { font: t[2], size: t[3], bold: t[4], color: t[3] === 14 ? C.terra : C.deep, valign: 'middle' });
    y += h + 14; L(s, 80, y - 7, 500, y - 7, C.line, 0.5);
  });
  T(s, 'MEHRACHOOB · CRAFTED FOR LIVING', 80, y + 10, 420, 20, { lat: true, size: 12, cs: 2, color: C.deep, align: 'right' });
  FT(s, 20);
}

// 21 GRAPHIC LANGUAGE ---------------------------------------------------
{
  const s = newSlide(C.forestDeep);
  EB(s, '21', 'Graphic Language', 80, true);
  H2(s, 'زبان گرافیکی', C.cream);
  const w = (1440 - 56) / 3;
  const tiles = [['رگه‌ی چوب', 'از موج‌های بالای قاب؛ برای پس‌زمینه و کاغذ کادو.'], ['قاب آینه', 'قاب عکس و بنر با بالای نیم‌دایره؛ یک یا دو بار در هر صفحه.'], ['نقطه‌های چوب و خط', 'سه لوزیِ هم‌ردیف از نقطه‌های «چ»، با لوزی میانیِ سفالی؛ همراه با خطوط دوسویه‌ی نام لاتین.']];
  tiles.forEach((t, i) => {
    const x = 1520 - (i + 1) * w - i * 28;
    if (i === 0) IMG(s, 'ppt/grain.png', x, 250, w, 380, 0.5, 0.5, 'Wood grain pattern');
    else R(s, x, 250, w, 380, C.cream);
    if (i === 1) {
      [[-1, 90, 150], [0, 130, 210], [1, 90, 150]].forEach(([k, aw, ah]) => {
        const cx = x + w / 2 + k * 130 - aw / 2;
        s.addShape(pres.ShapeType.flowChartDelay, { x: U(cx + aw / 2 - ah / 2), y: U(250 + 330 - ah / 2 - aw / 2), w: U(ah), h: U(aw), rotate: 270, fill: k === 0 ? { color: C.sage } : { type: 'none' }, line: { color: k === 0 ? C.sage : C.walnut, width: 1.5 }, objectName: 'arch' });
      });
    }
    if (i === 2) {
      DOTS(s, x + w / 2, 380, 20, C.walnut);
      L(s, x + w * 0.08, 470, x + w * 0.24, 470, C.walnut, 1.5);
      L(s, x + w * 0.76, 470, x + w * 0.92, 470, C.walnut, 1.5);
      T(s, 'MEHRACHOOB', x + w * 0.25, 458, w * 0.5, 24, { lat: true, size: 14, cs: 4, color: C.walnut, align: 'center' });
    }
    T(s, t[0], x, 654, w, 40, { font: FH, size: 26, bold: true, color: C.cream });
    T(s, t[1], x, 700, w, 60, { size: 17, color: 'C9D0C4' });
  });
  FT(s, 21, true);
}

// 22 WEBSITE ------------------------------------------------------------
{
  const s = newSlide('DCD3C5', 'Applications');
  R(s, 60, 60, 1480, 780, '000000');
  R(s, 60, 60, 1480, 34, 'E9E4DB');
  [0, 1, 2].forEach((i) => R(s, 76 + i * 18, 72, 11, 11, 'CFC6B6', { shape: pres.ShapeType.ellipse }));
  T(s, 'mehrachoob.com', 150, 68, 300, 20, { lat: true, size: 13, color: C.muted });
  R(s, 60, 94, 1480, 42, '0E0905');
  T(s, 'مبلمان و لوازم چوب طبیعی · ارسال به سراسر ایران', 60, 104, 1480, 26, { size: 15, color: 'EFE7DA', align: 'center' });
  IMG(s, 'photos/kitchen.jpg', 60, 136, 1480, 704, 0.5, 0.62, 'Website hero');
  R(s, 60, 136, 1480, 200, '0E0905', { tr: 55 });
  LOGO(s, 'ppt/lockup-cream.png', 1300, 160, 200, 'Website logo');
  R(s, 560, 160, 680, 44, 'F4EFE5', { tr: 84, shape: pres.ShapeType.roundRect });
  T(s, 'جستجوی محصول…', 580, 170, 640, 26, { size: 15, color: 'EFE7DA' });
  T(s, 'سبد   ·   حساب   ·   فروشگاه ما', 100, 172, 400, 26, { size: 15, color: C.cream, align: 'left' });
  T(s, 'آینه      پذیرایی      آشپزخانه      دکور      هدیه      جدید      حراج      درباره‌ی ما      عمده‌فروشی', 160, 236, 1280, 26, { size: 16, color: C.cream, align: 'center' });
  T(s, 'ساخته‌شده برای زندگی', 160, 350, 1280, 110, { font: FH, size: 76, bold: false, color: C.white, align: 'center' });
  T(s, 'CRAFTED FOR LIVING', 160, 522, 1280, 30, { lat: true, size: 20, cs: 8, color: C.white, align: 'center' });
  R(s, 690, 730, 220, 56, '0E0905', { shape: pres.ShapeType.roundRect });
  T(s, 'مشاهده‌ی مجموعه', 690, 746, 220, 26, { size: 18, color: C.cream, align: 'center' });
}

// 23 INSTAGRAM ----------------------------------------------------------
{
  const s = newSlide('F5EFE4');
  // phone
  R(s, 150, 36, 404, 828, '111111', { shape: pres.ShapeType.roundRect, name: 'Phone' });
  R(s, 162, 48, 380, 804, C.white, { shape: pres.ShapeType.roundRect, name: 'Screen' });
  R(s, 293, 59, 118, 34, '000000', { shape: pres.ShapeType.roundRect });
  T(s, '9:41', 190, 66, 80, 20, { lat: true, size: 15, bold: true, color: '111111' });
  T(s, 'mehrachoob', 178, 108, 220, 28, { lat: true, size: 19, bold: true, color: '111111' });
  R(s, 178, 150, 84, 84, C.walnut, { shape: pres.ShapeType.ellipse, line: 'C9A27A', lw: 2.5 });
  LOGO(s, 'ppt/mark-cream.png', 199, 170, 42);
  [['128', 'posts'], ['12.4K', 'followers'], ['86', 'following']].forEach((st, i) => {
    T(s, st[0], 286 + i * 86, 168, 86, 22, { lat: true, size: 17, bold: true, color: '111111', align: 'center' });
    T(s, st[1], 286 + i * 86, 192, 86, 20, { lat: true, size: 13, color: '111111', align: 'center' });
  });
  T(s, 'مهرآچوب | Mehrachoob', 178, 246, 348, 22, { size: 13.5, bold: true, color: '111111' });
  T(s, 'Home decor', 178, 268, 348, 18, { lat: true, size: 12.5, color: '737373', align: 'right' });
  T(s, 'آینه و اکسسوری چوبی برای خانه‌ی مدرن\nساخت دست، از چوب طبیعی گردو\nخرید تکی و عمده · ارسال به سراسر ایران', 178, 288, 348, 66, { size: 13.5, color: '111111', lh: 1.2 });
  T(s, 'mehrachoob.com', 178, 356, 348, 18, { lat: true, size: 13.5, bold: true, color: '00376B', align: 'right' });
  [['Follow', '0095F6', C.white], ['Message', 'EFEFEF', '111111'], ['Contact', 'EFEFEF', '111111']].forEach((b, i) => {
    R(s, 178 + i * 118, 386, 112, 32, b[1], { shape: pres.ShapeType.roundRect });
    T(s, b[0], 178 + i * 118, 393, 112, 20, { lat: true, size: 14, bold: true, color: b[2], align: 'center' });
  });
  L(s, 162, 428, 542, 428, 'EFEFEF', 0.75);
  L(s, 162, 434, 289, 434, '111111', 1.5);
  const gw = 116, gx0 = 162 + (380 - (3 * gw + 4)) / 2;
  const mirror = (x, y, w, fw) => {
    s.addShape(pres.ShapeType.flowChartDelay, { x: U(x + w / 2 - w * 0.78), y: U(y + w * 0.78 - w / 2), w: U(w * 1.55), h: U(w), rotate: 270, fill: { color: 'D4DCE0' }, line: { color: '8A5A35', width: fw }, objectName: 'mirror' });
  };
  const tiles = [
    [C.walnut, C.cream, 'کالکشن جدید', 'mark'], [C.cream, C.deep, 'گرمای چوب،\nدر خانه‌ی مدرن', 'grain'], [C.forest, C.cream, 'آینه‌ی طاقی', 'mirror'],
    [C.sage, '22301F', '۵\nنکته برای نگهداری', ''], [C.paper, C.walnut, '', 'bigmark'], [C.terra, C.white, '٪۲۰\nحراج زمستانه', ''],
    [C.forestDeep, C.cream, 'سفارش عمده', 'dots'], [C.cream, C.deep, '60 × 90 CM', 'mirror'], [C.deep, C.cream, 'ساخته‌شده\nبرای زندگی', ''],
  ];
  tiles.forEach((t, i) => {
    const x = gx0 + (2 - (i % 3)) * (gw + 2), y = 440 + Math.floor(i / 3) * (gw + 2);
    if (t[3] === 'grain') IMG(s, 'ppt/grain-soft.png', x, y, gw, gw, 0.5, 0.5, 'post'); else R(s, x, y, gw, gw, t[0], { name: 'post ' + (i + 1) });
    if (t[3] === 'mark') LOGO(s, 'ppt/mark-cream.png', x + gw / 2 - 13, y + 22, 26);
    if (t[3] === 'bigmark') LOGO(s, 'ppt/mark-walnut.png', x + gw / 2 - 26, y + 26, 52);
    if (t[3] === 'mirror') mirror(x + gw / 2 - 20, y + 14, 40, 2.5);
    if (t[3] === 'dots') DOTS(s, x + gw / 2, y + 30, 7, C.cream);
    if (t[2]) T(s, t[2], x + 6, t[3] ? y + 74 : y + 26, gw - 12, t[3] ? 34 : 70, { font: t[2].includes('CM') ? FE : FH, lat: t[2].includes('CM'), size: t[2].startsWith('۵') || t[2].startsWith('٪') ? 13 : 12, bold: true, color: t[1], align: 'center', lh: 1.2 });
  });
  R(s, 186, 794, 332, 44, C.white);
  L(s, 186, 794, 518, 794, 'EFEFEF', 0.75);
  // side
  EB(s, '23', 'Instagram', 620);
  T(s, 'اینستاگرام', 740, 130, 780, 80, { font: FH, size: 56, bold: true, color: C.deep });
  const pw = (780 - 36) / 3, ph = pw * 1.25, py = 250;
  const px = (i) => 1520 - (i + 1) * pw - i * 18;
  // product post
  R(s, px(0), py, pw, ph, C.cream, { name: 'Post: product' });
  s.addShape(pres.ShapeType.flowChartDelay, { x: U(px(0) + pw / 2 - 78), y: U(py + 44 + 78 - 50), w: U(156), h: U(100), rotate: 270, fill: { color: 'D4DCE0' }, line: { color: '8A5A35', width: 5 } });
  T(s, 'NEW', px(0), py + ph - 84, pw, 16, { lat: true, size: 10, cs: 4, color: C.terra, align: 'center' });
  T(s, 'آینه‌ی طاقی گردو', px(0), py + ph - 64, pw, 30, { font: FH, size: 19, bold: true, color: C.deep, align: 'center' });
  T(s, '۶۰ × ۹۰ سانتی‌متر', px(0), py + ph - 32, pw, 22, { size: 13, color: C.muted, align: 'center' });
  // tip carousel
  R(s, px(1), py, pw, ph, C.sage, { name: 'Post: tip' });
  T(s, '01 / 05', px(1) + 14, py + 14, pw - 28, 16, { lat: true, size: 11, cs: 2, color: '22301F', align: 'right' });
  T(s, 'آینه را دور از\nآفتاب مستقیم\nنصب کنید.', px(1) + 10, py + 90, pw - 20, 120, { font: FH, size: 21, bold: true, color: '22301F', align: 'center', lh: 1.35 });
  DOTS(s, px(1) + pw / 2, py + 236, 9, '3C4F33');
  // wholesale
  R(s, px(2), py, pw, ph, C.forest, { name: 'Post: wholesale' });
  LOGO(s, 'ppt/mark-cream.png', px(2) + pw / 2 - 19, py + 70, 38);
  T(s, 'سفارش عمده', px(2) + 10, py + 134, pw - 20, 34, { font: FH, size: 21, bold: true, color: C.cream, align: 'center' });
  T(s, 'برای کافه‌ها و فروشگاه‌ها', px(2) + 10, py + 172, pw - 20, 22, { size: 13, color: 'C9D2C4', align: 'center' });
  s.addShape(pres.ShapeType.rect, { x: U(px(2) + pw / 2 - 56), y: U(py + 210), w: U(112), h: U(30), fill: { type: 'none' }, line: { color: C.cream, width: 0.75 } });
  T(s, 'قیمت پلکانی', px(2) + pw / 2 - 56, py + 216, 112, 20, { size: 12, color: C.cream, align: 'center' });
  ['معرفی محصول', 'اسلاید آموزشی', 'عمده‌فروشی'].forEach((c, i) => T(s, c, px(i), py + ph + 10, pw, 22, { size: 14, color: C.muted }));
  // palette strip
  [C.cream, C.walnut, C.forest, C.sage, C.terra].forEach((c, i) => R(s, 1486 - i * 42, py + ph + 56, 34, 34, c, { line: C.line }));
  T(s, 'پالت پنج‌رنگ در فید؛ کاهگلی و گردویی غالب، سفالی فقط برای حراج.', 740, py + ph + 62, 520, 26, { size: 15, color: C.ink });
  L(s, 740, py + ph + 110, 1520, py + ph + 110, C.line, 0.5);
  T(s, 'ریتم فید: محصول، آموزش، برند، عمده؛ به‌نوبت. جنس، ابعاد و قیمت در کپشن.', 740, py + ph + 122, 780, 30, { size: 16, color: C.ink });
  FT(s, 23, false, 620, 900);
}

// 24 PACKAGING ----------------------------------------------------------
{
  const s = newSlide(C.paper);
  EB(s, '24', 'Packaging');
  H2(s, 'بسته‌بندی');
  const w1 = (1440 - 48) * 1.3 / 3.3, w2 = (1440 - 48) / 3.3;
  const x1 = 1520 - w1, x2 = x1 - 24 - w2, x3 = x2 - 24 - w2;
  R(s, x1, 250, w1, 430, 'B99467');
  R(s, x1 + 70, 250, 110, 430, C.walnut);
  [0, 1, 2].forEach((k) => LOGO(s, 'ppt/mark-cream.png', x1 + 103, 290 + k * 130, 44));
  LOGO(s, 'ppt/full-deep.png', x1 + w1 / 2 + 20, 340, 120, 'Ink stamp');
  R(s, x2, 250, w2, 430, C.cream);
  R(s, x2 + w2 / 2 - 115, 350, 230, 230, C.walnut, { shape: pres.ShapeType.ellipse });
  LOGO(s, 'ppt/mark-cream.png', x2 + w2 / 2 - 35, 420, 70);
  T(s, 'MEHRACHOOB · CRAFTED FOR LIVING', x2 + w2 / 2 - 110, 540, 220, 18, { lat: true, size: 9, cs: 2, color: C.cream, align: 'center' });
  R(s, x3, 250, w2, 430, C.forest);
  R(s, x3 + w2 / 2 - 150, 280, 300, 180, C.walnut);
  LOGO(s, 'ppt/full-cream.png', x3 + w2 / 2 - 32, 310, 64);
  R(s, x3 + w2 / 2 - 150, 476, 300, 180, C.paper);
  T(s, 'راهنمای نگهداری چوب', x3 + w2 / 2 - 130, 496, 260, 26, { size: 14, bold: true, color: C.walnut });
  T(s, 'دور از آفتاب مستقیم · هر شش ماه روغن', x3 + w2 / 2 - 130, 610, 260, 26, { size: 12, color: C.muted });
  [[x1, w1, 'جعبه و چسب', 'کرافت بی‌چاپ، مُهر جوهری نشانه و نام لاتین، چسب نواری گردویی.'], [x2, w2, 'برچسب گرد', 'قطر 50 mm؛ روی درز جعبه یا کاغذ کادو.'], [x3, w2, 'کارت داخل بسته', '85×55 mm، دورو؛ با راهنمای نگهداری.']].forEach((t) => {
    T(s, t[2], t[0], 700, t[1], 34, { font: FH, size: 22, bold: true, color: C.deep });
    T(s, t[3], t[0], 740, t[1], 60, { size: 16, color: C.ink });
  });
  FT(s, 24);
}

// 25 DO & DON'T ---------------------------------------------------------
{
  const s = newSlide(C.cream);
  EB(s, '25', "Do & Don't");
  H2(s, 'بایدها و نبایدها');
  const items = [['y', 'فایل اصلی، رنگ مجاز', 'ppt/full-walnut.png', {}], ['n', 'کشیدن', 'ppt/full-walnut.png', { stretch: true }], ['n', 'چرخاندن', 'ppt/full-walnut.png', { rot: -14 }], ['n', 'رنگ خارج از پالت', 'ppt/full-terra.png', {}], ['n', 'سایه و افکت', 'ppt/full-walnut.png', { shadow: true }], ['n', 'زمینه‌ی شلوغ', 'ppt/full-walnut.png', { busy: true }], ['n', 'بازنویسی با فونت', null, {}], ['n', 'دو رنگ کردن اجزا', 'ppt/mark-forest.png', { two: true }]];
  const cw = (1440 - 48) / 4, ch = (420 - 16) / 2;
  items.forEach((it, i) => {
    const col = i % 4, row = Math.floor(i / 4);
    const x = 1520 - (col + 1) * cw - col * 16, y = 250 + row * (ch + 16);
    R(s, x, y, cw, ch, it[3].busy ? '8FA07E' : (i === 0 ? C.cream : C.white), { line: C.line });
    const lw = 62, lh = 62 * 935 / 700;
    if (it[2]) {
      const o = { path: A(it[2]), x: U(x + cw / 2 - (it[3].stretch ? 46 : 31)), y: U(y + 20), w: U(it[3].stretch ? 93 : lw), h: U(it[3].two ? lw * 756 / 600 : lh), rotate: it[3].rot, altText: it[1] };
      if (it[3].shadow) o.shadow = { type: 'outer', color: '000000', blur: 4, offset: 5, angle: 45, opacity: 0.45 };
      s.addImage(o);
      if (it[3].two) LOGO(s, 'ppt/word-terra.png', x + cw / 2 - 40, y + 20 + lw * 756 / 600 + 4, 80);
    } else {
      T(s, 'مهرآچوب', x + 10, y + 50, cw - 20, 50, { font: 'Tahoma', size: 30, bold: true, color: C.walnut, align: 'center' });
    }
    R(s, x + cw - 34, y + ch - 32, 20, 20, it[0] === 'y' ? C.forest : C.terra, { shape: pres.ShapeType.ellipse });
    T(s, it[0] === 'y' ? '✓' : '✕', x + cw - 34, y + ch - 30, 20, 16, { lat: true, size: 12, color: C.white, align: 'center' });
    T(s, it[1], x + 14, y + ch - 32, cw - 56, 22, { size: 14, color: C.ink });
  });
  L(s, 80, 720, 1520, 720, C.walnut, 1.5);
  ['لوگو از فایل اصلی، با حریم 2x', 'رنگ‌ها فقط از پالت، با نسبت درست', 'عکس واقعی با رنگ واقعی چوب', 'قیمت‌ها با تأیید کارفرما'].forEach((c, i) => {
    const x = 1520 - (i + 1) * 342 - i * 24;
    R(s, x + 326, 744, 15, 15, C.cream, { line: C.walnut, lw: 1.2 });
    T(s, c, x, 738, 316, 50, { size: 16, color: C.ink });
  });
  FT(s, 25);
}

// 26 CLOSING ------------------------------------------------------------
{
  const s = newSlide(C.night);
  IMG(s, 'photos/closing.jpg', 0, 0, 1600, 900, 0.5, 0.45, 'Closing photo');
  R(s, 0, 0, 1600, 900, '1E0E05', { tr: 45, name: 'Dark overlay' });
  LOGO(s, 'ppt/full-cream.png', 705, 190, 190, 'Logo');
  DOTS(s, 800, 470, 12, 'D9C4A8');
  T(s, 'CRAFTED FOR LIVING', 400, 520, 800, 30, { lat: true, size: 22, cs: 10, color: C.cream, align: 'center' });
  T(s, 'BRAND BOOK', 80, 852, 600, 20, { lat: true, size: 12, cs: 3, color: 'D9CDBA' });
  T(s, 'v01 — 05/09', 920, 852, 600, 20, { lat: true, size: 12, cs: 3, color: 'D9CDBA', align: 'right' });
}

pres.writeFile({ fileName: path.join(__dirname, 'mehrachoob-brandbook-v01.pptx') }).then((f) => console.log('wrote', f));
