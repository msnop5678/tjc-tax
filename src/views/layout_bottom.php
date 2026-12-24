<?php if (!empty($accountLayout)): ?></div></div><?php endif; ?>
</main>
<footer class="site-footer">
  <div class="container footer-grid">
    <div class="footer-brand">
      <a class="brand" href="<?= e(url('')) ?>"><span class="brand-mark" aria-hidden="true"><img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="36" height="36"></span> <?= e($GLOBALS['config']['app_name']) ?></a>
      <p>ศูนย์รวมงานบัญชีและภาษี คำนวณภาษีฟรี หานักบัญชีที่ไว้ใจได้ และไฟล์งานบัญชีพร้อมใช้จากมืออาชีพ</p>
    </div>
    <div>
      <h3>บริการ</h3>
      <a href="<?= e(url('tax-calculator.php')) ?>">คำนวณภาษี</a>
      <a href="<?= e(url('tax-calculator.php?type=business')) ?>">เครื่องมือ SME</a>
      <a href="<?= e(url('accountants.php')) ?>">หานักบัญชี</a>
      <a href="<?= e(url('consultations.php')) ?>">ปรึกษาด่วน</a>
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
    © <?= (int) date('Y') + 543 ?> <?= e($GLOBALS['config']['app_name']) ?> โดย TJC Corporation · ข้อมูลบนเว็บไซต์เป็นการประมาณการเบื้องต้น ไม่ใช่คำปรึกษาทางภาษี
  </div>
</footer>
<?php if (!str_starts_with($relPath ?? '', 'admin/')):   // แถบเมนูล่างจอ (เฉพาะมือถือ) — หน้าแอดมินใช้เมนูหลังบ้านแทน
  $tabSvg = fn(string $d) => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
  $tabMe = Auth::user();
  $tabAcc = !$tabMe ? ['login.php', 'เข้าสู่ระบบ'] : (Team::isOwner($tabMe) ? ['admin/', 'หลังบ้าน'] : ['account/', 'บัญชี']);
  $tabs = [
    'home'        => ['', 'หน้าแรก', '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>'],
    'tax'         => ['tax-calculator.php', 'คำนวณภาษี', '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8M8 11h2M12 11h2M8 15h2M12 15h2M16 11v4"/>'],
    'accountants' => ['accountants.php', 'นักบัญชี', '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.3-6 6.5-6s5.9 2.4 6.5 6"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5c1.9.8 3.2 2.8 3.5 5.5"/>'],
    'shop'        => ['shop.php', 'ร้านไฟล์', '<path d="M4 8h16l-1.5 12h-13z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>'],
    'account'     => [$tabAcc[0], $tabAcc[1], '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>'],
  ];
  $tabActive = ($activeNav ?? '') === 'admin' ? 'account' : ($activeNav ?? '');
?>
<nav class="tabbar" aria-label="เมนูลัด">
  <?php foreach ($tabs as $tabKey => [$tabHref, $tabLabel, $tabIcon]): ?>
    <a href="<?= e(url($tabHref)) ?>"<?= $tabActive === $tabKey ? ' class="active" aria-current="page"' : '' ?>><?= $tabSvg($tabIcon) ?><span><?= e($tabLabel) ?></span></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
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
