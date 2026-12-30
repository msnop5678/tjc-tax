// สคริปต์ทั่วไปของทุกหน้า
// ปุ่มรูปตา แสดง/ซ่อน รหัสผ่าน — ใส่ให้ทุกช่องรหัสผ่านอัตโนมัติ (ไม่ต้องเขียนปุ่มในแต่ละหน้า)
var PW_EYE = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
var PW_EYE_OFF = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.6 10.6 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.9 8.4 2 12 2 12s3.6 7 10 7a9.7 9.7 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
function tjcPasswordToggles(root) {
  root.querySelectorAll('input[type="password"]').forEach(function (input) {
    var wrap = input.parentNode;
    if (!wrap.classList.contains('pw-input')) {
      wrap = document.createElement('span');
      wrap.className = 'pw-input';
      input.parentNode.insertBefore(wrap, input);
      wrap.appendChild(input);
    }
    var btn = wrap.querySelector('.pw-toggle');
    if (!btn) { btn = document.createElement('button'); btn.type = 'button'; btn.className = 'pw-toggle'; wrap.appendChild(btn); }
    btn.innerHTML = PW_EYE;
    btn.setAttribute('aria-label', 'แสดงรหัสผ่าน');
    btn.setAttribute('aria-pressed', 'false');
  });
}
document.addEventListener('DOMContentLoaded', function () { tjcPasswordToggles(document); });
document.addEventListener('click', function (ev) {
  var btn = ev.target.closest && ev.target.closest('.pw-toggle');
  if (!btn) return;
  ev.preventDefault();   // ปุ่มอยู่ใน <label> — ไม่ให้ส่งคลิกต่อ
  var input = btn.parentNode.querySelector('input');
  var show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  btn.innerHTML = show ? PW_EYE_OFF : PW_EYE;
  btn.setAttribute('aria-label', show ? 'ซ่อนรหัสผ่าน' : 'แสดงรหัสผ่าน');
  btn.setAttribute('aria-pressed', show ? 'true' : 'false');
  input.focus();
});

// แทน onclick/onchange ในหน้า (Content-Security-Policy ไม่อนุญาตสคริปต์ที่เขียนใน attribute)
//   data-confirm="ข้อความ"   ถามยืนยันก่อนกดปุ่ม/ลิงก์
//   data-autosubmit          เปลี่ยนค่าแล้วส่งฟอร์มทันที
//   data-print               ปุ่มพิมพ์หน้า
//   data-toggle="id"         checkbox ซ่อน/แสดงกล่อง id
//   data-gallery="id"        ปุ่มรูปย่อ → เปลี่ยนรูปใหญ่ (ใช้ data-src)
//   form[data-nosubmit]      ฟอร์มที่คำนวณในหน้า ไม่ส่งไปเซิร์ฟเวอร์
document.addEventListener('click', function (ev) {
  var t = ev.target.closest ? ev.target : null;
  if (!t) return;
  var c = t.closest('[data-confirm]');
  if (c && !c.disabled) {
    // กล่องยืนยันตามธีมเว็บ (แทน window.confirm) — ยืนยันแล้วค่อยส่งฟอร์ม/ไปลิงก์ต่อ
    ev.preventDefault(); ev.stopImmediatePropagation();
    tjcConfirm(c.dataset.confirm, c.dataset.confirmTitle, c.dataset.confirmOk).then(function (yes) {
      if (!yes) return;
      if (c.form) { c.form.requestSubmit ? c.form.requestSubmit(c.type === 'submit' ? c : undefined) : c.form.submit(); }
      else if (c.href) { window.location.href = c.href; }
    });
    return;
  }
  if (t.closest('[data-print]')) { ev.preventDefault(); window.print(); return; }
  var g = t.closest('[data-gallery]');
  if (g) { var img = document.getElementById(g.dataset.gallery); if (img) img.src = g.dataset.src; }
}, true);
document.addEventListener('change', function (ev) {
  var el = ev.target;
  if (el.matches && el.matches('[data-autosubmit]') && el.form) {
    var send = function () { if (el.form.requestSubmit) el.form.requestSubmit(); else el.form.submit(); };
    // data-confirm-change="… {from} … {to}": ถามยืนยันก่อน ยกเลิก = คืนค่าเดิม (data-current)
    if (el.dataset.confirmChange) {
      var label = function (v) { var o = Array.prototype.find.call(el.options || [], function (x) { return x.value === v; }); return o ? o.textContent.trim() : v; };
      var msg = el.dataset.confirmChange.replace('{from}', label(el.dataset.current || '')).replace('{to}', label(el.value));
      tjcConfirm(msg, el.dataset.confirmTitle, el.dataset.confirmOk).then(function (yes) {
        if (yes) { el.dataset.current = el.value; send(); } else { el.value = el.dataset.current || el.value; }
      });
    } else send();
  }
  if (el.matches && el.matches('[data-toggle]')) {
    var box = document.getElementById(el.dataset.toggle);
    if (box) box.hidden = !el.checked;
  }
});
document.addEventListener('submit', function (ev) {
  if (ev.target.matches && ev.target.matches('form[data-nosubmit]')) ev.preventDefault();
});

// เมนูด้านซ้าย: จำ/คืนตำแหน่งเลื่อนอยู่ใน src/views/side_nav_scroll.php (ต้องทำทันทีก่อนแสดงผล จึงไม่อยู่ในไฟล์นี้)

// ช่องเลือกธนาคารพร้อมไอคอน: แปลง <select class="bank-select"> เป็นรายการแบบมีไอคอน
// (select เดิมยังอยู่และเป็นตัวส่งค่าในฟอร์ม ถ้าปิด JavaScript ก็ยังใช้ได้ตามปกติ)
document.addEventListener('DOMContentLoaded', function () {
  var uid = 0;
  function icon(opt) {
    var d = opt.dataset;
    if (d.logo) { var img = document.createElement('img'); img.className = 'bank-ico'; img.src = d.logo; img.alt = ''; return img; }
    var s = document.createElement('span');
    s.className = 'bank-ico' + (opt.value ? '' : ' is-empty');
    s.setAttribute('aria-hidden', 'true');
    if (opt.value) { s.style.background = d.bg; s.style.color = d.fg; s.textContent = d.short; s.dataset.len = String((d.short || '').length); }
    return s;
  }
  function fill(el, opt) {
    el.textContent = '';
    el.appendChild(icon(opt));
    var t = document.createElement('span'); t.className = 'bank-name'; t.textContent = opt.textContent; el.appendChild(t);
  }

  document.querySelectorAll('select.bank-select').forEach(function (sel) {
    var id = 'bankpick' + (++uid);
    var wrap = document.createElement('div'); wrap.className = 'bank-picker';
    var btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'bank-picker-btn';
    btn.setAttribute('aria-haspopup', 'listbox'); btn.setAttribute('aria-expanded', 'false'); btn.setAttribute('aria-controls', id);
    var label = sel.closest('label') && sel.closest('label').querySelector('span');
    if (label) { label.id = label.id || id + '-label'; btn.setAttribute('aria-labelledby', label.id + ' ' + id + '-value'); }
    var value = document.createElement('span'); value.className = 'bank-picker-value'; value.id = id + '-value';
    btn.appendChild(value);
    var list = document.createElement('ul');
    list.id = id; list.className = 'bank-picker-list'; list.setAttribute('role', 'listbox'); list.tabIndex = -1; list.hidden = true;
    if (label) list.setAttribute('aria-labelledby', label.id);

    var items = [];
    Array.prototype.forEach.call(sel.options, function (opt, i) {
      if (!opt.value) return;                       // "เลือกธนาคาร" ไม่ต้องอยู่ในรายการ
      var li = document.createElement('li');
      li.id = id + '-o' + i; li.setAttribute('role', 'option'); li.dataset.index = String(i);
      fill(li, opt);
      list.appendChild(li); items.push(li);
    });

    function sync() {
      fill(value, sel.options[sel.selectedIndex] || sel.options[0]);
      items.forEach(function (li) { li.setAttribute('aria-selected', String(+li.dataset.index === sel.selectedIndex)); });
    }
    var active = -1;
    function setActive(n) {
      if (!items.length) return;
      active = Math.max(0, Math.min(items.length - 1, n));
      items.forEach(function (li, k) { li.classList.toggle('is-active', k === active); });
      list.setAttribute('aria-activedescendant', items[active].id);
      items[active].scrollIntoView({ block: 'nearest' });
    }
    function open() {
      list.hidden = false; btn.setAttribute('aria-expanded', 'true'); wrap.classList.add('is-open');
      var cur = items.findIndex(function (li) { return +li.dataset.index === sel.selectedIndex; });
      setActive(cur < 0 ? 0 : cur); list.focus();
    }
    function close(focusBtn) {
      list.hidden = true; btn.setAttribute('aria-expanded', 'false'); wrap.classList.remove('is-open');
      if (focusBtn) btn.focus();
    }
    function choose(n) {
      sel.selectedIndex = +items[n].dataset.index;
      sel.dispatchEvent(new Event('change', { bubbles: true }));
      sync(); close(true);
    }

    btn.addEventListener('click', function (ev) { ev.preventDefault(); list.hidden ? open() : close(true); });
    btn.addEventListener('keydown', function (ev) {
      if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') { ev.preventDefault(); open(); }
    });
    list.addEventListener('keydown', function (ev) {
      if (ev.key === 'ArrowDown') { ev.preventDefault(); setActive(active + 1); }
      else if (ev.key === 'ArrowUp') { ev.preventDefault(); setActive(active - 1); }
      else if (ev.key === 'Home') { ev.preventDefault(); setActive(0); }
      else if (ev.key === 'End') { ev.preventDefault(); setActive(items.length - 1); }
      else if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); choose(active); }
      else if (ev.key === 'Escape') { ev.preventDefault(); close(true); }
      else if (ev.key === 'Tab') { close(false); }
    });
    list.addEventListener('click', function (ev) {
      ev.preventDefault();   // อยู่ใน <label>: ไม่งั้นเบราว์เซอร์กดช่องให้อีกครั้ง แล้วรายการเด้งขึ้นมาซ้ำ
      var li = ev.target.closest('li[role=option]');
      if (li) choose(items.indexOf(li));
    });
    list.addEventListener('mousemove', function (ev) {
      var li = ev.target.closest('li[role=option]');
      if (li && items.indexOf(li) !== active) setActive(items.indexOf(li));
    });
    document.addEventListener('click', function (ev) { if (!wrap.contains(ev.target) && !list.hidden) close(false); });
    sel.addEventListener('focus', function () { btn.focus(); });

    sel.classList.add('is-enhanced'); sel.tabIndex = -1; sel.setAttribute('aria-hidden', 'true');
    sel.parentNode.insertBefore(wrap, sel);   // อยู่ก่อน select: คลิกชื่อช่อง (label) จึงเปิดรายการนี้ ไม่ใช่ของเบราว์เซอร์
    wrap.appendChild(btn); wrap.appendChild(list);
    sync();
  });
});

// แถบความแข็งแรงของรหัสผ่าน (แค่คำแนะนำ ไม่ได้บังคับ)
document.addEventListener('DOMContentLoaded', function () {
  var input = document.getElementById('new_password');
  var bar = document.getElementById('pw-meter-bar');
  var text = document.getElementById('pw-meter-text');
  if (!input || !bar || !text) return;
  var levels = [
    ['', 'อย่างน้อย 8 ตัวอักษร ผสมตัวพิมพ์ใหญ่ ตัวเลข หรือสัญลักษณ์จะปลอดภัยขึ้น'],
    ['weak', 'อ่อน — สั้นเกินไปหรือเดาง่าย'],
    ['fair', 'พอใช้ — ลองเพิ่มความยาวหรือสัญลักษณ์'],
    ['good', 'ดี'],
    ['strong', 'แข็งแรงมาก']
  ];
  input.addEventListener('input', function () {
    var v = input.value, score = 0;
    if (v.length >= 8) score++;
    if (v.length >= 12) score++;
    if (/[a-z]/.test(v) && /[A-Z]/.test(v)) score++;
    if (/\d/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;
    if (/^(.)\1+$/.test(v) || /^(1234|abcd|pass|qwer)/i.test(v)) score = 1;
    var lvl = v === '' ? 0 : v.length < 8 ? 1 : Math.min(4, Math.max(1, score - 1));
    bar.className = levels[lvl][0];
    text.textContent = levels[lvl][1];
    // เช็กลิสต์ทีละข้อ (หน้ารหัสผ่าน)
    var rules = { len8: v.length >= 8, len12: v.length >= 12, digit: /\d/.test(v), 'case': /[a-z]/.test(v) && /[A-Z]/.test(v), symbol: /[^A-Za-z0-9]/.test(v) };
    document.querySelectorAll('#pw-checks [data-rule]').forEach(function (li) { li.classList.toggle('is-ok', !!rules[li.dataset.rule]); });
    matchCheck();
  });
  var conf = document.getElementById('new_password_confirm'), match = document.getElementById('pw-match');
  function matchCheck() {
    if (!conf || !match) return;
    var same = conf.value !== '' && conf.value === input.value;
    match.textContent = conf.value === '' ? '' : same ? '✓ ตรงกัน' : 'ยังไม่ตรงกัน';
    match.className = 'pw-match ' + (conf.value === '' ? '' : same ? 'is-ok' : 'is-no');
  }
  if (conf) conf.addEventListener('input', matchCheck);
});

// หน้าโปรไฟล์: ตัวนับตัวอักษร + ตัวอย่างชื่อแบบสด + ดูรูปก่อนอัปโหลด
document.addEventListener('input', function (ev) {
  var t = ev.target;
  if (t.dataset && t.dataset.count) {
    var c = document.getElementById(t.dataset.count);
    if (c) c.textContent = t.value.length + '/' + (t.maxLength > 0 ? t.maxLength : '');
  }
  if (t.hasAttribute && t.hasAttribute('data-preview-name')) {
    document.querySelectorAll('[data-preview-out]').forEach(function (o) { o.textContent = t.value.trim() || '—'; });
  }
});
document.addEventListener('change', function (ev) {
  var t = ev.target;
  if (!t.hasAttribute || !t.hasAttribute('data-avatar-input') || !t.files || !t.files[0] || !window.URL) return;
  var src = URL.createObjectURL(t.files[0]);
  document.querySelectorAll('.set-avatar, .set-avatar-sm').forEach(function (av) {
    av.classList.add('has-img');
    av.textContent = '';
    var img = document.createElement('img');
    img.src = src; img.alt = '';
    av.appendChild(img);
  });
  var lbl = t.closest('label');
  if (lbl && lbl.lastChild && lbl.lastChild.nodeType === 3) lbl.lastChild.textContent = 'เลือกรูปแล้ว — กดบันทึก';
});

// ช่องเลือกไฟล์: ปุ่มภาษาไทยและชื่อไฟล์ที่เลือก (ไม่มี JavaScript ก็ยังใช้ปุ่มของเบราว์เซอร์ได้)
document.querySelectorAll('.field input[type="file"]').forEach(function (input) {
  var box = document.createElement('span'), btn = document.createElement('span'), name = document.createElement('span');
  box.className = 'file-pick';
  btn.className = 'btn btn-ghost btn-sm';
  btn.textContent = input.multiple ? 'เลือกรูป' : 'เลือกไฟล์';
  name.className = 'file-pick-name';
  btn.setAttribute('aria-hidden', 'true');
  name.setAttribute('aria-hidden', 'true');
  input.parentNode.insertBefore(box, input);
  box.append(input, btn, name);
  function show() {
    var names = Array.prototype.map.call(input.files, function (f) { return f.name; });
    box.classList.toggle('has-file', names.length > 0);
    name.textContent = names.length > 1 ? names.length + ' ไฟล์: ' + names.join(', ') : names[0] || 'ยังไม่ได้เลือก หรือลากไฟล์มาวางที่นี่';
  }
  input.addEventListener('change', show);
  window.addEventListener('pageshow', show);
  show();
});

// ฟอร์มข้อมูลผู้ให้บริการ: รหัสไปรษณีย์ → จังหวัด / อำเภอ / ตำบล และตัวอย่างข้อมูลแบบสด
document.addEventListener('DOMContentLoaded', function () {
  var form = document.getElementById('provider-form');
  if (!form) return;
  var box = form.querySelector('.pv-addr');
  var zip = form.elements.postcode, prov = form.elements.province, dist = form.elements.district, sub = form.elements.subdistrict;
  var hint = form.querySelector('.pv-zip-hint');
  var rows = [], lastZip = null;

  function uniq(a) { return a.filter(function (v, i) { return a.indexOf(v) === i; }); }
  function fillSelect(sel, values, placeholder) {
    var keep = sel.value;
    sel.textContent = '';
    var o = document.createElement('option'); o.value = ''; o.textContent = placeholder; sel.appendChild(o);
    values.forEach(function (v) { var op = document.createElement('option'); op.value = v; op.textContent = v; sel.appendChild(op); });
    sel.value = values.indexOf(keep) >= 0 ? keep : (values.length === 1 ? values[0] : '');
  }
  function cascade(from) {
    if (from <= 0) fillSelect(prov, uniq(rows.map(function (r) { return r.province; })), rows.length ? '— เลือกจังหวัด —' : '— กรอกรหัสไปรษณีย์ก่อน —');
    var r1 = rows.filter(function (r) { return r.province === prov.value; });
    if (from <= 1) fillSelect(dist, uniq(r1.map(function (r) { return r.district; })), '— เลือก —');
    var r2 = r1.filter(function (r) { return r.district === dist.value; });
    fillSelect(sub, uniq(r2.map(function (r) { return r.subdistrict; })), '— เลือก —');
    preview();
  }
  function lookup() {
    var z = zip.value.replace(/\D/g, '');
    if (z === lastZip) return;
    lastZip = z;
    if (z.length !== 5) { rows = []; hint.textContent = ''; cascade(0); return; }
    hint.textContent = 'กำลังค้นหา…';
    fetch(box.dataset.api + '?zip=' + z).then(function (r) { return r.json(); }).then(function (j) {
      if (j.zip !== zip.value.replace(/\D/g, '')) return;   // พิมพ์เปลี่ยนไปแล้ว
      rows = j.items || [];
      hint.textContent = rows.length ? '' : 'ไม่พบรหัสไปรษณีย์นี้';
      cascade(0);
    }).catch(function () { hint.textContent = 'ค้นหาไม่สำเร็จ ลองใหม่อีกครั้ง'; });
  }
  zip.addEventListener('input', lookup);
  prov.addEventListener('change', function () { cascade(1); });
  dist.addEventListener('change', function () { cascade(2); });
  sub.addEventListener('change', preview);
  if (zip.value) {   // โหลดตัวเลือกจริงจากเซิร์ฟเวอร์ ให้ค่าเดิมยังเลือกอยู่
    var z0 = zip.value.replace(/\D/g, '');
    fetch(box.dataset.api + '?zip=' + z0).then(function (r) { return r.json(); }).then(function (j) { rows = j.items || []; lastZip = z0; });
  }

  // ---- ตัวอย่างข้อมูล ----
  function $(id) { return document.getElementById(id); }
  function setText(id, t) { var el = $(id); if (el) el.textContent = t; }
  function maskId(v) {
    v = v.replace(/\D/g, '');
    if (!v) return '—';
    if (v.length < 13) return v.slice(0, 1) + (v.length > 1 ? '-' + v.slice(1, 5) : '') + (v.length > 5 ? '-xxxxx' : '');
    return v[0] + '-' + v.slice(1, 5) + '-xxxxx-xx-' + v[12];
  }
  function preview() {
    var f = form.elements;
    var first = f.first_name.value.trim(), last = f.last_name.value.trim();
    setText('pv-public-name', first ? first + (last ? ' ' + last.charAt(0) + '.' : '') : (document.getElementById('pv-public-name').dataset.fallback || ''));
    setText('pv-avatar', (first || '?').charAt(0));
    setText('pv-public-area', prov.value || 'จังหวัด');
    setText('pv-fullname', (f.title.value + first + ' ' + last).trim() || '—');
    setText('pv-id', maskId(f.national_id.value));
    var bkk = prov.value === 'กรุงเทพมหานคร';
    var parts = [f.address_line.value.trim()];
    if (sub.value) parts.push((bkk ? 'แขวง' : 'ตำบล') + sub.value);
    if (dist.value) parts.push((bkk ? 'เขต' : 'อำเภอ') + dist.value);
    if (prov.value) parts.push((bkk ? '' : 'จังหวัด') + prov.value);
    if (zip.value) parts.push(zip.value);
    setText('pv-address', parts.filter(Boolean).join(' ') || '—');

    var work = form.querySelector('input[name=work_type]:checked'), w = $('pv-work');
    w.textContent = '';
    var span = document.createElement('span');
    if (work) { span.className = 'work-badge work-' + work.value; span.textContent = work.dataset.label; }
    else { span.className = 'muted small'; span.textContent = 'ยังไม่ได้เลือกรูปแบบงาน'; }
    w.appendChild(span);

    var list = $('pv-positions'); list.textContent = '';
    var checked = form.querySelectorAll('input[name="positions[]"]:checked');
    if (!checked.length) { var m = document.createElement('span'); m.className = 'muted small'; m.textContent = 'ยังไม่ได้เลือกตำแหน่ง'; list.appendChild(m); }
    checked.forEach(function (c) { var s = document.createElement('span'); s.className = 'chip'; s.textContent = c.dataset.label; list.appendChild(s); });
  }
  form.addEventListener('input', preview);
  form.addEventListener('change', preview);
});

// หน้าแรก: ภาพประกอบ 3D เอียงตามเมาส์แบบนุ่ม ๆ (ค่อย ๆ ไหลเข้าหาตำแหน่งเป้าหมาย) — ปิดเมื่อผู้ใช้ตั้งค่าลดการเคลื่อนไหว
document.addEventListener('DOMContentLoaded', function () {
  var art = document.querySelector('.hero-3d');
  if (!art || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  var svg = art.querySelector('svg'), hero = art.closest('.hero') || art;
  var tx = 0, ty = 0, x = 0, y = 0, raf = 0;
  function tick() {
    x += (tx - x) * 0.07; y += (ty - y) * 0.07;
    svg.style.setProperty('--ry', (x * 9).toFixed(2));
    svg.style.setProperty('--rx', (-y * 6).toFixed(2));
    svg.style.setProperty('--px', x.toFixed(3));
    svg.style.setProperty('--py', y.toFixed(3));
    raf = Math.abs(tx - x) + Math.abs(ty - y) > 0.002 ? requestAnimationFrame(tick) : 0;
  }
  function aim(nx, ny) { tx = Math.max(-1, Math.min(1, nx)); ty = Math.max(-1, Math.min(1, ny)); if (!raf) raf = requestAnimationFrame(tick); }
  hero.addEventListener('pointermove', function (ev) {
    if (ev.pointerType !== 'mouse') return;
    var r = art.getBoundingClientRect();
    aim((ev.clientX - (r.left + r.width / 2)) / (r.width / 1.2), (ev.clientY - (r.top + r.height / 2)) / (r.height / 1.2));
  });
  hero.addEventListener('pointerleave', function () { aim(0, 0); });
});

// เลื่อนถึงแล้วค่อยโผล่ (.rv) + การ์ดเอียง 3D ตามเมาส์ (.tilt) — ปิดเมื่อผู้ใช้ตั้งค่าลดการเคลื่อนไหว
(function () {
  if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  document.documentElement.classList.add('has-reveal');
  document.addEventListener('DOMContentLoaded', function () {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); } });
    }, { threshold: 0.15, rootMargin: '0px 0px -40px 0px' });
    document.querySelectorAll('.rv').forEach(function (el) { io.observe(el); });
    // เล่นจบแล้วปลดอนิเมชันออก (กันเล่นซ้ำเมื่อชิ้นงานมีอนิเมชันอื่นมาแทนชั่วคราว)
    document.addEventListener('animationend', function (ev) {
      if (ev.animationName === 'rv-in' && ev.target.classList.contains('rv')) ev.target.classList.add('rv-done');
    });

    // ตัวเลขนับขึ้นจาก 0 (เช่น จำนวนผลการค้นหา)
    document.querySelectorAll('.count-up').forEach(function (el) {
      var to = parseInt(el.dataset.count, 10) || 0, t0 = performance.now(), dur = Math.min(1200, 400 + to * 40);
      if (to < 2) return;
      (function step(now) {
        var k = Math.min(1, (now - t0) / dur);
        el.textContent = Math.round(to * (1 - Math.pow(1 - k, 3))).toLocaleString('th-TH');
        if (k < 1) requestAnimationFrame(step);
      })(t0);
    });

    window.tjcTilt = function (root) { root.querySelectorAll('.tilt, .tilt-card').forEach(function (card) {
      var host = card.closest('a') || card;
      host.addEventListener('pointermove', function (ev) {
        if (ev.pointerType !== 'mouse') return;
        var r = card.getBoundingClientRect();
        var nx = (ev.clientX - r.left) / r.width, ny = (ev.clientY - r.top) / r.height;
        card.classList.add('is-tilting');
        card.style.setProperty('--ry', ((nx - 0.5) * 16).toFixed(2));
        card.style.setProperty('--rx', ((0.5 - ny) * 12).toFixed(2));
        card.style.setProperty('--gx', (nx * 100).toFixed(1) + '%');
        card.style.setProperty('--gy', (ny * 100).toFixed(1) + '%');
      });
      host.addEventListener('pointerleave', function () {
        card.classList.remove('is-tilting');
        card.style.setProperty('--rx', 0); card.style.setProperty('--ry', 0);
      });
    }); };
    window.tjcTilt(document);
  });
})();

// ตารางแอดมินแบบการ์ดบนมือถือ: ใส่ชื่อคอลัมน์ให้แต่ละช่อง (CSS แสดงผ่าน td::before) — เรียกซ้ำหลังเปลี่ยนเนื้อหาแบบไม่โหลดหน้า
document.addEventListener('DOMContentLoaded', function () { tjcLabelTables(document); tjcShowTab(); });
// มือถือ: แท็บหลังบ้านอยู่แถวเดียวและเลื่อนได้ — เลื่อนให้เห็นแท็บที่เลือกอยู่
function tjcShowTab() {
  document.querySelectorAll('.adm-subtabs .active, .tabs > .active, [data-swap] > .active, .work-tabs > .active').forEach(function (a) {
    var box = a.parentNode;
    box.scrollLeft += a.getBoundingClientRect().left - box.getBoundingClientRect().left - (box.clientWidth - a.offsetWidth) / 2;
  });
}
function tjcLabelTables(root) {
  root.querySelectorAll('.adm-cards table').forEach(function (t) {
    var heads = Array.prototype.map.call(t.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
    t.querySelectorAll('tbody tr').forEach(function (tr) {
      if (tr.cells.length !== heads.length) return;
      Array.prototype.forEach.call(tr.cells, function (td, i) { if (heads[i]) td.setAttribute('data-label', heads[i]); });
    });
  });
}
// ===== กล่องยืนยัน / แจ้งเตือน ตามธีมเว็บ + ฟอร์มที่ส่งโดยไม่โหลดหน้าใหม่ =====
function tjcConfirm(message, title, okLabel) {
  return new Promise(function (resolve) {
    var d = document.getElementById('tjc-confirm');
    if (!d) {
      d = document.createElement('dialog');
      d.id = 'tjc-confirm';
      d.className = 'tjc-dialog';
      d.setAttribute('aria-labelledby', 'tjc-confirm-title');
      d.innerHTML = '<div class="tjc-dialog-ico" aria-hidden="true">?</div><h2 id="tjc-confirm-title"></h2><p class="tjc-dialog-msg"></p>' +
        '<div class="tjc-dialog-actions"><button type="button" class="btn btn-ghost" value="no">ยกเลิก</button><button type="button" class="btn btn-primary" value="yes"></button></div>';
      document.body.appendChild(d);
      d.addEventListener('click', function (e) {
        if (e.target === d) d.close('no');   // กดพื้นหลัง = ยกเลิก
        var b = e.target.closest('button[value]');
        if (b) d.close(b.value);
      });
    }
    d.querySelector('h2').textContent = title || 'ยืนยันรายการ';
    d.querySelector('.tjc-dialog-msg').textContent = message || '';
    d.querySelector('button[value="yes"]').textContent = okLabel || 'ยืนยัน';
    d.returnValue = '';
    d.addEventListener('close', function done() { d.removeEventListener('close', done); resolve(d.returnValue === 'yes'); });
    if (d.showModal) { d.showModal(); d.querySelector('button[value="yes"]').focus(); }
    else resolve(window.confirm(message));
  });
}

function tjcToast(type, message) {
  var stack = document.getElementById('toast-stack');
  if (!stack) { stack = document.createElement('div'); stack.id = 'toast-stack'; stack.className = 'toast-stack'; stack.setAttribute('role', 'status'); document.body.appendChild(stack); }
  var el = document.createElement('div');
  el.className = 'alert alert-' + type;
  el.innerHTML = '<span class="alert-msg"></span><button type="button" class="alert-x" aria-label="ปิดการแจ้งเตือน"></button>';
  el.querySelector('.alert-msg').textContent = message;
  stack.appendChild(el);
  tjcAutoHide(el);
}

function tjcHide(el) { el.classList.add('is-leaving'); setTimeout(function () { el.remove(); }, 250); }
function tjcAutoHide(el) { if (!el.classList.contains('alert-error')) setTimeout(function () { if (el.isConnected) tjcHide(el); }, 6000); }
// ย้ายกล่องแจ้งเตือนไปไว้ใต้ body — ไม่ให้หายตอนเปลี่ยนเนื้อหาแบบไม่โหลดหน้า
(function () { var ts = document.getElementById('toast-stack'); if (ts && document.body) document.body.appendChild(ts); })();
document.querySelectorAll('#toast-stack .alert').forEach(tjcAutoHide);
document.addEventListener('click', function (e) { var x = e.target.closest && e.target.closest('.alert-x'); if (x) tjcHide(x.closest('.alert')); });

// ส่งฟอร์มแบบไม่โหลดหน้าใหม่:
//  - form[data-ajax] ทุกหน้า และทุกฟอร์ม POST ในเนื้อหาหน้าหลังบ้าน (/admin/) ยกเว้น form[data-no-ajax]
//  - เซิร์ฟเวอร์ตอบ JSON {ok, type, message, redirect?} → แจ้งเตือน แล้วดึงหน้า redirect มาแทนเนื้อหา (คงตำแหน่งเลื่อนจอ)
//  - ตอบเป็น HTML (หน้าแสดงข้อผิดพลาดของฟอร์ม) → ใช้หน้านั้นแทนเนื้อหาเลย
function tjcAjaxForm(f) {
  if (!f.matches || !window.fetch || !window.DOMParser) return false;
  if (f.matches('form[data-ajax]')) return true;
  return (f.getAttribute('method') || '').toLowerCase() === 'post' && !f.matches('[data-no-ajax]')
    && window.location.pathname.indexOf('/admin/') !== -1 && !!f.closest('.acc-main');
}

// ส่วนที่เปลี่ยนได้โดยไม่โหลดทั้งหน้า: หลังบ้าน/บัญชี = .acc-main, หน้าสาธารณะ = data-swap-root
var tjcRoot = '.acc-main, [data-swap-root]';
function tjcSwap(html, url) {
  var doc = new DOMParser().parseFromString(html, 'text/html');
  var neu = doc.querySelector(tjcRoot), cur = document.querySelector(tjcRoot);
  if (!neu || !cur) { window.location.href = url || window.location.href; return; }
  cur.innerHTML = neu.innerHTML;
  cur.querySelectorAll('#toast-stack').forEach(function (x) { x.remove(); });   // ตัวซ้ำจากหน้าใหม่ (ข้อความถูกแปลงเป็นป๊อปอัปด้านล่างแล้ว)
  var side = doc.querySelector('.acc-side'), curSide = document.querySelector('.acc-side');
  if (side && curSide) {   // ตัวเลขงานค้างในเมนูซ้าย
    var nav = curSide.querySelector('.account-nav'), top = nav ? nav.scrollTop : 0;
    curSide.innerHTML = side.innerHTML;
    nav = curSide.querySelector('.account-nav');
    if (nav) nav.scrollTop = top;   // เมนูไม่กระโดดกลับไปบนสุด
  }
  doc.querySelectorAll('#toast-stack .alert').forEach(function (a) {
    tjcToast(a.className.replace(/.*alert-(\w+).*/, '$1'), a.textContent.trim());
  });
  if (doc.title) document.title = doc.title;
  if (url && history.replaceState) history.replaceState(null, '', url);
  // สคริปต์ในเนื้อหาใหม่ (เช่นปุ่มบทบาทสำเร็จรูปหน้าทีมงาน) — ใช้ nonce ของหน้าปัจจุบันตาม CSP
  var nonceEl = document.querySelector('script[nonce]');
  cur.querySelectorAll('script:not([src])').forEach(function (old) {
    var s = document.createElement('script');
    if (nonceEl) s.nonce = nonceEl.nonce;
    s.textContent = old.textContent;
    old.replaceWith(s);
  });
  tjcLabelTables(cur);
  tjcShowTab();
  tjcPasswordToggles(cur);
  window.tjcDates(cur);
}

document.addEventListener('submit', function (ev) {
  var f = ev.target;
  if (ev.defaultPrevented || !tjcAjaxForm(f)) return;
  ev.preventDefault();
  var fd = new FormData(f);
  var sub = ev.submitter;
  if (sub && sub.name) fd.append(sub.name, sub.value);
  var btns = f.querySelectorAll('button');
  btns.forEach(function (b) { b.disabled = true; });
  f.classList.add('is-busy');
  var done = function () { btns.forEach(function (b) { b.disabled = false; }); f.classList.remove('is-busy'); };
  var fail = function (msg) {
    done();
    // ตัวเลือกที่ส่งเองเมื่อเปลี่ยนค่า: ยังไม่ได้บันทึก → คืนค่าที่บันทึกไว้ล่าสุด
    var auto = f.querySelector('select[data-autosubmit]');
    if (auto) { f.reset(); auto.dataset.current = auto.value; }
    tjcToast('error', msg || 'ทำรายการไม่สำเร็จ กรุณารีเฟรชหน้าแล้วลองใหม่');
  };
  fetch(f.getAttribute('action') || window.location.href, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
    .then(function (r) {
      return r.text().then(function (t) {
        var res = null;
        try { res = JSON.parse(t); } catch (e) { /* ไม่ใช่ JSON */ }
        if (!res) {
          // หน้า HTML (ฟอร์มมีข้อผิดพลาด) → แสดงแทนเนื้อหา / ข้อความสั้น ๆ (เช่น แบบฟอร์มหมดอายุ) → แจ้งเตือน
          if (r.ok && /<html/i.test(t)) { done(); tjcSwap(t, r.redirected ? r.url : null); }
          else fail(t && t.length < 200 ? t : '');
          return;
        }
        tjcToast(res.type || (res.ok ? 'success' : 'error'), res.message || (res.ok ? 'บันทึกแล้ว' : 'ทำรายการไม่สำเร็จ'));
        f.dispatchEvent(new CustomEvent('ajax:done', { bubbles: true, detail: res }));
        if (!res.redirect) { done(); return; }
        return fetch(res.redirect, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
          .then(function (r2) { return r2.text().then(function (h) { done(); tjcSwap(h, r2.url); }); });
      });
    })
    .catch(function () { fail('เชื่อมต่อไม่ได้ กรุณาตรวจอินเทอร์เน็ตแล้วลองใหม่'); });
});

// เปลี่ยนฝั่งผู้ใช้ (admin/users.php): อัปเดตสีตัวเลือก หรือคืนค่าเดิมถ้าไม่สำเร็จ
document.addEventListener('ajax:done', function (ev) {
  var sel = ev.target.querySelector && ev.target.querySelector('select.side-select');
  if (!sel) return;
  var side = ev.detail.side || sel.dataset.current;
  // option[selected] = ค่าที่บันทึกแล้ว ใช้คืนค่าเมื่อส่งครั้งถัดไปไม่สำเร็จ
  Array.prototype.forEach.call(sel.options, function (o) { o.toggleAttribute('selected', o.value === side); });
  sel.value = side;
  sel.dataset.current = side;
  sel.className = 'side-select role-' + side;
});

// รายการหลังบ้าน (admin/users.php, admin/products.php): ค้นหาระหว่างพิมพ์ / กรอง / กดแท็บ / เปลี่ยนหน้า โดยเปลี่ยนเฉพาะ #live-results
// ฟังที่ document เพราะ tjcSwap เปลี่ยนเนื้อหาทั้งหน้าได้
(function () {
  if (!window.fetch || !window.DOMParser || !window.URLSearchParams || !history.replaceState) return;
  var timer, seq = 0;

  function fields(form) { return form.querySelectorAll('input[name], select[name]'); }

  function search(form) {
    var qs = new URLSearchParams();
    fields(form).forEach(function (el) { if (el.value.trim()) qs.append(el.name, el.value.trim()); });
    load(window.location.pathname + (qs.toString() ? '?' + qs : ''), 'replaceState');
  }

  // save: 'pushState' = แท็บ/เลขหน้า, 'replaceState' = ค้นหา, ไม่ระบุ = กดย้อนกลับ (URL เปลี่ยนไปแล้ว)
  // refill: เปลี่ยนค่าในช่องกรองให้ตรงกับผลลัพธ์ด้วย (ย้อนกลับ / ล้างตัวกรอง)
  function load(url, save, refill) {
    clearTimeout(timer);
    var my = ++seq, results = document.getElementById('live-results');
    results.setAttribute('aria-busy', 'true');
    return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) {
        if (my !== seq || !results.isConnected) return;   // มีคำค้นหรือการกดใหม่กว่า หรือเนื้อหาถูกเปลี่ยนไปแล้ว
        var doc = new DOMParser().parseFromString(html, 'text/html'), neu = doc.getElementById('live-results');
        if (!neu) { window.location.href = url; return; }   // เช่น หมดเวลาเข้าสู่ระบบ
        ['.live-found', '.live-tabs', '.live-clear'].forEach(function (s) { var el = document.querySelector(s); if (el) el.innerHTML = doc.querySelector(s).innerHTML; });
        var form = document.getElementById('live-search');
        fields(doc.getElementById('live-search')).forEach(function (n) { if (refill || n.type === 'hidden') form.elements[n.name].value = n.value; });
        window.tjcDates(form);
        results.innerHTML = neu.innerHTML;
        results.removeAttribute('aria-busy');
        tjcLabelTables(results);
        tjcShowTab();
        if (save) history[save](null, '', url);
        return true;
      })
      .catch(function () {
        if (my !== seq || !results.isConnected) return;
        if (!save) { window.location.reload(); return; }
        results.removeAttribute('aria-busy');
        tjcToast('error', 'โหลดรายการไม่สำเร็จ ข้อมูลที่เห็นยังเป็นผลเดิม กรุณาลองใหม่');
      });
  }

  document.addEventListener('input', function (ev) {
    var form = ev.target.closest && ev.target.closest('#live-search');
    if (!form) return;
    clearTimeout(timer);
    timer = setTimeout(function () { if (form.isConnected) search(form); }, 300);
  });
  document.addEventListener('submit', function (ev) {
    if (ev.target.id !== 'live-search') return;
    ev.preventDefault();
    search(ev.target);
  });
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest && ev.target.closest('.live-tabs a, .live-clear a, #live-results .pager a');
    if (!a || ev.button || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
    ev.preventDefault();
    var pager = !!a.closest('.pager'), clear = !!a.closest('.live-clear'), url = new URL(a.href);
    // เพิ่งแก้ช่องกรองแล้วกดทันที: ใช้ค่าล่าสุด และเริ่มที่หน้า 1
    if (!clear) fields(document.getElementById('live-search')).forEach(function (el) {
      var v = el.value.trim();
      if (el.type === 'hidden' || v === (url.searchParams.get(el.name) || '')) return;
      if (v) url.searchParams.set(el.name, v); else url.searchParams.delete(el.name);
      url.searchParams.delete('page');
    });
    load(url.href, 'pushState', clear).then(function (ok) {
      if (!ok) return;
      if (pager) {
        document.getElementById('live-results').focus({ preventScroll: true });
        window.scrollTo(0, document.querySelector('.live-tabs').getBoundingClientRect().top + window.pageYOffset - 96);
      } else document.querySelector(clear ? '#live-search [name="q"]' : '.live-tabs .active').focus({ preventScroll: true });
    });
  });
  window.addEventListener('popstate', function () { if (document.getElementById('live-results') && !document.querySelector('.team-grid')) load(window.location.href, null, true); });
})();

// ผู้ใช้ทั้งหมด / ทีมงาน: เปิด/ปิดกล่องเพิ่มโดยไม่โหลดหน้า (ปิด JavaScript = ใช้ลิงก์ตามปกติ)
document.addEventListener('click', function (ev) {
  var a = ev.target.closest && ev.target.closest('#adm-add-btn, #adm-add-cancel');
  if (!a || ev.button || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
  ev.preventDefault();
  var box = document.getElementById('adm-add'), btn = document.getElementById('adm-add-btn');
  box.hidden = !box.hidden;
  btn.setAttribute('aria-expanded', String(!box.hidden));
  (box.hidden ? btn : box.querySelector('[autofocus]')).focus();
});

// หลังบ้าน บัญชี: เปลี่ยนแท็บ / ตัวกรอง / เลือกทีมงาน โดยไม่โหลดทั้งหน้า
//   data-swap ที่ลิงก์ กล่องลิงก์ หรือฟอร์ม GET ที่เปิดหน้าเดิมด้วยค่าอื่น
(function () {
  if (!window.fetch || !window.DOMParser || !history.pushState) return;
  var seq = 0;
  // focus: ตัวที่ต้องได้โฟกัสคืนหลังเปลี่ยนเนื้อหา (หน้าทีมงานโฟกัสกล่องแก้สิทธิ์แทน)
  function go(url, push, focus) {
    var my = ++seq, grid = document.querySelector('.team-grid') || document.querySelector(tjcRoot);
    grid.setAttribute('aria-busy', 'true');
    fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text().then(function (h) { return [h, r.url]; }); })
      .then(function (res) {
        if (my !== seq) return;   // กดคนอื่นไปแล้ว
        if (push) history.pushState(null, '', url);
        tjcSwap(res[0], res[1]);
        grid.removeAttribute('aria-busy');
        var back = push && focus && document.querySelector(focus);
        if (back) {
          back.focus({ preventScroll: true });
          var y = back.getBoundingClientRect().top;
          if (y < 80) window.scrollTo(0, y + window.pageYOffset - 90);   // กดจากท้ายรายการ: เลื่อนกลับไปให้เห็นผล
        }
        var edit = document.querySelector('.team-edit');
        if (!push || !edit) return;
        edit.focus({ preventScroll: true });
        var top = edit.getBoundingClientRect().top;
        if (top < 80 || top > window.innerHeight * .6) window.scrollTo(0, top + window.pageYOffset - 90);
      })
      .catch(function () {
        if (my !== seq) return;
        if (!push) { window.location.reload(); return; }
        grid.removeAttribute('aria-busy');
        tjcToast('error', 'โหลดข้อมูลไม่สำเร็จ กรุณาลองใหม่');
      });
  }
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest && ev.target.closest('.team-member, .team-cand .pill-link, #team-cancel');
    if (!a || ev.button || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
    ev.preventDefault();
    go(a.href, true);
  });
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest && ev.target.closest('a[data-swap][href], [data-swap] a[href]');
    if (!a || ev.button || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
    ev.preventDefault();
    go(a.href, true, '[data-swap] .active');
  });
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (!f.matches('form[data-swap]')) return;
    ev.preventDefault();
    var el = document.activeElement;
    var qs = new URLSearchParams();
    new FormData(f).forEach(function (v, k) { if (v) qs.append(k, v); });
    go(window.location.pathname + (qs.toString() ? '?' + qs : ''), true, el && el.name ? 'form[data-swap] [name="' + el.name + '"]' : 'form[data-swap] button');
  });
  window.addEventListener('popstate', function () { if (document.querySelector('.team-grid, [data-swap]')) go(window.location.href, false); });
})();

// หน้าหานักบัญชีและร้านไฟล์: กรอง/ค้นหา/เปลี่ยนหน้าโดยเปลี่ยนเฉพาะรายการ — โหลดไม่สำเร็จจะเปิดหน้าใหม่ตามลิงก์เดิม
document.addEventListener('DOMContentLoaded', function () {
  var form = document.querySelector('.dir-search'), results = document.querySelector('.dir-results');
  if (!form || !results || !window.fetch || !window.DOMParser || !window.URLSearchParams || !history.pushState) return;
  var bar = document.querySelector('.result-bar'), tabs = document.querySelector('.work-tabs'), seq = 0, applied = {};
  var fields = function (f) { return f.querySelectorAll('input[name], select[name]'); };
  // ค่าที่เซิร์ฟเวอร์ใช้กรองอยู่ (ไม่ใช่ค่าที่ผู้ใช้กำลังแก้)
  var served = function (el) {
    if (el.tagName !== 'SELECT') return el.getAttribute('value') || '';
    return (el.querySelector('option[selected]') || el.options[0]).value;
  };
  fields(form).forEach(function (el) { applied[el.name] = served(el); });
  bar.tabIndex = -1;

  function load(url, push) {
    var my = ++seq;
    results.setAttribute('aria-busy', 'true');
    return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) {
        if (my !== seq) return false;   // มีการกดครั้งใหม่กว่าแล้ว
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var q = function (s) { var el = doc.querySelector(s); if (!el) throw new Error(s); return el; };
        var nForm = q('.dir-search'), nBar = q('.result-bar'), nRes = q('.dir-results'), nTabs = q('.work-tabs').children, h1 = q('.da-hero h1');
        var lostFocus = bar.contains(document.activeElement) || results.contains(document.activeElement);
        document.querySelector('.da-hero h1').textContent = h1.textContent;
        document.title = doc.title;
        Array.prototype.forEach.call(tabs.children, function (a, i) {
          a.href = nTabs[i].getAttribute('href');
          a.className = nTabs[i].className;
          if (nTabs[i].hasAttribute('aria-current')) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
        });
        // ช่องที่ผู้ใช้แก้ไว้แต่ยังไม่กดค้นหา ให้คงค่าเดิม
        fields(nForm).forEach(function (n) {
          var el = form.elements[n.name], v = served(n);
          if (el && el.value === applied[n.name]) el.value = v;
          applied[n.name] = v;
        });
        nBar.querySelectorAll('.filter-chip').forEach(function (c) { c.style.animation = 'none'; });
        nRes.querySelectorAll('.rv').forEach(function (c) { c.classList.add('is-in', 'rv-done'); });   // แสดงทันที ไม่เล่นอนิเมชันโผล่ซ้ำ
        ['[role="status"]', '.filter-chips'].forEach(function (s) { bar.querySelector(s).innerHTML = nBar.querySelector(s).innerHTML; });
        results.innerHTML = nRes.innerHTML;
        results.removeAttribute('aria-busy');
        if (window.tjcTilt) window.tjcTilt(results);
        if (lostFocus) bar.focus({ preventScroll: true });
        if (push) history.pushState(null, '', url);
        return true;
      })
      .catch(function () { if (my === seq) window.location.href = url; });
  }

  document.addEventListener('click', function (ev) {
    var a = ev.target.closest && ev.target.closest('.work-tabs a, .filter-chip, .dir-results .pager a');
    if (!a || ev.defaultPrevented || ev.button || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
    ev.preventDefault();
    var pager = !!a.closest('.pager');
    load(a.href, true).then(function (ok) {
      if (ok && pager) window.scrollTo(0, tabs.getBoundingClientRect().top + window.pageYOffset - 96);
    });
  });
  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var q = new URLSearchParams();
    fields(form).forEach(function (el) { applied[el.name] = el.value; if (el.value) q.append(el.name, el.value); });
    var qs = q.toString();
    load(window.location.pathname + (qs ? '?' + qs : ''), true);
  });
  window.addEventListener('popstate', function () { load(window.location.href, false); });
});

// เมนู ☰ บนมือถือ (<details class="nav-menu">) เมนูจัดการสินค้า (.pa-menu) และเมนูบัญชี/หลังบ้าน (#side-menu-cb): กดนอกเมนู กด Esc หรือกดย้อนกลับมาหน้าเดิม = ปิด
(function () {
  function close() { var m = document.querySelector('.nav-menu[open], .pa-menu[open]'); if (m) m.open = false; return m; }
  function closeSide() { var cb = document.getElementById('side-menu-cb'); if (!cb || !cb.checked) return null; cb.checked = false; return cb; }
  document.addEventListener('click', function (ev) {
    if (!ev.target.closest) return;
    if (!ev.target.closest('.nav-menu, .pa-menu')) close();
    if (!ev.target.closest('.acc-side')) closeSide();
  });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { var m = close(); if (m) m.querySelector('summary').focus(); var cb = closeSide(); if (cb) cb.focus(); } });
  window.addEventListener('pagehide', function () { close(); closeSide(); });
})();

// ช่องค้นหาที่กรองรายการในหน้า: input[data-list-filter="id ของ ul"] + เลื่อนรายการให้เห็นอันที่เลือกอยู่
document.querySelectorAll('[data-list-filter]').forEach(function (inp) {
  var list = document.getElementById(inp.dataset.listFilter);
  var none = list.nextElementSibling;
  var cur = list.querySelector('.active');
  // เหลือรายการก่อนหน้าไว้ 1 แถวเต็ม ไม่ให้แถวบนสุดโดนตัดครึ่ง
  if (cur) list.scrollTop += cur.getBoundingClientRect().top - list.getBoundingClientRect().top - cur.offsetHeight - 1;
  inp.addEventListener('input', function () {
    var q = inp.value.trim().toLowerCase(), n = 0;
    var rows = Array.prototype.slice.call(list.children);
    // แสดงทั้งหมดก่อนแล้วอ่าน innerText = ค้นเฉพาะข้อความที่เห็นบนจอนี้ (ชนิดไฟล์กับวันที่แสดงเฉพาะมือถือ)
    list.hidden = false;
    rows.forEach(function (li) { li.hidden = false; });
    var texts = rows.map(function (li) { return li.innerText.toLowerCase(); });
    rows.forEach(function (li, i) {
      li.hidden = texts[i].indexOf(q) < 0;
      if (!li.hidden) n++;
    });
    none.hidden = n > 0;
    list.hidden = !n;
    list.scrollTop = 0;
  });
});

// หน้าไฟล์ของฉัน: กดเลือกไฟล์แล้วเปลี่ยนเฉพาะฝั่งขวา (มือถือสลับรายการ/รายละเอียดด้วย .is-item) — โหลดไม่สำเร็จจะเปิดหน้าใหม่ตามลิงก์เดิม
(function () {
  var list = document.getElementById('lib-list'), seq = 0, listY = 0, last = null;
  if (!list || !window.fetch || !window.DOMParser || !history.pushState) return;

  function load(url, push) {
    var my = ++seq;
    fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var main = document.importNode(doc.querySelector('.lib-main'), true), img = main.querySelector('.lib-hero img');
        var href = doc.querySelector('#lib-list .active').getAttribute('href');
        img.loading = 'eager';
        // รอรูปปกพร้อมก่อนสลับ (ไม่เกิน 0.4 วินาที) ไม่ให้เห็นช่องว่างแวบ
        return Promise.race([img.decode().catch(function () {}), new Promise(function (ok) { setTimeout(ok, 400); })]).then(function () {
          if (my !== seq) return;   // มีการกดครั้งใหม่กว่าแล้ว
          document.querySelector('.lib-main').replaceWith(main);
          list.querySelectorAll('a').forEach(function (a) {
            var on = a.getAttribute('href') === href;
            a.classList.toggle('active', on);
            if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
          });
          if (push) history.pushState(null, '', url);
          var lib = list.closest('.lib'), was = lib.classList.contains('is-item'), item = !!doc.querySelector('.lib.is-item');
          if (!was) listY = window.pageYOffset;
          lib.classList.toggle('is-item', item);
          if (was === item || !window.matchMedia('(max-width: 700px)').matches) return;
          // มือถือ: เข้ารายละเอียด = เริ่มจากบนสุด, กลับมา = อยู่ตรงรายการเดิม
          window.scrollTo(0, item ? 0 : listY);
          (item ? main.querySelector('.lib-back a') : last || list.querySelector('a')).focus({ preventScroll: true });
        });
      })
      .catch(function () { if (my === seq) window.location.href = url; });
  }

  list.closest('.lib').addEventListener('click', function (ev) {
    var a = ev.target.closest('#lib-list a, .lib-back a');
    if (!a || ev.button || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
    ev.preventDefault();
    if (list.contains(a)) last = a;
    load(a.href, a.href !== window.location.href);
  });
  window.addEventListener('popstate', function () { load(window.location.href, false); });
})();
