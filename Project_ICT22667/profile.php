<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'customer') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบก่อน"); exit;
}
require_once 'config.php';

$cusID = $_SESSION['user_id'];

// ดึงข้อมูลลูกค้า JOIN CustomerMemberships
$stmt = sqlsrv_query($conn,
    "SELECT c.CusID, c.CustomerName, c.CusEmail, c.CusPhone, c.Address,
            c.MemberType, c.RegisterDate,
            m.MemberRequest, m.MemberSince, m.RequestDate
     FROM Customers c
     LEFT JOIN CustomerMemberships m ON c.CusID = m.CusID
     WHERE c.CusID = ?",
    array($cusID));
$cus = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

// นับออเดอร์และยอดใช้จ่าย
$statRow = sqlsrv_fetch_array(sqlsrv_query($conn,
    "SELECT COUNT(o.OrderID) AS TotalOrders,
            ISNULL(SUM(p.Amount),0) AS TotalSpent
     FROM Orders o
     LEFT JOIN Payments p ON o.OrderID=p.OrderID AND p.PaymentStatus='complete'
     WHERE o.CusID=?",
    array($cusID)), SQLSRV_FETCH_ASSOC);

$totalSpent  = (float)($statRow['TotalSpent'] ?? 0);
$totalOrders = (int)($statRow['TotalOrders'] ?? 0);

// นับรายการค้างชำระ
$unpaidRow = sqlsrv_fetch_array(sqlsrv_query($conn,
    "SELECT COUNT(*) AS cnt FROM Orders o
     JOIN Payments p ON o.OrderID = p.OrderID
     WHERE o.CusID = ? AND p.PaymentStatus = 'unpaid'",
    array($cusID)), SQLSRV_FETCH_ASSOC);
$unpaid = (int)($unpaidRow['cnt'] ?? 0);
$targetSpent = 500;
$progress    = min(100, round($totalSpent / $targetSpent * 100));
$remaining   = max(0, $targetSpent - $totalSpent);

$memberRequest = $cus['MemberRequest'] ?? 'None';

// เช็คว่าเพิ่งได้รับอนุมัติ Member → แสดง popup ครั้งเดียวเท่านั้น
// ใช้ SESSION flag เพื่อไม่ให้แสดงซ้ำเมื่อกลับมาหน้านี้อีกครั้ง
$justApproved = false;
if ($cus['MemberType'] === 'Member') {
    $popupKey = 'member_welcome_shown_' . $cusID;
    if (empty($_SESSION[$popupKey])) {
        // ยังไม่เคยแสดง popup → แสดงและ set flag
        $justApproved = true;
        $_SESSION[$popupKey] = true;
    }
}

function fmtDate($d) {
    if ($d instanceof DateTime) return $d->format('d/m/Y');
    return is_string($d) ? $d : '—';
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kleen — โปรไฟล์</title>
<link rel="stylesheet" href="customer-theme.css">
<style>
.profile-wrap { max-width:720px; margin:0 auto; padding:36px 24px; }
.profile-header {
  background:linear-gradient(135deg,#1a6ef5 0%,#0d4bc4 100%);
  border-radius:var(--radius-xl); padding:28px 28px 80px;
  position:relative; margin-bottom:60px; overflow:hidden;
}
.profile-header::before {
  content:''; position:absolute; width:300px; height:300px; border-radius:50%;
  border:50px solid rgba(255,255,255,0.06); top:-100px; right:-80px;
}
.profile-header-name  { font-size:22px; font-weight:700; color:#fff; margin-bottom:4px; }
.profile-header-email { font-size:13px; color:rgba(255,255,255,0.7); }
.profile-avatar-wrap  { position:absolute; bottom:-44px; left:28px; }
.profile-avatar {
  width:88px; height:88px; background:#fff; border-radius:50%;
  border:4px solid #fff; box-shadow:0 4px 16px rgba(0,0,0,0.15);
  display:grid; place-items:center; font-size:36px; font-weight:700; color:var(--primary);
}
.member-tag { display:inline-flex; align-items:center; gap:5px; padding:4px 12px; border-radius:20px; font-size:12px; font-weight:700; margin-top:8px; }
.tag-normal  { background:rgba(255,255,255,0.15); color:rgba(255,255,255,0.8); }
.tag-member  { background:#fbbf24; color:#78350f; }
.tag-pending { background:rgba(255,255,255,0.2); color:#fff; }

.stats-row { display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:24px; }
.stat-box { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius-lg); padding:16px 20px; box-shadow:var(--shadow-sm); }
.stat-box-val   { font-size:26px; font-weight:700; color:var(--primary); }
.stat-box-label { font-size:12px; color:var(--text-muted); margin-top:2px; }

.info-card { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius-lg); padding:20px 22px; box-shadow:var(--shadow-sm); margin-bottom:16px; }
.info-card-title { font-size:14px; font-weight:600; color:var(--text); margin-bottom:14px; }
.info-row { display:flex; justify-content:space-between; align-items:center; padding:9px 0; border-bottom:1px solid var(--border); font-size:13px; }
.info-row:last-child { border-bottom:none; }
.info-key { color:var(--text-muted); }
.info-val { font-weight:500; color:var(--text); text-align:right; }

.upgrade-card { border-radius:var(--radius-lg); padding:20px 22px; margin-bottom:16px; box-shadow:var(--shadow-sm); }
.upgrade-card.normal-state  { background:#f8faff; border:1.5px solid #bfdbfe; }
.upgrade-card.pending-state { background:#fffbeb; border:1.5px solid #fcd34d; }
.upgrade-card.member-state  { background:#f0fdf4; border:1.5px solid #6ee7b7; }
.upgrade-card.locked-state  { background:#f9fafb; border:1.5px solid var(--border); }

.upgrade-title { font-size:15px; font-weight:700; margin-bottom:6px; }
.upgrade-desc  { font-size:13px; color:var(--text-sub); line-height:1.6; margin-bottom:14px; }

.progress-wrap { margin-bottom:16px; }
.progress-label { display:flex; justify-content:space-between; font-size:12px; margin-bottom:6px; }
.progress-bar  { height:10px; background:#e5e7eb; border-radius:99px; overflow:hidden; }
.progress-fill { height:100%; border-radius:99px; transition:width 0.6s ease; }
.progress-fill.done   { background:linear-gradient(90deg,#059669,#10b981); }
.progress-fill.undone { background:linear-gradient(90deg,#1a6ef5,#4a90f5); }
.progress-note { font-size:12px; margin-top:6px; padding:8px 12px; border-radius:var(--radius-md); }
.progress-note.done   { background:#d1fae5; color:#065f46; }
.progress-note.undone { background:#eff6ff; color:#1e40af; }

.perks-grid { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:16px; }
.perk-item  { background:#fff; border-radius:var(--radius-md); padding:8px 12px; font-size:12px; color:var(--text-sub); display:flex; align-items:center; gap:6px; border:1px solid var(--border); }
.perk-icon  { font-size:16px; }
.btn-locked { width:100%; padding:11px; background:#e5e7eb; border:none; border-radius:var(--radius-md); color:#9ca3af; font-family:'DM Sans','Noto Sans Thai',sans-serif; font-size:14px; font-weight:600; cursor:not-allowed; display:flex; align-items:center; justify-content:center; gap:6px; }
.member-since { font-size:12px; color:var(--success); margin-top:8px; font-weight:500; }

/* Membership detail table */
.mbr-table { width:100%; margin-top:12px; border-collapse:collapse; font-size:13px; }
.mbr-table td { padding:7px 0; border-bottom:1px solid var(--border); }

/* Welcome popup */
.popup-overlay {
  position:fixed; inset:0; background:rgba(0,0,0,0.5);
  display:flex; align-items:center; justify-content:center;
  z-index:9999; animation:fadeIn 0.3s ease;
}
.popup-overlay.hide { display:none; }
@keyframes fadeIn { from{opacity:0} to{opacity:1} }

.popup-box {
  background:#fff; border-radius:20px; padding:36px 28px;
  max-width:380px; width:90%; text-align:center;
  box-shadow:0 20px 60px rgba(0,0,0,0.2);
  animation:slideUp 0.35s ease;
}
@keyframes slideUp { from{transform:translateY(30px);opacity:0} to{transform:translateY(0);opacity:1} }

.popup-icon  { font-size:64px; margin-bottom:16px; line-height:1; }
.popup-title { font-size:22px; font-weight:800; color:#111827; margin-bottom:8px; }
.popup-sub   { font-size:14px; color:#6b7280; line-height:1.6; margin-bottom:20px; }
.popup-perks { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:24px; }
.popup-perk  {
  background:#f0fdf4; border:1px solid #6ee7b7;
  border-radius:10px; padding:8px 10px;
  font-size:12px; color:#065f46; font-weight:500;
  display:flex; align-items:center; gap:5px;
}
.popup-btn {
  width:100%; padding:13px; background:linear-gradient(135deg,#1a6ef5,#0d4bc4);
  color:#fff; border:none; border-radius:10px;
  font-family:'DM Sans','Noto Sans Thai',sans-serif;
  font-size:15px; font-weight:700; cursor:pointer;
  box-shadow:0 4px 14px rgba(26,110,245,0.3); transition:all 0.2s;
}
.popup-btn:hover { transform:translateY(-1px); box-shadow:0 6px 18px rgba(26,110,245,0.4); }
.mbr-table td:first-child { color:var(--text-muted); width:140px; }
.mbr-table td:last-child   { font-weight:500; }
.mbr-table tr:last-child td { border-bottom:none; }
</style>
</head>
<body>

<?php if ($justApproved): ?>
<!-- Popup แสดงความยินดี -->
<div class="popup-overlay" id="welcome-popup">
  <div class="popup-box">
    <div class="popup-icon">🎉</div>
    <div class="popup-title">ยินดีด้วย! คุณเป็น Member แล้ว</div>
    <div class="popup-sub">
      สวัสดี <strong><?= htmlspecialchars($cus['CustomerName']) ?></strong>!<br>
      คุณได้รับสิทธิพิเศษสมาชิกแล้ว เริ่มใช้งานได้เลยตั้งแต่วันนี้
    </div>
    <div class="popup-perks">
      <div class="popup-perk">🏷️ ส่วนลด 10% ทุกออเดอร์</div>
    </div>
    <button class="popup-btn" onclick="closePopup()">
      เริ่มใช้สิทธิ์ Member เลย! →
    </button>
  </div>
</div>
<?php endif; ?>
<nav class="c-nav">
  <a href="order.php" class="c-nav-brand">
    <span class="c-nav-name">Kleen</span>
  </a>
  <div class="c-nav-links">
    <a href="order.php"   class="c-nav-link">จองบริการ</a>
    <a href="track.php"   class="c-nav-link">ติดตามออเดอร์</a>
    <a href="history.php" class="c-nav-link">ประวัติ</a>
    <a href="profile.php" class="c-nav-link active">โปรไฟล์</a>
  </div>
  <div class="c-nav-user">
    <div class="c-avatar"><?= mb_substr($_SESSION['user_name'],0,1) ?></div>
    <span><?= htmlspecialchars($_SESSION['user_name']) ?></span>
    <a href="logout.php" class="c-nav-logout">ออกจากระบบ</a>
  </div>
</nav>

<div class="profile-wrap">

  <?php if (!empty($_GET['success'])): ?>
    <div class="c-alert c-alert-success" style="margin-bottom:16px">✅ <?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (!empty($_GET['error'])): ?>
    <div class="c-alert c-alert-error" style="margin-bottom:16px">⚠️ <?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <!-- Header -->
  <div class="profile-header">
    <div class="profile-header-name"><?= htmlspecialchars($cus['CustomerName']) ?></div>
    <div class="profile-header-email"><?= htmlspecialchars($cus['CusEmail']) ?></div>
    <?php if ($cus['MemberType']==='Member'): ?>
      <div class="member-tag tag-member">⭐ Member</div>
    <?php elseif ($memberRequest==='Pending'): ?>
      <div class="member-tag tag-pending">⏳ รอการอนุมัติ Member</div>
    <?php else: ?>
      <div class="member-tag tag-normal">👤 ลูกค้าทั่วไป</div>
    <?php endif; ?>
    <div class="profile-avatar-wrap">
      <div class="profile-avatar"><?= mb_substr($cus['CustomerName'],0,1) ?></div>
    </div>
  </div>

  <!-- Stats -->
  <div class="stats-row" style="grid-template-columns:1fr 1fr 1fr">
    <div class="stat-box">
      <div class="stat-box-val"><?= $statRow['TotalOrders'] ?></div>
      <div class="stat-box-label">ออเดอร์ทั้งหมด</div>
    </div>
    <div class="stat-box">
      <div class="stat-box-val"><?= number_format($totalSpent,0) ?> ฿</div>
      <div class="stat-box-label">ยอดซักสะสมรวม</div>
    </div>
    <div class="stat-box">
      <div class="stat-box-val" style="color:<?= $unpaid > 0 ? 'var(--danger)' : 'var(--success)' ?>"><?= $unpaid ?></div>
      <div class="stat-box-label">รายการค้างชำระ</div>
    </div>
  </div>

  <!-- Member Card -->
  <?php if ($cus['MemberType']==='Member'): ?>
    <div class="upgrade-card member-state">
      <div class="upgrade-title">⭐ คุณเป็นสมาชิก Member แล้ว!</div>
      <div class="upgrade-desc">ได้รับส่วนลด 10% ทุกออเดอร์โดยอัตโนมัติ</div>
      <!-- ข้อมูลจาก CustomerMemberships -->
      <table class="mbr-table">
        <tr><td>เป็น Member ตั้งแต่</td><td><?= fmtDate($cus['MemberSince']) ?></td></tr>
        <tr><td>วันที่ขอสมัคร</td><td><?= fmtDate($cus['RequestDate']) ?></td></tr>
        <tr><td>สถานะ</td><td><span class="c-badge c-badge-green">✓ Approved</span></td></tr>
      </table>
      <div class="perks-grid" style="margin-top:14px">
        <div class="perk-item"><span class="perk-icon">🏷️</span> ส่วนลด 10% ทุกออเดอร์</div>
      </div>
    </div>

  <?php elseif ($memberRequest==='Pending'): ?>
    <div class="upgrade-card pending-state">
      <div class="upgrade-title">⏳ คำขอสมัคร Member กำลังรอการอนุมัติ</div>
      <div class="upgrade-desc">พนักงานจะตรวจสอบและอนุมัติภายใน 1-2 วันทำการ</div>
      <table class="mbr-table">
        <tr><td>วันที่ขอสมัคร</td><td><?= fmtDate($cus['RequestDate']) ?></td></tr>
        <tr><td>สถานะ</td><td><span class="c-badge c-badge-yellow">⏳ Pending</span></td></tr>
      </table>
    </div>

  <?php else: ?>
    <div class="upgrade-card <?= $totalSpent >= $targetSpent ? 'pending-state' : 'locked-state' ?>">
      <div class="upgrade-title">
        <?= $totalSpent >= $targetSpent ? '⏳ ระบบกำลังดำเนินการสมัคร Member ให้คุณ' : '🔒 สมัคร Member' ?>
      </div>
      <div class="upgrade-desc">
        <?= $totalSpent >= $targetSpent
          ? 'ยอดซักของคุณถึงเงื่อนไขแล้ว รอพนักงานอนุมัติภายใน 1-2 วันทำการ'
          : 'สะสมยอดซักให้ครบ 500 ฿ ระบบจะส่งคำขอ Member ให้คุณโดยอัตโนมัติ' ?>
      </div>

      <div class="progress-wrap">
        <div class="progress-label">
          <span style="color:var(--text-sub);font-weight:500">ยอดซักสะสม</span>
          <span style="font-weight:700;color:<?= $totalSpent>=$targetSpent?'#059669':'var(--primary)' ?>">
            <?= number_format($totalSpent,0) ?> / <?= number_format($targetSpent,0) ?> ฿
          </span>
        </div>
        <div class="progress-bar">
          <div class="progress-fill <?= $totalSpent>=$targetSpent?'done':'undone' ?>" style="width:<?= $progress ?>%"></div>
        </div>
        <?php if ($totalSpent < $targetSpent): ?>
          <div class="progress-note undone">🎯 ซักอีก <strong><?= number_format($remaining,0) ?> ฿</strong> เพื่อปลดล็อกสิทธิ์ Member อัตโนมัติ</div>
        <?php else: ?>
          <div class="progress-note done">✅ ยอดซักครบแล้ว! ระบบส่งคำขอ Member ให้คุณแล้ว รอพนักงานอนุมัติ</div>
        <?php endif; ?>
      </div>

      <div class="perks-grid">
        <div class="perk-item"><span class="perk-icon">🏷️</span> ส่วนลด 10% ทุกออเดอร์</div>
      </div>
    </div>
  <?php endif; ?>

  <!-- ข้อมูลส่วนตัว -->
  <div class="info-card">
    <div class="info-card-title">ข้อมูลส่วนตัว</div>
    <div class="info-row"><span class="info-key">รหัสลูกค้า</span><span class="info-val"><?= $cus['CusID'] ?></span></div>
    <div class="info-row"><span class="info-key">ชื่อ</span><span class="info-val"><?= htmlspecialchars($cus['CustomerName']) ?></span></div>
    <div class="info-row"><span class="info-key">อีเมล</span><span class="info-val"><?= htmlspecialchars($cus['CusEmail']) ?></span></div>
    <div class="info-row"><span class="info-key">เบอร์โทร</span><span class="info-val"><?= $cus['CusPhone']??'—' ?></span></div>
    <div class="info-row"><span class="info-key">ที่อยู่</span><span class="info-val" style="max-width:300px"><?= htmlspecialchars($cus['Address']??'—') ?></span></div>
    <div class="info-row"><span class="info-key">วันที่สมัคร</span><span class="info-val"><?= fmtDate($cus['RegisterDate']) ?></span></div>
  </div>

</div>
<?php if ($justApproved): ?>
<script>
function closePopup() {
  document.getElementById('welcome-popup').classList.add('hide');
}
// ปิด popup เมื่อคลิกนอกกรอบ
document.getElementById('welcome-popup').addEventListener('click', function(e) {
  if (e.target === this) closePopup();
});
</script>
<?php endif; ?>
</body>
</html>
