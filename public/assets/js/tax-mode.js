(function () {
  'use strict';
  function ready() {
    var personal = document.getElementById('tax-personal-panel');
    var business = document.getElementById('tax-business-panel');
    var buttons = document.querySelectorAll('[data-tax-mode]');
    var heading = document.querySelector('.tc-hero h1');
    if (!personal || !business || !buttons.length) return;
    function setMode(mode, updateUrl) {
      var isBusiness = mode === 'business';
      // ใช้ทั้ง hidden และ inline display: บาง stylesheet / browser extension อาจ override
      // [hidden] ได้ ทำให้ปุ่มเปลี่ยนแต่ยังเห็นฟอร์มของอีกโหมดอยู่
      personal.hidden = isBusiness;
      business.hidden = !isBusiness;
      personal.style.display = isBusiness ? 'none' : '';
      business.style.display = isBusiness ? 'block' : 'none';
      buttons.forEach(function (button) {
        var active = button.dataset.taxMode === mode;
        button.classList.toggle('active', active);
        button.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      if (heading) heading.textContent = isBusiness ? 'คำนวณภาษีเงินได้นิติบุคคล' : heading.dataset.personalTitle;
      if (updateUrl && window.history && window.history.replaceState) {
        var url = new URL(window.location.href);
        if (isBusiness) url.searchParams.set('type', 'business'); else url.searchParams.delete('type');
        window.history.replaceState(null, '', url.pathname + url.search + url.hash);
      }
      var switcher = document.querySelector('.tax-mode-bar');
      if (switcher) switcher.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    if (heading) heading.dataset.personalTitle = heading.textContent;
    buttons.forEach(function (button) { button.addEventListener('click', function () { setMode(button.dataset.taxMode, true); }); });
    if (new URLSearchParams(window.location.search).get('type') === 'business') setMode('business', false);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
  else ready();
})();
