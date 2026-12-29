<?php /** Corporate tax calculator panel in tax-calculator.php */ ?>
<section class="section sme-business-panel">
  <div class="container calc-layout tc sme-tax-layout">
    <form class="calc-form sme-form sme-primary-form" data-sme-form="corporate" autocomplete="off" data-nosubmit>
      <fieldset class="card">
        <legend><span class="step-no">1</span>รายได้และรายจ่ายทั้งรอบบัญชี</legend>
        <div class="grid-2">
          <label class="field">
            <span>รายได้จากขายสินค้า / บริการ</span>
            <input type="text" inputmode="decimal" data-money name="salesServiceRevenue" placeholder="0">
            <small>ไม่เกิน 30 ล้านบาท จึงใช้อัตรา SME ได้</small>
          </label>
          <label class="field">
            <span>รายจ่ายที่หักได้</span>
            <input type="text" inputmode="decimal" data-money name="deductibleExpenses" placeholder="0">
            <small>รายจ่ายของธุรกิจที่มีหลักฐานและเข้าเงื่อนไขทางภาษี</small>
          </label>
          <label class="field">
            <span>ทุนชำระแล้ว ณ วันสิ้นรอบบัญชี</span>
            <input type="text" inputmode="decimal" data-money name="paidUpCapital" placeholder="0">
            <small>ต้องกรอกเพื่อใช้อัตรา SME (ไม่เกิน 5 ล้านบาท) ถ้าว่างจะคิด 20%</small>
          </label>
          <label class="field">
            <span>ภาษีที่ถูกหัก ณ ที่จ่ายไว้แล้ว</span>
            <input type="text" inputmode="decimal" data-money name="withholdingCredits" placeholder="0">
            <small>ดูได้จากหนังสือรับรองการหักภาษี ณ ที่จ่าย (50 ทวิ)</small>
          </label>
        </div>

      <details class="more">
        <summary>มีรายได้อื่น หรือจ่ายภาษีครึ่งปีแล้ว</summary>
        <div class="grid-2">
          <label class="field">
            <span>รายได้อื่น</span>
            <input type="text" inputmode="decimal" data-money name="otherRevenue" placeholder="0">
            <small>เช่น ดอกเบี้ยรับ ไม่ใช้ตรวจเพดานรายได้ SME</small>
          </label>
          <label class="field">
            <span>ภาษีครึ่งปีที่ชำระแล้ว (ภ.ง.ด.51)</span>
            <input type="text" inputmode="decimal" data-money name="halfYearCredits" placeholder="0">
            <small>นำมาหักออกจากภาษีสิ้นรอบบัญชี</small>
          </label>
        </div>
      </details>

      <details class="more">
        <summary>มีขาดทุนยกมาจากปีก่อน</summary>
        <p class="calc-note">กรอกผลขาดทุนสุทธิทางภาษีจาก 1–5 รอบบัญชีก่อนเท่านั้น ระบบใช้รอบที่เก่าสุดก่อน วันสิ้นรอบมีไว้ประกอบการตรวจเอกสาร</p>
        <div class="grid-2">
          <label class="field">
            <span>ขาดทุนจาก 5 รอบบัญชีก่อน</span>
            <input type="text" inputmode="decimal" data-money name="lossYear5" placeholder="0">
          </label>
          <label class="field">
            <span>วันสิ้นรอบ (ประกอบเอกสาร)</span>
            <input type="date" name="lossDate5" data-start="<?= (int) date('Y') - 5 ?>-12-31">
          </label>
          <label class="field">
            <span>ขาดทุนจาก 4 รอบบัญชีก่อน</span>
            <input type="text" inputmode="decimal" data-money name="lossYear4" placeholder="0">
          </label>
          <label class="field">
            <span>วันสิ้นรอบ (ประกอบเอกสาร)</span>
            <input type="date" name="lossDate4" data-start="<?= (int) date('Y') - 4 ?>-12-31">
          </label>
          <label class="field">
            <span>ขาดทุนจาก 3 รอบบัญชีก่อน</span>
            <input type="text" inputmode="decimal" data-money name="lossYear3" placeholder="0">
          </label>
          <label class="field">
            <span>วันสิ้นรอบ (ประกอบเอกสาร)</span>
            <input type="date" name="lossDate3" data-start="<?= (int) date('Y') - 3 ?>-12-31">
          </label>
          <label class="field">
            <span>ขาดทุนจาก 2 รอบบัญชีก่อน</span>
            <input type="text" inputmode="decimal" data-money name="lossYear2" placeholder="0">
          </label>
          <label class="field">
            <span>วันสิ้นรอบ (ประกอบเอกสาร)</span>
            <input type="date" name="lossDate2" data-start="<?= (int) date('Y') - 2 ?>-12-31">
          </label>
          <label class="field">
            <span>ขาดทุนจากรอบบัญชีก่อน</span>
            <input type="text" inputmode="decimal" data-money name="lossYear1" placeholder="0">
          </label>
          <label class="field">
            <span>วันสิ้นรอบ (ประกอบเอกสาร)</span>
            <input type="date" name="lossDate1" data-start="<?= (int) date('Y') - 1 ?>-12-31">
          </label>
        </div>
      </details>

      <details class="more">
        <summary>มีรายการต้องบวกกลับ (รายจ่ายต้องห้าม ค่าเสื่อม ดอกเบี้ย)</summary>
        <p class="calc-note">ช่องรายจ่าย ให้กรอกเฉพาะยอดที่รวมไว้ใน “รายจ่ายที่หักได้” ด้านบนแล้ว แต่ทางภาษีหักไม่ได้ ถ้าไม่ได้รวมไว้ ไม่ต้องกรอก</p>
        <div class="grid-2">
          <label class="field">
            <span>รายได้ที่ต้องปรับเพิ่ม</span>
            <input type="text" inputmode="decimal" data-money name="incomeAddBack" placeholder="0">
            <small>รายได้ที่บันทึกบัญชีไม่ครบหรือปรับเพิ่มตามกฎหมาย</small>
          </label>
          <label class="field">
            <span>รายจ่ายต้องห้าม</span>
            <input type="text" inputmode="decimal" data-money name="nonDeductibleExpenses" placeholder="0">
            <small>เช่น รายจ่ายส่วนตัว หรือไม่มีหลักฐานตามเกณฑ์</small>
          </label>
          <label class="field">
            <span>ค่าเสื่อมราคาที่บวกกลับ</span>
            <input type="text" inputmode="decimal" data-money name="depreciationAddBack" placeholder="0">
            <small>ส่วนที่เกินสิทธิทางภาษี</small>
          </label>
          <label class="field">
            <span>ดอกเบี้ยจ่ายที่บวกกลับ</span>
            <input type="text" inputmode="decimal" data-money name="interestAddBack" placeholder="0">
            <small>เฉพาะส่วนที่หักไม่ได้</small>
          </label>
        </div>
      </details>

      <details class="more">
        <summary>มีเงินบริจาค หรือสิทธิหักรายจ่ายเพิ่ม</summary>
        <div class="grid-2">
          <label class="field">
            <span>เงินบริจาคที่หักได้เพิ่ม</span>
            <input type="text" inputmode="decimal" data-money name="donationDeduction" placeholder="0">
            <small>หักได้ไม่เกิน 2% ของกำไรสุทธิก่อนหักเงินบริจาค</small>
          </label>
          <label class="field">
            <span>ประเภทสิทธิหักเพิ่ม</span>
            <select name="additionalDeductionType"><option value="none">ไม่มี</option><option value="rnd">วิจัยและพัฒนา / มาตรการรัฐ</option><option value="other">สิทธิอื่นที่มีหลักฐาน</option></select>
            <small>ต้องเลือกประเภทก่อน ยอดหักเพิ่มจึงจะถูกนำไปคำนวณ</small>
          </label>
          <label class="field">
            <span>ยอดที่ต้องการใช้สิทธิหักเพิ่ม</span>
            <input type="text" inputmode="decimal" data-money name="additionalDeduction" placeholder="0">
          </label>
          <label class="field">
            <span>เพดานสิทธิที่เหลือและตรวจสอบแล้ว</span>
            <input type="text" inputmode="decimal" data-money name="additionalDeductionCap" placeholder="0">
            <small>ระบบหักได้ไม่เกินยอดนี้</small>
          </label>
        </div>
      </details>

      <details class="more">
        <summary>เปลี่ยนอัตราภาษี / มีสิทธิ BOI</summary>
        <div class="grid-2">
          <label class="field">
            <span>ประเภทอัตราภาษี</span>
            <select name="cit"><option value="sme">SME (0% / 15% / 20%)</option><option value="standard">บริษัททั่วไป 20%</option></select>
            <small>ถ้าไม่เข้าเกณฑ์ SME ระบบใช้ 20% ให้เอง</small>
          </label>
          <label class="field">
            <span>สิทธิ BOI / เขตส่งเสริม</span>
            <select name="specialRateType"><option value="none">ไม่มี / ไม่ใช้สิทธิ</option><option value="approved">มีอัตราที่อนุมัติแล้ว</option></select>
          </label>
          <label class="field">
            <span>อัตราภาษีพิเศษที่อนุมัติ</span>
            <div class="sme-rate"><input type="number" name="specialRate" min="0" max="20" step="0.01" value="0" inputmode="decimal"><span>%</span></div>
            <small>ใช้เฉพาะเมื่อสิทธิครอบคลุมกำไรสุทธิทั้งหมด</small>
          </label>
        </div>
      </details>
      </fieldset>
    </form>

    <aside class="calc-result sme-corporate-result" aria-live="polite">
      <div class="card result-main is-zero" id="sme-result" data-corporate-result>
        <div class="result-eyebrow">ผลการคำนวณนิติบุคคล</div>
        <div class="result-label" data-out="corporateLabel">ภาษีที่ต้องชำระโดยประมาณ</div>
        <div class="result-amount" data-out="corporateBalance">฿0</div>
        <div class="result-sub" data-out="corporateResultSub">สำหรับรอบบัญชีนี้</div>
      </div>
      <div class="card">
        <h2 class="card-title">สรุปการคำนวณ</h2>
        <table class="summary">
          <tr><td>กำไร/(ขาดทุน) ทางบัญชีก่อนปรับปรุง</td><td data-out="corporateAccountingProfit">฿0</td></tr>
          <tr data-optional><td>รวมรายการปรับเพิ่ม</td><td data-out="corporateAddBacks">+฿0</td></tr>
          <tr data-optional><td>รวมรายการหักเพิ่ม</td><td data-out="corporateDeductions">−฿0</td></tr>
          <tr data-optional><td>เงินบริจาคที่ใช้หักได้</td><td data-out="corporateDonationDeduction">−฿0</td></tr>
          <tr><td>กำไร/(ขาดทุน) สุทธิทางภาษีก่อนขาดทุนยกมา</td><td data-out="corporateProfit">฿0</td></tr>
          <tr data-optional><td>ขาดทุนยกมาที่ใช้</td><td data-out="corporateLossUsed">−฿0</td></tr>
          <tr><td>ฐานภาษีหลังหักขาดทุนยกมา</td><td data-out="corporateTaxable">฿0</td></tr>
          <tr class="total"><td>ภาษีเงินได้นิติบุคคล</td><td data-out="corporateTax">฿0</td></tr>
          <tr data-optional><td>ภาษีหัก ณ ที่จ่าย</td><td data-out="corporateWithholdingCredits">−฿0</td></tr>
          <tr data-optional><td>ภาษีครึ่งปีที่ชำระแล้ว (ภ.ง.ด.51)</td><td data-out="corporateHalfYearCredits">−฿0</td></tr>
          <tr data-optional><td>เครดิตภาษีรวม</td><td data-out="corporateCredits">−฿0</td></tr>
          <tr><td>อัตราภาษีที่แท้จริง</td><td data-out="corporateRate">0%</td></tr>
        </table>
        <p class="calc-note small" data-out="corporateMethod"></p>
        <p class="small muted" data-out="corporateSpecialRateNote"></p>
        <p class="small muted" data-out="corporateSmeStatus"></p>
        <p class="small muted" data-out="corporateLossNote"></p>
        <p class="small muted" data-out="corporateDonationNote"></p>
        <p class="small muted" data-out="corporateAdditionalDeductionNote"></p>
      </div>
      <p class="disclaimer small">ผลลัพธ์เป็นการประมาณการเบื้องต้น ไม่รวม VAT ภาษีเงินปันผล สิทธิ BOI และรายการปรับปรุงเฉพาะกรณี</p>
    </aside>

    <div class="tax-dock" data-state="zero" aria-hidden="true">
      <div class="dock-text">
        <span class="dock-label" data-out="dockLabel">ภาษีที่ต้องชำระโดยประมาณ</span>
        <strong class="dock-amount" data-out="dockBalance">฿0</strong>
        <span class="dock-sub" data-out="dockResultSub">กรอกรายได้เพื่อเริ่มคำนวณ</span>
      </div>
      <a href="#sme-result" class="dock-btn" tabindex="-1">ดูวิธีคิด</a>
    </div>
  </div>

  <div class="container sme-extra-tools">
    <details class="card more sme-tool" id="compare">
      <summary><span class="step-no">2</span>เปรียบเทียบภาษี: บุคคลธรรมดา กับ บริษัท</summary>
      <p class="muted small">เปรียบเทียบภาษีจากกำไรธุรกิจในนามบุคคลธรรมดากับบริษัท</p>
      <div class="sme-tool-grid"><form class="sme-form" data-sme-form="compare"><label class="field"><span>รายได้จากขาย/บริการต่อปี</span><input type="number" name="revenue" min="0" value="1500000"><small>ใช้ตรวจสิทธิ SME · บาท</small></label><label class="field"><span>ทุนชำระแล้ว ณ วันสิ้นรอบบัญชี</span><input type="number" name="paidUpCapital" min="0" inputmode="decimal"><small>ต้องกรอกเมื่อเลือก SME · บาท</small></label><label class="field"><span>ค่าใช้จ่ายธุรกิจที่หักได้</span><input type="number" name="expenses" min="0" value="750000"><small>บาท</small></label><label class="field"><span>ค่าลดหย่อนส่วนบุคคลอื่น ๆ</span><input type="number" name="deductions" min="0" value="60000"><small>สำหรับฝั่งบุคคล · บาท</small></label><label class="field"><span>อัตราภาษีบริษัท</span><select name="cit"><option value="sme">SME (0% / 15% / 20%)</option><option value="standard">บริษัททั่วไป 20%</option></select></label></form><div class="sme-result"><span class="sme-result-label">ภาษีโดยประมาณต่อปี</span><div class="sme-compare-result"><div><span>บุคคลธรรมดา</span><strong data-out="personalTax">฿0</strong><small data-out="personalBase"></small></div><div><span>บริษัท</span><strong data-out="companyTax">฿0</strong><small data-out="companyBase"></small></div></div><p class="sme-answer" data-out="compareAnswer"></p><p class="small muted" data-out="compareSmeStatus"></p></div></div>
    </details>

    <details class="card more sme-tool" id="withholding">
      <summary><span class="step-no">3</span>คำนวณภาษีหัก ณ ที่จ่าย</summary>
      <p class="muted small">คำนวณยอดหักและยอดสุทธิที่ผู้รับเงินได้รับ</p>
      <div class="sme-tool-grid"><form class="sme-form" data-sme-form="wht"><label class="field"><span>ประเภทการจ่ายเงิน</span><select name="type"><option value="3">ค่าบริการ / ค่าจ้างทำของ — 3%</option><option value="2">ค่าโฆษณา — 2%</option><option value="5">ค่าเช่า — 5%</option><option value="1">ค่าขนส่ง — 1%</option></select></label><label class="field"><span>สถานะผู้รับเงิน</span><select name="recipient"><option value="individual">บุคคลธรรมดาในไทย</option><option value="company">นิติบุคคลในไทย</option><option value="foreign">ต่างประเทศ / กรณีพิเศษ</option></select></label><label class="field"><span>ยอดก่อน VAT</span><input type="number" name="amount" min="0" value="10000"><small>บาท</small></label><label class="field"><span>อัตราหัก ณ ที่จ่าย</span><div class="sme-rate"><input type="number" name="rate" min="0" max="100" step="0.01" value="3"><span>%</span></div></label></form><div class="sme-result"><span class="sme-result-label">ยอดชำระสุทธิ</span><strong class="sme-total" data-out="whtNet">฿0</strong><dl class="sme-lines"><div><dt>ยอดหัก ณ ที่จ่าย</dt><dd data-out="whtTax">฿0</dd></div><div><dt>ผู้รับได้รับสุทธิ</dt><dd data-out="whtNetLine">฿0</dd></div><div><dt>อัตราที่ใช้</dt><dd data-out="whtRate">0%</dd></div></dl><p class="small muted" data-out="whtNote"></p></div></div>
    </details>

    <details class="card more sme-tool" id="breakeven">
      <summary><span class="step-no">4</span>คำนวณจุดคุ้มทุน</summary>
      <p class="muted small">ประเมินยอดขายขั้นต่ำจากต้นทุนคงที่และกำไรต่อหน่วย</p>
      <div class="sme-tool-grid"><form class="sme-form" data-sme-form="break"><label class="field"><span>ต้นทุนคงที่ต่อเดือน</span><input type="number" name="fixed" min="0" value="30000"><small>เช่น ค่าเช่า เงินเดือน โปรแกรม</small></label><label class="field"><span>ราคาขายต่อหน่วย</span><input type="number" name="price" min="0" value="500"><small>บาท</small></label><label class="field"><span>ต้นทุนผันแปรต่อหน่วย</span><input type="number" name="variable" min="0" value="220"><small>บาท</small></label><label class="field"><span>เป้าขายต่อเดือน</span><input type="number" name="target" min="0" value="150"><small>ไม่บังคับ · หน่วย</small></label></form><div class="sme-result"><span class="sme-result-label">จุดคุ้มทุน</span><strong class="sme-total" data-out="beUnits">0 หน่วย</strong><dl class="sme-lines"><div><dt>ยอดขายขั้นต่ำ</dt><dd data-out="beSales">฿0</dd></div><div><dt>กำไรส่วนเกินต่อหน่วย</dt><dd data-out="beMargin">฿0</dd></div><div><dt>ผลจากเป้าขาย</dt><dd data-out="beTarget">—</dd></div></dl></div></div>
    </details>

    <div class="form-actions">
      <button type="button" class="btn btn-ghost" data-sme-reset>ล้างข้อมูล</button>
    </div>
  </div>
</section>
<script src="<?= e(asset('js/sme-calculators.js')) ?>" defer></script>
