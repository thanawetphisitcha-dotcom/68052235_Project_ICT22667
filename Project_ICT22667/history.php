<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'customer') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบก่อน"); exit;
}
require_once 'config.php';

$cusID = $_SESSION['user_id'];

$stmt = sqlsrv_query($conn,
    "SELECT o.OrderID, o.OrderDate, o.PickupDate, o.PickupTime, o.Status, o.TotalPrice,
            p.PaymentStatus, p.PaymentMethod, p.Amount, p.PaymentDate
     FROM Orders o LEFT JOIN Payments p ON o.OrderID=p.OrderID
     WHERE o.CusID=? ORDER BY o.OrderID DESC",
    array($cusID));
$orders = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $orders[] = $row;

$detailsMap = [];
foreach ($orders as $o) {
    $ds = sqlsrv_query($conn,
        "SELECT od.Qty, od.Weight, od.Price, s.ServiceName, s.Unit
         FROM OrderDetails od JOIN Services s ON od.ServiceID=s.ServiceID
         WHERE od.OrderID=?", array($o['OrderID']));
    $det=[];
    while ($d=sqlsrv_fetch_array($ds,SQLSRV_FETCH_ASSOC)) $det[]=$d;
    $detailsMap[$o['OrderID']]=$det;
}

$totalSpent=0; $unpaid=0; $done=0;
foreach ($orders as $o) {
    if ($o['Status']==='Done') {
        $done++;
        // ใช้ Amount จาก Payments (ราคาหลังลด Member) แทน TotalPrice
        $totalSpent += $o['Amount'] ?? $o['TotalPrice'] ?? 0;
    }
    if ($o['PaymentStatus']!=='complete') $unpaid++;
}

function fmtDate($d) { if($d instanceof DateTime) return $d->format('d/m/Y'); return is_string($d)?$d:'—'; }
function fmtTime($t) { return match($t){'morning'=>'เช้า','afternoon'=>'บ่าย','evening'=>'เย็น',default=>$t??'—'}; }
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kleen — ประวัติ</title>
<link rel="stylesheet" href="customer-theme.css">
</head>
<body>
<nav class="c-nav">
  <a href="order.php" class="c-nav-brand">
    <span class="c-nav-name">Kleen</span>
  </a>
  <div class="c-nav-links">
    <a href="order.php" class="c-nav-link">จองบริการ</a>
    <a href="track.php" class="c-nav-link">ติดตามออเดอร์</a>
    <a href="history.php" class="c-nav-link active">ประวัติ</a>
    <a href="profile.php" class="c-nav-link">โปรไฟล์</a>
  </div>
  <div class="c-nav-user">
    <div class="c-avatar"><?= mb_substr($_SESSION['user_name'],0,1) ?></div>
    <span><?= htmlspecialchars($_SESSION['user_name']) ?></span>
    <a href="logout.php" class="c-nav-logout">ออกจากระบบ</a>
  </div>
</nav>

<div class="c-container">
  <div class="c-page-header">
    <div class="c-page-tag">Order History</div>
    <div class="c-page-title">ประวัติการสั่งซัก</div>
  </div>

  <!-- Filter tabs -->
  <div class="c-tabs">
    <button class="c-tab active" onclick="filterOrders('all',this)">ทั้งหมด</button>
    <button class="c-tab" onclick="filterOrders('active',this)">กำลังดำเนินการ</button>
    <button class="c-tab" onclick="filterOrders('done',this)">เสร็จสิ้น</button>
    <button class="c-tab" onclick="filterOrders('unpaid',this)">ค้างชำระ</button>
  </div>

  <?php if (empty($orders)): ?>
    <div class="c-empty">
      <div class="c-empty-icon">📭</div>
      <div class="c-empty-title">ยังไม่มีประวัติ</div>
      <div class="c-empty-sub">เมื่อจองบริการแล้ว ประวัติจะแสดงที่นี่</div>
    </div>
  <?php else: ?>
    <div id="order-list">
      <?php foreach ($orders as $i => $o):
        $isPaid   = $o['PaymentStatus']==='complete';
        $isActive = !in_array($o['Status'],['Done']);
        $sTH = match($o['Status']) { 'In Progress'=>'กำลังดำเนินการ','Picking Up'=>'รอรับผ้า','Done'=>'เสร็จสิ้น',default=>'รอดำเนิน' };
        $sBadge = match($o['Status']) { 'In Progress'=>'c-badge-blue','Picking Up'=>'c-badge-yellow','Done'=>'c-badge-green',default=>'c-badge-gray' };
        $svcNames = array_map(fn($d)=>$d['ServiceName'], $detailsMap[$o['OrderID']]??[]);
        $svcSum = implode(', ', array_slice($svcNames,0,2)).(count($svcNames)>2?'...':'');
      ?>
      <div class="c-order-row <?= $i===0?'open':'' ?>"
           data-status="<?= $isActive?'active':'done' ?>"
           data-pay="<?= $isPaid?'paid':'unpaid' ?>"
           id="hr-<?= $o['OrderID'] ?>">

        <div class="c-order-summary" onclick="document.getElementById('hr-<?= $o['OrderID'] ?>').classList.toggle('open')">
          <div class="c-order-left">
            <div class="c-order-icon"><?= $o['Status']==='Done'?'✅':'🧺' ?></div>
            <div>
              <div class="c-order-id">#<?= $o['OrderID'] ?></div>
              <div class="c-order-meta"><?= fmtDate($o['OrderDate']) ?><?= $svcSum?' · '.htmlspecialchars($svcSum):'' ?></div>
            </div>
          </div>
          <div class="c-order-right">
            <span class="c-order-price"><?= $o['TotalPrice']>0?number_format($o['TotalPrice'],0).' ฿':'— ฿' ?></span>
            <span class="c-badge <?= $sBadge ?>"><?= $sTH ?></span>
            <?php if ($isPaid): ?>
              <span class="c-badge c-badge-green">✓ ชำระแล้ว</span>
            <?php else: ?>
              <span class="c-badge c-badge-red">ค้างชำระ</span>
            <?php endif; ?>
            <span class="c-chevron">▼</span>
          </div>
        </div>

        <div class="c-order-detail">
          <div class="c-detail-inner">
            <div class="c-detail-grid">
              <div><div class="c-d-label">วันสั่ง</div><div class="c-d-val"><?= fmtDate($o['OrderDate']) ?></div></div>
              <div><div class="c-d-label">วันรับผ้า</div><div class="c-d-val"><?= fmtDate($o['PickupDate']) ?></div></div>
              <div><div class="c-d-label">ช่วงเวลา</div><div class="c-d-val"><?= fmtTime($o['PickupTime']) ?></div></div>
              <div><div class="c-d-label">วิธีชำระ</div><div class="c-d-val"><?= $o['PaymentMethod']??'—' ?></div></div>
              <div><div class="c-d-label">วันชำระ</div><div class="c-d-val"><?= fmtDate($o['PaymentDate']) ?></div></div>
              <div><div class="c-d-label">ยอดชำระ</div><div class="c-d-val"><?= $o['Amount']>0?number_format($o['Amount'],0).' ฿':'—' ?></div></div>
            </div>

            <?php if (!empty($detailsMap[$o['OrderID']])): ?>
              <div style="font-size:12px;font-weight:600;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px">รายการบริการ</div>
              <?php foreach ($detailsMap[$o['OrderID']] as $d): ?>
              <div class="c-svc-row">
                <div>
                  <div class="c-svc-name"><?= htmlspecialchars($d['ServiceName']) ?></div>
                  <div class="c-svc-sub"><?= $d['Unit']==='kg'?($d['Weight']??'—').' kg':($d['Qty']??'—').' ชิ้น/ชุด' ?></div>
                </div>
                <div class="c-svc-price"><?= number_format($d['Price'],0) ?> ฿</div>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>

            <div class="c-total-row">
              <span>ราคารวม</span>
              <span class="c-total-price"><?= $o['TotalPrice']>0?number_format($o['TotalPrice'],0).' ฿':'— ฿' ?></span>
            </div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<script>
function filterOrders(f, btn) {
  document.querySelectorAll('.c-tab').forEach(b=>b.classList.remove('active'));
  btn.classList.add('active');
  document.querySelectorAll('.c-order-row').forEach(row=>{
    if (f==='all') row.style.display='';
    else if (f==='active') row.style.display=row.dataset.status==='active'?'':'none';
    else if (f==='done')   row.style.display=row.dataset.status==='done'?'':'none';
    else if (f==='unpaid') row.style.display=row.dataset.pay==='unpaid'?'':'none';
  });
}
</script>
</body>
</html>
