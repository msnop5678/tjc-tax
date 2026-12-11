-- ทำเนียบนักบัญชี: 1 คนรีวิว 1 สำนักงานได้ครั้งเดียว + index สำหรับเรียงผลค้นหา
ALTER TABLE reviews ADD UNIQUE KEY IF NOT EXISTS uq_review_acc (user_id, accountant_id);
ALTER TABLE reviews ADD UNIQUE KEY IF NOT EXISTS uq_review_prod (user_id, product_id);
ALTER TABLE accountant_profiles ADD INDEX IF NOT EXISTS idx_acc_rank (plan, is_verified, rating_avg);
