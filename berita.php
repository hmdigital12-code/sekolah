<?php
require_once __DIR__ . '/includes/db.php';
$db = spendabenDb();
$slug = trim($_GET['slug'] ?? '');
$statement = $db->prepare(
    "SELECT title, category, content, image_path, published_at
     FROM school_news
     WHERE slug = ? AND status = 'published'
       AND (published_at IS NULL OR published_at <= NOW())
     LIMIT 1"
);
$statement->execute([$slug]);
$news = $statement->fetch();
if (!$news) {
    http_response_code(404);
}
$escape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#102b50">
<title><?php echo $news ? $escape($news['title']) : 'Berita tidak ditemukan'; ?> | Spendaben</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;padding:32px 16px;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#18304b;background:linear-gradient(135deg,#dceaf3,#eef5fa)}main{width:min(760px,100%);margin:7vh auto;padding:clamp(24px,6vw,54px);border:1px solid rgba(255,255,255,.9);border-radius:26px;background:rgba(255,255,255,.68);backdrop-filter:blur(18px);box-shadow:0 20px 55px rgba(27,72,105,.14)}.brand{font-size:11px;font-weight:800;letter-spacing:1.6px;color:#3985a8}.category{margin-top:30px;font-size:12px;font-weight:800;letter-spacing:1px;color:#3985a8}.date{font-size:12px;color:#63758a}.news-image{display:block;width:100%;max-height:430px;margin:22px 0 28px;border-radius:18px;object-fit:cover}h1{font-size:clamp(30px,5vw,46px);line-height:1.15;color:#153655}article{font-size:16px;line-height:1.9;white-space:pre-line}.back{display:inline-block;margin-top:30px;padding:12px 17px;border-radius:12px;background:#1d5b91;color:#fff;text-decoration:none;font-size:13px;font-weight:800}
</style>
</head>
<body>
<main>
 <div class="brand">SMP NEGERI 2 KESAMBEN · SPENDABEN PRIMA</div>
 <?php if ($news): ?>
  <div class="category"><?php echo $escape($news['category']); ?></div>
  <h1><?php echo $escape($news['title']); ?></h1>
  <?php if ($news['published_at']): ?><p class="date"><?php echo $escape(date('d M Y', strtotime($news['published_at']))); ?></p><?php endif; ?>
  <?php if (!empty($news['image_path'])): ?><img class="news-image" src="<?php echo $escape($news['image_path']); ?>" alt="<?php echo $escape($news['title']); ?>"><?php endif; ?>
  <article><?php echo $escape($news['content']); ?></article>
 <?php else: ?>
  <h1>Berita tidak ditemukan</h1>
  <p>Berita mungkin sudah diarsipkan atau tautannya tidak valid.</p>
 <?php endif; ?>
 <a class="back" href="index.php#berita">← Kembali ke Berita</a>
</main>
</body>
</html>
