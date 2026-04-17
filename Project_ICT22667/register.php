<?php
session_start();
if (isset($_SESSION['role'])) { header("Location: order.php"); exit; }
$error   = $_GET['error']   ?? '';
$success = $_GET['success'] ?? '';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kleen — สมัครสมาชิก</title>
<link rel="stylesheet" href="customer-theme.css">
<style>
body {
  min-height:100vh; display:flex; align-items:center; justify-content:center;
  background:linear-gradient(135deg,#e8f0fe 0%,#f5f7fa 60%,#dbeafe 100%);
  padding:24px;
}
.reg-wrap { width:100%; max-width:480px; animation:fadeUp 0.4s ease both; }
@keyframes fadeUp { from{opacity:0;transform:translateY(20px)} to{opacity:1;transform:translateY(0)} }
.brand { text-align:center; margin-bottom:24px; }
.brand-logo {
  width:50px; height:50px; background:var(--primary);
  border-radius:12px; display:grid; place-items:center;
  font-size:24px; margin:0 auto 10px;
  box-shadow:0 6px 16px rgba(26,110,245,0.25);
}
.brand-name { font-size:24px; font-weight:800; color:var(--text); letter-spacing:-0.5px; }
.brand-sub  { font-size:13px; color:var(--text-muted); margin-top:2px; }
.reg-card {
  background:#fff; border:1px solid var(--border);
  border-radius:var(--radius-xl); padding:28px;
  box-shadow:0 10px 30px rgba(0,0,0,0.08);
}
.card-title { font-size:18px; font-weight:700; margin-bottom:4px; }
.card-sub   { font-size:13px; color:var(--text-muted); margin-bottom:20px; }
.input-group { position:relative; }
.input-icon  { position:absolute; left:12px; top:50%; transform:translateY(-50%); font-size:14px; opacity:0.4; pointer-events:none; }
.c-input.wi  { padding-left:38px; }
.pw-bar  { height:3px; background:var(--border); border-radius:2px; margin-top:5px; overflow:hidden; }
.pw-fill { height:100%; width:0; border-radius:2px; transition:width 0.3s, background 0.3s; }
.pw-rule { font-size:12px; color:#9ca3af; margin-bottom:3px; transition:color 0.2s; }
.pw-rule:last-child { margin-bottom:0; }
.pw-rule.pass { color:#059669; }
.pw-rule.fail { color:#dc2626; }

/* Normal member info box */
.normal-info {
  background: #f8faff;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  padding: 12px 14px;
  margin-bottom: 16px;
  display: flex;
  align-items: flex-start;
  gap: 10px;
}
.normal-info-icon { font-size: 20px; flex-shrink: 0; margin-top: 1px; }
.normal-info-text { font-size: 12px; color: var(--text-sub); line-height: 1.6; }
.normal-info-text strong { color: var(--text); font-weight: 600; display: block; margin-bottom: 2px; }

/* Member upgrade hint */
.member-hint {
  background: var(--primary-light);
  border: 1px solid #bfdbfe;
  border-radius: var(--radius-md);
  padding: 10px 14px;
  margin-bottom: 16px;
  font-size: 12px;
  color: #1e40af;
  display: flex;
  align-items: flex-start;
  gap: 8px;
  line-height: 1.6;
}

.divider { display:flex; align-items:center; gap:12px; margin:18px 0 0; color:var(--text-muted); font-size:12px; }
.divider::before, .divider::after { content:''; flex:1; height:1px; background:var(--border); }
.login-link { text-align:center; font-size:13px; color:var(--text-muted); margin-top:12px; }
.login-link a { color:var(--primary); text-decoration:none; font-weight:600; }
</style>
</head>
<body>
<div class="reg-wrap">
  <div class="brand">
    <div class="brand-logo">🧺</div>
    <div class="brand-name">Kleen</div>
    <div class="brand-sub">Laundry Service</div>
  </div>

  <div class="reg-card">
    <div class="card-title">สมัครสมาชิกใหม่</div>
    <div class="card-sub">กรอกข้อมูลเพื่อเริ่มใช้บริการ</div>

    <?php if (!empty($error)):   ?><div class="c-alert c-alert-error">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if (!empty($success)): ?><div class="c-alert c-alert-success">✅ <?= htmlspecialchars($success) ?></div><?php endif; ?>

    <!-- ข้อมูลประเภทสมาชิกเริ่มต้น -->
    <div class="normal-info">
      <div class="normal-info-icon">👤</div>
      <div class="normal-info-text">
        <strong>ลูกค้าทั่วไป (Normal)</strong>
        สมัครได้ฟรี ใช้บริการจองซักรีดและติดตามออเดอร์ได้ทันที
      </div>
    </div>

    <!-- แนะนำ Member -->
    <div class="member-hint">
      ⭐ อยากได้ส่วนลด 10%? หลังสมัครแล้วสามารถ <strong>ขอสมัคร Member</strong> ได้ในหน้าโปรไฟล์ รอพนักงานอนุมัติเพียงครั้งเดียว
    </div>

    <form action="process_register.php" method="POST">
      <!-- MemberType = Normal เสมอ ลูกค้าเลือกไม่ได้ -->
      <input type="hidden" name="member_type" value="Normal">

      <div class="c-field">
        <label class="c-label">ชื่อ-นามสกุล</label>
        <div class="input-group">
          <span class="input-icon">👤</span>
          <input type="text" name="name" class="c-input wi" placeholder="กรอกชื่อ-นามสกุล" required>
        </div>
      </div>

      <div class="c-field">
        <label class="c-label">อีเมล</label>
        <div class="input-group">
          <span class="input-icon">✉️</span>
          <input type="email" name="email" class="c-input wi" placeholder="example@email.com" required>
        </div>
      </div>

      <div class="c-form-row">
        <div class="c-field">
          <label class="c-label">เบอร์โทรศัพท์</label>
          <div class="input-group">
            <span class="input-icon">📱</span>
            <input type="tel" name="phone" class="c-input wi"
                   placeholder="0812345678" pattern="[0-9]{10}" maxlength="10" required>
          </div>
        </div>
        <div class="c-field">
          <label class="c-label">ที่อยู่</label>
          <div class="input-group">
            <span class="input-icon">📍</span>
            <input type="text" name="address" class="c-input wi" placeholder="บ้านเลขที่ ถนน...">
          </div>
        </div>
      </div>

      <div class="c-field">
        <label class="c-label">รหัสผ่าน</label>
        <div class="input-group">
          <span class="input-icon">🔒</span>
          <input type="password" name="password" id="pw" class="c-input wi"
                 placeholder="อย่างน้อย 8 ตัวอักษร" required minlength="8"
                 oninput="checkPw(this.value)">
        </div>
        <div class="pw-bar"><div class="pw-fill" id="pw-fill"></div></div>
        <!-- เงื่อนไขรหัสผ่าน -->
        <div style="margin-top:8px;padding:10px 12px;background:#f8faff;border:1px solid #e5e7eb;border-radius:8px;">
          <div style="font-size:11px;font-weight:600;color:#6b7280;margin-bottom:6px;letter-spacing:0.5px">เงื่อนไขรหัสผ่าน</div>
          <div id="rule-len"   class="pw-rule">✗ &nbsp;ความยาวอย่างน้อย 8 ตัวอักษร</div>
          <div id="rule-upper" class="pw-rule">✗ &nbsp;มีตัวพิมพ์ใหญ่ (A-Z) อย่างน้อย 1 ตัว</div>
          <div id="rule-lower" class="pw-rule">✗ &nbsp;มีตัวพิมพ์เล็ก (a-z) อย่างน้อย 1 ตัว</div>
        </div>
      </div>

      <div class="c-field">
        <label class="c-label">ยืนยันรหัสผ่าน</label>
        <div class="input-group">
          <span class="input-icon">🔒</span>
          <input type="password" name="confirm_password" class="c-input wi"
                 placeholder="กรอกรหัสผ่านอีกครั้ง" required>
        </div>
      </div>

      <button type="submit" class="c-btn c-btn-primary"
              style="width:100%;justify-content:center;padding:12px;font-size:15px;margin-top:4px">
        สมัครสมาชิก →
      </button>
    </form>

    <div class="divider">มีบัญชีแล้ว?</div>
    <div class="login-link"><a href="login.php">เข้าสู่ระบบ</a></div>
  </div>
</div>

<script>
function checkPw(v) {
  const fill   = document.getElementById('pw-fill');
  const rLen   = document.getElementById('rule-len');
  const rUpper = document.getElementById('rule-upper');
  const rLower = document.getElementById('rule-lower');

  const hasLen   = v.length >= 8;
  const hasUpper = /[A-Z]/.test(v);
  const hasLower = /[a-z]/.test(v);

  setRule(rLen,   hasLen,   '✓ &nbsp;ความยาวอย่างน้อย 8 ตัวอักษร',          '✗ &nbsp;ความยาวอย่างน้อย 8 ตัวอักษร');
  setRule(rUpper, hasUpper, '✓ &nbsp;มีตัวพิมพ์ใหญ่ (A-Z) อย่างน้อย 1 ตัว', '✗ &nbsp;มีตัวพิมพ์ใหญ่ (A-Z) อย่างน้อย 1 ตัว');
  setRule(rLower, hasLower, '✓ &nbsp;มีตัวพิมพ์เล็ก (a-z) อย่างน้อย 1 ตัว', '✗ &nbsp;มีตัวพิมพ์เล็ก (a-z) อย่างน้อย 1 ตัว');

  const score = [hasLen, hasUpper, hasLower].filter(Boolean).length;
  fill.style.width      = v.length ? (['33%','66%','100%'][score-1]||'10%') : '0';
  fill.style.background = v.length ? (['#dc2626','#d97706','#059669'][score-1]||'#dc2626') : '';
}

function setRule(el, pass, passText, failText) {
  el.innerHTML  = pass ? passText : failText;
  el.className  = 'pw-rule ' + (pass ? 'pass' : 'fail');
}

document.querySelector('form').addEventListener('submit', function(e) {
  const pw = document.getElementById('pw').value;
  const errors = [];
  if (pw.length < 8)     errors.push('รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร');
  if (!/[A-Z]/.test(pw)) errors.push('รหัสผ่านต้องมีตัวพิมพ์ใหญ่ (A-Z) อย่างน้อย 1 ตัว');
  if (!/[a-z]/.test(pw)) errors.push('รหัสผ่านต้องมีตัวพิมพ์เล็ก (a-z) อย่างน้อย 1 ตัว');
  if (errors.length) {
    e.preventDefault();
    let errBox = document.getElementById('pw-error');
    if (!errBox) {
      errBox = document.createElement('div');
      errBox.id = 'pw-error';
      errBox.style.cssText = 'background:#fee2e2;border:1px solid #fca5a5;border-radius:8px;padding:10px 14px;font-size:13px;color:#dc2626;margin-bottom:14px;';
      document.querySelector('form').prepend(errBox);
    }
    errBox.innerHTML = errors.map(e => '⚠️ '+e).join('<br>');
    window.scrollTo(0,0);
    if (pw.length < 8)     document.getElementById('rule-len').className   = 'pw-rule fail';
    if (!/[A-Z]/.test(pw)) document.getElementById('rule-upper').className = 'pw-rule fail';
    if (!/[a-z]/.test(pw)) document.getElementById('rule-lower').className = 'pw-rule fail';
  }
});
</script>
</body>
</html>
