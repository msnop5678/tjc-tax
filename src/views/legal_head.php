<?php
/** ส่วนหัวร่วมของหน้านโยบาย: ใช้ข้อมูลบริษัทจาก config ถ้ายังไม่ตั้งค่าจะแสดงข้อความเตือน */
$co = $GLOBALS['config']['company'];
$missing = '<mark>[ยังไม่ได้ตั้งค่า]</mark>';
$coName  = $co['name'] !== '' ? e($co['name']) : e($GLOBALS['config']['app_name']);
$coAddr  = $co['address'] !== '' ? e($co['address']) : $missing;
$coEmail = $co['email'] !== '' ? '<a href="mailto:' . e($co['email']) . '">' . e($co['email']) . '</a>' : $missing;
$updated = '11 ธันวาคม 2569';
require APP_ROOT . '/src/views/layout_top.php';
