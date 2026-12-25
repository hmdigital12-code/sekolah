<?php
require_once __DIR__ . '/includes/db.php';
$db = spendabenDb();
require_once __DIR__ . '/includes/staff_repository.php';
$escape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$staffMembers = spendabenStaffRows($db);
$teachers = [];
$supportStaff = [];
foreach ($staffMembers as $staff) {
    if ($staff['category'] === 'guru') {
        $teachers[] = $staff;
    } else {
        $supportStaff[] = $staff;
    }
}

$heroConfigFile = __DIR__ . '/hero_config.json';
$logoConfigFile = __DIR__ . '/logo_config.json';
$defaultHeroImage = 'assets/source-school/hero-sekolah.jpg';
$heroImages = [];
$siteLogoPath = '';
$logoConfig = is_readable($logoConfigFile) ? json_decode(file_get_contents($logoConfigFile), true) : [];
$configuredLogo = is_array($logoConfig) ? ($logoConfig['image'] ?? '') : '';
if (is_string($configuredLogo)
    && preg_match('~^uploads/logo/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png|webp)$~i', $configuredLogo)
    && is_file(__DIR__ . '/' . $configuredLogo)) {
    $siteLogoPath = $configuredLogo;
}
$heroRows = $db->query('SELECT image_path FROM hero_banners WHERE is_active = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
if (is_readable($heroConfigFile)) {
    $heroConfig = json_decode(file_get_contents($heroConfigFile), true);
    $legacyImages = is_array($heroConfig['images'] ?? null)
        ? $heroConfig['images']
        : (!empty($heroConfig['image']) ? [$heroConfig['image']] : []);
} else {
    $legacyImages = [];
}
$configuredImages = $heroRows ?: $legacyImages;
foreach ($configuredImages as $imagePath) {
    if (is_string($imagePath)
        && preg_match('~^uploads/hero/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png|webp)$~i', $imagePath)
        && is_file(__DIR__ . '/' . $imagePath)) {
        $heroImages[] = $imagePath;
    }
}
if (!$heroImages) {
    $heroImages[] = $defaultHeroImage;
}

$programs = $db->query(
    'SELECT title, description, icon FROM school_programs WHERE is_published = 1 ORDER BY sort_order, id'
)->fetchAll();
$programIcons = [
    'academic' => '✧',
    'activity' => '◉',
    'heart' => '♡',
    'technology' => '⌘',
    'leaf' => '♧',
    'star' => '◎'
];
foreach ($programs as &$program) {
    $iconKey = $program['icon'] ?? '';
    $program['icon'] = $programIcons[$iconKey] ?? (preg_match('/^\?+$/', $iconKey) || $iconKey === '' ? '✧' : $iconKey);
}
unset($program);
$newsItems = $db->query(
    "SELECT title, slug, category, excerpt, content, image_path, published_at
     FROM school_news
     WHERE status = 'published' AND (published_at IS NULL OR published_at <= NOW())
     ORDER BY COALESCE(published_at, created_at) DESC, id DESC
     LIMIT 6"
)->fetchAll();
$events = $db->query(
    "SELECT title, description, location, starts_at, ends_at
     FROM school_events
     WHERE status = 'scheduled' AND starts_at >= CURDATE()
     ORDER BY starts_at
     LIMIT 200"
)->fetchAll();
$calendarEventsJson = json_encode(
    $events,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
if ($calendarEventsJson === false) {
    throw new RuntimeException('Data agenda tidak dapat disiapkan untuk kalender.');
}
$statistics = $db->query(
     'SELECT label, amount, unit FROM school_statistics WHERE is_published = 1 ORDER BY sort_order, id'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#102b50">
<title>SMP Negeri 2 Kesamben | PRIMA</title>
<script>if(localStorage.getItem("spendaben-theme")==="dark")document.documentElement.dataset.theme="dark";</script>
<style>
:root{--navy:#102b50;--blue:#1d5b91;--cyan:#8bd8e8;--ink:#18304b;--muted:#63758a;--glass:rgba(255,255,255,.16);--line:rgba(255,255,255,.34)}
*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--ink);background:#eef5fa}a{text-decoration:none;color:inherit}.wrap{width:min(1160px,calc(100% - 40px));margin:auto}
.hero{min-height:760px;position:relative;overflow:hidden;color:#fff;background:#102b50}.hero-slides{position:absolute;inset:0;z-index:0}.hero-slide{position:absolute;inset:0;background-position:center;background-size:cover;background-repeat:no-repeat;opacity:0;transition:opacity 1.4s ease}.hero-slide.active{opacity:1}.hero-shade{position:absolute;inset:0;z-index:1;background:linear-gradient(120deg,rgba(8,30,58,.92),rgba(17,76,119,.74));pointer-events:none}
.hero:before,.hero:after{content:"";position:absolute;z-index:2;border-radius:50%;filter:blur(2px);pointer-events:none}.hero:before{width:420px;height:420px;background:rgba(106,205,231,.22);top:-140px;right:5%}.hero:after{width:360px;height:360px;background:rgba(255,255,255,.12);bottom:-180px;left:-100px}
nav{height:86px;display:flex;align-items:center;justify-content:space-between;position:relative;z-index:20}.brand{display:flex;align-items:center;gap:12px;font-weight:800;letter-spacing:.2px}.crest{width:48px;height:48px;border:1px solid #ffffff80;border-radius:15px;display:grid;place-items:center;background:#ffffff20;backdrop-filter:blur(14px);font-size:23px}.crest-logo{object-fit:contain;padding:4px}.brand small{display:block;font-size:10px;letter-spacing:2px;font-weight:600;opacity:.75;margin-top:3px}.links{display:flex;align-items:center;gap:22px;font-size:13px;color:#ffffffd9}.links>a,.dropdown>a{padding:10px 0}.links a:hover{color:#9eeaff}.dropdown{position:relative}.dropdown>a{display:flex;align-items:center;gap:6px}.dropdown-menu{position:absolute;top:38px;left:-18px;width:190px;padding:8px;border:1px solid #ffffff50;border-radius:15px;background:rgba(16,43,80,.72);backdrop-filter:blur(18px);box-shadow:0 16px 40px #071c3540;opacity:0;visibility:hidden;transform:translateY(8px);transition:.2s}.dropdown:hover .dropdown-menu,.dropdown:focus-within .dropdown-menu{opacity:1;visibility:visible;transform:translateY(0)}.dropdown-menu a{display:block;padding:10px 12px;border-radius:9px}.dropdown-menu a:hover{background:#ffffff18}.nav-cta,.btn{border:1px solid #ffffff70;background:#ffffff20;color:white;padding:12px 18px;border-radius:13px;backdrop-filter:blur(14px);font-weight:700;font-size:13px;display:inline-block}.nav-cta:hover,.btn:hover{background:#ffffff35}.theme-toggle{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:40px;padding:9px 13px;border:1px solid #ffffff70;border-radius:13px;background:#ffffff20;color:#fff;backdrop-filter:blur(14px);font:inherit;font-size:12px;font-weight:800;cursor:pointer;white-space:nowrap}.theme-toggle:hover{background:#ffffff35}.theme-icon{font-size:16px;line-height:1}.menu-toggle{display:none;width:44px;height:44px;border:1px solid #ffffff70;border-radius:13px;background:#ffffff20;color:white;font-size:20px;cursor:pointer;backdrop-filter:blur(14px)}
.hero-content{position:relative;z-index:3;padding:105px 0 150px;max-width:720px}.eyebrow{display:inline-flex;align-items:center;gap:9px;padding:8px 13px;border:1px solid #ffffff50;background:#ffffff18;border-radius:99px;backdrop-filter:blur(12px);font-size:11px;letter-spacing:1.8px;text-transform:uppercase;color:#d8f6ff}.dot{width:7px;height:7px;background:#8de2ed;border-radius:50%;box-shadow:0 0 12px #8de2ed}h1{font-size:clamp(42px,6vw,76px);line-height:1.05;letter-spacing:-2.8px;margin:24px 0 18px}.hero-content p{max-width:570px;color:#e0edf7;font-size:16px;line-height:1.8;margin:0 0 30px}.actions{display:flex;gap:12px;flex-wrap:wrap}.btn.primary{background:#fff;color:#173b60;border-color:#fff}.hero-note{margin-top:54px;display:flex;align-items:center;gap:12px;color:#d6e7f2;font-size:12px}.avatars{display:flex}.avatars span{width:28px;height:28px;border-radius:50%;border:2px solid #315b7c;background:linear-gradient(135deg,#e5f7ff,#9cc9df);margin-left:-7px}.avatars span:first-child{margin-left:0}
.float-card{position:absolute;z-index:2;right:max(5%,calc((100% - 1160px)/2));bottom:90px;width:270px;padding:22px;border:1px solid var(--line);border-radius:22px;background:rgba(255,255,255,.16);backdrop-filter:blur(20px);box-shadow:0 20px 60px #071c3540}.float-card strong{font-size:14px}.float-card p{font-size:12px;line-height:1.6;color:#e1eff8;margin:8px 0 0}
main{position:relative}.stats{margin-top:-52px;position:relative;z-index:3}.stats-grid{display:grid;grid-template-columns:repeat(3,1fr);background:rgba(255,255,255,.82);border:1px solid white;box-shadow:0 20px 60px #163c5b18;border-radius:22px;backdrop-filter:blur(18px);padding:25px 12px}.stat{text-align:center;border-right:1px solid #dce7ef}.stat:last-child{border:0}.stat b{font-size:36px;color:#174d7a}.stat span{display:block;color:var(--muted);font-size:11px;margin-top:5px}
.quick-menu{margin:20px 0 0;padding:18px;display:grid;grid-template-columns:repeat(6,1fr);gap:10px;border:1px solid #ffffffd9;border-radius:20px;background:rgba(255,255,255,.72);box-shadow:0 16px 45px #163c5b12;backdrop-filter:blur(18px)}.quick-item{min-height:92px;padding:14px 10px;border:1px solid #dfeaf1;border-radius:15px;background:rgba(255,255,255,.58);display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;transition:.2s}.quick-item:hover{transform:translateY(-4px);border-color:#b9d7e5;background:rgba(255,255,255,.9);box-shadow:0 10px 24px #173c5a12}.quick-item span{width:34px;height:34px;margin-bottom:8px;border-radius:11px;background:#e4f3fa;display:grid;place-items:center;color:#1e6b91;font-size:15px}.quick-item b{font-size:11px;color:#234c68}
section{padding:100px 0}.section-head{text-align:center;max-width:650px;margin:0 auto 42px}.kicker{font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#3985a8;font-weight:800}.section-head h2{font-size:clamp(30px,4vw,43px);letter-spacing:-1.4px;margin:12px 0;color:#153655}.section-head p{color:var(--muted);line-height:1.7;font-size:14px}
.about-grid{display:grid;grid-template-columns:1fr 1fr;gap:54px;align-items:center}.photo-stack{position:relative;min-height:430px}.photo-main{position:absolute;inset:0 45px 35px 0;border-radius:28px;background:url('assets/source-school/tentang-sekolah.jpg') center/cover;box-shadow:0 24px 55px #173c5a25}.photo-glass{position:absolute;right:0;bottom:0;width:210px;padding:20px;border-radius:20px;background:rgba(255,255,255,.78);border:1px solid white;backdrop-filter:blur(16px);box-shadow:0 15px 35px #173c5a20}.photo-glass b{font-size:14px}.photo-glass p{font-size:12px;color:var(--muted);line-height:1.5}.about-copy h2{font-size:38px;letter-spacing:-1.3px;line-height:1.15;margin:12px 0 18px}.about-copy>p{font-size:14px;line-height:1.85;color:var(--muted)}.values{display:grid;grid-template-columns:1fr 1fr;gap:13px;margin-top:25px}.value{padding:15px;border-radius:15px;background:white;border:1px solid #e0ebf2}.value b{display:block;font-size:13px;color:#1a527c}.value span{font-size:11px;color:var(--muted)}
.programs{background:linear-gradient(180deg,#eaf3f8,#f5f9fc)}.cards{display:grid;grid-template-columns:repeat(3,1fr);gap:18px}.card{padding:26px;border-radius:22px;background:rgba(255,255,255,.72);border:1px solid #fff;box-shadow:0 12px 35px #183d5a0c;transition:.25s}.card:hover{transform:translateY(-5px);box-shadow:0 20px 45px #183d5a18}.icon{width:46px;height:46px;display:grid;place-items:center;border-radius:15px;background:#e4f3fa;color:#1e6b91;font-size:21px}.card h3{font-size:17px;margin:19px 0 8px}.card p{font-size:12px;line-height:1.7;color:var(--muted);margin:0}
.cards.staff-cards{display:flex;gap:18px;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;scroll-behavior:smooth;padding:2px 2px 10px}.staff-cards::-webkit-scrollbar{display:none}.staff-card{flex:0 0 calc((100% - 72px)/5);min-width:0;scroll-snap-align:start;padding:0;overflow:hidden;text-align:center}.staff-card img{display:block;width:100%;height:230px;object-fit:cover;object-position:top;background:#e4f3fa}.staff-card .card-body{padding:17px 15px 20px}.staff-card small{display:block;min-height:28px;color:#3985a8;font-size:10px;font-weight:800;letter-spacing:.7px;line-height:1.4}.staff-card h3{min-height:42px;font-size:15px;line-height:1.4;margin:9px 0}.staff-card p{font-size:11px;line-height:1.4}.staff-group+.staff-group{margin-top:42px}.staff-group-heading{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:16px}.staff-group-heading h3{font-size:20px;color:#153655;margin:0}.staff-carousel-controls{display:flex;gap:8px}.staff-carousel-controls button{width:40px;height:40px;border:1px solid #d5e4ed;border-radius:12px;background:#fff;color:#1d5b91;font-size:20px;cursor:pointer}.staff-carousel-controls button:hover:not(:disabled){background:#e8f4fa}.staff-carousel-controls button:disabled{opacity:.4;cursor:default}
.calendar-layout{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(280px,.7fr);gap:18px;align-items:start}.calendar-panel,.calendar-details{padding:24px;border:1px solid #e0ebf2;border-radius:22px;background:#fff;box-shadow:0 12px 35px #183d5a0c}.calendar-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:20px}.calendar-toolbar h3{margin:0;color:#153655;text-transform:capitalize;font-size:20px}.calendar-toolbar button{width:40px;height:40px;border:1px solid #d5e4ed;border-radius:12px;background:#f4f9fc;color:#1d5b91;font-size:20px;cursor:pointer}.calendar-toolbar button:hover{background:#e5f2f8}.calendar-weekdays,.calendar-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:7px}.calendar-weekdays{margin-bottom:7px;text-align:center;color:#718397;font-size:11px;font-weight:800}.calendar-day,.calendar-spacer{min-width:0;aspect-ratio:1}.calendar-day{position:relative;border:1px solid transparent;border-radius:12px;background:#f5f9fc;color:#214665;font:inherit;font-size:13px;cursor:pointer}.calendar-day:hover{border-color:#b9d7e5;background:#e8f4fa}.calendar-day.today{border-color:#3985a8}.calendar-day.selected{background:#1d5b91;color:#fff}.calendar-day.has-events:after{content:"";position:absolute;bottom:6px;left:50%;width:5px;height:5px;border-radius:50%;background:#36a1bd;transform:translateX(-50%)}.calendar-day.selected.has-events:after{background:#fff}.calendar-legend{display:flex;align-items:center;gap:8px;margin:12px 0 0;color:var(--muted);font-size:11px}.calendar-legend i{width:7px;height:7px;border-radius:50%;background:#36a1bd}.calendar-details summary{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:0 0 16px;color:#153655;font-size:18px;font-weight:800;cursor:pointer;list-style:none}.calendar-details summary::-webkit-details-marker{display:none}.calendar-details summary:after{content:"⌄";color:#3985a8;transition:transform .2s}.calendar-details[open] summary:after{transform:rotate(180deg)}.calendar-details:not([open]) summary{margin-bottom:0}.calendar-activity{padding:15px 0;border-top:1px solid #e5edf2}.calendar-activity:first-child{padding-top:0;border-top:0}.calendar-activity time{display:block;color:#3985a8;font-size:11px;font-weight:800}.calendar-activity h4{margin:7px 0;color:#1b496a;font-size:15px}.calendar-activity p{margin:0;color:var(--muted);font-size:12px;line-height:1.65;white-space:pre-line}.calendar-location{margin-top:8px!important;color:#3985a8!important;font-weight:700}.calendar-empty{margin:0;color:var(--muted);font-size:13px;line-height:1.7}
.quote{padding:76px 0;background:linear-gradient(120deg,#123456,#1b6388);color:white;text-align:center;position:relative;overflow:hidden}.quote:before{content:"";position:absolute;width:360px;height:360px;border-radius:50%;background:#8bd8e822;filter:blur(5px);top:-230px;left:10%}.quote blockquote{position:relative;max-width:780px;margin:auto;font-size:clamp(23px,3.4vw,36px);font-weight:700;line-height:1.35;letter-spacing:-.8px}.quote p{font-size:11px;letter-spacing:2px;color:#c9e8f4;margin-top:22px}
.news-grid{display:grid;grid-template-columns:1.2fr 1fr 1fr;gap:18px}.news{background:white;border:1px solid #e4edf3;border-radius:20px;overflow:hidden;box-shadow:0 10px 30px #173c5a0b}.news-img{height:180px;background:linear-gradient(135deg,#b9dbe8,#467e9d);background-position:center;background-size:cover;display:grid;place-items:center;color:#fff;font-size:34px}.news:nth-child(2) .news-img{background:linear-gradient(135deg,#d5e6d9,#6c9b83)}.news:nth-child(3) .news-img{background:linear-gradient(135deg,#e7d8c1,#ad8053)}.news-body{padding:20px}.news-body small{color:#3d87a5;font-weight:800;font-size:10px;letter-spacing:1px}.news-body h3{font-size:16px;line-height:1.4;margin:9px 0}.news-body p{font-size:12px;line-height:1.6;color:var(--muted)}.news-link{display:inline-block;margin-top:12px;color:#1d5b91;font-size:12px;font-weight:800}.gallery-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}.gallery-photo{display:block;overflow:hidden;border:1px solid white;border-radius:18px;background:rgba(255,255,255,.55);box-shadow:0 12px 30px #173c5a14}.gallery-photo img{width:100%;aspect-ratio:16/9;object-fit:cover;display:block;transition:transform .35s}.gallery-photo:hover img{transform:scale(1.05)}
.contact{background:#eaf3f8}.contact-panel{padding:42px;border-radius:28px;color:white;background:linear-gradient(120deg,#123456,#246f91);display:flex;justify-content:space-between;align-items:center;gap:25px;box-shadow:0 20px 50px #173c5a20}.contact-panel h2{font-size:30px;margin:0 0 10px}.contact-panel p{font-size:13px;color:#d6eaf4;margin:0;line-height:1.6}.contact-panel .btn{background:white;color:#16466b;border-color:white;white-space:nowrap}
footer{background:#0c2440;color:#d9e8f2;padding:42px 0 25px}.footer-top{display:flex;justify-content:space-between;gap:30px;align-items:flex-start}.footer-brand{font-weight:800}.footer-brand p{font-weight:400;font-size:12px;color:#9db6c8;line-height:1.7;max-width:330px}.footer-links{display:flex;gap:20px;flex-wrap:wrap;font-size:12px;color:#c1d4e1}.copyright{border-top:1px solid #ffffff20;margin-top:30px;padding-top:20px;color:#8ea8bb;font-size:10px}
html[data-theme="dark"]{color-scheme:dark;--ink:#e5edf5;--muted:#a8b5c5;--glass:rgba(25,39,57,.8);--line:rgba(175,198,219,.2)}
html[data-theme="dark"] body{background:#101827;color:var(--ink)}
html[data-theme="dark"] #tentang,html[data-theme="dark"] #guru,html[data-theme="dark"] #agenda,html[data-theme="dark"] #berita,html[data-theme="dark"] #galeri{background:#121d2c}
html[data-theme="dark"] .programs,html[data-theme="dark"] .contact{background:linear-gradient(180deg,#17263a,#111b2a)}
html[data-theme="dark"] .stats-grid,html[data-theme="dark"] .quick-menu,html[data-theme="dark"] .quick-item,html[data-theme="dark"] .value,html[data-theme="dark"] .photo-glass,html[data-theme="dark"] .card,html[data-theme="dark"] .news,html[data-theme="dark"] .gallery-photo{background:#1b293b;border-color:#304157}
html[data-theme="dark"] .stats-grid{box-shadow:0 20px 60px #0005}
html[data-theme="dark"] .stat{border-color:#304157}
html[data-theme="dark"] .stat b,html[data-theme="dark"] .quick-item b,html[data-theme="dark"] .value b,html[data-theme="dark"] .card h3,html[data-theme="dark"] .news-body h3,html[data-theme="dark"] .about-copy h2,html[data-theme="dark"] .section-head h2{color:#e6edf6}
html[data-theme="dark"] .stat span,html[data-theme="dark"] .value span,html[data-theme="dark"] .card p,html[data-theme="dark"] .news-body p,html[data-theme="dark"] .photo-glass p,html[data-theme="dark"] .section-head p,html[data-theme="dark"] .about-copy>p{color:#aab8c9}
html[data-theme="dark"] .quick-item span,html[data-theme="dark"] .icon{background:#263e54;color:#91d8eb}
html[data-theme="dark"] .staff-card small{color:#83d6ea}
html[data-theme="dark"] .photo-glass{box-shadow:0 15px 35px #0005}
html[data-theme="dark"] .news{box-shadow:0 10px 30px #0003}
html[data-theme="dark"] .news-link,html[data-theme="dark"] .news-body small,html[data-theme="dark"] .kicker{color:#83d6ea}
html[data-theme="dark"] .staff-group-heading h3{color:#e6edf6}
html[data-theme="dark"] .staff-carousel-controls button{background:#1b293b;border-color:#304157;color:#91d8eb}
html[data-theme="dark"] .calendar-panel,html[data-theme="dark"] .calendar-details{background:#1b293b;border-color:#304157}
html[data-theme="dark"] .calendar-toolbar h3,html[data-theme="dark"] .calendar-details summary,html[data-theme="dark"] .calendar-activity h4{color:#e6edf6}
html[data-theme="dark"] .calendar-toolbar button,html[data-theme="dark"] .calendar-day{background:#202f43;color:#dce7f1;border-color:#304157}
html[data-theme="dark"] .calendar-day:hover,html[data-theme="dark"] .calendar-toolbar button:hover{background:#263e54}
html[data-theme="dark"] .calendar-day.selected{background:#1d5b91;color:#fff}
html[data-theme="dark"] .calendar-activity{border-color:#304157}
html[data-theme="dark"] .calendar-activity p,html[data-theme="dark"] .calendar-empty{color:#aab8c9}
@media(max-width:800px){.menu-toggle{display:grid;place-items:center}.nav-cta{display:none}.links{display:none;position:absolute;top:76px;left:0;right:0;padding:12px;border:1px solid #ffffff50;border-radius:18px;background:rgba(16,43,80,.88);backdrop-filter:blur(20px);box-shadow:0 18px 40px #071c3540;flex-direction:column;align-items:stretch;gap:2px}.links.active{display:flex}.links>a,.dropdown>a{display:block;padding:11px 12px}.dropdown-menu{position:static;width:auto;margin:2px 6px 6px;opacity:1;visibility:visible;transform:none;display:none;background:rgba(255,255,255,.09);box-shadow:none}.dropdown.open .dropdown-menu{display:block}.hero{min-height:720px}.hero-content{padding-top:90px}.float-card{display:none}.stats-grid{grid-template-columns:1fr 1fr;gap:20px}.stat:nth-child(2){border:0}.quick-menu{grid-template-columns:repeat(3,1fr)}.about-grid{grid-template-columns:1fr;gap:35px}.photo-stack{min-height:330px}.cards{grid-template-columns:1fr 1fr}.news-grid{grid-template-columns:1fr 1fr}.gallery-grid{grid-template-columns:repeat(2,1fr)}.news:first-child{grid-column:span 2}.contact-panel{align-items:flex-start;flex-direction:column}.footer-top{flex-direction:column}.staff-card{flex-basis:calc((100% - 36px)/3)}}
@media(max-width:520px){.wrap{width:min(100% - 30px,1160px)}nav{height:74px}.brand{font-size:12px}.crest{width:42px;height:42px}h1{letter-spacing:-1.8px}.hero-content{padding:90px 0 130px}.hero-content p{font-size:14px}.stats-grid{padding:22px 8px}.stat b{font-size:30px}.quick-menu{grid-template-columns:repeat(2,1fr);padding:12px}.quick-item{min-height:86px}section{padding:75px 0}.cards,.news-grid,.gallery-grid{grid-template-columns:1fr}.cards.staff-cards{gap:10px}.staff-card{flex-basis:calc((100% - 10px)/2)}.staff-card img{height:170px}.staff-card .card-body{padding:14px 10px 16px}.staff-card h3{font-size:13px}.staff-card small{font-size:9px}.staff-group-heading h3{font-size:17px}.news:first-child{grid-column:auto}.photo-stack{min-height:290px}.about-copy h2{font-size:32px}.values{gap:9px}.value{padding:12px}.contact-panel{padding:30px 24px}.contact-panel h2{font-size:25px}}
@media(max-width:800px){.calendar-layout{grid-template-columns:1fr}}
@media(max-width:520px){.calendar-panel,.calendar-details{padding:16px}.calendar-weekdays,.calendar-grid{gap:4px}.calendar-toolbar h3{font-size:17px}.calendar-day{border-radius:8px;font-size:12px}.calendar-day.has-events:after{bottom:4px}}
#agenda{padding:52px 0}
#agenda .section-head{margin-bottom:20px}
.calendar-layout{max-width:980px;margin:0 auto}
.calendar-panel,.calendar-details{padding:18px}
.calendar-toolbar{margin-bottom:12px}
.calendar-weekdays,.calendar-grid{gap:5px}
.calendar-weekdays{margin-bottom:5px}
.calendar-day,.calendar-spacer{height:44px;aspect-ratio:auto}
.calendar-legend{margin-top:8px}
@media(max-width:800px){.calendar-details:not([open]){display:none}}
@media(max-width:520px){#agenda{padding:30px 0}#agenda .section-head h2{font-size:26px;margin:8px 0}#agenda .section-head p{font-size:12px;line-height:1.5;margin:6px auto 0}.calendar-panel,.calendar-details{padding:12px}.calendar-toolbar{margin-bottom:8px}.calendar-day,.calendar-spacer{height:28px}}
</style>
</head>
<body>
<header class="hero" id="beranda">
 <div class="hero-slides" aria-hidden="true">
  <?php foreach ($heroImages as $index => $imagePath): ?>
   <div class="hero-slide<?php echo $index === 0 ? ' active' : ''; ?>" style="background-image:url('<?php echo htmlspecialchars($imagePath, ENT_QUOTES, 'UTF-8'); ?>')"></div>
  <?php endforeach; ?>
 </div>
 <div class="hero-shade" aria-hidden="true"></div>
 <div class="wrap">
  <nav>
   <a class="brand" href="#beranda"><?php if ($siteLogoPath): ?><img class="crest crest-logo" src="<?php echo $escape($siteLogoPath); ?>" alt=""><?php else: ?><span class="crest" aria-hidden="true">✦</span><?php endif; ?><span>SMP NEGERI 2 KESAMBEN<small>SPENDABEN · PRIMA</small></span></a>
   <button class="menu-toggle" type="button" aria-label="Buka menu" aria-expanded="false">☰</button>
   <div class="links" id="mainMenu">
    <a href="#beranda">Beranda</a>
    <div class="dropdown">
     <a href="#tentang">Profil <span>⌄</span></a>
     <div class="dropdown-menu">
      <a href="#tentang">Tentang Sekolah</a>
      <a href="#visi-misi">Visi &amp; Misi</a>
      <a href="#guru">Pimpinan &amp; Guru</a>
     </div>
    </div>
    <a href="#program">Akademik</a>
    <a href="#agenda">Kesiswaan</a>
    <a href="#berita">Berita</a>
    <a href="#kontak">Kontak</a>
   </div>
   <button class="theme-toggle" type="button" aria-label="Aktifkan tema gelap" aria-pressed="false"><span class="theme-icon" aria-hidden="true">☾</span><span class="theme-label">Gelap</span></button>
   <a class="nav-cta" href="#kontak">Hubungi Kami ↗</a>
  </nav>
  <div class="hero-content">
   <div class="eyebrow"><i class="dot"></i> Sekolah berkarakter · Berprestasi · Inklusif</div>
   <h1>Tempat Tumbuh,<br><span style="color:#9be4f1">Ruang Berprestasi.</span></h1>
   <p>Tangguh dalam iman dan takwa, unggul dalam prestasi, cakap dalam iptek, dan peduli terhadap lingkungan.</p>
   <div class="actions"><a class="btn primary" href="#tentang">Jelajahi Sekolah&nbsp; ↗</a><a class="btn" href="#program">Kenali Program</a></div>
   <div class="hero-note"><div class="avatars"><span></span><span></span><span></span></div> Bersama belajar, bertumbuh, dan menginspirasi.</div>
  </div>
  <div class="float-card"><strong>SPENDABEN — PRIMA</strong><p>Prestasi · Religius · Mandiri<br>Melangkah bersama untuk masa depan yang lebih baik.</p></div>
 </div>
</header>
<main>
 <div class="wrap stats"><div class="stats-grid">
  <?php foreach ($statistics as $statistic): ?>
   <div class="stat">
    <?php if ($statistic['amount'] === null): ?>
     <b>—</b>
    <?php else: ?>
     <b class="stat-counter" data-target="<?php echo (int)$statistic['amount']; ?>"><?php echo number_format((int)$statistic['amount'], 0, ',', '.'); ?></b>
    <?php endif; ?>
    <span><?php echo $escape($statistic['label']); ?><?php if (!empty($statistic['unit'])): ?> · <?php echo $escape($statistic['unit']); ?><?php endif; ?></span>
   </div>
  <?php endforeach; ?>
  <?php if (!$statistics): ?><div class="stat"><b>—</b><span>Statistik sekolah belum diatur</span></div><?php endif; ?>
 </div></div>
 <div class="wrap">
  <div class="quick-menu" aria-label="Menu layanan sekolah">
   <a class="quick-item" href="#ppdb"><span>✎</span><b>PPDB</b></a>
   <a class="quick-item" href="#agenda"><span>▦</span><b>Agenda</b></a>
   <a class="quick-item" href="#guru"><span>♙</span><b>Guru &amp; Staff</b></a>
   <a class="quick-item" href="#prestasi"><span>◎</span><b>Prestasi</b></a>
   <a class="quick-item" href="#galeri"><span>▧</span><b>Galeri</b></a>
   <a class="quick-item" href="#layanan"><span>◫</span><b>Layanan</b></a>
  </div>
 </div>
 <section id="tentang"><div class="wrap about-grid">
  <div class="photo-stack"><div class="photo-main"></div><div class="photo-glass"><b>Bertumbuh bersama</b><p>Ruang belajar yang mendukung rasa ingin tahu, kepedulian, dan semangat untuk terus berusaha.</p></div></div>
  <div class="about-copy"><div class="kicker">Tentang sekolah</div><h2>Ruang belajar untuk tumbuh dan berkembang.</h2><p>SMP Negeri 2 Kesamben menjadi ruang belajar yang mendukung murid untuk tumbuh dengan rasa ingin tahu, kepedulian, dan semangat untuk terus berusaha.</p><p>Dengan semangat PRIMA, sekolah terus menumbuhkan budaya prestasi, nilai religius, kemandirian, serta kepedulian terhadap sesama.</p>
   <div class="values" id="visi-misi"><div class="value"><b>Prestasi</b><span>Berani berkembang dan berkarya.</span></div><div class="value"><b>Religius</b><span>Berakhlak dan saling menghargai.</span></div><div class="value"><b>Mandiri</b><span>Bertanggung jawab dan percaya diri.</span></div><div class="value"><b>Inklusif</b><span>Memberi ruang bagi semua.</span></div></div>
  </div>
 </div></section>
 <section class="programs" id="program"><div class="wrap"><div class="section-head"><div class="kicker">Ruang bertumbuh</div><h2>Belajar lebih luas dari ruang kelas.</h2><p>Pengalaman belajar yang beragam untuk mengasah pengetahuan, keterampilan, kreativitas, dan karakter.</p></div>
  <div class="cards">
   <?php foreach ($programs as $program): ?>
    <article class="card"><div class="icon"><?php echo $escape($program['icon']); ?></div><h3><?php echo $escape($program['title']); ?></h3><p><?php echo $escape($program['description']); ?></p></article>
   <?php endforeach; ?>
   <?php if (!$programs): ?><p>Informasi program akan segera diperbarui.</p><?php endif; ?>
  </div>
 </div></section>
 <section id="guru"><div class="wrap">
  <div class="section-head"><div class="kicker">Tim sekolah</div><h2>Guru &amp; staf, mitra tumbuh setiap murid.</h2><p>Kenali guru, tenaga kependidikan, dan staf SMP Negeri 2 Kesamben.</p></div>
  <?php foreach ([
      ['title' => 'Guru', 'id' => 'guru-carousel', 'members' => $teachers],
      ['title' => 'Tenaga Kependidikan', 'id' => 'tenaga-kependidikan-carousel', 'members' => $supportStaff]
  ] as $staffGroup): ?>
   <?php if ($staffGroup['members']): ?>
    <div class="staff-group">
     <div class="staff-group-heading">
      <h3><?php echo $escape($staffGroup['title']); ?></h3>
      <div class="staff-carousel-controls">
       <button type="button" data-staff-direction="-1" aria-label="Geser <?php echo $escape($staffGroup['title']); ?> ke kiri">‹</button>
       <button type="button" data-staff-direction="1" aria-label="Geser <?php echo $escape($staffGroup['title']); ?> ke kanan">›</button>
      </div>
     </div>
     <div class="cards staff-cards" id="<?php echo $escape($staffGroup['id']); ?>" role="region" aria-label="Daftar <?php echo $escape($staffGroup['title']); ?>" tabindex="0">
      <?php foreach ($staffGroup['members'] as $staff): ?>
       <article class="card staff-card">
        <img src="<?php echo $escape($staff['photo']); ?>" alt="Foto <?php echo $escape($staff['name']); ?>" loading="lazy">
        <div class="card-body"><small><?php echo $escape($staff['position']); ?></small><h3><?php echo $escape($staff['name']); ?></h3>
         <?php if ($staff['detail'] !== ''): ?><p><?php echo $escape($staff['detail']); ?></p><?php endif; ?>
        </div>
       </article>
      <?php endforeach; ?>
     </div>
    </div>
   <?php endif; ?>
  <?php endforeach; ?>
  <div style="text-align:center;margin-top:30px"><a class="btn" href="#layanan" style="background:#1d5b91;color:#fff">Hubungi Sekolah</a></div>
 </div></section>
 <section class="programs" id="prestasi"><div class="wrap"><div class="section-head"><div class="kicker">Prestasi murid</div><h2>Ruang untuk berani berkarya.</h2><p>Prestasi tumbuh dari proses, karakter kuat dari kebiasaan baik, dan masa depan dibangun bersama.</p><a class="btn" href="#berita" style="background:#1d5b91;color:#fff">Lihat kabar sekolah</a></div></div></section>
 <section id="agenda"><div class="wrap"><div class="section-head"><div class="kicker">Kalender sekolah</div><h2>Kalender &amp; kegiatan sekolah.</h2><p>Pilih tanggal pada kalender untuk membaca waktu, lokasi, dan penjelasan setiap kegiatan.</p></div>
  <div class="calendar-layout">
   <div class="calendar-panel">
    <div class="calendar-toolbar">
     <button id="calendar-previous" type="button" aria-label="Bulan sebelumnya">‹</button>
     <h3 id="calendar-month" aria-live="polite"></h3>
     <button id="calendar-next" type="button" aria-label="Bulan berikutnya">›</button>
    </div>
    <div class="calendar-weekdays" aria-hidden="true"><span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span><span>Min</span></div>
    <div class="calendar-grid" id="calendar-grid" role="group" aria-label="Tanggal kegiatan sekolah"></div>
    <p class="calendar-legend"><i aria-hidden="true"></i> Tanggal bertanda memiliki kegiatan.</p>
   </div>
   <details class="calendar-details" id="calendar-details" aria-live="polite">
    <summary id="calendar-selected-date">Penjelasan kegiatan</summary>
    <div id="calendar-activities"><p class="calendar-empty">Pilih tanggal untuk melihat detail kegiatan.</p></div>
   </details>
  </div>
  <script id="calendar-events-data" type="application/json"><?php echo $calendarEventsJson; ?></script>
  <noscript>
   <p>Aktifkan JavaScript untuk menggunakan kalender interaktif. Agenda mendatang:</p>
   <ul>
    <?php foreach ($events as $event): ?>
     <li><?php echo $escape(date('d M Y · H:i', strtotime($event['starts_at']))); ?> — <?php echo $escape($event['title']); ?>: <?php echo $escape($event['description']); ?></li>
    <?php endforeach; ?>
    <?php if (!$events): ?><li>Belum ada kegiatan terjadwal.</li><?php endif; ?>
   </ul>
  </noscript>
 </div></section>
 <div class="quote"><div class="wrap"><blockquote>“Bersama belajar, bertumbuh, dan menginspirasi.”</blockquote><p>SPENDABEN · PRIMA</p></div></div>
 <section id="berita"><div class="wrap"><div class="section-head"><div class="kicker">Kabar sekolah</div><h2>Cerita dan kegiatan terbaru.</h2><p>Ruang untuk membagikan aktivitas, pencapaian, dan informasi SMP Negeri 2 Kesamben.</p></div>
  <div class="news-grid">
   <?php foreach ($newsItems as $news): ?>
    <article class="news">
     <?php if (!empty($news['image_path'])): ?>
      <div class="news-img" style="background-image:url('<?php echo $escape($news['image_path']); ?>')"></div>
     <?php else: ?>
      <div class="news-img">✦</div>
     <?php endif; ?>
     <div class="news-body"><small><?php echo $escape($news['category']); ?></small><h3><?php echo $escape($news['title']); ?></h3><p><?php echo $escape($news['excerpt'] ?: $news['content']); ?></p><a class="news-link" href="berita.php?slug=<?php echo rawurlencode($news['slug']); ?>">Baca selengkapnya ↗</a></div>
    </article>
   <?php endforeach; ?>
   <?php if (!$newsItems): ?><article class="news"><div class="news-img">✦</div><div class="news-body"><small>INFORMASI</small><h3>Belum ada berita terbaru.</h3><p>Kabar sekolah akan dimuat di sini.</p></div></article><?php endif; ?>
  </div>
 </div></section>
 <section id="galeri"><div class="wrap"><div class="section-head"><div class="kicker">Galeri sekolah</div><h2>Momen Spendaben.</h2><p>Pilih foto untuk melihat ukuran penuh.</p></div>
  <div class="gallery-grid">
   <?php foreach ($heroImages as $imagePath): ?>
    <a class="gallery-photo" href="<?php echo $escape($imagePath); ?>" target="_blank" rel="noopener"><img src="<?php echo $escape($imagePath); ?>" alt="Galeri SMP Negeri 2 Kesamben" loading="lazy"></a>
   <?php endforeach; ?>
  </div>
 </div></section>
 <section class="programs" id="ppdb"><div class="wrap"><div class="contact-panel"><div><h2>Informasi PPDB</h2><p>Hubungi sekolah untuk memperoleh informasi resmi mengenai pendaftaran murid baru.</p></div><a class="btn" href="#layanan">Tanya PPDB ↗</a></div></div></section>
 <section class="contact" id="layanan"><div class="wrap"><div class="contact-panel" id="kontak"><div><h2>Mari tumbuh bersama Spendaben.</h2><p>Hubungi sekolah untuk informasi pendidikan, layanan, dan kegiatan SMP Negeri 2 Kesamben.</p></div><a class="btn" href="https://www.google.com/search?q=SMP+Negeri+2+Kesamben+Jombang" target="_blank" rel="noopener">Temukan Sekolah ↗</a></div></div></section>
</main>
<footer><div class="wrap"><div class="footer-top"><div class="footer-brand">SMP NEGERI 2 KESAMBEN<p>Spendaben — PRIMA (Prestasi, Religius, Mandiri). Bersama membangun generasi masa depan.</p></div><div class="footer-links"><a href="#beranda">Beranda</a><a href="#tentang">Profil</a><a href="#program">Program</a><a href="#berita">Berita</a><a href="#kontak">Kontak</a></div></div><div class="copyright">© 2026 SMP Negeri 2 Kesamben. Seluruh hak cipta dilindungi. · Create By HM Digital</div></div></footer>
<script>
const themeButtons=document.querySelectorAll(".theme-toggle");
const setTheme=(theme)=>{
 const dark=theme==="dark";
 document.documentElement.dataset.theme=dark?"dark":"light";
 themeButtons.forEach(button=>{
  button.setAttribute("aria-pressed",dark?"true":"false");
  button.setAttribute("aria-label",dark?"Aktifkan tema terang":"Aktifkan tema gelap");
  button.querySelector(".theme-icon").textContent=dark?"☀":"☾";
  button.querySelector(".theme-label").textContent=dark?"Terang":"Gelap";
 });
};
setTheme(document.documentElement.dataset.theme==="dark"?"dark":"light");
themeButtons.forEach(button=>button.addEventListener("click",()=>{
 const theme=document.documentElement.dataset.theme==="dark"?"light":"dark";
 setTheme(theme);
 localStorage.setItem("spendaben-theme",theme);
}));
document.querySelectorAll(".staff-group").forEach(group=>{
 const track=group.querySelector(".staff-cards");
 const buttons=group.querySelectorAll("[data-staff-direction]");
 const updateButtons=()=>{
  buttons.forEach(button=>{
   const direction=Number(button.dataset.staffDirection);
   button.disabled=direction<0
    ?track.scrollLeft<=1
    :track.scrollLeft+track.clientWidth>=track.scrollWidth-1;
  });
 };
 buttons.forEach(button=>button.addEventListener("click",()=>{
  track.scrollBy({
   left:track.clientWidth*Number(button.dataset.staffDirection),
   behavior:reducedMotion?"auto":"smooth"
  });
 }));
 track.addEventListener("scroll",updateButtons,{passive:true});
 window.addEventListener("resize",updateButtons);
 updateButtons();
});
const calendarEvents=JSON.parse(document.querySelector("#calendar-events-data").textContent);
const calendarMonth=document.querySelector("#calendar-month");
const calendarGrid=document.querySelector("#calendar-grid");
const calendarDetails=document.querySelector("#calendar-details");
const calendarActivities=document.querySelector("#calendar-activities");
const calendarSelectedDate=document.querySelector("#calendar-selected-date");
const calendarEventMap=new Map();
calendarEvents.forEach(event=>{
 const date=event.starts_at.slice(0,10);
 if(!calendarEventMap.has(date))calendarEventMap.set(date,[]);
 calendarEventMap.get(date).push(event);
});
const calendarToday=new Date();
const calendarDateKey=date=>[
 date.getFullYear(),
 String(date.getMonth()+1).padStart(2,"0"),
 String(date.getDate()).padStart(2,"0")
].join("-");
const calendarDateLabel=dateKey=>{
 const [year,month,day]=dateKey.split("-").map(Number);
 return new Intl.DateTimeFormat("id-ID",{day:"numeric",month:"long",year:"numeric"})
  .format(new Date(year,month-1,day));
};
let displayedMonth=new Date(calendarToday.getFullYear(),calendarToday.getMonth(),1);
let selectedCalendarDate=calendarDateKey(calendarToday);
const currentMonthKey=calendarDateKey(displayedMonth).slice(0,7);
const firstCurrentMonthEvent=calendarEvents.find(event=>event.starts_at.slice(0,7)===currentMonthKey);
if(!calendarEventMap.has(selectedCalendarDate)&&firstCurrentMonthEvent){
 selectedCalendarDate=firstCurrentMonthEvent.starts_at.slice(0,10);
}
calendarDetails.open=window.innerWidth>800||calendarEventMap.has(selectedCalendarDate);
let calendarIsCompact=window.matchMedia("(max-width: 800px)").matches;
window.addEventListener("resize",()=>{
 const isCompact=window.matchMedia("(max-width: 800px)").matches;
 if(isCompact===calendarIsCompact)return;
 calendarIsCompact=isCompact;
 calendarDetails.open=isCompact?calendarEventMap.has(selectedCalendarDate):true;
});
const renderCalendarActivities=()=>{
 calendarSelectedDate.textContent=calendarDateLabel(selectedCalendarDate);
 calendarActivities.replaceChildren();
 const dayEvents=calendarEventMap.get(selectedCalendarDate)||[];
 if(!dayEvents.length){
  const empty=document.createElement("p");
  empty.className="calendar-empty";
  empty.textContent="Tidak ada kegiatan terjadwal pada tanggal ini.";
  calendarActivities.append(empty);
  return;
 }
 dayEvents.forEach(event=>{
  const article=document.createElement("article");
  article.className="calendar-activity";
  const time=document.createElement("time");
  time.textContent=event.starts_at.slice(11,16);
  if(event.ends_at){
   time.textContent+=`–${event.ends_at.slice(11,16)}`;
  }
  const title=document.createElement("h4");
  title.textContent=event.title;
  const description=document.createElement("p");
  description.textContent=event.description||"Penjelasan kegiatan belum ditambahkan.";
  article.append(time,title,description);
  if(event.location){
   const location=document.createElement("p");
   location.className="calendar-location";
   location.textContent=`Lokasi: ${event.location}`;
   article.append(location);
  }
  calendarActivities.append(article);
 });
};
const renderCalendar=()=>{
 const year=displayedMonth.getFullYear();
 const month=displayedMonth.getMonth();
 calendarMonth.textContent=new Intl.DateTimeFormat("id-ID",{month:"long",year:"numeric"}).format(displayedMonth);
 calendarGrid.replaceChildren();
 const daysInMonth=new Date(year,month+1,0).getDate();
 const firstWeekday=(new Date(year,month,1).getDay()+6)%7;
 for(let blank=0;blank<firstWeekday;blank++){
  const empty=document.createElement("span");
  empty.className="calendar-spacer";
  empty.setAttribute("aria-hidden","true");
  calendarGrid.append(empty);
 }
 for(let day=1;day<=daysInMonth;day++){
  const dateKey=calendarDateKey(new Date(year,month,day));
  const dayEvents=calendarEventMap.get(dateKey)||[];
  const button=document.createElement("button");
  button.type="button";
  button.className="calendar-day";
  button.textContent=String(day);
  button.setAttribute("aria-pressed",dateKey===selectedCalendarDate?"true":"false");
  button.setAttribute("aria-label",`${calendarDateLabel(dateKey)}${dayEvents.length?`, ${dayEvents.length} kegiatan`:""}`);
  if(dayEvents.length)button.classList.add("has-events");
  if(dateKey===calendarDateKey(calendarToday)){
   button.classList.add("today");
   button.setAttribute("aria-current","date");
  }
  if(dateKey===selectedCalendarDate)button.classList.add("selected");
  button.addEventListener("click",()=>{
   selectedCalendarDate=dateKey;
   calendarDetails.open=true;
   renderCalendar();
   renderCalendarActivities();
  });
  calendarGrid.append(button);
 }
};
const navigateCalendarMonth=offset=>{
 displayedMonth=new Date(displayedMonth.getFullYear(),displayedMonth.getMonth()+offset,1);
 const monthKey=calendarDateKey(displayedMonth).slice(0,7);
 const firstMonthEvent=calendarEvents.find(event=>event.starts_at.slice(0,7)===monthKey);
 selectedCalendarDate=firstMonthEvent
  ?firstMonthEvent.starts_at.slice(0,10)
  :monthKey===calendarDateKey(calendarToday).slice(0,7)
   ?calendarDateKey(calendarToday)
   :calendarDateKey(displayedMonth);
 if(calendarEventMap.has(selectedCalendarDate))calendarDetails.open=true;
 renderCalendar();
 renderCalendarActivities();
};
document.querySelector("#calendar-previous").addEventListener("click",()=>navigateCalendarMonth(-1));
document.querySelector("#calendar-next").addEventListener("click",()=>navigateCalendarMonth(1));
renderCalendar();
renderCalendarActivities();
window.addEventListener("storage",event=>{
 if(event.key==="spendaben-theme")setTheme(event.newValue==="dark"?"dark":"light");
});
const statCounters=[...document.querySelectorAll(".stat-counter")];
const reducedMotion=window.matchMedia("(prefers-reduced-motion: reduce)").matches;
if(statCounters.length&&!reducedMotion){
 const formatter=new Intl.NumberFormat("id-ID");
 const counters=statCounters.filter(counter=>Number.isSafeInteger(Number(counter.dataset.target))&&Number(counter.dataset.target)>=0);
 counters.forEach(counter=>{
  counter.dataset.final=counter.textContent;
  counter.textContent=formatter.format(0);
 });
 const startCounters=()=>{
  counters.forEach(counter=>{
   if(counter.dataset.counted==="true")return;
   counter.dataset.counted="true";
   const target=Number(counter.dataset.target);
   const startedAt=performance.now();
   const updateCounter=now=>{
    const progress=Math.min((now-startedAt)/1500,1);
    const eased=1-Math.pow(1-progress,3);
    counter.textContent=formatter.format(Math.floor(target*eased));
    if(progress<1)requestAnimationFrame(updateCounter);
    else counter.textContent=counter.dataset.final;
   };
   requestAnimationFrame(updateCounter);
  });
 };
 const statsSection=document.querySelector(".stats");
 if("IntersectionObserver" in window&&statsSection){
  const statsObserver=new IntersectionObserver(entries=>{
   if(entries.some(entry=>entry.isIntersecting)){
    statsObserver.disconnect();
    startCounters();
   }
  },{threshold:.25});
  statsObserver.observe(statsSection);
 }else{
  startCounters();
 }
}
const menuToggle=document.querySelector(".menu-toggle");
const mainMenu=document.querySelector("#mainMenu");
const dropdown=document.querySelector(".dropdown");
menuToggle.addEventListener("click",()=>{
 const open=mainMenu.classList.toggle("active");
 menuToggle.setAttribute("aria-expanded",open?"true":"false");
 menuToggle.textContent=open?"✕":"☰";
});
dropdown.querySelector(":scope > a").addEventListener("click",(event)=>{
 if(window.innerWidth<=800){
  event.preventDefault();
  dropdown.classList.toggle("open");
 }
});
mainMenu.querySelectorAll("a").forEach(link=>{
 link.addEventListener("click",()=>{
  if(window.innerWidth<=800&&!link.closest(".dropdown-menu")){
   mainMenu.classList.remove("active");
   dropdown.classList.remove("open");
   menuToggle.setAttribute("aria-expanded","false");
   menuToggle.textContent="☰";
  }
 });
});
const heroSlides=document.querySelectorAll(".hero-slide");
if(heroSlides.length>1){
 let currentSlide=0;
 window.setInterval(()=>{
  heroSlides[currentSlide].classList.remove("active");
  currentSlide=(currentSlide+1)%heroSlides.length;
  heroSlides[currentSlide].classList.add("active");
 },2000);
}
</script>
</body>
</html>