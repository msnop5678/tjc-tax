<?php
/**
 * ฟอร์มจัดการสินค้าของแอดมิน (ใช้ทั้งในรายการสินค้าและหน้ารายละเอียด) — ส่งไป admin/product.php
 * @var array $pa สินค้า (ต้องมี id, status) @var string $paBack หน้าที่จะกลับไปหลังทำเสร็จ (path ใต้ url())
 */
$paActs = Shop::adminActionsFor($pa['status']);
usort($paActs, fn($a, $b) => (int) Shop::ADMIN_ACTIONS[$a][3] <=> (int) Shop::ADMIN_ACTIONS[$b][3]);   // คำสั่งที่กดได้เลยมาก่อน
?>
<?php if (!$paActs): ?>
  <p class="muted small pa-none"><?= $pa['status'] === 'rejected' ? 'รอผู้ขายแก้ไขและส่งตรวจใหม่' : ($pa['status'] === 'draft' ? 'ผู้ขายยังไม่ส่งตรวจ' : 'ไม่มีคำสั่งสำหรับสถานะนี้') ?></p>
<?php else: ?>
<div class="pa-forms">
  <?php foreach ($paActs as $paAct): [$paLabel, , , $paNeed] = Shop::ADMIN_ACTIONS[$paAct]; ?>
    <form method="post" action="<?= e(url('admin/product.php')) ?>" class="pa-form pa-<?= e($paAct) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int) $pa['id'] ?>">
      <input type="hidden" name="back" value="<?= e($paBack) ?>">
      <?php if ($paNeed): ?>
        <label class="sr-only" for="pa-r-<?= e($paAct) ?>-<?= (int) $pa['id'] ?>">เหตุผล</label>
        <input type="text" id="pa-r-<?= e($paAct) ?>-<?= (int) $pa['id'] ?>" name="reason" maxlength="500" required minlength="5"
               placeholder="<?= $paAct === 'suspend' ? 'เหตุผลที่ระงับ เช่น ละเมิดลิขสิทธิ์ / มีผู้ร้องเรียน' : 'สิ่งที่ผู้ขายต้องแก้ เช่น รูปตัวอย่างไม่ตรงกับไฟล์' ?>">
      <?php endif; ?>
      <button class="btn btn-sm <?= $paAct === 'suspend' ? 'btn-danger' : ($paAct === 'reinstate' ? 'btn-primary' : 'btn-ghost') ?>" name="action" value="<?= e($paAct) ?>"><?= e($paLabel) ?></button>
    </form>
  <?php endforeach; ?>
  <p class="muted small">ผู้ขายจะได้รับอีเมลแจ้งพร้อมเหตุผล และระบบบันทึกประวัติไว้ทุกครั้ง</p>
</div>
<?php endif; ?>
