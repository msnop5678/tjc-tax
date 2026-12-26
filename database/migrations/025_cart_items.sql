-- 025: ตะกร้าสินค้าผูกกับบัญชี — ออกจากระบบหรือเปลี่ยนเครื่องแล้วของยังอยู่ (ยังไม่ล็อกอินเก็บใน session)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS cart_items (
  user_id     BIGINT UNSIGNED NOT NULL,
  product_id  BIGINT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, product_id),
  KEY idx_cart_product (product_id),
  CONSTRAINT fk_cart_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_cart_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
