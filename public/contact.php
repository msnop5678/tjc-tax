<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$topics = contact_topics();
const CONTACT_LIMIT_PER_HOUR = 5;   // ต่อ IP

$me = Auth::user();
$f = ['name' => $me['display_name'] ?? '', 'email' => ($me && Auth::hasEmail($me['email'])) ? $me['email'] : '', 'phone' => '', 'topic' => input('topic', 'general'), 'message' => ''];
$errors = [];

if (is_post()) {
    verify_csrf();
    if (input('website') !== '') redirect(url('contact.php?sent=1'));   // honeypot
    $f = [
        'name'    => str_limit(input('name'), 150),
        'email'   => str_limit(mb_strtolower(input('email')), 191),
        'phone'   => str_limit(input('phone'), 30),
        'topic'   => input('topic'),
        'message' => str_limit(input('message'), 5000),
    ];
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if ($f['name'] === '') $errors['name'] = 'กรุณากรอกชื่อ';
    if ($f['email'] === '' && $f['phone'] === '') $errors['email'] = 'กรุณากรอกอีเมลหรือเบอร์โทรอย่างน้อย 1 ช่อง เพื่อให้เราติดต่อกลับได้';
    if ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'อีเมลไม่ถูกต้อง';
    if ($f['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{9,20}$/', $f['phone'])) $errors['phone'] = 'รูปแบบเบอร์โทรไม่ถูกต้อง';
    if (!isset($topics[$f['topic']])) $errors['topic'] = 'กรุณาเลือกเรื่อง';
    if (mb_strlen($f['message']) < 10) $errors['message'] = 'กรุณาเขียนรายละเอียดอย่างน้อย 10 ตัวอักษร';
    if (empty($_POST['consent'])) $errors['consent'] = 'กรุณายินยอมให้เราใช้ข้อมูลนี้เพื่อติดต่อกลับ';

    $pdo = Database::pdo();
    $st = $pdo->prepare('SELECT COUNT(*) FROM contact_messages WHERE ip = ? AND created_at > NOW() - INTERVAL 1 HOUR');
    $st->execute([$ip]);
    if ($st->fetchColumn() >= CONTACT_LIMIT_PER_HOUR) $errors['form'] = 'ส่งข้อความบ่อยเกินไป กรุณาลองใหม่ในอีก 1 ชั่วโมง';

    if (!$errors) {
        $pdo->prepare('INSERT INTO contact_messages (user_id, name, email, phone, topic, message, ip) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$me['id'] ?? null, $f['name'], $f['email'] ?: null, $f['phone'] ?: null, $f['topic'], $f['message'], $ip]);
        Notify::contactMessage($f + ['topic_label' => $topics[$f['topic']]]);
        redirect(url('contact.php?sent=1'));
    }
}

$co = $GLOBALS['config']['company'];
$err = fn(string $k) => isset($errors[$k]) ? '<em class="error">' . e($errors[$k]) . '</em>' : '';
$pageTitle = 'ติดต่อเรา';
$pageDescription = 'ติดต่อทีมงาน สอบถามเรื่องคำสั่งซื้อ การขายไฟล์ การลงโปรไฟล์สำนักงานบัญชี หรือแจ้งปัญหาการใช้งาน';
require APP_ROOT . '/src/views/layout_top.php';
?>
<section class="page-hero"><div class="container">
  <h1>ติดต่อเรา</h1>
  <p>มีคำถามหรือพบปัญหา ส่งข้อความถึงทีมงานได้เลย เราจะตอบกลับภายใน 1–2 วันทำการ</p>
</div></section>
<div class="container narrow-lg">
  <?php if (input('sent')): ?>
    <div class="alert alert-success">ส่งข้อความเรียบร้อย ขอบคุณที่ติดต่อเรา ทีมงานจะติดต่อกลับโดยเร็วที่สุด</div>
  <?php endif; ?>
  <?php if (isset($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
  <form method="post" class="card form-stack" novalidate>
    <?= csrf_field() ?>
    <div class="hp" aria-hidden="true"><label>เว็บไซต์<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <label class="field"><span>เรื่อง</span>
      <select name="topic">
        <?php foreach ($topics as $k => $label): ?>
          <option value="<?= e($k) ?>" <?= $f['topic'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select><?= $err('topic') ?></label>
    <label class="field"><span>ชื่อ</span><input type="text" name="name" value="<?= e($f['name']) ?>" maxlength="150" required><?= $err('name') ?></label>
    <div class="grid-2">
      <label class="field"><span>อีเมล</span><input type="email" name="email" value="<?= e($f['email']) ?>" maxlength="191"><?= $err('email') ?></label>
      <label class="field"><span>เบอร์โทร</span><input type="tel" name="phone" value="<?= e($f['phone']) ?>" maxlength="30"><?= $err('phone') ?></label>
    </div>
    <label class="field"><span>รายละเอียด</span><textarea name="message" rows="6" maxlength="5000" required placeholder="ถ้าเกี่ยวกับคำสั่งซื้อ กรุณาใส่เลขที่คำสั่งซื้อด้วย"><?= e($f['message']) ?></textarea><?= $err('message') ?></label>
    <label class="check small"><input type="checkbox" name="consent" value="1" <?= !empty($_POST['consent']) ? 'checked' : '' ?>>
      <span>ยินยอมให้เก็บข้อมูลนี้เพื่อตอบกลับข้อความ ตาม<a href="<?= e(url('privacy.php')) ?>" target="_blank">นโยบายความเป็นส่วนตัว</a></span></label>
    <?= $err('consent') ?>
    <button class="btn btn-primary btn-block">ส่งข้อความ</button>
  </form>
  <?php if ($co['email'] !== '' || $co['address'] !== ''): ?>
    <div class="card small">
      <strong><?= e($co['name'] ?: $GLOBALS['config']['app_name']) ?></strong>
      <?php if ($co['address'] !== ''): ?><br><?= e($co['address']) ?><?php endif; ?>
      <?php if ($co['email'] !== ''): ?><br>อีเมล: <a class="pill-link is-out" href="mailto:<?= e($co['email']) ?>"><?= e($co['email']) ?></a><?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/src/views/layout_bottom.php'; ?>
