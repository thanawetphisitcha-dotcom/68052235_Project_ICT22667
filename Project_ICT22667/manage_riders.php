<?php
// ============================================================
// manage_riders.php — จัดการไรเดอร์ (พนักงาน)
// ============================================================
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'employee') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบด้วยบัญชีพนักงาน");
    exit;
}

require_once 'config.php';

// ดึง Riders — ใช้ vw_RiderWorkload (รวม TotalJobs, PendingJobs, CompletedJobs, CurrentWorkload แล้ว)
$sql = "SELECT RiderID, RiderName, PhoneNumber, VehiclePlate, WorkStatus,
               TotalJobs, PendingJobs, CompletedJobs AS DoneJobs, CurrentWorkload
        FROM vw_RiderWorkload
        ORDER BY WorkStatus, CurrentWorkload DESC";
$stmt   = sqlsrv_query($conn, $sql);
$riders = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $riders[] = $row;
}

// ดึง Deliveries ล่าสุดของแต่ละ Rider
$recentMap = [];
foreach ($riders as $r) {
    $dStmt = sqlsrv_query($conn,
        "SELECT TOP 3 d.DeliveryID, d.DeliveryType, d.DeliveryStatus, d.ScheduledTime,
                o.OrderID, c.CustomerName
         FROM Deliveries d
         JOIN Orders o    ON d.OrderID = o.OrderID
         JOIN Customers c ON o.CusID   = c.CusID
         WHERE d.RiderID = ?
         ORDER BY d.ScheduledTime DESC",
        array($r['RiderID'])
    );
    $recent = [];
    while ($d = sqlsrv_fetch_array($dStmt, SQLSRV_FETCH_ASSOC)) {
        $recent[] = $d;
    }
    $recentMap[$r['RiderID']] = $recent;
}

function formatDate($d) {
    if ($d instanceof DateTime) return $d->format('d/m/Y');
    return is_string($d) ? $d : '—';
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TAEXERO — ไรเดอร์</title>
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

  .rider-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(320px,1fr)); gap:14px; }

  .rider-card { background:var(--surface); border:1px solid var(--border); border-radius:14px; overflow:hidden; transition:border-color 0.2s; }
  .rider-card.available { border-top:3px solid var(--success); }
  .rider-card.busy      { border-top:3px solid var(--warning); }
  .rider-card:hover     { border-color:rgba(108,99,255,0.3); }

  .rider-head { display:flex; align-items:center; gap:12px; padding:16px; border-bottom:1px solid var(--border); }
  .r-avatar { width:44px; height:44px; border-radius:50%; display:grid; place-items:center; font-size:16px; font-weight:700; color:#fff; flex-shrink:0; }
  .r-available { background:linear-gradient(135deg,var(--success),#00b37a); }
  .r-busy      { background:linear-gradient(135deg,var(--warning),#e59500); }
  .r-name  { font-size:15px; font-weight:600; }
  .r-id    { font-size:11px; color:var(--muted); }

  .status-dot { display:inline-flex; align-items:center; gap:4px; font-size:12px; font-weight:600; padding:3px 10px; border-radius:20px; }
  .dot-avail { background:rgba(0,229,160,0.1); color:var(--success); border:1px solid rgba(0,229,160,0.25); }
  .dot-busy  { background:rgba(255,181,71,0.1); color:var(--warning); border:1px solid rgba(255,181,71,0.25); }

  .rider-info { padding:12px 16px; border-bottom:1px solid var(--border); }
  .r-info-row { font-size:12px; color:var(--muted); margin-bottom:4px; }
  .r-info-row span { color:var(--text); }

  .rider-stats { display:grid; grid-template-columns:repeat(3,1fr); padding:12px 16px; border-bottom:1px solid var(--border); }
  .r-stat-val   { font-family:'Bebas Neue',sans-serif; font-size:22px; color:var(--accent2); }
  .r-stat-label { font-size:11px; color:var(--muted); }

  .recent-jobs { padding:12px 16px; }
  .recent-title { font-size:11px; color:var(--muted); text-transform:uppercase; letter-spacing:0.5px; margin-bottom:8px; }
  .job-mini { display:flex; justify-content:space-between; align-items:center; padding:5px 0; border-bottom:1px solid rgba(42,42,61,0.3); font-size:12px; }
  .job-mini:last-child { border-bottom:none; }
  .job-mini-left { color:var(--muted); }
  .job-mini-right { font-size:11px; }
  .s-pending   { color:var(--warning); }
  .s-completed { color:var(--success); }

  /* Workload bar */
  .workload-wrap { padding:0 16px 14px; }
  .workload-label { display:flex; justify-content:space-between; font-size:11px; color:var(--muted); margin-bottom:4px; }
  .workload-bar { height:4px; background:var(--border); border-radius:2px; overflow:hidden; }
  .workload-fill { height:100%; border-radius:2px; background:linear-gradient(90deg,var(--accent),var(--accent2)); transition:width 0.5s; }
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
  <a href="manage_customers.php" class="sidebar-link">👥 ลูกค้า</a>
  <a href="manage_riders.php" class="sidebar-link active">🛵 ไรเดอร์</a>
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
  <div class="page-title">ไรเดอร์ทั้งหมด</div>

  <?php if (!empty($_GET['success'])): ?>
    <div class="alert alert-success">✅ <?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>

  <div class="rider-grid">
    <?php foreach ($riders as $r):
      $isAvail  = $r['WorkStatus'] === 'Available';
      $maxJobs  = max(1, $r['TotalJobs']);
      $pct      = min(100, round($r['PendingJobs'] / $maxJobs * 100));
    ?>
    <div class="rider-card <?= $isAvail?'available':'busy' ?>">

      <div class="rider-head">
        <div class="r-avatar <?= $isAvail?'r-available':'r-busy' ?>"><?= mb_substr($r['RiderName'],0,1) ?></div>
        <div style="flex:1">
          <div class="r-name"><?= htmlspecialchars($r['RiderName']) ?></div>
          <div class="r-id"><?= $r['RiderID'] ?></div>
        </div>
        <span class="status-dot <?= $isAvail?'dot-avail':'dot-busy' ?>">
          ● <?= $isAvail?'Available':'Busy' ?>
        </span>
      </div>

      <div class="rider-info">
        <div class="r-info-row">📱 <span><?= $r['PhoneNumber']??'—' ?></span></div>
        <div class="r-info-row">🏍️ <span><?= $r['VehiclePlate']??'—' ?></span></div>
      </div>

      <div class="rider-stats">
        <div>
          <div class="r-stat-val"><?= $r['TotalJobs'] ?></div>
          <div class="r-stat-label">งานทั้งหมด</div>
        </div>
        <div>
          <div class="r-stat-val" style="color:var(--warning)"><?= $r['PendingJobs'] ?></div>
          <div class="r-stat-label">รอดำเนิน</div>
        </div>
        <div>
          <div class="r-stat-val" style="color:var(--success)"><?= $r['DoneJobs'] ?></div>
          <div class="r-stat-label">เสร็จแล้ว</div>
        </div>
      </div>

      <!-- Workload bar -->
      <div class="workload-wrap">
        <div class="workload-label">
          <span>Workload</span>
          <span><?= $r['PendingJobs'] ?> งานรอ</span>
        </div>
        <div class="workload-bar">
          <div class="workload-fill" style="width:<?= $pct ?>%"></div>
        </div>
      </div>

      <!-- งานล่าสุด -->
      <?php if (!empty($recentMap[$r['RiderID']])): ?>
      <div class="recent-jobs">
        <div class="recent-title">งานล่าสุด</div>
        <?php foreach ($recentMap[$r['RiderID']] as $d): ?>
        <div class="job-mini">
          <div class="job-mini-left">
            <?= $d['DeliveryType']==='Pickup'?'🛵':'🏠' ?>
            #<?= $d['OrderID'] ?> · <?= htmlspecialchars($d['CustomerName']) ?>
          </div>
          <div class="job-mini-right <?= $d['DeliveryStatus']==='Completed'?'s-completed':'s-pending' ?>">
            <?= $d['DeliveryStatus']==='Completed'?'✓ เสร็จ':'รอดำเนิน' ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

    </div>
    <?php endforeach; ?>
  </div>
</div>

</body>
</html>
