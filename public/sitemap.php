<?php
// เสิร์ฟเป็น /sitemap.xml ผ่าน .htaccess: หน้าหลัก + โปรไฟล์นักบัญชี + สินค้าที่อนุมัติแล้ว
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
header('Content-Type: application/xml; charset=utf-8');

$pdo  = Database::pdo();
$urls = [
    ['', null, '1.0'], ['tax-calculator.php', null, '0.9'], ['tax-calculator.php?type=business', null, '0.8'], ['accountants.php', null, '0.8'],
    ['shop.php', null, '0.8'], ['about.php', null, '0.3'], ['contact.php', null, '0.3'],['terms.php', null, '0.2'], ['privacy.php', null, '0.2'],
];
foreach ($pdo->query('SELECT a.slug, a.updated_at FROM accountant_profiles a JOIN users u ON u.id = a.user_id WHERE u.deleted_at IS NULL ORDER BY a.id') as $r) {
    $urls[] = ['accountant.php?slug=' . rawurlencode($r['slug']), $r['updated_at'], '0.7'];
}
foreach ($pdo->query("SELECT slug, updated_at FROM products WHERE status = 'approved' ORDER BY id") as $r) {
    $urls[] = ['product.php?slug=' . rawurlencode($r['slug']), $r['updated_at'], '0.6'];
}

echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach ($urls as [$path, $mod, $prio]) {
    echo '  <url><loc>', htmlspecialchars(abs_url($path), ENT_XML1), '</loc>';
    if ($mod) echo '<lastmod>', date('Y-m-d', strtotime($mod)), '</lastmod>';
    echo '<priority>', $prio, '</priority></url>', "\n";
}
echo '</urlset>', "\n";
