<?php if (!empty($accountLayout)): ?></div></div><?php endif; ?>
</main>
<footer class="site-footer">
  <div class="container footer-grid">
    <div class="footer-brand">
      <a class="brand" href="<?= e(url('')) ?>"><span class="brand-mark" aria-hidden="true">฿</span> <?= e($GLOBALS['config']['app_name']) ?></a>
      <p>ศูนย์รวมงานบัญชีและภาษี คำนวณภาษีฟรี หานักบัญชีที่ไว้ใจได้ และไฟล์งานบัญชีพร้อมใช้จากมืออาชีพ</p>
    </div>
    <div>
      <h3>บริการ</h3>
      <a href="<?= e(url('tax-calculator.php')) ?>">คำนวณภาษี</a>
      <a href="<?= e(url('accountants.php')) ?>">หานักบัญชี</a>
      <a href="<?= e(url('shop.php')) ?>">ร้านไฟล์บัญชี</a>
    </div>
    <div>
      <h3>สำหรับมืออาชีพ</h3>
      <a href="<?= e(url('account/profile.php')) ?>">ลงทะเบียนสำนักงานบัญชี</a>
      <a href="<?= e(url('account/seller.php')) ?>">เปิดร้านขายไฟล์</a>
      <a href="<?= e(url('account/')) ?>">บัญชีของฉัน</a>
    </div>
    <div>
      <h3>ช่วยเหลือ</h3>
      <a href="<?= e(url('about.php')) ?>">เกี่ยวกับเรา</a>
      <a href="<?= e(url('contact.php')) ?>">ติดต่อเรา</a>
      <a href="<?= e(url('account/purchases.php')) ?>">ไฟล์ที่ซื้อแล้ว</a>
      <a href="<?= e(url('forgot-password.php')) ?>">ลืมรหัสผ่าน</a>
      <a href="<?= e(url('terms.php')) ?>">เงื่อนไขการใช้งาน</a>
      <a href="<?= e(url('privacy.php')) ?>">นโยบายความเป็นส่วนตัว</a>
      <?php if ($gaId = $GLOBALS['config']['analytics']['ga_id'] ?? ''): ?><a href="#" data-cookie-settings>ตั้งค่าคุกกี้</a><?php endif; ?>
    </div>
  </div>
  <div class="container footer-bottom">
    © <?= (int) date('Y') + 543 ?> <?= e($GLOBALS['config']['app_name']) ?> · ข้อมูลบนเว็บไซต์เป็นการประมาณการเบื้องต้น ไม่ใช่คำปรึกษาทางภาษี
  </div>
</footer>
<?php if ($gaId && !str_starts_with($relPath ?? '', 'admin/')):   // ไม่นับการใช้งานหลังบ้านของแอดมิน ?>
<div id="cookie-banner" class="cookie-banner" data-ga="<?= e($gaId) ?>" role="dialog" aria-live="polite" aria-label="การใช้คุกกี้" hidden>
  <p>เราใช้คุกกี้วิเคราะห์ (Google Analytics) เพื่อดูว่าหน้าไหนมีประโยชน์และปรับปรุงเว็บไซต์ เราจะเปิดใช้เมื่อคุณยินยอมเท่านั้น
    <a href="<?= e(url('privacy.php')) ?>#cookies">อ่านเพิ่มเติม</a></p>
  <div class="cookie-actions">
    <button type="button" class="btn btn-ghost btn-sm" data-consent="denied">ปฏิเสธ</button>
    <button type="button" class="btn btn-primary btn-sm" data-consent="granted">ยอมรับ</button>
  </div>
</div>
<script src="<?= e(asset('js/consent.js')) ?>" defer></script>
<?php endif; ?>
</body>
</html>
