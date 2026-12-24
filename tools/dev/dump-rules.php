<?php
// พิมพ์กฎภาษีของปีที่เปิดใช้งานเป็น JSON (ใช้กับ test)
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
echo json_encode(TaxRules::load(Database::pdo()), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
