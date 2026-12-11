-- แอดมินจัดการสินค้า: สถานะ "ระงับโดยผู้ดูแล" + ประวัติการเปลี่ยนสถานะ (หลักฐานเวลามีข้อพิพาทกับผู้ขาย)
ALTER TABLE products MODIFY status ENUM('draft','pending','approved','rejected','hidden','suspended') NOT NULL DEFAULT 'draft';

CREATE TABLE IF NOT EXISTS product_events (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id  BIGINT UNSIGNED NOT NULL,
  actor_id    BIGINT UNSIGNED NULL,              -- ใครทำ (NULL = ระบบ / ผู้ใช้ถูกลบแล้ว)
  actor_role  VARCHAR(20) NULL,                  -- บทบาทตอนทำ (admin / seller)
  action      VARCHAR(30) NOT NULL,              -- submit, approve, reject, suspend, reinstate, send_back, hide, show, edit
  from_status VARCHAR(20) NULL,
  to_status   VARCHAR(20) NULL,
  note        VARCHAR(500) NULL,                 -- เหตุผล
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pe_product (product_id, id),
  CONSTRAINT fk_pe_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_pe_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
