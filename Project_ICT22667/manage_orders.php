<?php
// ============================================================
// manage_orders.php — จัดการออเดอร์ (พนักงาน)
// ============================================================
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'employee') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบด้วยบัญชีพนักงาน");
    exit;
}

require_once 'config.php';

$empID     = $_SESSION['user_id'];
$empPos    = strtolower($_SESSION['user_pos'] ?? 'staff');
$isManager = $empPos === 'manager';

// ดึงออเดอร์ — Manager เห็นทั้งหมด / Staff เห็นเฉพาะตัวเอง
if ($isManager) {
    $sql    = "
        SELECT o.OrderID, o.OrderDate, o.PickupDate, o.PickupTime, o.Status, o.TotalPrice, o.Address AS OrderAddress,
               c.CusID, c.CustomerName, c.CusPhone, c.Address AS CustomerAddress,
               e.EmployeeName, e.EmpID,
               p.PaymentStatus, p.PaymentMethod, p.Amount
        FROM Orders o
        JOIN Customers c ON o.CusID  = c.CusID
        JOIN Employees e ON o.EmpID  = e.EmpID
        LEFT JOIN Payments p ON o.OrderID = p.OrderID
        ORDER BY o.OrderID DESC
    ";
    $stmt   = sqlsrv_query($conn, $sql);
} else {
    $sql    = "
        SELECT o.OrderID, o.OrderDate, o.PickupDate, o.PickupTime, o.Status, o.TotalPrice, o.Address AS OrderAddress,
               c.CusID, c.CustomerName, c.CusPhone, c.Address AS CustomerAddress,
               e.EmployeeName, e.EmpID,
               p.PaymentStatus, p.PaymentMethod, p.Amount
        FROM Orders o
        JOIN Customers c ON o.CusID  = c.CusID
        JOIN Employees e ON o.EmpID  = e.EmpID
        LEFT JOIN Payments p ON o.OrderID = p.OrderID
        WHERE o.EmpID = ?
        ORDER BY o.OrderID DESC
    ";
    $stmt   = sqlsrv_query($conn, $sql, array($empID));
}
$orders = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $orders[] = $row;

// ดึง OrderDetails ของแต่ละ order
$detailsMap = [];
foreach ($orders as $o) {
    $dStmt = sqlsrv_query($conn,
        "SELECT od.OrderDetailID, od.Qty, od.Weight, od.Price, od.ItemStatus,
                s.ServiceName, s.Unit, s.PricePerUnit
         FROM OrderDetails od
         JOIN Services s ON od.ServiceID = s.ServiceID
         WHERE od.OrderID = ?",
        array($o['OrderID'])
    );
    $details = [];
    while ($d = sqlsrv_fetch_array($dStmt, SQLSRV_FETCH_ASSOC)) {
        $details[] = $d;
    }
    $detailsMap[$o['OrderID']] = $details;
}

// ดึง Deliveries ของแต่ละ order
$deliveriesMap = [];
foreach ($orders as $o) {
    $dStmt = sqlsrv_query($conn,
        "SELECT d.DeliveryID, d.DeliveryType, d.DeliveryStatus, d.ScheduledTime, d.ActualTime,
                r.RiderName
         FROM Deliveries d
         LEFT JOIN Riders r ON d.RiderID = r.RiderID
         WHERE d.OrderID = ?",
        array($o['OrderID'])
    );
    $deliveries = [];
    while ($d = sqlsrv_fetch_array($dStmt, SQLSRV_FETCH_ASSOC)) {
        $deliveries[] = $d;
    }
    $deliveriesMap[$o['OrderID']] = $deliveries;
}

function formatDate($d) {
    if ($d instanceof DateTime) return $d->format('d/m/Y');
    return is_string($d) ? $d : '—';
}
function formatPickupTime($t) {
    return match($t) {
        'morning'   => 'เช้า (08-12)',
        'afternoon' => 'บ่าย (12-17)',
        'evening'   => 'เย็น (17-20)',
        default     => $t ?? '—',
    };
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TAEXERO — จัดการออเดอร์</title>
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

  .sidebar {
    width:220px; min-height:100vh; background:var(--surface);
    border-right:1px solid var(--border); padding:24px 16px;
    display:flex; flex-direction:column;
    position:fixed; top:0; left:0; bottom:0; z-index:100;
  }
  .sidebar-brand {
    font-family:'Bebas Neue',sans-serif; font-size:28px; letter-spacing:4px;
    background:linear-gradient(135deg,#fff 40%,var(--accent2));
    -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text; margin-bottom:4px;
  }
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

  /* Filter */
  .filter-bar { display:flex; gap:8px; margin-bottom:20px; flex-wrap:wrap; }
  .ftab { padding:6px 16px; border:none; border-radius:20px; background:var(--surface2); color:var(--muted); font-family:'Sarabun',sans-serif; font-size:13px; cursor:pointer; transition:all 0.2s; border:1px solid var(--border); }
  .ftab.active { background:rgba(108,99,255,0.15); color:var(--accent2); border-color:rgba(108,99,255,0.3); }

  /* Order cards */
  .order-card { background:var(--surface); border:1px solid var(--border); border-radius:14px; margin-bottom:12px; overflow:hidden; transition:border-color 0.2s; }
  .order-card:hover { border-color:rgba(108,99,255,0.3); }

  .order-head { display:flex; justify-content:space-between; align-items:center; padding:14px 18px; cursor:pointer; }
  .order-left { display:flex; align-items:center; gap:14px; }
  .order-icon { width:40px; height:40px; border-radius:10px; background:rgba(108,99,255,0.1); border:1px solid rgba(108,99,255,0.2); display:grid; place-items:center; font-size:18px; }
  .order-id-txt { font-weight:600; font-size:15px; }
  .order-meta  { font-size:12px; color:var(--muted); margin-top:2px; }
  .order-right { display:flex; align-items:center; gap:10px; }

  .badge { padding:3px 10px; border-radius:20px; font-size:11px; font-weight:600; display:inline-block; }
  .b-progress { background:rgba(108,99,255,0.15); color:#9d96ff; }
  .b-pickup   { background:rgba(255,181,71,0.12);  color:var(--warning); }
  .b-done     { background:rgba(0,229,160,0.1);    color:var(--success); }
  .b-pending  { background:rgba(107,107,128,0.15); color:var(--muted); }
  .b-unpaid   { background:rgba(255,77,109,0.1);   color:var(--danger); }
  .b-paid     { background:rgba(0,229,160,0.1);    color:var(--success); }

  .chevron { font-size:11px; color:var(--muted); transition:transform 0.3s; }
  .order-card.open .chevron { transform:rotate(180deg); }

  /* Order body */
  .order-body { display:none; border-top:1px solid var(--border); }
  .order-card.open .order-body { display:block; }

  .body-grid { display:grid; grid-template-columns:1fr 1fr; gap:0; }
  .body-section { padding:16px 18px; }
  .body-section:first-child { border-right:1px solid var(--border); }

  .section-label { font-size:11px; color:var(--muted); text-transform:uppercase; letter-spacing:0.5px; margin-bottom:12px; font-weight:600; }

  .info-row { display:flex; justify-content:space-between; font-size:13px; padding:5px 0; border-bottom:1px solid rgba(42,42,61,0.3); }
  .info-row:last-child { border-bottom:none; }
  .info-key { color:var(--muted); }
  .info-val { font-weight:500; text-align:right; }

  /* Service list */
  .svc-row { display:flex; justify-content:space-between; align-items:center; padding:7px 10px; background:var(--surface2); border-radius:7px; margin-bottom:5px; font-size:13px; }
  .svc-name { font-weight:500; }
  .svc-sub  { font-size:11px; color:var(--muted); }
  .svc-price { color:var(--accent2); font-weight:600; }

  /* Delivery rows */
  .delivery-row { display:flex; justify-content:space-between; align-items:center; padding:7px 10px; background:var(--surface2); border-radius:7px; margin-bottom:5px; font-size:13px; }
  .d-type   { font-weight:500; }
  .d-status { font-size:11px; }

  /* Status change */
  .status-row { padding:14px 18px; border-top:1px solid var(--border); display:flex; align-items:center; gap:12px; }
  .status-select { background:var(--surface2); border:1px solid var(--border); border-radius:8px; color:var(--text); font-family:'Sarabun',sans-serif; font-size:13px; padding:8px 12px; cursor:pointer; outline:none; flex:1; }
  .btn-update { padding:8px 20px; background:linear-gradient(135deg,var(--accent),#8b85ff); border:none; border-radius:8px; color:#fff; font-family:'Sarabun',sans-serif; font-size:13px; font-weight:600; cursor:pointer; transition:all 0.2s; white-space:nowrap; }
  .btn-update:hover { transform:translateY(-1px); box-shadow:0 4px 12px rgba(108,99,255,0.3); }

  .total-row { display:flex; justify-content:space-between; padding:10px 0 0; border-top:1px solid var(--border); margin-top:8px; font-weight:600; }
  .total-price { color:var(--accent2); font-size:18px; }
</style>
</head>
<body>

<div class="sidebar">
  <div class="sidebar-brand">TAEXERO</div>
  <div class="sidebar-role">Employee Panel</div>
  <div class="sidebar-section">หลัก</div>
  <a href="dashboard.php" class="sidebar-link">📊 แดชบอร์ด</a>
  <a href="manage_orders.php" class="sidebar-link active">📋 จัดการออเดอร์</a>
  <a href="manage_payments.php" class="sidebar-link">💳 การชำระเงิน</a>
  <div class="sidebar-section">ข้อมูล</div>
  <a href="manage_customers.php" class="sidebar-link">👥 ลูกค้า</a>
  <a href="manage_riders.php" class="sidebar-link">🛵 ไรเดอร์</a>
  <div class="sidebar-bottom">
    <div class="emp-profile">
      <div class="emp-avatar"><?= mb_substr($_SESSION['user_name'],0,1) ?></div>
      <div>
        <div class="emp-name"><?= htmlspecialchars($_SESSION['user_name']) ?></div>
        <div class="emp-pos"><?= htmlspecialchars($_SESSION['user_pos'] ?? 'Staff') ?></div>
      </div>
    </div>
    <a href="logout.php" class="logout-btn">ออกจากระบบ</a>
  </div>
</div>

<div class="content">
  <div class="page-label">Employee Panel</div>
  <div class="page-title">จัดการออเดอร์</div>

  <?php if (!empty($_GET['success'])): ?>
    <div class="alert alert-success">✅ <?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (!empty($_GET['error'])): ?>
    <div class="alert alert-error">⚠️ <?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <!-- Filter tabs -->
  <div class="filter-bar">
    <button class="ftab active" onclick="filterOrders('all',this)">ทั้งหมด (<?= count($orders) ?>)</button>
    <button class="ftab" onclick="filterOrders('Pending',this)">รอดำเนิน</button>
    <button class="ftab" onclick="filterOrders('Picking Up',this)">รอรับผ้า</button>
    <button class="ftab" onclick="filterOrders('In Progress',this)">กำลังซัก</button>
    <button class="ftab" onclick="filterOrders('Done',this)">เสร็จสิ้น</button>
  </div>

  <!-- Order list -->
  <div id="order-list">
  <?php foreach ($orders as $idx => $o):
    $sc = match($o['Status']) {
      'In Progress' => 'b-progress',
      'Picking Up'  => 'b-pickup',
      'Done'        => 'b-done',
      default       => 'b-pending',
    };
    $sTH = match($o['Status']) {
      'In Progress' => 'กำลังซัก',
      'Picking Up'  => 'รอรับผ้า',
      'Done'        => 'เสร็จสิ้น',
      default       => 'รอดำเนิน',
    };
  ?>
  <div class="order-card <?= $idx===0?'open':'' ?>"
       data-status="<?= $o['Status'] ?>"
       id="oc-<?= $o['OrderID'] ?>">

    <div class="order-head" onclick="toggleOrder('<?= $o['OrderID'] ?>')">
      <div class="order-left">
        <div class="order-icon"><?= $o['Status']==='Done'?'✅':'🧺' ?></div>
        <div>
          <div class="order-id-txt">#<?= $o['OrderID'] ?></div>
          <div class="order-meta"><?= htmlspecialchars($o['CustomerName']) ?> · <?= formatDate($o['OrderDate']) ?></div>
        </div>
      </div>
      <div class="order-right">
        <span class="badge <?= $sc ?>"><?= $sTH ?></span>
        <?php if ($o['PaymentStatus']==='complete'): ?>
          <span class="badge b-paid">ชำระแล้ว</span>
        <?php else: ?>
          <span class="badge b-unpaid">ค้างชำระ</span>
        <?php endif; ?>
        <span style="font-weight:600;color:var(--accent2)"><?= $o['TotalPrice']>0?number_format($o['TotalPrice'],0).' ฿':'— ฿' ?></span>
        <span class="chevron">▼</span>
      </div>
    </div>

    <div class="order-body">
      <div class="body-grid">

        <!-- ซ้าย: ข้อมูลออเดอร์ -->
        <div class="body-section">
          <div class="section-label">ข้อมูลออเดอร์</div>
          <div class="info-row"><span class="info-key">ลูกค้า</span><span class="info-val"><?= htmlspecialchars($o['CustomerName']) ?></span></div>
          <div class="info-row"><span class="info-key">เบอร์โทร</span><span class="info-val"><?= $o['CusPhone'] ?></span></div>
          <div class="info-row"><span class="info-key">ที่อยู่</span><span class="info-val" style="max-width:180px"><?= htmlspecialchars($o['OrderAddress'] ?? $o['CustomerAddress'] ?? '—') ?></span></div>
          <div class="info-row"><span class="info-key">วันรับผ้า</span><span class="info-val"><?= formatDate($o['PickupDate']) ?> <?= formatPickupTime($o['PickupTime']) ?></span></div>
          <div class="info-row"><span class="info-key">พนักงาน</span><span class="info-val"><?= htmlspecialchars($o['EmployeeName']) ?></span></div>


          <!-- Deliveries -->
          <div class="section-label" style="margin-top:14px">การจัดส่ง</div>
          <?php foreach ($deliveriesMap[$o['OrderID']] as $d): ?>
          <div class="delivery-row">
            <div>
              <div class="d-type"><?= $d['DeliveryType']==='Pickup'?'🛵 รับผ้า':'🏠 ส่งผ้า' ?></div>
              <div class="d-status" style="color:var(--muted)"><?= formatDate($d['ScheduledTime']) ?> · <?= htmlspecialchars($d['RiderName']??'—') ?></div>
            </div>
            <?php if ($d['DeliveryStatus']==='Completed'): ?>
              <span class="badge b-paid">เสร็จ</span>
            <?php else: ?>
              <span class="badge b-pending">รอดำเนิน</span>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>

        <!-- ขวา: บริการ -->
        <div class="body-section">
          <div class="section-label">รายการบริการ</div>
          <?php foreach ($detailsMap[$o['OrderID']] as $d): ?>
          <div class="svc-row">
            <div>
              <div class="svc-name"><?= htmlspecialchars($d['ServiceName']) ?></div>
              <div class="svc-sub"><?= $d['Unit']==='kg' ? ($d['Weight']??'—').' kg' : ($d['Qty']??'—').' ชิ้น/ชุด' ?></div>
            </div>
            <div class="svc-price"><?= number_format($d['Price'],0) ?> ฿</div>
          </div>
          <?php endforeach; ?>

          <div class="total-row">
            <span>ราคารวม</span>
            <span class="total-price"><?= $o['TotalPrice']>0?number_format($o['TotalPrice'],0).' ฿':'— ฿' ?></span>
          </div>

          <!-- Payment info -->
          <div class="section-label" style="margin-top:14px">การชำระเงิน</div>
          <div class="info-row"><span class="info-key">สถานะ</span>
            <span class="info-val">
              <?php if ($o['PaymentStatus']==='complete'): ?>
                <span class="badge b-paid">ชำระแล้ว</span>
              <?php else: ?>
                <span class="badge b-unpaid">ค้างชำระ</span>
              <?php endif; ?>
            </span>
          </div>
          <div class="info-row"><span class="info-key">วิธีชำระ</span><span class="info-val"><?= $o['PaymentMethod']??'—' ?></span></div>
          <div class="info-row"><span class="info-key">ยอดชำระ</span><span class="info-val"><?= $o['Amount']>0?number_format($o['Amount'],0).' ฿':'—' ?></span></div>
        </div>

      </div>

      <!-- เปลี่ยนสถานะ -->
      <?php if ($o['Status']!=='Done'): ?>
      <div class="status-row">
        <span style="font-size:13px;color:var(--muted);white-space:nowrap">เปลี่ยนสถานะ:</span>
        <form method="POST" action="process_update_status.php" style="display:flex;gap:10px;flex:1">
          <input type="hidden" name="order_id" value="<?= $o['OrderID'] ?>">
          <select name="new_status" class="status-select">
            <option value="Pending"     <?= $o['Status']==='Pending'     ?'selected':'' ?>>รอดำเนิน</option>
            <option value="Picking Up"  <?= $o['Status']==='Picking Up'  ?'selected':'' ?>>รอรับผ้า</option>
            <option value="In Progress" <?= $o['Status']==='In Progress' ?'selected':'' ?>>กำลังซัก</option>
            <option value="Done"        <?= $o['Status']==='Done'        ?'selected':'' ?>>เสร็จสิ้น</option>
          </select>
          <button type="submit" class="btn-update">บันทึก</button>
        </form>
      </div>
      <?php endif; ?>

    </div>
  </div>
  <?php endforeach; ?>
  </div>
</div>

<script>
function toggleOrder(id) {
  document.getElementById('oc-' + id).classList.toggle('open');
}
function filterOrders(status, btn) {
  document.querySelectorAll('.ftab').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  document.querySelectorAll('.order-card').forEach(card => {
    card.style.display = (status === 'all' || card.dataset.status === status) ? '' : 'none';
  });
}
</script>

</body>
</html>
