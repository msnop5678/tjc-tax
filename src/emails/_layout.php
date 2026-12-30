<?php /** @var string $subject @var string $preheader @var string $content */ ?>
<!DOCTYPE html>
<html lang="th">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e($subject) ?></title></head>
<body style="margin:0;padding:0;background:#f6f7f9;font-family:Tahoma,'Segoe UI',Arial,sans-serif;color:#1c2430;">
<span style="display:none;max-height:0;overflow:hidden;opacity:0;"><?= e($preheader ?: $subject) ?></span>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f7f9;padding:24px 12px;">
  <tr><td align="center">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #e3e7ec;border-radius:12px;">
      <tr><td style="padding:20px 28px;border-bottom:1px solid #e3e7ec;">
        <a href="<?= e(abs_url('')) ?>" style="text-decoration:none;color:#056aa8;font-weight:bold;font-size:18px;"><img src="<?= e(abs_url('assets/img/logo-email.png')) ?>" width="28" height="28" alt="" style="vertical-align:middle;border:0;margin-right:8px;"><?= e($GLOBALS['config']['app_name']) ?></a>
      </td></tr>
      <tr><td style="padding:24px 28px;font-size:15px;line-height:1.7;">
<?= $content ?>
      </td></tr>
      <tr><td style="padding:16px 28px;border-top:1px solid #e3e7ec;font-size:12px;color:#6b7686;line-height:1.6;">
        อีเมลนี้ส่งอัตโนมัติจาก <?= e($GLOBALS['config']['app_name']) ?> กรุณาอย่าตอบกลับ<br>
        <a href="<?= e(abs_url('account/')) ?>" style="color:#6b7686;">บัญชีของฉัน</a>
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
