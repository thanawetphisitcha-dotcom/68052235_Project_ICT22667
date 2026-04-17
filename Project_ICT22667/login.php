<?php
session_start();
if (isset($_SESSION['role'])) {
    header("Location: " . ($_SESSION['role']==='employee'?'dashboard.php':($_SESSION['role']==='rider'?'rider_dashboard.php':'order.php'))); exit;
}
$error      = $_GET['error']   ?? '';
$success    = $_GET['success'] ?? '';
$activeRole = $_GET['role']    ?? 'customer';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kleen — เข้าสู่ระบบ</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@300;400;500;600;700;800&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
  :root {
    --primary:      #1a6ef5;
    --primary-dark: #1254c4;
    --primary-light:#e8f0fe;
    --text:         #111827;
    --text-sub:     #4b5563;
    --text-muted:   #9ca3af;
    --border:       #e5e7eb;
    --success:      #059669;
    --success-bg:   #d1fae5;
    --danger:       #dc2626;
    --danger-bg:    #fee2e2;
  }

  * { margin:0; padding:0; box-sizing:border-box; }

  body {
    font-family: 'DM Sans','Noto Sans Thai',sans-serif;
    min-height: 100vh;
    display: flex;
    background: #f0f4ff;
    -webkit-font-smoothing: antialiased;
  }

  /* ===== LEFT PANEL ===== */
  .left-panel {
    flex: 1;
    background: linear-gradient(160deg, #1a6ef5 0%, #0d4bc4 60%, #0a3a9e 100%);
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    padding: 48px 52px;
    position: relative;
    overflow: hidden;
    min-height: 100vh;
  }

  /* วงกลมตกแต่ง */
  .left-panel::before {
    content: '';
    position: absolute;
    width: 400px; height: 400px;
    border-radius: 50%;
    border: 60px solid rgba(255,255,255,0.06);
    top: -100px; right: -100px;
  }
  .left-panel::after {
    content: '';
    position: absolute;
    width: 280px; height: 280px;
    border-radius: 50%;
    border: 40px solid rgba(255,255,255,0.05);
    bottom: 80px; left: -80px;
  }

  .left-top { position: relative; z-index: 2; }

  .brand-row {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 64px;
  }

  .brand-icon {
    width: 52px; height: 52px;
    background: rgba(255,255,255,0.2);
    border-radius: 14px;
    display: grid; place-items: center;
    font-size: 26px;
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255,255,255,0.25);
  }

  .brand-name {
    font-size: 26px;
    font-weight: 800;
    color: #fff;
    letter-spacing: -0.5px;
  }

  .brand-name span {
    display: block;
    font-size: 12px;
    font-weight: 400;
    color: rgba(255,255,255,0.65);
    letter-spacing: 2px;
    text-transform: uppercase;
    margin-top: 1px;
  }

  .hero-th {
    font-size: 44px;
    font-weight: 800;
    color: #fff;
    line-height: 1.2;
    letter-spacing: -0.5px;
    margin-bottom: 16px;
  }

  .hero-th em {
    font-style: normal;
    color: #93c5fd;
  }

  .hero-sub {
    font-size: 16px;
    color: rgba(255,255,255,0.7);
    line-height: 1.7;
    max-width: 320px;
  }

  /* Feature list */
  .feature-list {
    position: relative;
    z-index: 2;
    display: flex;
    flex-direction: column;
    gap: 14px;
  }

  .feature-item {
    display: flex;
    align-items: center;
    gap: 12px;
    background: rgba(255,255,255,0.1);
    border: 1px solid rgba(255,255,255,0.15);
    border-radius: 12px;
    padding: 12px 16px;
    backdrop-filter: blur(6px);
  }

  .feature-icon {
    font-size: 20px;
    flex-shrink: 0;
  }

  .feature-text-th {
    font-size: 14px;
    font-weight: 600;
    color: #fff;
  }

  .feature-text-en {
    font-size: 11px;
    color: rgba(255,255,255,0.55);
    margin-top: 1px;
  }

  /* ===== RIGHT PANEL ===== */
  .right-panel {
    width: 440px;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 36px;
    background: #fff;
    box-shadow: -8px 0 40px rgba(0,0,0,0.06);
  }

  .login-box { width: 100%; max-width: 360px; }

  .login-greeting {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 2px;
    text-transform: uppercase;
    color: var(--primary);
    margin-bottom: 6px;
  }

  .login-title {
    font-size: 24px;
    font-weight: 800;
    color: var(--text);
    letter-spacing: -0.4px;
    margin-bottom: 6px;
  }

  .login-sub {
    font-size: 14px;
    color: var(--text-muted);
    margin-bottom: 24px;
    line-height: 1.5;
  }

  /* Role tabs */
  .role-tabs {
    display: flex;
    background: #f3f4f6;
    border-radius: 10px;
    padding: 3px;
    margin-bottom: 22px;
    gap: 2px;
  }

  .role-tab {
    flex: 1;
    padding: 8px 6px;
    border: none;
    background: transparent;
    color: var(--text-muted);
    font-family: 'DM Sans','Noto Sans Thai',sans-serif;
    font-size: 13px;
    font-weight: 500;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
  }

  .role-tab.active {
    background: #fff;
    color: var(--primary);
    font-weight: 700;
    box-shadow: 0 1px 4px rgba(0,0,0,0.1);
  }

  /* Note box */
  .note-box {
    background: var(--primary-light);
    border: 1px solid #bfdbfe;
    border-radius: 8px;
    padding: 9px 13px;
    font-size: 12px;
    color: #1e40af;
    margin-bottom: 16px;
    display: none;
    align-items: center;
    gap: 6px;
  }
  .note-box.show { display: flex; }

  /* Form */
  .field { margin-bottom: 14px; }
  .field label { display:block; font-size:13px; font-weight:500; color:var(--text-sub); margin-bottom:6px; }

  .input-wrap { position:relative; }
  .input-icon { position:absolute; left:12px; top:50%; transform:translateY(-50%); font-size:15px; opacity:0.35; pointer-events:none; }

  input[type=text], input[type=password], input[type=email] {
    width: 100%;
    border: 1.5px solid var(--border);
    border-radius: 9px;
    padding: 11px 14px 11px 38px;
    font-family: 'DM Sans','Noto Sans Thai',sans-serif;
    font-size: 14px;
    color: var(--text);
    outline: none;
    transition: border-color 0.15s, box-shadow 0.15s;
    background: #fff;
  }

  input:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(26,110,245,0.1);
  }

  input::placeholder { color: var(--text-muted); }

  .alert {
    padding: 10px 14px;
    border-radius: 8px;
    font-size: 13px;
    margin-bottom: 16px;
    display: flex;
    align-items: flex-start;
    gap: 7px;
  }
  .alert-error   { background:var(--danger-bg);  color:var(--danger);  border:1px solid #fca5a5; }
  .alert-success { background:var(--success-bg); color:var(--success); border:1px solid #6ee7b7; }

  .btn-login {
    width: 100%;
    padding: 12px;
    background: var(--primary);
    color: #fff;
    border: none;
    border-radius: 10px;
    font-family: 'DM Sans','Noto Sans Thai',sans-serif;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s;
    margin-top: 4px;
    box-shadow: 0 4px 12px rgba(26,110,245,0.3);
  }

  .btn-login:hover {
    background: var(--primary-dark);
    transform: translateY(-1px);
    box-shadow: 0 6px 18px rgba(26,110,245,0.35);
  }

  .divider {
    display: flex; align-items: center; gap: 12px;
    margin: 18px 0;
    color: var(--text-muted); font-size: 12px;
  }
  .divider::before, .divider::after { content:''; flex:1; height:1px; background:var(--border); }

  .register-row { text-align: center; font-size: 13px; color: var(--text-muted); }
  .register-row a { color: var(--primary); text-decoration: none; font-weight: 600; }
  .register-row a:hover { text-decoration: underline; }

  /* Responsive */
  @media (max-width: 768px) {
    .left-panel { display: none; }
    .right-panel { width: 100%; padding: 32px 24px; box-shadow: none; }
    body { background: #fff; }
  }
</style>
</head>
<body>

<!-- LEFT: Brand & Hero -->
<div class="left-panel">
  <div class="left-top">
    <div class="brand-row">
      <div class="brand-icon">🧺</div>
      <div class="brand-name">
        Kleen
        <span>Laundry Service</span>
      </div>
    </div>

    <div class="hero-th">
      บริการซักรีด<br>
      <em>ส่งถึงบ้าน</em><br>
      ทั่วกรุงเทพฯ
    </div>
    <div class="hero-sub">
      จองออนไลน์ง่าย ๆ Rider รับผ้าถึงหน้าบ้าน<br>
      ซักสะอาด คืนเร็ว ราคาเป็นธรรม
    </div>
  </div>

  <div class="feature-list">
    <div class="feature-item">
      <div class="feature-icon">🛵</div>
      <div>
        <div class="feature-text-th">รับ-ส่งถึงบ้าน</div>
        <div class="feature-text-en">Free pickup & delivery</div>
      </div>
    </div>
    <div class="feature-item">
      <div class="feature-icon">⚡</div>
      <div>
        <div class="feature-text-th">ซักด่วนภายใน 3 ชั่วโมง</div>
        <div class="feature-text-en">Express laundry in 3 hrs</div>
      </div>
    </div>
    <div class="feature-item">
      <div class="feature-icon">📱</div>
      <div>
        <div class="feature-text-th">ติดตามสถานะผ้าแบบ Real-time</div>
        <div class="feature-text-en">Track your order anytime</div>
      </div>
    </div>
  </div>
</div>

<!-- RIGHT: Login form -->
<div class="right-panel">
  <div class="login-box">

    <div class="login-greeting">ยินดีต้อนรับ</div>
    <div class="login-title" id="card-title">เข้าสู่ระบบ</div>
    <div class="login-sub" id="card-sub">เข้าสู่ระบบเพื่อจองบริการและติดตามผ้าของคุณ</div>

    <!-- Role tabs -->
    <div class="role-tabs">
      <button class="role-tab <?= $activeRole==='customer'?'active':'' ?>" onclick="setRole('customer')">👤 ลูกค้า</button>
      <button class="role-tab <?= $activeRole==='employee'?'active':'' ?>" onclick="setRole('employee')">🔧 พนักงาน</button>
      <button class="role-tab <?= $activeRole==='rider'?'active':'' ?>"   onclick="setRole('rider')">🛵 ไรเดอร์</button>
    </div>

    <!-- Alert -->
    <?php if (!empty($error)):   ?><div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if (!empty($success)): ?><div class="alert alert-success">✅ <?= htmlspecialchars($success) ?></div><?php endif; ?>

    <!-- Note -->
    <div class="note-box <?= $activeRole!=='customer'?'show':'' ?>" id="note-box">
      🔐 <span id="note-text">ใช้รหัสพนักงาน (EmpID) เช่น emp01</span>
    </div>

    <form action="process_login.php" method="POST">
      <input type="hidden" name="role" id="role-input" value="<?= $activeRole ?>">

      <div class="field">
        <label id="username-label"><?= $activeRole==='customer'?'เบอร์โทรศัพท์':'รหัสพนักงาน (EmpID)' ?></label>
        <div class="input-wrap">
          <span class="input-icon" id="username-icon"><?= $activeRole==='customer'?'📱':'🔑' ?></span>
          <input type="text" name="username" id="username-input"
                 placeholder="<?= $activeRole==='customer'?'เช่น 0812345678':'เช่น emp01' ?>"
                 required autocomplete="off">
        </div>
      </div>

      <div class="field">
        <label>รหัสผ่าน</label>
        <div class="input-wrap">
          <span class="input-icon">🔒</span>
          <input type="password" name="password" placeholder="••••••••" required>
        </div>
      </div>

      <button type="submit" class="btn-login">เข้าสู่ระบบ →</button>
    </form>

    <div class="divider" id="register-divider" style="<?= $activeRole!=='customer'?'display:none':'' ?>">หรือ</div>
    <div class="register-row" id="register-section" style="<?= $activeRole!=='customer'?'display:none':'' ?>">
      ยังไม่มีบัญชี? <a href="register.php">สมัครสมาชิกฟรี</a>
    </div>

  </div>
</div>

<script>
function setRole(role) {
  document.getElementById('role-input').value = role;
  document.querySelectorAll('.role-tab').forEach((b,i)=>{
    b.classList.toggle('active',(i===0&&role==='customer')||(i===1&&role==='employee')||(i===2&&role==='rider'));
  });
  const isCus=role==='customer', isEmp=role==='employee';
  const noteBox=document.getElementById('note-box');
  noteBox.classList.toggle('show',!isCus);
  if(isEmp)   document.getElementById('note-text').textContent='ใช้รหัสพนักงาน (EmpID) เช่น emp01';
  if(!isEmp&&!isCus) document.getElementById('note-text').textContent='ใช้รหัสไรเดอร์ (RiderID) เช่น rd001';

  document.getElementById('card-title').textContent =
    isCus ? 'เข้าสู่ระบบ' : isEmp ? 'เข้าสู่ระบบพนักงาน' : 'เข้าสู่ระบบไรเดอร์';
  document.getElementById('card-sub').textContent =
    isCus ? 'เข้าสู่ระบบด้วยเบอร์โทรและรหัสผ่านของคุณ'
          : isEmp ? 'จัดการออเดอร์และติดตามการดำเนินงาน'
          : 'ดูงานที่ได้รับและยืนยันการรับส่งผ้า';

  document.getElementById('username-label').textContent =
    isCus?'เบอร์โทรศัพท์':isEmp?'รหัสพนักงาน (EmpID)':'รหัสไรเดอร์ (RiderID)';
  document.getElementById('username-icon').textContent =
    isCus?'📱':role==='rider'?'🛵':'🔑';
  document.getElementById('username-input').placeholder =
    isCus?'เช่น 0812345678':isEmp?'เช่น emp01':'เช่น rd001';

  const showReg = isCus;
  document.getElementById('register-section').style.display = showReg?'':'none';
  document.getElementById('register-divider').style.display = showReg?'':'none';
}
</script>
</body>
</html>
