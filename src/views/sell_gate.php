<?php
/** หน้าแจ้งผู้ใช้ที่ยังไม่ได้ยืนยันตัวตน: ลงขายไฟล์ได้หลังกรอกข้อมูลผู้ให้บริการ */
$pageTitle = 'ลงขายไฟล์บัญชี';
$activeNav = 'account';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container">
  <h1>ลงขายไฟล์บัญชี</h1>
  <p>ร้านไฟล์บัญชีเปิดให้ <strong>นักบัญชีที่ยืนยันตัวตนกับเรา</strong> ลงขายไฟล์ได้ เพื่อให้ลูกค้ามั่นใจว่าไฟล์ทุกชิ้นมาจากมืออาชีพ</p>
</div></section>
<div class="container">
  <div class="sell-gate">
    <ol class="sell-gate-steps">
      <li><span class="step-no">1</span><div><strong>กรอกข้อมูลผู้ให้บริการ</strong><p>ชื่อ เลขบัตรประชาชน ที่อยู่ รูปแบบงาน (ฟรีแลนซ์ / ฟูลไทม์) และตำแหน่งที่ทำได้ — ใช้เวลาไม่ถึง 2 นาที</p></div></li>
      <li><span class="step-no">2</span><div><strong>กรอกบัญชีรับเงิน</strong><p>สำหรับรับรายได้จากการขายไฟล์ตามรอบโอน</p></div></li>
      <li><span class="step-no">3</span><div><strong>ลงขายไฟล์</strong><p>ทีมงานตรวจไฟล์ก่อนเผยแพร่ โดยปกติไม่เกิน 1–2 วันทำการ</p></div></li>
    </ol>
    <a class="btn btn-primary btn-lg" href="<?= e(url('account/provider.php?next=' . rawurlencode(url('account/products.php')))) ?>">กรอกข้อมูลผู้ให้บริการ</a>
    <a class="btn btn-ghost btn-lg" href="<?= e(url('shop.php')) ?>">ดูไฟล์ในร้าน</a>
  </div>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; exit; ?>
