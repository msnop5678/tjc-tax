// รายการของ <select> และปฏิทินของช่องวันที่ ตามธีมเว็บ (ปี พ.ศ.) ใช้กับทุกหน้าโดยไม่ต้องใส่อะไรเพิ่ม
// ช่องเดิมยังอยู่และเป็นตัวส่งค่าในฟอร์ม / ใช้นิ้วแตะ = ตัวเลือกของเครื่อง / ปิด JavaScript = ตัวเลือกของเบราว์เซอร์
//   data-hours="09:00-18:30"   (datetime-local) เวลาแรกและเวลาสุดท้ายที่เลือกได้ ห่างกันตาม step
//   data-start="2025-12-31"    (date) วันที่ที่น่าจะใช้: เปิดปฏิทินที่วันนั้น และมีปุ่มเลือกได้ทันที
//   data-closed="0"            วันในสัปดาห์ที่เลือกไม่ได้ (0 = อาทิตย์)
//   data-busy="2026-01-05T10:00 …"  (datetime-local) เวลาที่เต็มแล้ว แสดงแต่กดไม่ได้
(function () {
  'use strict';
  var MONTHS = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
  var SHORT = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
  var DAYS = ['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'];
  var DATES = 'input[type="date"], input[type="month"], input[type="datetime-local"]';
  var touch = false, pop = null, owner = null, uid = 0;
  var typed = '', top = 0;   // วันที่ที่พิมพ์ไว้แต่ยังไม่กด Enter / ตำแหน่งช่องตอนเปิดกล่อง

  function kind(el) {
    if (!el.matches || el.disabled || el.readOnly) return '';
    if (el.matches('select:not([multiple]):not(.bank-select)')) return 'list';
    return el.matches(DATES) && el.closest('.date-pick') ? 'date' : '';
  }
  // ไม่ใช้ el.type: Firefox และ Safari บนคอมไม่รองรับ month จึงตอบเป็น text
  function typeOf(el) { return el.getAttribute('type'); }
  function make(tag, cls) { var e = document.createElement(tag); e.className = cls; return e; }

  // ===== กล่องที่เปิดอยู่ (มีได้ทีละกล่อง) =====
  function close(back) {
    if (!pop) return;
    var p = pop, el = owner;
    pop = owner = null; typed = '';
    p.remove();
    el.removeAttribute('aria-expanded');
    if (back && el.isConnected) el.focus({ preventScroll: true });
  }
  function anchor() { return (owner.closest('.date-pick') || owner).getBoundingClientRect(); }
  function place() {
    var r = anchor();
    top = r.top;
    if (pop.classList.contains('is-list')) pop.style.minWidth = Math.max(r.width, 140) + 'px';
    pop.style.maxHeight = '';
    var below = window.innerHeight - r.bottom - 14, above = r.top - 14, up = pop.offsetHeight > below && above > below;
    pop.style.maxHeight = Math.max(120, up ? above : below) + 'px';
    pop.style.top = (up ? r.top - pop.offsetHeight - 6 : r.bottom + 6) + 'px';
    if (pop.classList.contains('is-date')) {   // ปฏิทินสูง: ขยับทับช่องได้ ดีกว่าให้ปุ่มล่างถูกตัด
      pop.style.maxHeight = window.innerHeight - 16 + 'px';
      pop.style.top = Math.max(8, Math.min(up ? r.top - pop.offsetHeight - 6 : r.bottom + 6, window.innerHeight - pop.offsetHeight - 8)) + 'px';
    }
    pop.style.left = Math.max(8, Math.min(r.left, document.documentElement.clientWidth - pop.offsetWidth - 8)) + 'px';
  }
  function commit(value) {
    var el = owner, changed = el.value !== value;
    close(true);
    if (!changed) return;
    el.value = value;
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  }
  // พิมพ์วันที่ครบแล้วไปที่อื่น (คลิก เลื่อนหน้า) = ใช้วันที่นั้น
  function leave() { if (typed) commit(typed); else close(); }
  function open(el, cls) {
    close();
    owner = el;
    pop = make('div', 'pick-pop ' + cls);
    pop.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); close(true); }
    });
    el.setAttribute('aria-expanded', 'true');
    document.body.appendChild(pop);
  }
  function nameOf(el) {
    var label = el.closest('label'), s = label && label.querySelector('span');
    return el.getAttribute('aria-label') || (s ? s.textContent.trim() : '');
  }

  // ===== <select> =====
  function openList(sel) {
    open(sel, 'is-list');
    var id = 'pick' + (++uid), list = make('ul', 'pick-list'), search = null, active = -1, chars = '', timer;
    list.id = id; list.tabIndex = -1;
    list.setAttribute('role', 'listbox'); list.setAttribute('aria-label', nameOf(sel));
    var items = [];
    Array.prototype.forEach.call(sel.options, function (opt, i) {
      if (opt.disabled || opt.hidden) return;
      var li = document.createElement('li');
      li.id = id + '-' + i; li.dataset.index = i; li.textContent = opt.textContent.trim();
      li.setAttribute('role', 'option'); li.setAttribute('aria-selected', String(i === sel.selectedIndex));
      list.appendChild(li); items.push(li);
    });
    var none = make('p', 'pick-none'); none.textContent = 'ไม่พบตัวเลือก'; none.hidden = true;
    if (items.length > 12) {
      search = make('input', 'pick-search');
      search.type = 'text'; search.placeholder = 'พิมพ์เพื่อค้นหา'; search.autocomplete = 'off';
      search.setAttribute('role', 'combobox'); search.setAttribute('aria-expanded', 'true');
      search.setAttribute('aria-controls', id); search.setAttribute('aria-label', 'ค้นหา ' + nameOf(sel));
      pop.appendChild(search);
    }
    pop.appendChild(list); pop.appendChild(none);
    var host = search || list;

    function shown() { return items.filter(function (li) { return !li.hidden; }); }
    function setActive(li) {
      items.forEach(function (x) { x.classList.toggle('is-active', x === li); });
      active = items.indexOf(li);
      if (!li) { host.removeAttribute('aria-activedescendant'); return; }
      host.setAttribute('aria-activedescendant', li.id);
      // เลื่อนเฉพาะในรายการ (scrollIntoView อาจเลื่อนทั้งหน้า)
      var a = li.getBoundingClientRect(), b = list.getBoundingClientRect();
      if (a.top < b.top) list.scrollTop -= b.top - a.top; else if (a.bottom > b.bottom) list.scrollTop += a.bottom - b.bottom;
    }
    function choose(li) {
      var i = +li.dataset.index, el = sel, changed = el.selectedIndex !== i;
      close(true);
      if (!changed) return;
      el.selectedIndex = i;   // ไม่ใช้ value เพราะบางรายการมีค่าซ้ำกัน (อัตราหัก ณ ที่จ่าย)
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (search) search.addEventListener('input', function () {
      var q = search.value.trim().toLowerCase();
      items.forEach(function (li) { li.hidden = li.textContent.toLowerCase().indexOf(q) < 0; });
      none.hidden = shown().length > 0;
      setActive(shown()[0]);
      place();
    });
    pop.addEventListener('keydown', function (ev) {
      var vis = shown(), at = vis.indexOf(items[active]), k = ev.key, to = null;
      if (ev.isComposing) return;
      if (k === 'ArrowDown') to = at + 1;
      else if (k === 'ArrowUp') to = at - 1;
      else if (k === 'PageDown') to = at + 8;
      else if (k === 'PageUp') to = at - 8;
      else if (k === 'Home' && !search) to = 0;
      else if (k === 'End' && !search) to = vis.length - 1;
      else if (k === 'Enter' || (k === ' ' && !search)) { ev.preventDefault(); if (items[active]) choose(items[active]); return; }
      else if (k === 'Tab') { close(true); return; }   // โฟกัสกลับไปที่ช่องก่อน แล้ว Tab ไปช่องถัดไปตามปกติ
      else if (!search && k.length === 1 && !ev.ctrlKey && !ev.metaKey) {
        clearTimeout(timer); chars += k.toLowerCase(); timer = setTimeout(function () { chars = ''; }, 700);
        var hit = vis.filter(function (li) { return li.textContent.toLowerCase().indexOf(chars) === 0; })[0];
        if (hit) setActive(hit);
        return;
      }
      if (to === null || !vis.length) return;
      ev.preventDefault();
      setActive(vis[Math.max(0, Math.min(vis.length - 1, to))]);
    });
    list.addEventListener('click', function (ev) { var li = ev.target.closest('li'); if (li) choose(li); });
    list.addEventListener('mousemove', function (ev) { var li = ev.target.closest('li'); if (li && items.indexOf(li) !== active) setActive(li); });
    place();
    host.focus({ preventScroll: true });
    setActive(items.filter(function (li) { return +li.dataset.index === sel.selectedIndex; })[0] || items[0]);
  }

  // ===== วันที่ / เดือน / วันและเวลา =====
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function iso(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function parse(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +(p[2] || 1)); }
  function show(v, long) {
    if (!v) return '';
    var d = parse(v.slice(0, 10)), y = d.getFullYear() + 543;
    if (v.length === 7) return MONTHS[d.getMonth()] + ' ' + y;
    return d.getDate() + ' ' + (long ? MONTHS : SHORT)[d.getMonth()] + ' ' + y + (v.length > 10 ? ' เวลา ' + v.slice(11, 16) + ' น.' : '');
  }
  // ข้อความที่พิมพ์ → ค่าของช่อง: 31/12/2568, 31-12-68, 31122568 (ปี ค.ศ. ก็ได้) / เดือน: 12/2568
  function read(text, monthOnly) {
    var t = text.trim(), p = /^\d+$/.test(t) ? (monthOnly ? [t.slice(0, 2), t.slice(2)] : [t.slice(0, 2), t.slice(2, 4), t.slice(4)]) : t.split(/[\/\-. ]+/);
    if (monthOnly) p.unshift('1');
    if (p.length !== 3 || !/^\d{1,2}$/.test(p[0]) || !/^\d{1,2}$/.test(p[1]) || !/^(\d{2}|\d{4})$/.test(p[2])) return '';
    var y = +p[2] + (p[2].length === 2 ? 2500 : 0);
    if (y >= 2400) y -= 543;
    var d = new Date(y, p[1] - 1, +p[0]);
    if (y < 1000 || d.getMonth() !== p[1] - 1 || d.getDate() !== +p[0]) return '';   // เช่น 31/02
    return iso(d).slice(0, monthOnly ? 7 : 10);
  }
  function typedForm(v) { return v ? v.slice(0, 10).split('-').reverse().join('/').replace(/\d{4}$/, function (y) { return +y + 543; }) : ''; }

  function openDate(el, typing) {
    open(el, 'is-date');
    var monthOnly = typeOf(el) === 'month', withTime = typeOf(el) === 'datetime-local';
    var min = el.min, max = el.max, today = iso(new Date()), start = el.dataset.start || today;
    var closed = (el.dataset.closed || '').split(',');
    var busy = (el.dataset.busy || '').split(' ');
    var slots = [], picked = el.value.slice(0, 10);
    if (withTime) {
      var h = (el.dataset.hours || '00:00-23:45').split('-').map(function (t) { return +t.slice(0, 2) * 60 + +t.slice(3); });
      for (var t = h[0]; t <= h[1]; t += (+el.step || 900) / 60) slots.push(pad(Math.floor(t / 60)) + ':' + pad(t % 60));
    }
    function dayOk(day) {
      if (closed.indexOf(String(parse(day).getDay())) >= 0) return false;
      if (withTime) return slots.some(function (s) { return (!min || day + 'T' + s >= min) && busy.indexOf(day + 'T' + s) < 0; });
      return (!min || day >= min) && (!max || day <= max);
    }
    function monthOk(m) { return (!min || m >= min.slice(0, 7)) && (!max || m <= max.slice(0, 7)); }
    function yearOk(y) { return (!min || y >= +min.slice(0, 4)) && (!max || y <= +max.slice(0, 4)); }
    var cur = parse(el.value.slice(0, 10) || (min && min.slice(0, 10) > start ? min.slice(0, 10) : start));
    if (!el.value && withTime) {   // เปิดมาเห็นเวลาของวันแรกที่จองได้ทันที
      for (var n = 0; n < 60 && !dayOk(iso(cur)); n++) cur.setDate(cur.getDate() + 1);
      picked = iso(cur);
    }
    var view = monthOnly ? 'months' : 'days';

    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', nameOf(el) || 'เลือกวันที่');
    var cal = make('div', 'pick-cal'), box = make('input', 'pick-search'), note = make('p', 'pick-note'), body = make('div', 'pick-body');
    box.type = 'text'; box.inputMode = 'numeric'; box.autocomplete = 'off'; box.maxLength = 10;
    box.placeholder = 'พิมพ์ เช่น ' + (monthOnly ? '12/2568' : '31/12/2568');
    box.setAttribute('aria-label', monthOnly ? 'พิมพ์เดือน/ปี พ.ศ.' : 'พิมพ์วัน/เดือน/ปี พ.ศ.');
    box.value = typedForm(el.value);
    note.setAttribute('role', 'alert'); note.hidden = true;
    cal.append(box, note, body);
    pop.appendChild(cal);
    var times = withTime ? pop.appendChild(make('div', 'pick-times')) : null;

    function grid(cls, items) {
      return '<div class="' + cls + '">' + items.map(function (x) {
        return '<button type="button" ' + x.data + ' tabindex="' + (x.cur ? 0 : -1) + '" aria-label="' + x.label + '"' + (x.now ? ' class="is-today"' : '') +
          (x.on ? ' aria-pressed="true"' : '') + (x.ok ? '' : ' aria-disabled="true"') + '>' + x.text + '</button>';
      }).join('') + '</div>';
    }
    // focus: ตัวที่ได้โฟกัสหลังวาดใหม่ (ไม่ระบุ = ช่องที่เลือกอยู่, false = คงโฟกัสเดิม)
    function render(focus) {
      var y = cur.getFullYear(), m = cur.getMonth(), i, items = [], first = Math.floor(y / 12) * 12;
      var step = { days: 'เดือน', months: 'ปี', years: '12 ปี' }[view], html;
      function title(to, text, label) { return '<button type="button" class="pick-title" data-view="' + to + '" aria-label="' + label + '" aria-expanded="' + (view === to) + '">' + text + '</button>'; }
      html = '<div class="pick-head"><button type="button" class="pick-nav" data-go="-1" aria-label="' + step + 'ก่อนหน้า"></button><div>' +
        (monthOnly ? '' : title('months', MONTHS[m], 'เลือกเดือน ตอนนี้ ' + MONTHS[m])) + title('years', y + 543, 'เลือกปี ตอนนี้ ' + (y + 543)) +
        '</div><button type="button" class="pick-nav is-next" data-go="1" aria-label="' + step + 'ถัดไป"></button></div>';
      if (view === 'days') {
        html += '<div class="pick-days is-names" aria-hidden="true">' + DAYS.map(function (d) { return '<span>' + d + '</span>'; }).join('') + '</div>';
        for (i = 1; i <= new Date(y, m + 1, 0).getDate(); i++) {
          var day = iso(new Date(y, m, i));
          items.push({ data: 'data-day="' + day + '"' + (i === 1 ? ' style="grid-column:' + (new Date(y, m, 1).getDay() + 1) + '"' : ''), text: i, label: show(day, true), cur: i === cur.getDate(), now: day === today, on: day === picked, ok: dayOk(day) });
        }
        html += grid('pick-days', items);
      } else if (view === 'months') {
        for (i = 0; i < 12; i++) {
          var mon = y + '-' + pad(i + 1);
          items.push({ data: 'data-month="' + mon + '"', text: SHORT[i], label: MONTHS[i] + ' ' + (y + 543), cur: i === m, now: mon === today.slice(0, 7), on: mon === el.value.slice(0, 7), ok: monthOk(mon) });
        }
        html += grid('pick-months', items);
      } else {
        for (i = first; i < first + 12; i++) items.push({ data: 'data-year="' + i + '"', text: i + 543, label: 'พ.ศ. ' + (i + 543), cur: i === y, now: i === +today.slice(0, 4), on: i === +el.value.slice(0, 4), ok: yearOk(i) });
        html += grid('pick-months', items);
      }
      var quick = monthOnly ? today.slice(0, 7) : start;
      html += '<div class="pick-foot">' + (el.required ? '' : '<button type="button" class="btn btn-sm btn-ghost" data-clear>ล้าง</button>') +
        ((monthOnly ? monthOk : dayOk)(quick) ? '<button type="button" class="btn btn-sm btn-ghost" data-quick="' + quick + '">' + (monthOnly ? 'เดือนนี้' : quick === today ? 'วันนี้' : show(quick)) + '</button>' : '') + '</div>';
      body.innerHTML = html;
      if (times) {
        html = '<strong>เลือกเวลา · ' + show(picked) + '</strong><div>';
        [['เช้า', '00', '12'], ['บ่าย', '12', '17'], ['เย็น', '17', '24']].forEach(function (g) {
          var free = slots.filter(function (s) { return s >= g[1] && s < g[2] && (!min || picked + 'T' + s >= min); });
          if (free.length) html += '<span>' + g[0] + '</span>' + free.map(function (s) {
            var v = picked + 'T' + s;
            return '<button type="button" data-time="' + v + '"' + (v === el.value ? ' aria-pressed="true"' : '') + (busy.indexOf(v) < 0 ? '' : ' aria-disabled="true" aria-label="' + s + ' เต็มแล้ว"') + '>' + s + '</button>';
          }).join('');
        });
        times.innerHTML = html + '</div>';
        var on = times.querySelector('[aria-pressed]');
        if (on) on.parentNode.scrollTop = on.offsetTop - on.parentNode.offsetTop - 60;
      }
      place();
      if (focus === false) return;
      var f = pop.querySelector(focus || '[tabindex="0"]');
      if (f) f.focus({ preventScroll: true });
      if (f && f.dataset.time) pop.scrollTop = times.offsetTop;   // จอแคบ: ช่องเวลาอยู่ใต้ปฏิทิน
    }
    // เลื่อนเดือนโดยไม่ข้ามเดือนเมื่อเดือนปลายทางสั้นกว่า (31 ม.ค. → 28 ก.พ.)
    function addMonths(k) {
      var last = new Date(cur.getFullYear(), cur.getMonth() + k + 1, 0).getDate();
      cur = new Date(cur.getFullYear(), cur.getMonth() + k, Math.min(cur.getDate(), last));
    }
    function pickDay(day) {
      if (!dayOk(day)) return;
      if (!withTime) { commit(day); return; }
      picked = day; cur = parse(day); view = 'days'; box.value = typedForm(day);
      render('[data-time]:not([aria-disabled])');
    }

    // พิมพ์วันที่เอง: ใส่ / ให้ เลื่อนปฏิทินตาม กด Enter หรือคลิกที่อื่น = ใช้วันที่นั้น
    box.addEventListener('focus', function () { box.select(); });
    box.addEventListener('input', function (ev) {
      if (!/^delete/.test(ev.inputType || '')) {
        box.value = box.value.replace(/[\/\-. ]+/g, '/');
        if ((monthOnly ? /^\d{2}$/ : /^(\d{2}|\d{1,2}\/\d{2})$/).test(box.value)) box.value += '/';
      }
      note.hidden = true;
      var v = read(box.value, monthOnly);
      typed = v && !withTime && (monthOnly ? monthOk : dayOk)(v) ? v : '';
      if (v && /\d{4}$/.test(box.value)) { cur = parse(v); view = monthOnly ? 'months' : 'days'; if (withTime && dayOk(v)) picked = v; render(false); }
    });
    box.addEventListener('keydown', function (ev) {
      if (ev.key === 'ArrowDown') { ev.preventDefault(); render(); }
      if (ev.key !== 'Enter') return;
      ev.preventDefault();
      var v = read(box.value, monthOnly);
      if (!box.value.trim() && !el.required) commit('');
      else if (v && (monthOnly ? monthOk : dayOk)(v)) { if (monthOnly) commit(v); else pickDay(v); }
      else { note.textContent = v ? 'เลือกวันนี้ไม่ได้ ลองวันอื่น' : 'พิมพ์เป็น ' + (monthOnly ? 'เดือน/ปี เช่น 12/2568' : 'วัน/เดือน/ปี เช่น 31/12/2568'); note.hidden = false; place(); }
    });

    pop.addEventListener('click', function (ev) {
      var b = ev.target.closest('button');
      if (!b || b.getAttribute('aria-disabled')) return;
      var d = b.dataset;
      if (d.go) { addMonths(+d.go * { days: 1, months: 12, years: 144 }[view]); render('[data-go="' + d.go + '"]'); }
      else if (d.view) { view = view === d.view ? (monthOnly ? 'months' : 'days') : d.view; render(); }
      else if (d.day) pickDay(d.day);
      else if (d.month) {
        if (monthOnly) { commit(d.month); return; }
        addMonths(parse(d.month).getMonth() - cur.getMonth()); view = 'days'; render();
      }
      else if (d.year) { addMonths((d.year - cur.getFullYear()) * 12); view = monthOnly ? 'months' : 'days'; render(); }
      else if (d.time) commit(d.time);
      else if ('clear' in d) commit('');
      else if (d.quick) { if (monthOnly) commit(d.quick); else pickDay(d.quick); }
    });
    pop.addEventListener('keydown', function (ev) {
      var b = document.activeElement, k = ev.key, move = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[k];
      if (k === 'Tab') {   // วนอยู่ในกล่องจนกว่าจะเลือกหรือกด Esc
        var f = Array.prototype.filter.call(pop.querySelectorAll('input, button'), function (x) { return x.tabIndex >= 0; });
        if (b === (ev.shiftKey ? f[0] : f[f.length - 1])) { ev.preventDefault(); f[ev.shiftKey ? f.length - 1 : 0].focus(); }
        return;
      }
      if (b === box) return;
      if (/^\d$/.test(k) && !ev.ctrlKey && !ev.metaKey) { box.focus({ preventScroll: true }); return; }   // ตัวเลขที่กดลงไปในช่องพิมพ์ต่อเลย
      var by = Math.abs(move) === 7 ? move / 7 * 3 : move;   // เดือนและปีเรียงแถวละ 3
      if (b.dataset.day) {
        if (move) cur.setDate(cur.getDate() + move);
        else if (k === 'PageUp' || k === 'PageDown') addMonths(k === 'PageUp' ? -1 : 1);
        else return;
      } else if (b.dataset.month && move) addMonths(by);
      else if (b.dataset.year && move) addMonths(by * 12);
      else return;
      ev.preventDefault();
      render();
    });
    render(typing ? '.pick-search' : undefined);
  }

  // ช่องวันที่: ครอบด้วยกล่องที่แสดงวันที่แบบไทย ตัว input จริงโปร่งใสทับอยู่ (แบบเดียวกับ .file-pick)
  // site.js เรียกซ้ำหลังเปลี่ยนเนื้อหาหรือค่าโดยไม่โหลดหน้า
  function dates(root) {
    root.querySelectorAll(DATES).forEach(function (el) {
      var box = el.closest('.date-pick');
      if (!box) {
        box = make('div', 'date-pick is-' + typeOf(el));
        var text = make('span', 'date-pick-text');
        text.setAttribute('aria-hidden', 'true');
        el.parentNode.insertBefore(box, el);
        box.append(el, text);
      }
      box.classList.toggle('has-value', !!el.value);
      box.lastChild.textContent = show(el.value) || (typeOf(el) === 'month' ? 'เลือกเดือน' : typeOf(el) === 'date' ? 'เลือกวันที่' : 'เลือกวันและเวลา');
    });
  }
  window.tjcDates = dates;
  dates(document);
  window.addEventListener('pageshow', function () { dates(document); });
  document.addEventListener('change', function (ev) {
    var el = ev.target;
    if (!el.matches(DATES)) return;
    dates(el.closest('.date-pick') || document);
    if (!el.dataset.busy) return;   // ตัวเลือกของเครื่อง (มือถือ) ปิดเวลาที่เต็มไม่ได้ จึงเตือนหลังเลือก
    var full = el.value && el.dataset.busy.split(' ').indexOf(el.value.slice(0, 16)) >= 0;
    el.setCustomValidity(full ? 'เวลานี้มีคนจองแล้ว กรุณาเลือกเวลาอื่น' : '');
    if (full) el.reportValidity();
  });
  document.addEventListener('reset', function (ev) { setTimeout(function () { dates(ev.target); }); });

  // ===== เปิด/ปิด =====
  document.addEventListener('pointerdown', function (ev) { touch = ev.pointerType === 'touch'; }, true);
  document.addEventListener('mousedown', function (ev) {
    if (pop && pop.contains(ev.target)) return;
    var el = ev.target, again = owner === el;
    leave();
    if (touch || ev.button || !kind(el)) return;
    ev.preventDefault();   // ไม่ให้เบราว์เซอร์เปิดตัวเลือกของตัวเอง
    el.focus({ preventScroll: true });
    if (!again) { if (kind(el) === 'list') openList(el); else openDate(el); }
  });
  document.addEventListener('click', function (ev) { if (!touch && ev.detail && kind(ev.target) === 'date') ev.preventDefault(); });
  document.addEventListener('keydown', function (ev) {
    var el = ev.target, k = ev.key, type = kind(el);
    if (!type || ev.ctrlKey || ev.metaKey || (ev.altKey && k !== 'ArrowDown' && k !== 'ArrowUp')) return;   // เช่น Alt+← = ย้อนกลับ
    if (type === 'date' && /^\d$/.test(k)) { openDate(el, true); return; }   // ตัวเลขที่กดลงไปในช่องพิมพ์ของปฏิทิน
    // ช่องวันที่โปร่งใส ผู้ใช้มองไม่เห็นส่วนที่เบราว์เซอร์กำลังแก้ จึงเปิดปฏิทินแทน
    if (k === ' ' || k === 'ArrowDown' || k === 'ArrowUp' || k === 'F4' || (type === 'date' && (k.length === 1 || /^(Arrow|Backspace|Delete)/.test(k)))) {
      ev.preventDefault();
      if (type === 'list') openList(el); else openDate(el);
    }
  });
  // เลื่อนหน้า: กล่องตามช่องไป ปิดเมื่อช่องพ้นจอ
  document.addEventListener('scroll', function (ev) {
    if (!pop || pop.contains(ev.target)) return;
    var r = anchor();
    if (r.bottom < 0 || r.top > window.innerHeight) { leave(); return; }
    pop.style.top = parseFloat(pop.style.top) + r.top - top + 'px';
    top = r.top;
  }, true);
  window.addEventListener('resize', leave);
})();
