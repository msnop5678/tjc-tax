// แบนเนอร์คุกกี้ + Google Analytics แบบขอความยินยอมก่อน (PDPA)
// GA โหลดเฉพาะเมื่อผู้ใช้กด "ยอมรับ" — ปฏิเสธ/ยังไม่ตอบ = ไม่มีคุกกี้วิเคราะห์เลย
(function () {
  var box = document.getElementById('cookie-banner');
  if (!box) return;
  var gaId = box.dataset.ga;
  var NAME = 'cookie_consent';
  var MAX_AGE = 60 * 60 * 24 * 180;   // จำคำตอบ 180 วัน แล้วถามใหม่

  function getChoice() {
    var m = document.cookie.match(/(?:^|;\s*)cookie_consent=(granted|denied)/);
    return m ? m[1] : null;
  }
  function setChoice(v) {
    document.cookie = NAME + '=' + v + '; Max-Age=' + MAX_AGE + '; Path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
  }
  function loadGa() {
    if (window.__gaLoaded) return;
    window.__gaLoaded = true;
    window.dataLayer = window.dataLayer || [];
    window.gtag = function () { window.dataLayer.push(arguments); };
    window.gtag('js', new Date());
    window.gtag('config', gaId);
    var s = document.createElement('script');
    s.async = true;
    s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(gaId);
    document.head.appendChild(s);
  }
  function clearGaCookies() {   // ถอนความยินยอม → ลบคุกกี้ _ga* ทั้งบนโดเมนนี้และโดเมนแม่
    var host = location.hostname, parts = host.split('.');
    var domains = ['', host];
    for (var i = 1; i < parts.length - 1; i++) domains.push('.' + parts.slice(i).join('.'));
    document.cookie.split(';').forEach(function (c) {
      var n = c.split('=')[0].trim();
      if (n.indexOf('_ga') !== 0) return;
      domains.forEach(function (d) {
        document.cookie = n + '=; Max-Age=0; Path=/' + (d ? '; Domain=' + d : '');
      });
    });
  }
  function show() { box.hidden = false; }
  function hide() { box.hidden = true; }

  box.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-consent]');
    if (!b) return;
    var v = b.dataset.consent;
    var was = getChoice();
    setChoice(v);
    hide();
    if (v === 'granted') loadGa();
    else if (was === 'granted') { clearGaCookies(); location.reload(); }   // หยุดสคริปต์ GA ที่โหลดไปแล้ว
  });
  document.addEventListener('click', function (ev) {
    if (ev.target.closest && ev.target.closest('[data-cookie-settings]')) { ev.preventDefault(); show(); }
  });

  var choice = getChoice();
  if (choice === 'granted') loadGa();
  else if (choice === null) show();
})();
