<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'employee') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบด้วยบัญชีพนักงาน"); exit;
}
require_once 'config.php';

$empID     = $_SESSION['user_id'];
$empPos    = strtolower($_SESSION['user_pos'] ?? 'staff');
$isManager = $empPos === 'manager';

// ดึงจาก vw_CustomerProfile ที่ JOIN CustomerMemberships แล้ว
$sql = "
    SELECT CusID, CustomerName, CusPhone, CusEmail, Address,
           RegisterDate, MemberType,
           MemberRequest, MemberSince, RequestDate, ApprovedByEmp,
           TotalOrders, TotalSpent
    FROM vw_CustomerProfile
    ORDER BY
        CASE WHEN MemberRequest = 'Pending' THEN 0 ELSE 1 END,
        CusID
";
$stmt      = sqlsrv_query($conn, $sql);
$customers = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $customers[] = $row;

$pendingCount = count(array_filter($customers, fn($c) => $c['MemberRequest'] === 'Pending'));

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
<title>TAEXERO — ลูกค้า</title>
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Sarabun:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
  :root {
    --bg:#0a0a0f; --surface:#12121a; --surface2:#1c1c28;
    --border:#2a2a3d; --accent:#6c63ff; --accent2:#00d4ff;
    --text:#e8e8f0; --muted:#6b6b80; --success:#00e5a0;
    --warning:#ffb547; --danger:#ff4d6d;
  }
  * { margin:0; padding:0; box-sizing:border-box; }
  body { background:var(--bg); color:var(--text); font-family:'Sarabun',sans-serif; min-height:100vh; display:flex; }
  .sidebar { width:220px; min-height:100vh; background:var(--surface); border-right:1px solid var(--border); padding:24px 16px; display:flex; flex-direction:column; position:fixed; top:0; left:0; bottom:0; z-index:100; }
  .sidebar-brand { font-family:'Bebas Neue',sans-serif; font-size:28px; letter-spacing:4px; background:linear-gradient(135deg,#fff 40%,var(--accent2)); -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text; margin-bottom:4px; }
  .sidebar-role { font-size:10px; color:var(--muted); letter-spacing:2px; text-transform:uppercase; margin-bottom:28px; padding-bottom:16px; border-bottom:1px solid var(--border); }
  .sidebar-section { font-size:10px; color:var(--muted); letter-spacing:2px; text-transform:uppercase; margin:16px 0 6px; padding:0 8px; }
  .sidebar-link { display:flex; align-items:center; gap:10px; padding:9px 12px; border-radius:8px; color:var(--muted); font-size:14px; text-decoration:none; margin-bottom:2px; transition:all 0.2s; font-weight:500; }
  .sidebar-link:hover { background:var(--surface2); color:var(--text); }
  .sidebar-link.active { background:rgba(108,99,255,0.12); color:var(--accent2); border-left:2px solid var(--accent); }
  .sidebar-bottom { margin-top:auto; }
  .emp-profile { display:flex; align-items:center; gap:10px; padding:12px; background:var(--surface2); border-radius:10px; border:1px solid var(--border); }
  .emp-avatar { width:36px; height:36px; background:linear-gradient(135deg,var(--accent),var(--accent2)); border-radius:50%; display:grid; place-items:center; font-size:14px; font-weight:700; color:#fff; }
  .emp-name { font-size:13px; font-weight:600; }
  .emp-pos  { font-size:11px; color:var(--muted); }
  .logout-btn { display:block; text-align:center; margin-top:8px; font-size:12px; color:var(--danger); text-decoration:none; padding:6px; border-radius:6px; border:1px solid rgba(255,77,109,0.3); }
  .content { margin-left:220px; flex:1; padding:32px; }
  .page-label { font-size:11px; letter-spacing:3px; text-transform:uppercase; color:var(--accent2); margin-bottom:4px; }
  .page-title { font-family:'Bebas Neue',sans-serif; font-size:32px; letter-spacing:2px; margin-bottom:24px; }
  .alert { padding:10px 14px; border-radius:8px; font-size:13px; margin-bottom:16px; }
  .alert-success { background:rgba(0,229,160,0.08); border:1px solid rgba(0,229,160,0.3); color:var(--success); }
  .alert-error   { background:rgba(255,77,109,0.08); border:1px solid rgba(255,77,109,0.3); color:var(--danger); }

  .pending-banner { background:rgba(255,181,71,0.08); border:1px solid rgba(255,181,71,0.3); border-radius:10px; padding:12px 16px; margin-bottom:20px; display:flex; align-items:center; gap:10px; font-size:13px; color:var(--warning); }

  .filter-bar { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:18px; }
  .filter-tabs { display:flex; gap:6px; }
  .ftab { padding:6px 14px; border:none; border-radius:20px; background:var(--surface2); color:var(--muted); font-family:'Sarabun',sans-serif; font-size:13px; cursor:pointer; transition:all 0.2s; border:1px solid var(--border); }
  .ftab.active { background:rgba(108,99,255,0.15); color:var(--accent2); border-color:rgba(108,99,255,0.3); }
  .search-input { background:var(--surface); border:1px solid var(--border); border-radius:8px; color:var(--text); font-family:'Sarabun',sans-serif; font-size:14px; padding:8px 14px; outline:none; width:260px; }
  .search-input:focus { border-color:var(--accent); }

  .cus-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(300px,1fr)); gap:14px; }
  .cus-card { background:var(--surface); border:1px solid var(--border); border-radius:14px; overflow:hidden; transition:border-color 0.2s; }
  .cus-card:hover { border-color:rgba(108,99,255,0.3); }
  .cus-card.pending-card { border-color:rgba(255,181,71,0.4); }

  .cus-header { padding:14px 16px; display:flex; align-items:center; gap:12px; border-bottom:1px solid var(--border); }
  .cus-avatar { width:40px; height:40px; border-radius:50%; background:linear-gradient(135deg,var(--accent),var(--accent2)); display:grid; place-items:center; font-size:15px; font-weight:700; color:#fff; flex-shrink:0; }
  .cus-name { font-size:14px; font-weight:600; }
  .cus-id   { font-size:11px; color:var(--muted); }

  .badge { padding:3px 9px; border-radius:20px; font-size:11px; font-weight:600; display:inline-block; }
  .b-normal  { background:rgba(107,107,128,0.15); color:var(--muted); }
  .b-member  { background:rgba(255,181,71,0.15);  color:var(--warning); }
  .b-pending { background:rgba(255,181,71,0.2);   color:var(--warning); border:1px solid rgba(255,181,71,0.4); }

  .cus-body { padding:12px 16px; }
  .cus-info-row { font-size:12px; color:var(--muted); margin-bottom:5px; }
  .cus-info-row span { color:var(--text); }

  .mbr-detail { font-size:11px; color:var(--muted); margin:8px 0 6px; padding:8px 10px; background:var(--surface2); border-radius:6px; border:1px solid var(--border); }
  .mbr-detail-row { display:flex; justify-content:space-between; margin-bottom:3px; }
  .mbr-detail-row:last-child { margin-bottom:0; }
  .mbr-val { color:var(--text); font-weight:500; }

  .cus-stats { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin:10px 0; padding:10px 0; border-top:1px solid var(--border); border-bottom:1px solid var(--border); }
  .cus-stat-val   { font-family:'Bebas Neue',sans-serif; font-size:22px; color:var(--accent2); }
  .cus-stat-label { font-size:11px; color:var(--muted); }

  .btn-approve { width:100%; padding:9px; background:linear-gradient(135deg,var(--warning),#e59500); border:none; border-radius:8px; color:#000; font-family:'Sarabun',sans-serif; font-size:13px; font-weight:700; cursor:pointer; transition:all 0.2s; margin-top:10px; }
  .btn-approve:hover { transform:translateY(-1px); box-shadow:0 4px 12px rgba(255,181,71,0.3); }
</style>
</head>
<body>

<div class="sidebar">
  <div class="sidebar-brand">TAEXERO</div>
  <div class="sidebar-role">Employee Panel</div>
  <div class="sidebar-section">หลัก</div>
  <a href="dashboard.php" class="sidebar-link">📊 แดชบอร์ด</a>
  <a href="manage_orders.php" class="sidebar-link">📋 จัดการออเดอร์</a>
  <a href="manage_payments.php" class="sidebar-link">💳 การชำระเงิน</a>
  <div class="sidebar-section">ข้อมูล</div>
  <a href="manage_customers.php" class="sidebar-link active">👥 ลูกค้า</a>
  <a href="manage_riders.php" class="sidebar-link">🛵 ไรเดอร์</a>
  <div class="sidebar-bottom">
    <div class="emp-profile">
      <div class="emp-avatar"><?= mb_substr($_SESSION['user_name'],0,1) ?></div>
      <div>
        <div class="emp-name"><?= htmlspecialchars($_SESSION['user_name']) ?></div>
        <div class="emp-pos"><?= htmlspecialchars($_SESSION['user_pos']??'Staff') ?></div>
      </div>
    </div>
    <a href="logout.php" class="logout-btn">ออกจากระบบ</a>
  </div>
</div>

<div class="content">
  <div class="page-label">Employee Panel</div>
  <div class="page-title">ลูกค้าทั้งหมด (<?= count($customers) ?> คน)</div>

  <?php if (!empty($_GET['success'])): ?>
    <div class="alert alert-success">✅ <?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (!empty($_GET['error'])): ?>
    <div class="alert alert-error">⚠️ <?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <?php if ($pendingCount > 0): ?>
  <div class="pending-banner">
    ⏳ มีคำขอสมัคร Member รอการอนุมัติ <strong><?= $pendingCount ?> รายการ</strong>
  </div>
  <?php endif; ?>

  <div class="filter-bar">
    <div class="filter-tabs">
      <button class="ftab active" onclick="filterCus('all',this)">ทั้งหมด (<?= count($customers) ?>)</button>
      <button class="ftab" onclick="filterCus('pending',this)">รออนุมัติ (<?= $pendingCount ?>)</button>
      <button class="ftab" onclick="filterCus('member',this)">Member</button>
      <button class="ftab" onclick="filterCus('normal',this)">Normal</button>
    </div>
    <input type="text" class="search-input" placeholder="🔍 ค้นหาชื่อ อีเมล เบอร์..." oninput="searchCus(this.value)">
  </div>

  <div class="cus-grid" id="cus-grid">
    <?php foreach ($customers as $c):
      $isPending = $c['MemberRequest'] === 'Pending';
      $isMember  = $c['MemberType']    === 'Member';
    ?>
    <div class="cus-card <?= $isPending?'pending-card':'' ?>"
         data-filter="<?= $isPending?'pending':($isMember?'member':'normal') ?>"
         data-search="<?= strtolower($c['CustomerName'].' '.$c['CusEmail'].' '.$c['CusPhone']) ?>">

      <div class="cus-header">
        <div class="cus-avatar"><?= mb_substr($c['CustomerName'],0,1) ?></div>
        <div style="flex:1">
          <div class="cus-name"><?= htmlspecialchars($c['CustomerName']) ?></div>
          <div class="cus-id"><?= $c['CusID'] ?></div>
        </div>
        <?php if ($isPending): ?>
          <span class="badge b-pending">⏳ รออนุมัติ</span>
        <?php elseif ($isMember): ?>
          <span class="badge b-member">⭐ Member</span>
        <?php else: ?>
          <span class="badge b-normal">Normal</span>
        <?php endif; ?>
      </div>

      <div class="cus-body">
        <div class="cus-info-row">✉️ <span><?= htmlspecialchars($c['CusEmail']??'—') ?></span></div>
        <div class="cus-info-row">📱 <span><?= $c['CusPhone']??'—' ?></span></div>
        <div class="cus-info-row">📅 สมัคร <span><?= fmtDate($c['RegisterDate']) ?></span></div>

        <!-- ข้อมูลจาก CustomerMemberships -->
        <?php if ($isPending || $isMember): ?>
        <div class="mbr-detail">
          <?php if ($c['RequestDate']): ?>
          <div class="mbr-detail-row">
            <span>วันที่ขอสมัคร</span>
            <span class="mbr-val"><?= fmtDate($c['RequestDate']) ?></span>
          </div>
          <?php endif; ?>
          <?php if ($isMember && $c['MemberSince']): ?>
          <div class="mbr-detail-row">
            <span>เป็น Member ตั้งแต่</span>
            <span class="mbr-val" style="color:var(--success)"><?= fmtDate($c['MemberSince']) ?></span>
          </div>
          <?php endif; ?>
          <?php if ($isMember && $c['ApprovedByEmp']): ?>
          <div class="mbr-detail-row">
            <span>อนุมัติโดย</span>
            <span class="mbr-val"><?= htmlspecialchars($c['ApprovedByEmp']) ?></span>
          </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="cus-stats">
          <div>
            <div class="cus-stat-val"><?= $c['TotalOrders'] ?></div>
            <div class="cus-stat-label">ออเดอร์</div>
          </div>
          <div>
            <div class="cus-stat-val"><?= number_format($c['TotalSpent'],0) ?></div>
            <div class="cus-stat-label">ยอดใช้จ่าย (฿)</div>
          </div>
        </div>

        <!-- ปุ่มอนุมัติ — Manager เท่านั้น -->
        <?php if ($isPending && $isManager): ?>
        <form method="POST" action="process_approve_member.php">
          <input type="hidden" name="cus_id" value="<?= $c['CusID'] ?>">
          <button type="submit" class="btn-approve">
            ✓ อนุมัติสมัคร Member ให้ <?= htmlspecialchars($c['CustomerName']) ?>
          </button>
        </form>
        <?php elseif ($isPending && !$isManager): ?>
          <div style="font-size:12px;color:var(--warning);padding:8px 0;">
            ⏳ รออนุมัติโดย Manager
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<script>
function filterCus(f, btn) {
  document.querySelectorAll('.ftab').forEach(b=>b.classList.remove('active'));
  btn.classList.add('active');
  document.querySelectorAll('.cus-card').forEach(card=>{
    card.style.display = (f==='all' || card.dataset.filter===f) ? '' : 'none';
  });
}
function searchCus(q) {
  q = q.toLowerCase();
  document.querySelectorAll('.cus-card').forEach(card=>{
    card.style.display = card.dataset.search.includes(q) ? '' : 'none';
  });
}
</script>
</body>
</html>
