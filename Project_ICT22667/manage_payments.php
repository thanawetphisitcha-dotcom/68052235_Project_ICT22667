<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'employee') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบด้วยบัญชีพนักงาน"); exit;
}
require_once 'config.php';

$empID     = $_SESSION['user_id'];
$empPos    = strtolower($_SESSION['user_pos'] ?? 'staff');
$isManager = $empPos === 'manager';

// รับค่า filter
$filterStatus   = $_GET['status']      ?? 'all';
$filterDateFrom = $_GET['date_from']   ?? '';
$filterDateTo   = $_GET['date_to']     ?? '';
$filterTime     = $_GET['pickup_time'] ?? 'all';

// Build WHERE + params
$where  = "WHERE 1=1";
$params = [];
if (!$isManager) { $where .= " AND o.EmpID = ?"; $params[] = $empID; }
if ($filterStatus !== 'all') { $where .= " AND p.PaymentStatus = ?"; $params[] = $filterStatus; }
if (!empty($filterDateFrom))  { $where .= " AND o.PickupDate >= ?"; $params[] = $filterDateFrom; }
if (!empty($filterDateTo))    { $where .= " AND o.PickupDate <= ?"; $params[] = $filterDateTo; }
if ($filterTime !== 'all')    { $where .= " AND o.PickupTime = ?";  $params[] = $filterTime; }

$sql = "
    SELECT p.PaymentID, p.OrderID, p.PaymentDate, p.Amount, p.PaymentMethod, p.PaymentStatus,
           o.TotalPrice, o.Status AS OrderStatus, o.PickupDate, o.PickupTime,
           c.CustomerName, c.CusPhone
    FROM Payments p
    JOIN Orders o    ON p.OrderID = o.OrderID
    JOIN Customers c ON o.CusID   = c.CusID
    $where
    ORDER BY p.PaymentID DESC
";
$stmt     = empty($params) ? sqlsrv_query($conn, $sql) : sqlsrv_query($conn, $sql, $params);
$payments = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $payments[] = $row;

$totalRevenue = 0; $unpaidCount = 0; $paidCount = 0;
foreach ($payments as $p) {
    if ($p['PaymentStatus'] === 'complete') { $paidCount++; $totalRevenue += $p['Amount'] ?? 0; }
    else $unpaidCount++;
}

function fmtDate($d) {
    if ($d instanceof DateTime) return $d->format('d/m/Y');
    return is_string($d) ? $d : '—';
}
function fmtTime($t) {
    return match($t) { 'morning'=>'เช้า (08-12)', 'afternoon'=>'บ่าย (12-17)', 'evening'=>'เย็น (17-20)', default=>'—' };
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>KLEEN — การชำระเงิน</title>
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Sarabun:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
  :root { --bg:#0a0a0f; --surface:#12121a; --surface2:#1c1c28; --border:#2a2a3d; --accent:#6c63ff; --accent2:#00d4ff; --text:#e8e8f0; --muted:#6b6b80; --success:#00e5a0; --warning:#ffb547; --danger:#ff4d6d; }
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

  .stats { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; margin-bottom:20px; }
  .stat-card { background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:18px; position:relative; overflow:hidden; }
  .stat-card::before { content:''; position:absolute; top:0; left:0; right:0; height:2px; }
  .stat-card.blue::before  { background:linear-gradient(90deg,var(--accent),var(--accent2)); }
  .stat-card.green::before { background:linear-gradient(90deg,var(--success),#00b37a); }
  .stat-card.red::before   { background:linear-gradient(90deg,var(--danger),#cc2244); }
  .stat-icon { font-size:20px; margin-bottom:8px; }
  .stat-val  { font-family:'Bebas Neue',sans-serif; font-size:30px; line-height:1; }
  .stat-label { font-size:12px; color:var(--muted); margin-top:4px; }

  /* Filter Panel */
  .filter-panel { background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:16px 20px; margin-bottom:16px; }
  .filter-panel-title { font-size:11px; color:var(--muted); letter-spacing:2px; text-transform:uppercase; margin-bottom:14px; font-weight:600; }
  .filter-grid { display:grid; grid-template-columns:1fr 1fr 1fr auto; gap:12px; align-items:end; }
  .filter-field label { display:block; font-size:11px; color:var(--muted); letter-spacing:0.5px; text-transform:uppercase; margin-bottom:5px; }
  .filter-input, .filter-select { background:var(--surface2); border:1px solid var(--border); border-radius:8px; color:var(--text); font-family:'Sarabun',sans-serif; font-size:13px; padding:8px 12px; outline:none; width:100%; transition:border 0.2s; }
  .filter-input:focus, .filter-select:focus { border-color:var(--accent2); }
  .filter-input::-webkit-calendar-picker-indicator { filter:invert(1); opacity:0.5; cursor:pointer; }
  .filter-actions { display:flex; gap:8px; }
  .btn-filter { padding:8px 18px; background:linear-gradient(135deg,var(--accent),#8b85ff); border:none; border-radius:8px; color:#fff; font-family:'Sarabun',sans-serif; font-size:13px; font-weight:700; cursor:pointer; white-space:nowrap; transition:all 0.2s; }
  .btn-filter:hover { transform:translateY(-1px); box-shadow:0 4px 12px rgba(108,99,255,0.3); }
  .btn-reset { padding:8px 14px; background:transparent; border:1px solid var(--border); border-radius:8px; color:var(--muted); font-family:'Sarabun',sans-serif; font-size:13px; cursor:pointer; text-decoration:none; display:flex; align-items:center; transition:all 0.2s; }
  .btn-reset:hover { border-color:var(--danger); color:var(--danger); }

  /* Active filter tags */
  .filter-active-bar { display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:12px; padding:10px 14px; background:rgba(108,99,255,0.05); border:1px solid rgba(108,99,255,0.15); border-radius:8px; }
  .filter-tag { display:inline-flex; align-items:center; gap:5px; background:rgba(108,99,255,0.12); border:1px solid rgba(108,99,255,0.3); color:var(--accent2); border-radius:20px; padding:3px 10px; font-size:12px; }
  .filter-summary { font-size:12px; color:var(--success); font-weight:600; margin-left:auto; }

  /* Status tabs */
  .status-tabs { display:flex; gap:8px; margin-bottom:16px; }
  .stab { padding:6px 16px; border-radius:20px; text-decoration:none; font-size:13px; font-weight:500; background:var(--surface2); color:var(--muted); border:1px solid var(--border); transition:all 0.2s; }
  .stab.active { background:rgba(108,99,255,0.15); color:var(--accent2); border-color:rgba(108,99,255,0.3); }

  /* Table */
  .card { background:var(--surface); border:1px solid var(--border); border-radius:14px; overflow:hidden; }
  .card-header { display:flex; justify-content:space-between; align-items:center; padding:14px 20px; border-bottom:1px solid var(--border); }
  .card-title { font-size:14px; font-weight:600; }
  .result-count { font-size:12px; color:var(--muted); }
  table { width:100%; border-collapse:collapse; }
  th { font-size:11px; color:var(--muted); text-transform:uppercase; letter-spacing:0.5px; font-weight:500; padding:12px 16px; text-align:left; border-bottom:1px solid var(--border); background:rgba(28,28,40,0.5); }
  td { padding:12px 16px; font-size:13px; border-bottom:1px solid rgba(42,42,61,0.4); vertical-align:middle; }
  tr:last-child td { border-bottom:none; }
  tr:hover td { background:rgba(108,99,255,0.03); }
  .badge { padding:3px 10px; border-radius:20px; font-size:11px; font-weight:600; display:inline-block; }
  .b-unpaid  { background:rgba(255,77,109,0.1);  color:var(--danger); }
  .b-paid    { background:rgba(0,229,160,0.1);   color:var(--success); }
  .b-morning { background:rgba(255,181,71,0.12); color:var(--warning); }
  .b-after   { background:rgba(108,99,255,0.1);  color:#9d96ff; }
  .b-evening { background:rgba(0,212,255,0.1);   color:var(--accent2); }
  .confirm-form { display:flex; gap:6px; align-items:center; }
  .method-select { background:var(--surface2); border:1px solid var(--border); border-radius:6px; color:var(--text); font-family:'Sarabun',sans-serif; font-size:12px; padding:5px 8px; outline:none; cursor:pointer; }
  .btn-confirm { padding:5px 12px; background:linear-gradient(135deg,var(--success),#00b37a); border:none; border-radius:6px; color:#000; font-family:'Sarabun',sans-serif; font-size:12px; font-weight:700; cursor:pointer; transition:all 0.2s; white-space:nowrap; }
  .btn-confirm:hover { transform:translateY(-1px); }
  .empty-state { text-align:center; padding:48px 20px; color:var(--muted); }
</style>
</head>
<body>

<div class="sidebar">
  <div class="sidebar-brand">KLEEN</div>
  <div class="sidebar-role">Employee Panel</div>
  <div class="sidebar-section">หลัก</div>
  <a href="dashboard.php"      class="sidebar-link">📊 แดชบอร์ด</a>
  <a href="manage_orders.php"  class="sidebar-link">📋 จัดการออเดอร์</a>
  <a href="manage_payments.php" class="sidebar-link active">💳 การชำระเงิน</a>
  <div class="sidebar-section">ข้อมูล</div>
  <a href="manage_customers.php" class="sidebar-link">👥 ลูกค้า</a>
  <a href="manage_riders.php"    class="sidebar-link">🛵 ไรเดอร์</a>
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
  <div class="page-title">การชำระเงิน</div>

  <?php if (!empty($_GET['success'])): ?>
    <div class="alert alert-success">✅ <?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (!empty($_GET['error'])): ?>
    <div class="alert alert-error">⚠️ <?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <!-- Stats -->
  <div class="stats">
    <div class="stat-card green">
      <div class="stat-icon">💰</div>
      <div class="stat-val"><?= number_format($totalRevenue,0) ?></div>
      <div class="stat-label">รายได้รวม<?= ($filterDateFrom||$filterDateTo||$filterTime!=='all') ? ' (ตาม filter)' : '' ?> (฿)</div>
    </div>
    <div class="stat-card blue">
      <div class="stat-icon">✅</div>
      <div class="stat-val"><?= $paidCount ?></div>
      <div class="stat-label">ชำระแล้ว</div>
    </div>
    <div class="stat-card red">
      <div class="stat-icon">⏳</div>
      <div class="stat-val"><?= $unpaidCount ?></div>
      <div class="stat-label">ค้างชำระ</div>
    </div>
  </div>

  <!-- Filter Panel -->
  <div class="filter-panel">
    <div class="filter-panel-title">🔍 กรองตามวันรับผ้า / ช่วงเวลา</div>
    <form method="GET" action="manage_payments.php">
      <input type="hidden" name="status" value="<?= htmlspecialchars($filterStatus) ?>">
      <div class="filter-grid">
        <div class="filter-field">
          <label>วันรับผ้า ตั้งแต่</label>
          <input type="date" name="date_from" class="filter-input"
                 value="<?= htmlspecialchars($filterDateFrom) ?>">
        </div>
        <div class="filter-field">
          <label>ถึงวันที่</label>
          <input type="date" name="date_to" class="filter-input"
                 value="<?= htmlspecialchars($filterDateTo) ?>">
        </div>
        <div class="filter-field">
          <label>ช่วงเวลารับผ้า</label>
          <select name="pickup_time" class="filter-select">
            <option value="all"       <?= $filterTime==='all'       ?'selected':'' ?>>ทุกช่วงเวลา</option>
            <option value="morning"   <?= $filterTime==='morning'   ?'selected':'' ?>>🌅 เช้า (08:00–12:00)</option>
            <option value="afternoon" <?= $filterTime==='afternoon' ?'selected':'' ?>>☀️ บ่าย (12:00–17:00)</option>
            <option value="evening"   <?= $filterTime==='evening'   ?'selected':'' ?>>🌙 เย็น (17:00–20:00)</option>
          </select>
        </div>
        <div class="filter-actions">
          <button type="submit" class="btn-filter">🔍 ค้นหา</button>
          <a href="manage_payments.php" class="btn-reset">ล้าง</a>
        </div>
      </div>
    </form>
  </div>

  <!-- Active filter banner -->
  <?php $hasFilter = $filterDateFrom || $filterDateTo || $filterTime !== 'all'; ?>
  <?php if ($hasFilter): ?>
  <div class="filter-active-bar">
    <span style="font-size:12px;color:var(--muted);">แสดงผลตาม:</span>
    <?php if ($filterDateFrom): ?>
      <span class="filter-tag">📅 ตั้งแต่ <?= $filterDateFrom ?></span>
    <?php endif; ?>
    <?php if ($filterDateTo): ?>
      <span class="filter-tag">📅 ถึง <?= $filterDateTo ?></span>
    <?php endif; ?>
    <?php if ($filterTime !== 'all'): ?>
      <span class="filter-tag">⏰ <?= fmtTime($filterTime) ?></span>
    <?php endif; ?>
    <span class="filter-summary">พบ <?= count($payments) ?> รายการ · รายได้ <?= number_format($totalRevenue,0) ?> ฿</span>
  </div>
  <?php endif; ?>

  <!-- Status tabs -->
  <div class="status-tabs">
    <?php foreach (['all'=>'ทั้งหมด','unpaid'=>'ค้างชำระ','complete'=>'ชำระแล้ว'] as $val=>$label): ?>
    <a href="?<?= http_build_query(array_merge($_GET,['status'=>$val])) ?>"
       class="stab <?= $filterStatus===$val?'active':'' ?>">
      <?= $label ?>
    </a>
    <?php endforeach; ?>
  </div>

  <!-- Table -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">รายการชำระเงิน</div>
      <div class="result-count"><?= count($payments) ?> รายการ</div>
    </div>
    <?php if (empty($payments)): ?>
      <div class="empty-state">
        <div style="font-size:40px;margin-bottom:10px">🔍</div>
        <div>ไม่พบรายการที่ตรงกับเงื่อนไข</div>
      </div>
    <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>Payment</th><th>Order</th><th>ลูกค้า</th>
          <th>วันรับผ้า</th><th>ช่วงเวลา</th>
          <th>ยอด (฿)</th><th>สถานะ</th>
          <th>วิธีชำระ</th><th>วันชำระ</th><th>ดำเนินการ</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($payments as $p):
          $amt = $p['Amount']>0 ? $p['Amount'] : $p['TotalPrice'];
          $timeBadge = match($p['PickupTime']??'') {
            'morning'=>'b-morning', 'afternoon'=>'b-after', 'evening'=>'b-evening', default=>''
          };
        ?>
        <tr>
          <td><strong><?= $p['PaymentID'] ?></strong></td>
          <td><?= $p['OrderID'] ?></td>
          <td>
            <?= htmlspecialchars($p['CustomerName']) ?>
            <div style="font-size:11px;color:var(--muted)"><?= $p['CusPhone'] ?></div>
          </td>
          <td><?= fmtDate($p['PickupDate']) ?></td>
          <td>
            <?php if (!empty($p['PickupTime']) && $p['PickupTime'] !== null): ?>
              <span class="badge <?= $timeBadge ?>"><?= fmtTime($p['PickupTime']) ?></span>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td><strong style="color:var(--accent2)"><?= number_format($amt,0) ?></strong></td>
          <td>
            <span class="badge <?= $p['PaymentStatus']==='complete'?'b-paid':'b-unpaid' ?>">
              <?= $p['PaymentStatus']==='complete'?'ชำระแล้ว':'ค้างชำระ' ?>
            </span>
          </td>
          <td><?= $p['PaymentMethod']??'—' ?></td>
          <td><?= fmtDate($p['PaymentDate']) ?></td>
          <td>
            <?php if ($p['PaymentStatus']!=='complete'): ?>
            <form method="POST" action="process_confirm_payment.php" class="confirm-form">
              <input type="hidden" name="payment_id" value="<?= $p['PaymentID'] ?>">
              <input type="hidden" name="order_id"   value="<?= $p['OrderID'] ?>">
              <input type="hidden" name="amount"      value="<?= $amt ?>">
              <select name="method" class="method-select">
                <option value="Cash">เงินสด</option>
                <option value="Banking">โอนเงิน</option>
                <option value="QR Code">QR Code</option>
              </select>
              <button type="submit" class="btn-confirm">✓ ยืนยัน</button>
            </form>
            <?php else: ?>
              <span style="color:var(--muted);font-size:12px">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
