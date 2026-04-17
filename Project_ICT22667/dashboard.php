<?php
// ============================================================
// dashboard.php — หน้าหลักพนักงาน
// ============================================================
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'employee') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบด้วยบัญชีพนักงาน");
    exit;
}

require_once 'config.php';

$empID    = $_SESSION['user_id'];
$empPos   = strtolower($_SESSION['user_pos'] ?? 'staff');
$isManager = $empPos === 'manager';

// ============================================================
// สถิติภาพรวม — Manager เห็นทั้งหมด / Staff เห็นเฉพาะตัวเอง
// ============================================================
if ($isManager) {
    $totalOrders  = sqlsrv_fetch_array(sqlsrv_query($conn, "SELECT COUNT(*) AS c FROM vw_OrderSummary"), SQLSRV_FETCH_ASSOC)['c'];
    $activeOrders = sqlsrv_fetch_array(sqlsrv_query($conn, "SELECT COUNT(*) AS c FROM vw_OrderSummary WHERE Status NOT IN ('Done','Cancelled')"), SQLSRV_FETCH_ASSOC)['c'];
    $unpaidCount  = sqlsrv_fetch_array(sqlsrv_query($conn, "SELECT COUNT(*) AS c FROM vw_OrderSummary WHERE PaymentStatus = 'unpaid'"), SQLSRV_FETCH_ASSOC)['c'];
} else {
    $totalOrders  = sqlsrv_fetch_array(sqlsrv_query($conn, "SELECT COUNT(*) AS c FROM Orders WHERE EmpID = ?", array($empID)), SQLSRV_FETCH_ASSOC)['c'];
    $activeOrders = sqlsrv_fetch_array(sqlsrv_query($conn, "SELECT COUNT(*) AS c FROM Orders WHERE EmpID = ? AND Status NOT IN ('Done','Cancelled')", array($empID)), SQLSRV_FETCH_ASSOC)['c'];
    $unpaidCount  = sqlsrv_fetch_array(sqlsrv_query($conn,
        "SELECT COUNT(*) AS c FROM Payments p
         JOIN Orders o ON p.OrderID = o.OrderID
         WHERE o.EmpID = ? AND p.PaymentStatus = 'unpaid'",
        array($empID)), SQLSRV_FETCH_ASSOC)['c'];
}
$availRiders = sqlsrv_fetch_array(sqlsrv_query($conn, "SELECT COUNT(*) AS c FROM vw_RiderWorkload WHERE WorkStatus = 'Available'"), SQLSRV_FETCH_ASSOC)['c'];

// รายได้วันนี้จาก vw_DailySummary (Manager เท่านั้น)
$todayRevenue = 0; $todayTransactions = 0;
if ($isManager) {
    $todayRow          = sqlsrv_fetch_array(sqlsrv_query($conn, "SELECT TotalRevenue, TotalTransactions FROM vw_DailySummary WHERE SummaryDate = CAST(GETDATE() AS DATE)"), SQLSRV_FETCH_ASSOC);
    $todayRevenue      = $todayRow['TotalRevenue']      ?? 0;
    $todayTransactions = $todayRow['TotalTransactions'] ?? 0;
}

// ============================================================
// ดึงออเดอร์ — Manager เห็นทั้งหมด / Staff เห็นเฉพาะตัวเอง
// ============================================================
if ($isManager) {
    $orderStmt = sqlsrv_query($conn,
        "SELECT OrderID, OrderDate, PickupDate, PickupTime, Status, TotalPrice, NetPrice,
                CustomerName, CusPhone, MemberType, PaymentStatus, PaymentMethod
         FROM vw_OrderSummary ORDER BY OrderID DESC"
    );
} else {
    $orderStmt = sqlsrv_query($conn,
        "SELECT o.OrderID, o.OrderDate, o.PickupDate, o.PickupTime, o.Status, o.TotalPrice,
                c.CustomerName, c.CusPhone, c.MemberType,
                p.PaymentStatus, p.PaymentMethod,
                dbo.fn_CalculateNetPrice(c.CusID, o.TotalPrice) AS NetPrice
         FROM Orders o
         JOIN Customers c ON o.CusID = c.CusID
         LEFT JOIN Payments p ON o.OrderID = p.OrderID
         WHERE o.EmpID = ?
         ORDER BY o.OrderID DESC",
        array($empID)
    );
}
$orders = [];
while ($row = sqlsrv_fetch_array($orderStmt, SQLSRV_FETCH_ASSOC)) $orders[] = $row;

// ============================================================
// ดึง Riders — ใช้ vw_RiderWorkload (รวม CurrentWorkload แล้ว)
// ============================================================
$riderStmt = sqlsrv_query($conn,
    "SELECT RiderID, RiderName, VehiclePlate, WorkStatus, PendingJobs, CurrentWorkload
     FROM vw_RiderWorkload ORDER BY WorkStatus, CurrentWorkload DESC"
);
$riders = [];
while ($r = sqlsrv_fetch_array($riderStmt, SQLSRV_FETCH_ASSOC)) $riders[] = $r;

function formatDate($d) {
    if ($d instanceof DateTime) return $d->format('d/m/Y');
    return is_string($d) ? $d : '—';
}
function formatPickupTime($t) {
    return match($t) {
        'morning'   => 'เช้า',
        'afternoon' => 'บ่าย',
        'evening'   => 'เย็น',
        default     => $t ?? '—',
    };
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TAEXERO — แดชบอร์ดพนักงาน</title>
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

  /* Sidebar */
  .sidebar {
    width:220px; min-height:100vh;
    background:var(--surface); border-right:1px solid var(--border);
    padding:24px 16px; display:flex; flex-direction:column;
    position:fixed; top:0; left:0; bottom:0; z-index:100;
  }
  .sidebar-brand {
    font-family:'Bebas Neue',sans-serif; font-size:28px; letter-spacing:4px;
    background:linear-gradient(135deg,#fff 40%,var(--accent2));
    -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text;
    margin-bottom:4px;
  }
  .sidebar-role {
    font-size:10px; color:var(--muted); letter-spacing:2px;
    text-transform:uppercase; margin-bottom:28px;
    padding-bottom:16px; border-bottom:1px solid var(--border);
  }
  .sidebar-section {
    font-size:10px; color:var(--muted); letter-spacing:2px;
    text-transform:uppercase; margin:16px 0 6px; padding:0 8px;
  }
  .sidebar-link {
    display:flex; align-items:center; gap:10px;
    padding:9px 12px; border-radius:8px; color:var(--muted);
    font-size:14px; text-decoration:none; margin-bottom:2px;
    transition:all 0.2s; font-weight:500;
  }
  .sidebar-link:hover { background:var(--surface2); color:var(--text); }
  .sidebar-link.active { background:rgba(108,99,255,0.12); color:var(--accent2); border-left:2px solid var(--accent); }
  .sidebar-bottom { margin-top:auto; }
  .emp-profile {
    display:flex; align-items:center; gap:10px; padding:12px;
    background:var(--surface2); border-radius:10px; border:1px solid var(--border);
  }
  .emp-avatar {
    width:36px; height:36px;
    background:linear-gradient(135deg,var(--accent),var(--accent2));
    border-radius:50%; display:grid; place-items:center;
    font-size:14px; font-weight:700; color:#fff;
  }
  .emp-name { font-size:13px; font-weight:600; }
  .emp-pos  { font-size:11px; color:var(--muted); }
  .logout-btn {
    display:block; text-align:center; margin-top:8px;
    font-size:12px; color:var(--danger); text-decoration:none;
    padding:6px; border-radius:6px; border:1px solid rgba(255,77,109,0.3);
    transition:background 0.2s;
  }
  .logout-btn:hover { background:rgba(255,77,109,0.08); }

  /* Content */
  .content { margin-left:220px; flex:1; padding:32px; }

  .page-header { display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:24px; }
  .page-label { font-size:11px; letter-spacing:3px; text-transform:uppercase; color:var(--accent2); margin-bottom:4px; }
  .page-title { font-family:'Bebas Neue',sans-serif; font-size:32px; letter-spacing:2px; }
  .page-date  { font-size:13px; color:var(--muted); }

  /* Stats */
  .stats { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; margin-bottom:24px; }
  .stat-card {
    background:var(--surface); border:1px solid var(--border);
    border-radius:12px; padding:18px; position:relative; overflow:hidden;
  }
  .stat-card::before { content:''; position:absolute; top:0; left:0; right:0; height:2px; }
  .stat-card.blue::before   { background:linear-gradient(90deg,var(--accent),var(--accent2)); }
  .stat-card.yellow::before { background:linear-gradient(90deg,var(--warning),#e59500); }
  .stat-card.red::before    { background:linear-gradient(90deg,var(--danger),#cc2244); }
  .stat-card.green::before  { background:linear-gradient(90deg,var(--success),#00b37a); }
  .stat-icon  { font-size:20px; margin-bottom:10px; }
  .stat-val   { font-family:'Bebas Neue',sans-serif; font-size:34px; letter-spacing:1px; line-height:1; }
  .stat-label { font-size:12px; color:var(--muted); margin-top:4px; }

  /* Grid layout */
  .grid2 { display:grid; grid-template-columns:1fr 300px; gap:16px; }

  /* Card */
  .card { background:var(--surface); border:1px solid var(--border); border-radius:14px; overflow:hidden; }
  .card-header {
    display:flex; justify-content:space-between; align-items:center;
    padding:16px 20px; border-bottom:1px solid var(--border);
  }
  .card-title { font-size:15px; font-weight:600; }

  /* Filter tabs */
  .filter-tabs { display:flex; gap:6px; }
  .ftab {
    padding:4px 12px; border:none; border-radius:6px;
    background:transparent; color:var(--muted); font-family:'Sarabun',sans-serif;
    font-size:12px; cursor:pointer; transition:all 0.2s;
  }
  .ftab.active { background:rgba(108,99,255,0.15); color:var(--accent2); }

  /* Table */
  table { width:100%; border-collapse:collapse; }
  th {
    font-size:11px; color:var(--muted); text-transform:uppercase;
    letter-spacing:0.5px; font-weight:500;
    padding:10px 16px; text-align:left;
    border-bottom:1px solid var(--border);
    background:rgba(28,28,40,0.5);
  }
  td { padding:11px 16px; font-size:13px; border-bottom:1px solid rgba(42,42,61,0.4); vertical-align:middle; }
  tr:last-child td { border-bottom:none; }
  tr:hover td { background:rgba(108,99,255,0.03); }

  .badge {
    padding:3px 9px; border-radius:20px; font-size:11px; font-weight:600; display:inline-block;
  }
  .b-progress { background:rgba(108,99,255,0.15); color:#9d96ff; }
  .b-pickup   { background:rgba(255,181,71,0.12);  color:var(--warning); }
  .b-done     { background:rgba(0,229,160,0.1);    color:var(--success); }
  .b-pending  { background:rgba(107,107,128,0.15); color:var(--muted); }
  .b-unpaid   { background:rgba(255,77,109,0.1);   color:var(--danger); }
  .b-paid     { background:rgba(0,229,160,0.1);    color:var(--success); }

  /* Status select */
  .status-select {
    background:var(--surface2); border:1px solid var(--border);
    border-radius:6px; color:var(--text); font-family:'Sarabun',sans-serif;
    font-size:12px; padding:4px 8px; cursor:pointer; outline:none;
  }
  .status-select:focus { border-color:var(--accent); }

  /* Alert */
  .alert { padding:10px 14px; border-radius:8px; font-size:13px; margin-bottom:16px; }
  .alert-success { background:rgba(0,229,160,0.08); border:1px solid rgba(0,229,160,0.3); color:var(--success); }
  .alert-error   { background:rgba(255,77,109,0.08); border:1px solid rgba(255,77,109,0.3); color:var(--danger); }

  /* Rider list */
  .rider-row {
    display:flex; align-items:center; justify-content:space-between;
    padding:12px 16px; border-bottom:1px solid rgba(42,42,61,0.4);
  }
  .rider-row:last-child { border-bottom:none; }
  .r-info { display:flex; align-items:center; gap:10px; }
  .r-avatar {
    width:32px; height:32px; border-radius:50%;
    background:linear-gradient(135deg,var(--accent),var(--accent2));
    display:grid; place-items:center; font-size:12px; color:#fff; font-weight:700;
  }
  .r-name  { font-size:13px; font-weight:500; }
  .r-plate { font-size:11px; color:var(--muted); }
  .dot-available { color:var(--success); font-size:12px; }
  .dot-busy      { color:var(--warning); font-size:12px; }
</style>
</head>
<body>

<div class="sidebar">
  <div class="sidebar-brand">TAEXERO</div>
  <div class="sidebar-role">Employee Panel</div>

  <div class="sidebar-section">หลัก</div>
  <a href="dashboard.php" class="sidebar-link active">📊 แดชบอร์ด</a>
  <a href="manage_orders.php" class="sidebar-link">📋 จัดการออเดอร์</a>
  <a href="manage_payments.php" class="sidebar-link">💳 การชำระเงิน</a>

  <div class="sidebar-section">ข้อมูล</div>
  <a href="manage_customers.php" class="sidebar-link">👥 ลูกค้า</a>
  <a href="manage_riders.php" class="sidebar-link">🛵 ไรเดอร์</a>

  <div class="sidebar-bottom">
    <div class="emp-profile">
      <div class="emp-avatar"><?= mb_substr($_SESSION['user_name'], 0, 1) ?></div>
      <div>
        <div class="emp-name"><?= htmlspecialchars($_SESSION['user_name']) ?></div>
        <div class="emp-pos">
          <?= htmlspecialchars($_SESSION['user_pos'] ?? 'Staff') ?>
          <?php if ($isManager): ?>
            <span style="background:#6c63ff;color:#fff;font-size:9px;padding:1px 6px;border-radius:4px;margin-left:4px;">MANAGER</span>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <a href="logout.php" class="logout-btn">ออกจากระบบ</a>
  </div>
</div>

<div class="content">
  <div class="page-header">
    <div>
      <div class="page-label">Employee Dashboard</div>
      <div class="page-title">ภาพรวมร้านวันนี้</div>
    </div>
    <div class="page-date"><?= date('d/m/Y') ?></div>
  </div>

  <?php if (!empty($_GET['success'])): ?>
    <div class="alert alert-success">✅ <?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (!empty($_GET['error'])): ?>
    <div class="alert alert-error">⚠️ <?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <!-- Stats -->
  <div class="stats">
    <div class="stat-card blue">
      <div class="stat-icon">📋</div>
      <div class="stat-val"><?= $totalOrders ?></div>
      <div class="stat-label">ออเดอร์ทั้งหมด</div>
    </div>
    <div class="stat-card yellow">
      <div class="stat-icon">⏳</div>
      <div class="stat-val"><?= $activeOrders ?></div>
      <div class="stat-label">กำลังดำเนินการ</div>
    </div>
    <div class="stat-card red">
      <div class="stat-icon">💳</div>
      <div class="stat-val"><?= $unpaidCount ?></div>
      <div class="stat-label">ค้างชำระ</div>
    </div>
    <div class="stat-card green">
      <div class="stat-icon">🛵</div>
      <div class="stat-val"><?= $availRiders ?></div>
      <div class="stat-label">Rider พร้อมงาน</div>
    </div>
  </div>

  <!-- รายได้วันนี้จาก vw_DailySummary -->
  <div style="background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:14px 20px;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;">
    <div style="display:flex;align-items:center;gap:10px;">
      <span style="font-size:20px">💰</span>
      <div>
        <div style="font-size:11px;color:var(--muted);letter-spacing:1px;text-transform:uppercase">รายได้วันนี้ (vw_DailySummary)</div>
        <div style="font-family:'Bebas Neue',sans-serif;font-size:26px;color:var(--success);letter-spacing:1px"><?= number_format($todayRevenue,0) ?> ฿</div>
      </div>
    </div>
    <div style="text-align:right">
      <div style="font-size:11px;color:var(--muted)">จำนวนรายการ</div>
      <div style="font-family:'Bebas Neue',sans-serif;font-size:26px;color:var(--accent2)"><?= $todayTransactions ?></div>
    </div>
  </div>

  <div class="grid2">

    <!-- Orders Table -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">ออเดอร์ทั้งหมด</div>
        <div class="filter-tabs">
          <button class="ftab active" onclick="filterTable('all',this)">ทั้งหมด</button>
          <button class="ftab" onclick="filterTable('active',this)">กำลังซัก</button>
          <button class="ftab" onclick="filterTable('done',this)">เสร็จ</button>
        </div>
      </div>
      <table id="order-table">
        <thead>
          <tr>
            <th>Order</th>
            <th>ลูกค้า</th>
            <th>วันรับ</th>
            <th>สถานะ</th>
            <th>ชำระ</th>
            <th>ราคา</th>
            <th>เปลี่ยนสถานะ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $o):
            $sc = match($o['Status']) {
              'In Progress' => 'b-progress',
              'Picking Up'  => 'b-pickup',
              'Done'        => 'b-done',
              default       => 'b-pending',
            };
            $sTH = match($o['Status']) {
              'In Progress' => 'กำลังซัก',
              'Picking Up'  => 'รอรับผ้า',
              'Done'        => 'เสร็จ',
              default       => 'รอดำเนิน',
            };
            $isDone = $o['Status'] === 'Done';
          ?>
          <tr data-status="<?= $isDone ? 'done' : 'active' ?>">
            <td><strong><?= $o['OrderID'] ?></strong></td>
            <td>
              <?= htmlspecialchars($o['CustomerName']) ?>
              <div style="font-size:11px;color:var(--muted)"><?= $o['CusPhone'] ?></div>
            </td>
            <td>
              <?= formatDate($o['PickupDate']) ?>
              <div style="font-size:11px;color:var(--muted)"><?= formatPickupTime($o['PickupTime']) ?></div>
            </td>
            <td><span class="badge <?= $sc ?>"><?= $sTH ?></span></td>
            <td>
              <?php if ($o['PaymentStatus'] === 'complete'): ?>
                <span class="badge b-paid">ชำระแล้ว</span>
              <?php else: ?>
                <span class="badge b-unpaid">ค้างชำระ</span>
              <?php endif; ?>
            </td>
            <td>
              <?= $o['TotalPrice'] > 0 ? number_format($o['TotalPrice'],0).' ฿' : '—' ?>
              <?php if (($o['MemberType']??'Normal')==='Member' && $o['NetPrice'] < $o['TotalPrice']): ?>
                <div style="font-size:10px;color:var(--success)">สุทธิ <?= number_format($o['NetPrice'],0) ?> ฿</div>
              <?php endif; ?>
            </td>
            <td>
              <?php if (!$isDone): ?>
              <form method="POST" action="process_update_status.php">
                <input type="hidden" name="order_id" value="<?= $o['OrderID'] ?>">
                <select name="new_status" class="status-select" onchange="this.form.submit()">
                  <option value="Pending"     <?= $o['Status']==='Pending'     ?'selected':'' ?>>รอดำเนิน</option>
                  <option value="Picking Up"  <?= $o['Status']==='Picking Up'  ?'selected':'' ?>>รอรับผ้า</option>
                  <option value="In Progress" <?= $o['Status']==='In Progress' ?'selected':'' ?>>กำลังซัก</option>
                  <option value="Done"        <?= $o['Status']==='Done'        ?'selected':'' ?>>เสร็จ</option>
                </select>
              </form>
              <?php else: ?>
                <span style="color:var(--muted);font-size:12px">เสร็จสิ้น</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Riders — ใช้ vw_RiderWorkload -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">สถานะไรเดอร์</div>
      </div>
      <?php foreach ($riders as $r): ?>
      <div class="rider-row">
        <div class="r-info">
          <div class="r-avatar"><?= mb_substr($r['RiderName'],0,1) ?></div>
          <div>
            <div class="r-name"><?= htmlspecialchars($r['RiderName']) ?></div>
            <div class="r-plate"><?= $r['VehiclePlate'] ?> · <?= $r['PendingJobs'] ?> งานรอ</div>
          </div>
        </div>
        <?php if ($r['WorkStatus'] === 'Available'): ?>
          <span class="dot-available">● Available</span>
        <?php else: ?>
          <span class="dot-busy">● Busy (<?= $r['CurrentWorkload'] ?>)</span>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>

  </div>
</div>

<script>
function filterTable(filter, btn) {
  document.querySelectorAll('.ftab').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  document.querySelectorAll('#order-table tbody tr').forEach(row => {
    if (filter === 'all') row.style.display = '';
    else row.style.display = row.dataset.status === filter ? '' : 'none';
  });
}
</script>

</body>
</html>
