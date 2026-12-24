# ข้อมูลอ้างอิง

## th_addresses.json
ตำบล/แขวง, อำเภอ/เขต, จังหวัด, รหัสไปรษณีย์ — แถวละ `[ตำบล, อำเภอ, จังหวัด, รหัสไปรษณีย์]`

- ที่มา: earthchie/jquery.Thailand.js (`jquery.Thailand.js/database/raw_database/raw_database.json`)
- สัญญาอนุญาต: WTFPL
- ตัดแถวที่ไม่มีรหัสไปรษณีย์ออก (43 แถว เช่น เกาะที่ไม่มีคนอาศัย)

## public/assets/banks/*.png
โลโก้ธนาคาร 200×200 ตั้งชื่อตามรหัสธนาคารใน `Shop::banks()` (เช่น KBANK.png) — ถ้าไม่มีไฟล์ ระบบจะแสดงวงกลมสีพร้อมอักษรย่อแทน

- ที่มา: casperstack/thai-banks-logo (`icons/`)
- สัญญาอนุญาต: ISC — โลโก้เป็นเครื่องหมายการค้าของแต่ละธนาคาร ใช้เพื่อระบุธนาคารเท่านั้น

## นำเข้าที่อยู่ (ล้างตารางเดิมแล้วใส่ใหม่):

```
php tools/setup/import-th-address.php
```
