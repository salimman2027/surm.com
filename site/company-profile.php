<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

/* The web company profile. Sections and their text come from the admin page
   (tab "الملف التعريفي"); lines, fleet, certificates, clients and contact details
   come from "محتوى الموقع". "تحميل PDF" prints the page, so the PDF always matches it. */

$sections = array_values(array_filter(profile_page_get(), fn($s) => !empty($s['visible'])));
$c = content_get();
$F = fn(string $k, string $d = '') => trim((string)($c['fields'][$k] ?? '')) !== '' ? trim((string)$c['fields'][$k]) : (CONTENT_DEFAULTS[$k] ?? $d);
$pdf = profile_info();

function T(string $ar, string $en): string
{
    if ($en === '') $en = $ar;
    if ($ar === '') $ar = $en;
    return '<span class="ar">' . h($ar) . '</span><span class="en">' . h($en) . '</span>';
}

/** Paragraphs separated by blank lines; single line breaks kept. */
function paras(string $ar, string $en): string
{
    $split = fn($t) => array_values(array_filter(array_map('trim', preg_split('/\R\s*\R/u', $t)), 'strlen'));
    $out = '';
    foreach ([['ar', $split($ar ?: $en)], ['en', $split($en ?: $ar)]] as [$cls, $ps]) {
        foreach ($ps as $p) $out .= '<p class="' . $cls . '">' . nl2br(h($p)) . '</p>';
    }
    return $out;
}

function img_html(array $s): string
{
    if (empty($s['image']) || !is_file(media_dir('profile') . '/' . basename($s['image']))) return '';
    return '<figure class="pic"><img src="' . h(media_url('profile', $s['image'])) . '" alt="" loading="lazy"></figure>';
}

$lang = ($_GET['lang'] ?? '') === 'en' ? 'en' : 'ar';
header('Cache-Control: public, max-age=60');
?><!doctype html>
<html lang="<?= $lang ?>" dir="<?= $lang === 'ar' ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>الملف التعريفي · Company Profile — السديس للخرسانة الجاهزة</title>
<meta name="description" content="الملف التعريفي لشركة عبدالله عبدالعزيز السديس المحدودة للخرسانة الجاهزة في الرياض — Al Sudais ready-mix concrete company profile.">
<link rel="icon" href="assets/logo.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;600;700&family=IBM+Plex+Sans:wght@400;600&family=Noto+Kufi+Arabic:wght@800&family=Space+Grotesk:wght@700&display=swap">
<style>
:root{--bg:#fff;--ink:#16201A;--muted:#5A625C;--concrete:#F1F0EC;--line:#E2E2DC;--green:#078428;--orange:#F2A52A;--card:#fff}
*{box-sizing:border-box;min-width:0}
body{margin:0;background:var(--bg);color:var(--ink);font:16.5px/1.75 "IBM Plex Sans Arabic","IBM Plex Sans",system-ui,sans-serif;overflow-x:clip}
html[lang=en] body{font-family:"IBM Plex Sans","IBM Plex Sans Arabic",system-ui,sans-serif;line-height:1.6}
html[lang=ar] .en,html[lang=en] .ar{display:none!important}
h1,h2,h3{line-height:1.2;text-wrap:balance;margin:0}
h2{font:800 clamp(24px,4vw,34px)/1.25 "Noto Kufi Arabic","Space Grotesk",sans-serif}
html[lang=en] h2{font-family:"Space Grotesk","Noto Kufi Arabic",sans-serif}
.wrap{max-width:1100px;margin:0 auto;padding:0 max(5vw,18px)}
.band{padding:clamp(36px,6vw,72px) 0}.band.g{background:var(--concrete)}
.muted{color:var(--muted)}
.top{position:sticky;top:0;z-index:20;background:#16201A;color:#fff;border-top:4px solid var(--green)}
.top .wrap{display:flex;align-items:center;gap:10px;min-height:60px;flex-wrap:wrap}
.top img{height:36px;background:#fff;border-radius:6px;padding:3px 6px}
.top b{font-size:15px;flex:1}
.tb{background:transparent;color:#fff;border:1px solid #ffffff55;border-radius:20px;padding:6px 14px;font:inherit;font-size:14px;min-height:40px;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:6px}
.tb.pdf{background:var(--green);border-color:var(--green)}
.toc{display:flex;gap:6px;overflow-x:auto;padding:8px max(5vw,18px);background:#1f2a23;scrollbar-width:none}
.toc a{flex:none;color:#cfd8d1;text-decoration:none;font-size:13.5px;padding:4px 12px;border-radius:14px}
.toc a:hover{background:#ffffff18;color:#fff}
html{scroll-padding-top:120px}
.cover{background:linear-gradient(160deg,#16201A 0%,#0d3a1b 60%,var(--green) 130%);color:#fff;overflow:hidden}
.cover .wrap{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,1fr);gap:32px;align-items:center;padding-block:clamp(40px,7vw,90px) clamp(60px,8vw,100px)}
.cover small{color:var(--orange);font-weight:600;font-size:15px}
.cover h1{font:800 clamp(30px,5.2vw,50px)/1.2 "Noto Kufi Arabic","Space Grotesk",sans-serif;margin:10px 0 14px}
html[lang=en] .cover h1{font-family:"Space Grotesk",sans-serif}
.cover p{color:#d4ddd6;max-width:34em;margin:0 0 22px}
.chips{display:flex;flex-wrap:wrap;gap:8px}.chips span{border:1px solid #ffffff40;border-radius:20px;padding:4px 14px;font-size:14px;direction:ltr}
.cover svg{width:100%;height:auto;max-height:320px}
.cover .pic img{max-height:320px}
@media(max-width:700px){.cover .wrap{grid-template-columns:1fr}.cover svg{max-height:200px}}
.facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,150px),1fr));gap:1px;background:var(--line);border:1px solid var(--line);border-radius:14px;overflow:hidden;margin-top:-40px;position:relative}
.facts div{background:var(--card);padding:18px 16px}
.facts strong{display:block;font:700 clamp(24px,3.4vw,32px)/1.1 "Space Grotesk","IBM Plex Sans Arabic",sans-serif;color:var(--green)}
.facts span{font-size:14px;color:var(--muted)}
.chap{display:flex;align-items:center;gap:14px;margin-bottom:20px}
.chap i{font-style:normal;font:700 15px "Space Grotesk",sans-serif;color:var(--green);border:2px solid var(--green);border-radius:50%;width:40px;height:40px;display:grid;place-items:center;flex:none}
.intro{max-width:52em;margin:0 0 20px}
.txt{max-width:52em}.txt p{margin:0 0 14px}
.pic{margin:0 0 22px}.pic img{width:100%;max-height:420px;object-fit:cover;border-radius:12px;display:block}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:14px}
.card{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:20px;break-inside:avoid}
.card h3{font-size:18px;margin-bottom:6px}
.card p{margin:0;color:var(--muted);font-size:15.5px}
.card .n{display:inline-grid;place-items:center;width:34px;height:34px;border-radius:8px;background:var(--green);color:#fff;font:700 15px "Space Grotesk",sans-serif;margin-bottom:10px}
ul.tick{list-style:none;padding:0;margin:0;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:12px 28px}
ul.tick li{position:relative;padding-inline-start:30px;break-inside:avoid}
ul.tick li::before{content:"";position:absolute;inset-inline-start:0;top:.45em;width:16px;height:16px;border-radius:50%;background:var(--green);box-shadow:inset 0 0 0 4px var(--card)}
table{width:100%;border-collapse:collapse;background:var(--card);border:1px solid var(--line)}
th,td{padding:11px 16px;text-align:start;border-bottom:1px solid var(--line)}
th{background:#16201A;color:#fff;font-weight:600;font-size:14.5px}
td.num{font:700 19px "Space Grotesk",sans-serif;color:var(--green);white-space:nowrap;text-align:end}
td small{display:block;color:var(--muted);font-size:13.5px}
tr{break-inside:avoid}
.lines{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:14px}
.lines .card{display:flex;gap:14px;align-items:center}
.lines .ic{width:52px;height:52px;border-radius:12px;background:var(--concrete);display:grid;place-items:center;flex:none}
.iso b{display:block;font:700 20px "Space Grotesk",sans-serif;color:var(--green);direction:ltr;text-align:start}
.iso a{font-size:14px}
.logos{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:12px}
.logos div{background:#fff;border:1px solid var(--line);border-radius:10px;height:90px;display:grid;place-items:center;padding:12px}
.logos img{max-width:100%;max-height:64px;object-fit:contain}
.contact{background:#16201A;color:#fff}.contact h2{color:#fff}.contact .chap i{color:var(--orange);border-color:var(--orange)}
.contact .intro{color:#cfd8d1}
.cgrid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:14px}
.cgrid div{background:#ffffff0d;border:1px solid #ffffff1f;border-radius:12px;padding:16px;break-inside:avoid}
.cgrid small{display:block;color:var(--orange);font-size:13.5px}
.cgrid a{color:#fff}
.foot{text-align:center;color:#8f9a92;font-size:13.5px;padding:18px;background:#16201A}
.foot a{color:#cfd8d1}
@media(max-width:600px){th,td{padding:9px 12px}}
@media print{
  @page{size:A4;margin:12mm}
  *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
  body{font-size:12.5pt}
  .top,.toc,.noprint{display:none!important}
  .band{padding:22px 0}
  .wrap{max-width:none;padding:0 4mm}
  section{break-inside:auto}
  h2,.chap{break-after:avoid}
  .cover .wrap{padding-block:36px 60px}
  .pic img{max-height:240px}
}
@media (prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important}}
</style>
</head>
<body>
<header class="top">
  <div class="wrap">
    <a href="./"><img src="assets/logo.png" alt="Al Sudais"></a>
    <b><?= T('الملف التعريفي', 'Company Profile') ?></b>
    <button class="tb" id="lang" type="button"><?= $lang === 'ar' ? 'English' : 'العربية' ?></button>
    <button class="tb pdf" id="pdf" type="button"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg><?= T('تحميل PDF', 'Download PDF') ?></button>
  </div>
  <nav class="toc">
    <?php foreach ($sections as $s): if ($s['type'] === 'cover') continue; ?>
      <a href="#<?= h($s['id']) ?>"><?= T($s['title_ar'], $s['title_en']) ?></a>
    <?php endforeach; ?>
  </nav>
</header>

<?php
$n = 0;
$alt = false;
foreach ($sections as $s):
    $type = $s['type'];
    $items = array_values(array_filter((array)($s['items'] ?? []), fn($i) => trim(($i['ar'] ?? '') . ($i['en'] ?? '') . ($i['text_ar'] ?? '')) !== ''));

    if ($type === 'cover'): ?>
<section class="cover" id="<?= h($s['id']) ?>">
  <div class="wrap">
    <div>
      <small><?= T('الخرسانة الجاهزة · الرياض', 'Ready-mix concrete · Riyadh') ?></small>
      <h1><?= T($s['title_ar'], $s['title_en']) ?></h1>
      <?php if ($s['intro_ar'] . $s['intro_en'] !== ''): ?><p><?= T($s['intro_ar'], $s['intro_en']) ?></p><?php endif; ?>
      <div class="chips"><span>ISO 9001</span><span>ISO 14001</span><span>ISO 45001</span></div>
    </div>
    <?php if ($pic = img_html($s)): echo $pic; else: ?>
    <svg viewBox="0 0 420 300" aria-hidden="true">
      <rect x="0" y="250" width="420" height="50" fill="#0a2a14"/>
      <rect x="40" y="60" width="70" height="120" rx="6" fill="#d8d8d4"/><rect x="40" y="60" width="14" height="120" fill="#fff" opacity=".35"/>
      <path d="M40 180 L75 230 L110 180Z" fill="#b9bab4"/><rect x="68" y="230" width="14" height="20" fill="#8d8f88"/>
      <rect x="130" y="90" width="56" height="96" rx="6" fill="#c9cac4"/><path d="M130 186 L158 226 L186 186Z" fill="#a9aaa3"/><rect x="152" y="226" width="12" height="24" fill="#8d8f88"/>
      <rect x="200" y="40" width="20" height="210" fill="#5c6660"/><path d="M110 70 L200 52 L200 60 L110 78Z" fill="#7c867f"/>
      <rect x="24" y="120" width="190" height="10" fill="#078428"/>
      <g transform="translate(230 170)">
        <rect x="0" y="40" width="150" height="40" rx="6" fill="#F2A52A"/>
        <rect x="120" y="10" width="54" height="70" rx="8" fill="#fff"/><rect x="130" y="20" width="34" height="22" rx="3" fill="#16201A" opacity=".7"/>
        <ellipse cx="62" cy="30" rx="64" ry="36" fill="#e9e9e4" transform="rotate(-12 62 30)"/>
        <path d="M14 40 Q60 0 112 20" stroke="#078428" stroke-width="8" fill="none" opacity=".9"/>
        <circle cx="30" cy="84" r="14" fill="#16201A"/><circle cx="96" cy="84" r="14" fill="#16201A"/><circle cx="152" cy="84" r="14" fill="#16201A"/>
      </g>
    </svg>
    <?php endif; ?>
  </div>
</section>
<?php if ($items): ?>
<div class="wrap"><div class="facts">
  <?php foreach ($items as $it): ?><div><strong dir="ltr"><?= h($it['ar'] ?: $it['en']) ?></strong><span><?= T($it['text_ar'], $it['text_en']) ?></span></div><?php endforeach; ?>
</div></div>
<?php endif;
        continue;
    endif;

    $n++;
    $alt = !$alt;
    $cls = $type === 'contact' ? 'band contact' : ($alt ? 'band' : 'band g');
?>
<section class="<?= $cls ?>" id="<?= h($s['id']) ?>">
  <div class="wrap">
    <div class="chap"><i><?= sprintf('%02d', $n) ?></i><h2><?= T($s['title_ar'], $s['title_en']) ?></h2></div>
    <?= $type !== 'text' ? img_html($s) : '' ?>
    <?php if ($type === 'text'): ?>
      <?= img_html($s) ?>
      <div class="txt"><?= paras((string)$s['intro_ar'], (string)$s['intro_en']) ?></div>
    <?php else: ?>
      <?php if (trim($s['intro_ar'] . $s['intro_en']) !== ''): ?><p class="intro muted"><?= T($s['intro_ar'], $s['intro_en']) ?></p><?php endif; ?>
    <?php endif; ?>

    <?php if ($type === 'cards'): ?>
      <div class="cards">
        <?php foreach ($items as $i => $it): ?>
          <div class="card"><?php if (count($items) >= 3 && $s['id'] === 'services'): ?><span class="n"><?= $i + 1 ?></span><?php endif; ?><h3><?= T($it['ar'], $it['en']) ?></h3><?php if ($it['text_ar'] . $it['text_en'] !== ''): ?><p><?= T($it['text_ar'], $it['text_en']) ?></p><?php endif; ?></div>
        <?php endforeach; ?>
      </div>

    <?php elseif ($type === 'list'): ?>
      <ul class="tick">
        <?php foreach ($items as $it): ?>
          <li><?php if ($it['ar'] . $it['en'] !== ''): ?><b><?= T($it['ar'], $it['en']) ?>:</b> <?php endif; ?><?= T($it['text_ar'], $it['text_en']) ?></li>
        <?php endforeach; ?>
      </ul>

    <?php elseif ($type === 'lines'): ?>
      <div class="lines">
        <?php foreach ($c['lines'] as $l): if (trim((string)($l['ar'] ?? '')) === '') continue; ?>
          <div class="card"><span class="ic"><svg width="30" height="30" viewBox="0 0 30 30" aria-hidden="true"><rect x="4" y="4" width="9" height="16" rx="2" fill="#078428"/><rect x="16" y="8" width="9" height="12" rx="2" fill="#8d8f88"/><rect x="2" y="22" width="26" height="4" rx="1" fill="#16201A"/></svg></span>
            <div><h3><?= T('خط ' . $l['ar'], ($l['en'] ?: $l['ar']) . ' line') ?></h3>
              <p class="muted" style="margin:0;font-size:15px">
                <?php if (!empty($l['plants'])): ?><?= T($l['plants'] . ' محطات خلط', $l['plants'] . ' batching plants') ?> · <?php endif; ?>
                <?php if (!empty($l['capacity'])): ?><span dir="ltr"><?= h($l['capacity']) ?> m³/h</span> · <?php endif; ?>
                <?php if (!empty($l['lab'])): ?><?= T('مختبر جودة ✓', 'QA/QC lab ✓') ?><?php endif; ?>
              </p></div></div>
        <?php endforeach; ?>
      </div>

    <?php elseif ($type === 'fleet'): ?>
      <table>
        <thead><tr><th><?= T('البند', 'Item') ?></th><th style="text-align:end"><?= T('العدد', 'Qty') ?></th></tr></thead>
        <tbody>
        <?php foreach ($c['fleet'] as $f): if (trim((string)($f['ar'] ?? '')) === '') continue; ?>
          <tr><td><?= T($f['ar'], $f['en'] ?? '') ?><?php if (($f['note_ar'] ?? '') . ($f['note_en'] ?? '') !== ''): ?><small><?= T($f['note_ar'] ?? '', $f['note_en'] ?? '') ?></small><?php endif; ?></td><td class="num"><?= h($f['count'] ?? '') ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>

    <?php elseif ($type === 'iso'): ?>
      <div class="cards iso">
        <?php foreach ($c['certificates'] as $ct):
            $url = (!empty($ct['file']) && is_file(media_dir('certs') . '/' . basename($ct['file']))) ? media_url('certs', $ct['file']) : ''; ?>
          <div class="card"><b><?= h($ct['title']) ?></b><p><?= T($ct['desc_ar'] ?? '', $ct['desc_en'] ?? '') ?></p>
            <?php if ($url): ?><a class="noprint" href="<?= h($url) ?>" target="_blank" rel="noopener"><?= T('عرض الشهادة', 'View certificate') ?></a><?php endif; ?></div>
        <?php endforeach; ?>
      </div>

    <?php elseif ($type === 'clients'):
        $logos = array_filter($c['clients'], fn($cl) => !empty($cl['file']) && is_file(media_dir('clients') . '/' . basename($cl['file']))); ?>
      <?php if ($logos): ?>
      <div class="logos">
        <?php foreach ($logos as $cl): ?><div><img src="<?= h(media_url('clients', $cl['file'])) ?>" alt="<?= h($cl['name'] ?? '') ?>"></div><?php endforeach; ?>
      </div>
      <?php else: ?>
      <p class="muted"><?= T('يسعدنا خدمة كبرى شركات الإنشاءات والمقاولات في الرياض.', 'We proudly supply leading construction and contracting companies in Riyadh.') ?></p>
      <?php endif; ?>

    <?php elseif ($type === 'contact'):
        $phone = $F('phone'); $email = $F('email'); $cr = $F('cr'); ?>
      <div class="cgrid">
        <div><small><?= T('المقر الرئيسي', 'Head office') ?></small><span dir="ltr">3917 Riyadh 13581 – 7335</span></div>
        <div><small><?= T('محطة المشاعل', 'Almashael plant') ?></small><?= T($F('plant1_ar'), $F('plant1_en')) ?></div>
        <div><small><?= T('محطة الخير', 'Alkhair plant') ?></small><?= T($F('plant2_ar'), $F('plant2_en')) ?></div>
        <?php if ($phone): ?><div><small><?= T('الهاتف', 'Phone') ?></small><a href="tel:<?= h(preg_replace('/[^0-9+]/', '', $phone)) ?>" dir="ltr"><?= h($phone) ?></a></div><?php endif; ?>
        <?php if ($email): ?><div><small><?= T('البريد الإلكتروني', 'Email') ?></small><a href="mailto:<?= h($email) ?>" dir="ltr"><?= h($email) ?></a></div><?php endif; ?>
        <div><small><?= T('الموقع الإلكتروني', 'Website') ?></small><a href="./" dir="ltr">surmx.co</a></div>
        <?php if ($cr): ?><div><small><?= T('السجل التجاري', 'C.R. No.') ?></small><span dir="ltr"><?= h($cr) ?></span></div><?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php endforeach; ?>

<div class="foot">© <?= date('Y') ?> <?= T('شركة عبدالله عبدالعزيز السديس المحدودة', 'Abdullah Abdulaziz Al Sudais Co. Ltd.') ?> · Powered by <a href="https://nqs.sa">nqs.sa</a>
  <?php if ($pdf): ?><span class="noprint"> · <a href="profile.php" target="_blank" rel="noopener"><?= T('النسخة المطبوعة الأصلية (PDF)', 'Original printed version (PDF)') ?></a></span><?php endif; ?>
</div>

<script>
{
  const root = document.documentElement;
  const btn = document.getElementById('lang');
  function setLang(l) {
    root.lang = l;
    root.dir = l === 'ar' ? 'rtl' : 'ltr';
    btn.textContent = l === 'ar' ? 'English' : 'العربية';
    try { localStorage.setItem('lang', l); } catch (e) {}
  }
  btn.addEventListener('click', () => setLang(root.lang === 'ar' ? 'en' : 'ar'));
  let saved = null;
  try { saved = localStorage.getItem('lang'); } catch (e) {}
  if (!new URLSearchParams(location.search).get('lang') && (saved === 'en' || saved === 'ar')) setLang(saved);

  document.getElementById('pdf').addEventListener('click', () => {
    const old = document.title;
    document.title = root.lang === 'ar' ? 'الملف التعريفي - السديس للخرسانة' : 'Al-Sudais-Company-Profile';
    window.print();
    setTimeout(() => { document.title = old; }, 1000);
  });
}
</script>
</body>
</html>
