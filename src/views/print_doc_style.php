<script<?= nonce_attr() ?>>document.addEventListener('click', function (e) { if (e.target.closest('[data-print]')) window.print(); });</script>
<style>
  /* เอกสารพิมพ์ A4 (50 ทวิ, ใบเสร็จรับเงิน) — inline เพราะหน้าเหล่านี้ใช้ CSP default-src 'none' (สคริปต์ได้เฉพาะที่มี nonce) */
  @page { size: A4; margin: 12mm; }
  body { font-family: "Sarabun", "TH Sarabun New", Tahoma, sans-serif; font-size: 13px; color: #000; margin: 0; background: #eee; }
  .sheet { width: 186mm; margin: 12px auto; background: #fff; padding: 10mm; box-sizing: border-box; border: 1px solid #ccc; position: relative; }
  h1 { font-size: 18px; text-align: center; margin: 0; }
  .sub { text-align: center; margin: 2px 0 10px; }
  .box { border: 1px solid #000; padding: 6px 8px; margin-bottom: 6px; }
  .row { display: flex; justify-content: space-between; gap: 12px; }
  .lbl { font-weight: bold; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #000; padding: 4px 6px; vertical-align: top; }
  th { background: #f3f3f3; font-weight: bold; }
  td.n { text-align: right; white-space: nowrap; }
  .sig { margin-top: 18px; display: flex; justify-content: flex-end; }
  .sig div { text-align: center; width: 60%; }
  .note { font-size: 11px; margin-top: 8px; }
  .warn { background: #fdecea; color: #a12; padding: 8px; margin-bottom: 8px; border: 1px solid #e5b5b0; }
  .stamp { position: absolute; top: 40%; left: 0; right: 0; text-align: center; font-size: 48px; font-weight: bold; color: rgba(180, 35, 42, .25); transform: rotate(-18deg); pointer-events: none; }
  .toolbar { text-align: center; margin: 12px; }
  @media print { body { background: #fff; } .sheet { border: 0; margin: 0; width: auto; padding: 0; } .toolbar, .warn { display: none; } }
</style>
