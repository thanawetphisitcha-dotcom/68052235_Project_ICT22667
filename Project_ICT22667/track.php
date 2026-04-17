<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'customer') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบก่อน"); exit;
}
require_once 'config.php';

$cusID = $_SESSION['user_id'];

$stmt = sqlsrv_query($conn,
    "SELECT o.OrderID, o.OrderDate, o.PickupDate, o.PickupTime, o.Status, o.TotalPrice,
            p.PaymentStatus, p.PaymentMethod,
            r.RiderName, d.DeliveryStatus, d.ScheduledTime
     FROM Orders o
     LEFT JOIN Payments p   ON o.OrderID = p.OrderID
     LEFT JOIN Deliveries d ON o.OrderID = d.OrderID AND d.DeliveryType = 'Pickup'
     LEFT JOIN Riders r     ON d.RiderID = r.RiderID
     WHERE o.CusID = ?
     ORDER BY o.OrderID DESC",
    array($cusID));
$orders = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $orders[] = $row;

$detailsMap = [];
foreach ($orders as $o) {
    $ds = sqlsrv_query($conn,
        "SELECT od.Qty, od.Weight, od.Price, s.ServiceName, s.Unit
         FROM OrderDetails od JOIN Services s ON od.ServiceID=s.ServiceID
         WHERE od.OrderID=?", array($o['OrderID']));
    $det = [];
    while ($d = sqlsrv_fetch_array($ds, SQLSRV_FETCH_ASSOC)) $det[] = $d;
    $detailsMap[$o['OrderID']] = $det;
}

function fmtDate($d) {
    if ($d instanceof DateTime) return $d->format('d/m/Y');
    return is_string($d) ? $d : '—';
}
function fmtTime($t) {
    return match($t) { 'morning'=>'เช้า (08-12)', 'afternoon'=>'บ่าย (12-17)', 'evening'=>'เย็น (17-20)', default=>$t??'—' };
}
function getStep($status, $deliveryStatus = null) {
    // step 0 = รับออเดอร์ (Pending)
    // step 1 = Rider มารับ (Pickup Completed)
    // step 2 = กำลังซัก (In Progress)
    // step 3 = พร้อมส่ง (Done แต่ยังไม่ Dropoff)
    // step 4 = ส่งแล้ว (Done + Dropoff Completed)
    return match(true) {
        $status === 'Done'        => 4,
        $status === 'In Progress' => 2,
        $status === 'Picking Up' && $deliveryStatus === 'Completed' => 1,
        $status === 'Picking Up'  => 1,
        default                   => 0,
    };
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kleen — ติดตามออเดอร์</title>
<link rel="stylesheet" href="customer-theme.css">
</head>
<body>
<nav class="c-nav">
  <a href="order.php" class="c-nav-brand">
    <span class="c-nav-name">Kleen</span>
  </a>
  <div class="c-nav-links">
    <a href="order.php" class="c-nav-link">จองบริการ</a>
    <a href="track.php" class="c-nav-link active">ติดตามออเดอร์</a>
    <a href="history.php" class="c-nav-link">ประวัติ</a>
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
    <div class="c-page-tag">Order Tracking</div>
    <div class="c-page-title">ติดตามออเดอร์</div>
  </div>

  <?php if (empty($orders)): ?>
    <div class="c-empty">
      <div class="c-empty-icon">🧺</div>
      <div class="c-empty-title">ยังไม่มีออเดอร์</div>
      <div class="c-empty-sub">เริ่มจองบริการซักรีดได้เลย</div>
      <a href="order.php" class="c-btn c-btn-primary">จองบริการ →</a>
    </div>
  <?php else: ?>
    <?php foreach ($orders as $i => $o):
      $step    = getStep($o['Status'], $o['DeliveryStatus']);
      $steps   = ['รับออเดอร์','Rider มารับ','กำลังซัก','พร้อมส่ง','ส่งแล้ว'];
      $sicons  = ['📋','🛵','🧺','📦','🏠'];
      $fillPct = $step === 0 ? 0 : round($step / (count($steps)-1) * 100);
      $sTH = match($o['Status']) {
        'In Progress'=>'กำลังดำเนินการ','Picking Up'=>'รอรับผ้า','Done'=>'เสร็จสิ้น',default=>'รอดำเนิน'
      };
      $sBadge = match($o['Status']) {
        'In Progress'=>'c-badge-blue','Picking Up'=>'c-badge-yellow','Done'=>'c-badge-green',default=>'c-badge-gray'
      };
    ?>
    <div class="c-order-row <?= $i===0?'open':'' ?>" id="tr-<?= $o['OrderID'] ?>">
      <div class="c-order-summary" onclick="document.getElementById('tr-<?= $o['OrderID'] ?>').classList.toggle('open')">
        <div class="c-order-left">
          <div class="c-order-icon"><?= $o['Status']==='Done'?'✅':'🧺' ?></div>
          <div>
            <div class="c-order-id">#<?= $o['OrderID'] ?></div>
            <div class="c-order-meta">สั่ง <?= fmtDate($o['OrderDate']) ?></div>
          </div>
        </div>
        <div class="c-order-right">
          <span class="c-badge <?= $sBadge ?>"><?= $sTH ?></span>
          <?php if ($o['PaymentStatus']==='complete'): ?>
            <span class="c-badge c-badge-green">✓ ชำระแล้ว</span>
          <?php else: ?>
            <span class="c-badge c-badge-red">ค้างชำระ</span>
          <?php endif; ?>
          <span class="c-order-price"><?= $o['TotalPrice']>0?number_format($o['TotalPrice'],0).' ฿':'— ฿' ?></span>
          <span class="c-chevron">▼</span>
        </div>
      </div>

      <div class="c-order-detail">
        <div class="c-detail-inner">

          <!-- Progress -->
          <div class="c-track">
            <div class="c-track-line"></div>
            <div class="c-track-fill" style="width:<?= $fillPct > 0 ? 'calc('.$fillPct.'% - 28px)' : '0' ?>"></div>
            <?php foreach ($steps as $si => $sl): ?>
            <div class="c-track-step <?= $si<$step?'done':($si===$step?'active':'') ?>">
              <div class="c-track-dot"><?= $si<$step?'✓':$sicons[$si] ?></div>
              <div class="c-track-label"><?= $sl ?></div>
            </div>
            <?php endforeach; ?>
          </div>

          <!-- Detail grid -->
          <div class="c-detail-grid">
            <div><div class="c-d-label">วันรับผ้า</div><div class="c-d-val"><?= fmtDate($o['PickupDate']) ?></div></div>
            <div><div class="c-d-label">ช่วงเวลา</div><div class="c-d-val"><?= fmtTime($o['PickupTime']) ?></div></div>
            <div>
              <div class="c-d-label">Rider</div>
              <div class="c-d-val"><?= $o['RiderName'] ? htmlspecialchars($o['RiderName']) : '<span style="color:var(--text-muted)">ยังไม่จัดสรร</span>' ?></div>
            </div>
            <div><div class="c-d-label">การชำระเงิน</div>
              <div class="c-d-val">
                <?php if ($o['PaymentStatus']==='complete'): ?>
                  <span class="c-badge c-badge-green">✓ ชำระแล้ว</span>
                <?php else: ?>
                  <span class="c-badge c-badge-red">ค้างชำระ</span>
                <?php endif; ?>
              </div>
            </div>
            <div><div class="c-d-label">วิธีชำระ</div><div class="c-d-val"><?= $o['PaymentMethod']??'—' ?></div></div>
            <div><div class="c-d-label">สถานะ</div><div class="c-d-val"><?= $sTH ?></div></div>
          </div>

          <!-- Services -->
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
  <?php endif; ?>
</div>
</body>
</html>