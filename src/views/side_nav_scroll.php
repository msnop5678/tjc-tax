<?php /** วางต่อท้าย </aside> ของเมนูด้านซ้าย: คืนตำแหน่งเลื่อนเมนูทันทีก่อนแสดงผล (ถ้ารอ site.js ที่ defer จะเห็นเมนูกระตุก) */ ?>
<script<?= nonce_attr() ?>>
(function () {
  var nav = document.currentScript.previousElementSibling.querySelector('.account-nav');
  if (!nav) return;
  var key = 'sideNavScroll:' + (nav.getAttribute('aria-label') || '');
  var saved = null;
  try { saved = JSON.parse(sessionStorage.getItem(key) || 'null'); } catch (e) {}
  if (saved) { nav.scrollTop = saved.top || 0; nav.scrollLeft = saved.left || 0; }
  // เมนูที่เลือกอยู่นอกกรอบ (เช่นเข้าครั้งแรก): เลื่อนในเมนูให้เห็น — ไม่ใช้ scrollIntoView เพราะจะเลื่อนทั้งหน้าด้วย
  var active = nav.querySelector('a.active');
  if (active) {
    var n = nav.getBoundingClientRect(), a = active.getBoundingClientRect();
    if (a.top < n.top || a.bottom > n.bottom) nav.scrollTop += a.top - n.top - (n.height - a.height) / 2;
    if (a.left < n.left || a.right > n.right) nav.scrollLeft += a.left - n.left - (n.width - a.width) / 2;
  }
  function save() {
    try { sessionStorage.setItem(key, JSON.stringify({ top: nav.scrollTop, left: nav.scrollLeft })); } catch (e) {}
  }
  nav.addEventListener('click', save);
  window.addEventListener('pagehide', save);
})();
</script>
