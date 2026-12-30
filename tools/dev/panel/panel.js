// แผง Dev ลอย (router.php ต่อท้ายหน้าเว็บที่เปิดในเครื่อง)
(function () {
  'use strict';
  var KEY = 'tjc-dev-panel', state = null, saved = {}, shown = '', busy = false;
  try { saved = JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) { /* ค่าเสีย: เริ่มใหม่ */ }
  try { state = JSON.parse(sessionStorage.getItem(KEY)); } catch (e) { /* ไม่มีสถานะเดิม: รอโหลด */ }   // วาดแผงได้ทันทีหลังเปลี่ยนหน้า
  function save() { try { localStorage.setItem(KEY, JSON.stringify(saved)); } catch (e) { /* จำไม่ได้ก็ใช้ต่อได้ */ } }

  var ICONS = {
    tool: '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
    min: '<path d="M6 9l6 6 6-6"/>',
    guest: '<circle cx="12" cy="12" r="9"/><path d="M5.7 5.7l12.6 12.6"/>',
    buyer: '<path d="M5 8h14l-1.2 12H6.2z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>',
    accountant: '<path d="M4 10v10h16V10M3 10l2-6h14l2 6z"/><path d="M10 20v-5h4v5"/>',
    admin: '<path d="M12 3l7.5 3v5.5c0 4.5-3 8-7.5 9.5-4.5-1.5-7.5-5-7.5-9.5V6z"/><path d="M9 12l2 2 4-4"/>',
    phone: '<rect x="7" y="3" width="10" height="18" rx="2.5"/><path d="M11 18h2"/>',
    tablet: '<rect x="4" y="3" width="16" height="18" rx="2.5"/><path d="M11 18h2"/>',
    desktop: '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M9 20h6M12 16v4"/>',
    all: '<rect x="2.5" y="7" width="4.5" height="11" rx="1"/><rect x="9" y="5" width="5" height="13" rx="1"/><rect x="16" y="5" width="6" height="13" rx="1"/>',
    mail: '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="M4 7.5l8 6 8-6"/>',
    copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15H4V6a2 2 0 0 1 2-2h9v1"/>',
    done: '<path d="M5 12.5l4.5 4.5L19 7"/>',
    run: '<path d="M7 5l12 7-12 7z"/>',
    crash: '<path d="M12 4l9 16H3z"/><path d="M12 10v4.5M12 17.3v.2"/>',
    lost: '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5M9 9l4 4M13 9l-4 4"/>',
    out: '<path d="M8 16L17 7M9 7h8v8"/>'
  };
  function svg(name) { return '<svg viewBox="0 0 24 24" aria-hidden="true">' + ICONS[name] + '</svg>'; }

  var host = document.createElement('div'), root = host.attachShadow({ mode: 'open' });
  var sheet = new CSSStyleSheet();
  sheet.replaceSync(window.tjcDevCss);
  root.adoptedStyleSheets = [sheet];
  root.innerHTML = '<button class="fab" type="button" aria-label="เปิดแผง Dev">' + svg('tool') + '<span>Dev</span></button>' +
    '<section class="panel" role="dialog" aria-label="แผง Dev" hidden><header><div class="logo" style="flex:none">' + svg('tool') + '</div><div><small>แผง Dev · กำลังใช้เป็น</small><b></b></div><button type="button" class="min" aria-label="พับแผง">' + svg('min') + '</button></header>' +
    '<nav role="tablist"><button type="button" role="tab" data-tab="main">แผงคุม</button><button type="button" role="tab" data-tab="mail">อีเมล</button><button type="button" role="tab" data-tab="cmd">คำสั่ง</button></nav>' +
    '<div class="body"></div><p class="msg" role="alert" hidden></p><footer></footer></section>';
  var fab = root.querySelector('.fab'), panel = root.querySelector('.panel'), body = root.querySelector('.body'), msg = root.querySelector('.msg');

  function el(tag, props, kids) {
    var n = Object.assign(document.createElement(tag), props || {});
    (kids || []).forEach(function (k) { n.append(k); });
    return n;
  }
  function icon(name) { return el('template', { innerHTML: svg(name) }).content.firstChild; }
  function btn(label, onclick, on, ic) {
    var b = el('button', { type: 'button', onclick: onclick }, ic ? [icon(ic), label] : [label]);
    if (on !== undefined) b.setAttribute('aria-pressed', String(on));
    return b;
  }
  function group(title, cls, kids) { return [el('h4', { textContent: title }), el('div', { className: cls }, kids)]; }
  function link(label, href, ic) { return el('a', { href: href, target: '_blank' }, [icon(ic), el('span', { textContent: label }), icon('out')]); }
  function say(text) { msg.textContent = text || ''; msg.hidden = !text; }

  function post(action, data) {
    if (busy) return Promise.resolve();
    busy = true;
    say('');
    return ready.then(function () {
      if (!state) throw new Error('no state');
      data._csrf = state.csrf;
      return fetch('/__dev/' + action, { method: 'POST', headers: { 'Accept': 'application/json' }, body: new URLSearchParams(data) });
    }).then(function (r) { return r.text(); })
      .then(function (t) {
        var d; try { d = JSON.parse(t); } catch (e) { d = { message: 'ทำไม่สำเร็จ: ' + t.replace(/<[^>]*>/g, ' ').trim().slice(0, 300) }; }
        // แผงแสดงค่าใหม่ก่อน แล้วค่อยโหลดหน้า: หน้าใหม่วาดแผงเหมือนเดิมได้ทันที
        return load().then(function () { if (d.reload) location.reload(); else say(d.message); return d; });
      })
      .catch(function () { say('ติดต่อเว็บในเครื่องไม่ได้'); })
      .finally(function () { busy = false; });
  }
  function screens(w) { window.open('/__dev/screens?w=' + w + '&u=' + encodeURIComponent(location.pathname + location.search), '_blank'); }

  var views = {
    main: function () {
      var roles = [['guest', 'ไม่ล็อกอิน'], ['buyer', 'ลูกค้า'], ['accountant', 'ผู้ขาย'], ['admin', 'แอดมิน']];
      var live = el('button', { type: 'button', className: 'switch', onclick: function () { post('live', { on: state.live ? '0' : '1' }); } },
        [el('span', {}, ['โหมดเว็บจริง', el('small', { textContent: 'ซ่อนรายละเอียด error แบบที่ลูกค้าเห็น' })]), el('i')]);
      live.setAttribute('role', 'switch');
      live.setAttribute('aria-checked', String(state.live));
      return [].concat(
        group('สลับบัญชี', 'tiles', roles.map(function (r) { return btn(r[1], function () { post('account', { role: r[0] }); }, state.role === r[0], r[0]); })),
        group('ดูหน้านี้บนจอ', 'tiles', [['มือถือ', '390', 'phone'], ['แท็บเล็ต', '1030', 'tablet'], ['คอม', '1280', 'desktop'], ['เทียบกัน', '390,1030,1280', 'all']]
          .map(function (x) { return btn(x[0], function () { screens(x[1]); }, undefined, x[2]); })),
        group('สินค้าของผู้ขายทดสอบ', 'seg', [[0, 'ไม่มี'], [5, '5 ชิ้น'], [45, '45 ชิ้น']].map(function (p) { return btn(p[1], function () { post('products', { n: p[0] }); }, state.products === p[0]); })),
        group('หน้าที่ลูกค้าเห็นเมื่อมีปัญหา', 'links', [link('เว็บขัดข้อง', '/__dev/error', 'crash'), link('ไม่พบหน้า', '/__dev-404', 'lost')]),
        [live]);
    },
    mail: function () {
      if (!state.mails.length) return [el('p', { className: 'info none', textContent: 'ยังไม่มีอีเมล' })];
      return [el('ul', { className: 'mails' }, state.mails.map(function (m) {
        return el('li', {}, [el('a', { href: '/__dev/mail?id=' + m.id, target: '_blank', title: m.subject }, [icon('mail'),
          el('div', {}, [el('strong', { textContent: m.subject }), el('span', { className: 'info', textContent: m.created_at.slice(0, 16) + ' · ' + m.to_email })])])]);
      }))];
    },
    cmd: function () {
      return [el('ul', { className: 'cmds' }, Object.keys(state.commands).map(function (k) {
        var c = state.commands[k], top = el('div', { className: 'top' }, [el('span', { textContent: c.name })]), run;
        var copy = el('button', { type: 'button', className: 'copy', title: 'คัดลอก', onclick: function () {
          navigator.clipboard.writeText(c.cmd).then(function () {
            copy.classList.add('done'); copy.lastChild.replaceWith(icon('done'));
            setTimeout(function () { copy.classList.remove('done'); copy.lastChild.replaceWith(icon('copy')); }, 1500);
          }, function () { say('คัดลอกไม่ได้ ให้เลือกข้อความแล้วกด Ctrl+C'); });
        } }, [el('code', { textContent: c.cmd }), icon('copy')]);
        if (c.run) {
          run = btn('รัน', function () {
            if (busy) return;
            run.lastChild.textContent = 'กำลังรัน…';
            post('run', { key: k }).then(function (d) {
              run.lastChild.textContent = 'รัน';
              if (!d || d.output === undefined) return;
              var pre = body.querySelector('[data-cmd="' + k + '"] pre');
              pre.hidden = false;
              pre.classList.toggle('bad', d.code !== 0);
              pre.textContent = (d.code === 0 ? 'สำเร็จ' : 'ไม่สำเร็จ (รหัส ' + d.code + ')') + '\n' + d.output;
              pre.scrollIntoView({ block: 'nearest' });
            });
          }, undefined, 'run');
          run.className = 'run';
          run.disabled = !!c.off;
          top.append(run);
        }
        var li = el('li', {}, [top, copy]);
        if (c.off) li.append(el('p', { className: 'info', textContent: c.off }));
        li.append(el('pre', { hidden: true }));
        li.dataset.cmd = k;
        return li;
      }))];
    }
  };

  function render() {
    var tab = views[saved.tab] ? saved.tab : 'main', y = body.scrollTop;
    root.querySelectorAll('[data-tab]').forEach(function (b) { b.setAttribute('aria-selected', String(b.dataset.tab === tab)); });
    fab.querySelector('span').textContent = root.querySelector('header b').textContent = state.user;
    fab.classList.toggle('live', state.live);
    panel.classList.toggle('live', state.live);
    body.replaceChildren.apply(body, views[tab]());
    body.scrollTop = y;
    root.querySelector('footer').replaceChildren.apply(root.querySelector('footer'), [['ฐานข้อมูล', state.db], ['ชำระเงิน', state.payment], ['อีเมล', state.mail]]
      .map(function (x) { return el('span', {}, [x[0] + ' ', el('b', { textContent: x[1] })]); }));
  }
  function load() {
    return fetch('/__dev/state').then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (s) {
        var csrf = s.csrf;
        delete s.csrf;   // ไม่เก็บรหัสฟอร์มไว้ในเบราว์เซอร์
        var now = JSON.stringify(s);
        try { sessionStorage.setItem(KEY, now); } catch (e) { /* จำไม่ได้: หน้าถัดไปรอโหลด */ }
        state = s; state.csrf = csrf;
        if (now !== shown) { shown = now; render(); place(); }   // เหมือนเดิมก็ไม่วาดซ้ำ
      })
      .catch(function () { state = null; shown = ''; say('อ่านสถานะไม่ได้ ตรวจว่า MySQL เปิดอยู่'); });
  }
  function place() {   // แผงกับปุ่มใช้มุมขวาบนเดียวกัน (saved.at) และอยู่ในจอเสมอ แม้ย่อหน้าต่าง
    var n = panel.hidden ? fab : panel, w = document.documentElement.clientWidth, at = saved.at;
    if (!at && n === fab) return;   // ยังไม่เคยลาก: ปุ่มอยู่มุมจอตาม CSS
    at = at || { x: w - 16, y: innerHeight - n.offsetHeight - 16 };
    n.style.left = Math.max(8, Math.min(at.x, w - 8) - n.offsetWidth) + 'px';
    n.style.top = Math.max(8, Math.min(at.y, innerHeight - n.offsetHeight - 8)) + 'px';
    n.style.right = n.style.bottom = 'auto';
  }
  function toggle(open) {
    saved.open = open; save();
    fab.hidden = open; panel.hidden = !open;
    place();
  }

  var moved = false;
  fab.onclick = function () { if (!moved) { toggle(true); load(); } };
  root.querySelector('.min').onclick = function () { toggle(false); fab.focus(); };
  root.querySelectorAll('[data-tab]').forEach(function (b) { b.onclick = function () { saved.tab = b.dataset.tab; save(); say(''); if (state) { render(); place(); } load(); }; });
  function draggable(handle, box) {
    var grab = null;
    handle.addEventListener('mousedown', function (ev) { ev.preventDefault(); });   // ไม่งั้นเบราว์เซอร์ไปลากลิงก์ที่อยู่ข้างใต้แทน
    handle.addEventListener('pointerdown', function (ev) {
      if (ev.button || (handle !== box && ev.target.closest('button'))) return;
      moved = false;
      grab = { x: ev.clientX, y: ev.clientY, right: box.offsetLeft + box.offsetWidth, top: box.offsetTop };
      handle.setPointerCapture(ev.pointerId);
    });
    handle.addEventListener('pointermove', function (ev) {
      if (!grab) return;
      var dx = ev.clientX - grab.x, dy = ev.clientY - grab.y;
      if (!moved && Math.abs(dx) + Math.abs(dy) < 5) return;   // มือสั่นตอนกด ไม่นับเป็นลาก
      moved = true;
      saved.at = { x: grab.right + dx, y: grab.top + dy };
      place();
    });
    function drop() {
      if (!grab) return;
      grab = null;
      if (!moved) return;
      saved.at = { x: box.offsetLeft + box.offsetWidth, y: box.offsetTop }; save();
      setTimeout(function () { moved = false; });   // หลัง click ที่ตามมาจากการปล่อยเมาส์
    }
    handle.addEventListener('pointerup', drop);
    handle.addEventListener('pointercancel', drop);
  }
  draggable(root.querySelector('header'), panel);
  draggable(fab, fab);
  window.addEventListener('resize', place);

  document.body.append(host);
  if (state) { shown = JSON.stringify(state); render(); if (saved.open) toggle(true); }
  place();
  var ready = load().then(function () { if (saved.open && panel.hidden) toggle(true); });
})();
