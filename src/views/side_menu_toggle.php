<?php
/** ปุ่ม ☰ เปิด/ปิดเมนูด้านข้างบนมือถือ (CSS ล้วน ไม่ต้องใช้ JS) @var string $sideCur @var int $sideAlert */
?>
<input type="checkbox" id="side-menu-cb" class="side-menu-cb" aria-label="เปิดเมนู">
<label for="side-menu-cb" class="side-menu-btn">
  <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
  <span class="side-menu-cur"><?= e($sideCur) ?></span>
  <?php if ($sideAlert): ?><span class="nav-count is-alert"><?= (int) $sideAlert ?></span><?php endif; ?>
  <svg class="side-menu-chev" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
</label>
