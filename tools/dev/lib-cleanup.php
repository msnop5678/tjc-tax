<?php
// ใช้กับเครื่อง dev เท่านั้น: ลบผู้ใช้พร้อมสินค้า คำสั่งซื้อ และไฟล์ที่เกี่ยวข้องทั้งหมด
// (ระบบจริงห้ามลบสินค้าที่มีคนซื้อแล้ว เพราะผู้ซื้อต้องดาวน์โหลดได้)
declare(strict_types=1);

function dev_delete_users(array $userIds): int
{
    $userIds = array_values(array_filter(array_map('intval', $userIds)));
    if (!$userIds) return 0;
    $pdo = Database::pdo();
    $in = implode(',', $userIds);

    $productIds = $pdo->query("SELECT id FROM products WHERE seller_id IN ($in)")->fetchAll(PDO::FETCH_COLUMN);
    $pin = $productIds ? implode(',', array_map('intval', $productIds)) : '0';

    // ไฟล์บนดิสก์
    foreach ($pdo->query("SELECT storage_path FROM product_files WHERE product_id IN ($pin)")->fetchAll(PDO::FETCH_COLUMN) as $sp) {
        try { @unlink(Uploads::absolutePath($sp)); } catch (Throwable) {}
    }
    foreach ($pdo->query("SELECT url FROM product_images WHERE product_id IN ($pin)")->fetchAll(PDO::FETCH_COLUMN) as $u) {
        Uploads::deleteImage($u);
    }

    // คำสั่งซื้อที่เกี่ยวข้อง: ของผู้ใช้เหล่านี้ หรือที่มีสินค้าของผู้ใช้เหล่านี้
    $orderIds = $pdo->query("SELECT DISTINCT o.id FROM orders o LEFT JOIN order_items oi ON oi.order_id = o.id
        WHERE o.buyer_id IN ($in) OR oi.product_id IN ($pin) OR oi.seller_id IN ($in)")->fetchAll(PDO::FETCH_COLUMN);
    $oin = $orderIds ? implode(',', array_map('intval', $orderIds)) : '0';

    $pdo->beginTransaction();
    $pdo->exec("DELETE e FROM entitlements e JOIN order_items oi ON oi.id = e.order_item_id WHERE oi.order_id IN ($oin)");
    $pdo->exec("DELETE FROM entitlements WHERE user_id IN ($in) OR product_id IN ($pin)");
    $pdo->exec("DELETE pi FROM payout_items pi JOIN order_items oi ON oi.id = pi.order_item_id WHERE oi.order_id IN ($oin)");
    $pdo->exec("DELETE pi FROM payout_items pi JOIN payouts p ON p.id = pi.payout_id WHERE p.seller_id IN ($in)");
    $pdo->exec("DELETE FROM payouts WHERE seller_id IN ($in)");
    $pdo->exec("DELETE b FROM payout_batches b WHERE NOT EXISTS (SELECT 1 FROM payouts p WHERE p.batch_id = b.id)");
    $pdo->exec("DELETE FROM payments WHERE order_id IN ($oin)");
    $pdo->exec("DELETE FROM payment_attempts WHERE order_id IN ($oin)");
    $pdo->exec("DELETE FROM order_items WHERE order_id IN ($oin)");
    $pdo->exec("DELETE FROM orders WHERE id IN ($oin)");
    $pdo->exec("DELETE FROM products WHERE id IN ($pin)");   // cascade: files, images, reviews
    $pdo->exec("DELETE FROM admin_audit_log WHERE admin_id IN ($in)");   // บันทึกของแอดมินทดสอบ (ไม่งั้นค้างเป็นแถว "-")
    $n = $pdo->exec("DELETE FROM users WHERE id IN ($in)");  // cascade: profiles, seller_accounts, reviews, leads
    $pdo->commit();
    return (int) $n;
}
