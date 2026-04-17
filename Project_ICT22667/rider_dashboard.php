<?php
// ============================================================
// rider_dashboard.php — หน้าหลักไรเดอร์
// ============================================================
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'rider') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบด้วยบัญชีไรเดอร์");
    exit;
}

require_once 'config.php';

$riderID = $_SESSION['user_id'];

// ดึงงานของ Rider นี้ทั้งหมด พร้อมข้อมูลออเดอร์และลูกค้า
$sql = "
    SELECT
        d.DeliveryID, d.DeliveryType, d.DeliveryStatus, d.ScheduledTime, d.ActualTime,
        o.OrderID, o.Status AS OrderStatus, o.Address AS OrderAddress, o.Latitude, o.Longitude,
        c.CustomerName, c.CusPhone, c.Address AS CustomerAddress
    FROM Deliveries d
    JOIN Orders o    ON d.OrderID = o.OrderID
    JOIN Customers c ON o.CusID   = c.CusID
    WHERE d.RiderID = ?
    ORDER BY
        CASE d.DeliveryStatus WHEN 'Pending' THEN 0 WHEN 'Completed' THEN 1 ELSE 2 END,
        d.ScheduledTime ASC
";
$stmt       = sqlsrv_query($conn, $sql, array($riderID));
$deliveries = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $deliveries[] = $row;
}

// สรุปงาน
$pendingJobs   = array_filter($deliveries, fn($d) => $d['DeliveryStatus'] === 'Pending');
$completedJobs = array_filter($deliveries, fn($d) => $d['DeliveryStatus'] === 'Completed');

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
<title>KLEEN — ไรเดอร์</title>
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Sarabun:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
  :root {
    --bg:#0a0a0f; --surface:#12121a; --surface2:#1c1c28;
    --border:#2a2a3d; --accent:#6c63ff; --accent2:#00d4ff;
    --text:#e8e8f0; --muted:#6b6b80; --success:#00e5a0;
    --warning:#ffb547; --danger:#ff4d6d;
  }
  * { margin:0; padding:0; box-sizing:border-box; }
  body { background:var(--bg); color:var(--text); font-family:'Sarabun',sans-serif; min-height:100vh; }

  nav {
    background:rgba(18,18,26,0.95); border-bottom:1px solid var(--border);
    padding:0 24px; height:64px;
    display:flex; align-items:center; justify-content:space-between;
    position:sticky; top:0; z-index:100; backdrop-filter:blur(10px);
  }
  .nav-brand {
    font-family:'Bebas Neue',sans-serif; font-size:24px; letter-spacing:4px;
    background:linear-gradient(135deg,#fff 40%,var(--accent2));
    -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text;
  }
  .nav-role { font-size:11px; color:var(--warning); letter-spacing:2px; text-transform:uppercase; }
  .nav-user { display:flex; align-items:center; gap:10px; font-size:14px; color:var(--muted); }
  .avatar {
    width:32px; height:32px;
    background:linear-gradient(135deg,var(--warning),#e59500);
    border-radius:50%; display:grid; place-items:center;
    font-size:13px; color:#fff; font-weight:700;
  }
  .nav-logout {
    font-size:12px; color:var(--danger); text-decoration:none;
    border:1px solid rgba(255,77,109,0.3); padding:4px 10px; border-radius:6px;
  }

  .main { max-width:700px; margin:0 auto; padding:32px 20px; }

  .page-label { font-size:11px; letter-spacing:3px; text-transform:uppercase; color:var(--warning); margin-bottom:4px; }
  .page-title { font-family:'Bebas Neue',sans-serif; font-size:32px; letter-spacing:2px; margin-bottom:20px; }

  /* Stats */
  .stats { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:24px; }
  .stat-card {
    background:var(--surface); border:1px solid var(--border);
    border-radius:12px; padding:16px 20px; position:relative; overflow:hidden;
  }
  .stat-card::before { content:''; position:absolute; top:0; left:0; right:0; height:2px; }
  .stat-card.orange::before { background:linear-gradient(90deg,var(--warning),#e59500); }
  .stat-card.green::before  { background:linear-gradient(90deg,var(--success),#00b37a); }
  .stat-icon  { font-size:20px; margin-bottom:8px; }
  .stat-val   { font-family:'Bebas Neue',sans-serif; font-size:32px; line-height:1; }
  .stat-label { font-size:12px; color:var(--muted); margin-top:4px; }

  /* Alert */
  .alert { padding:10px 14px; border-radius:8px; font-size:13px; margin-bottom:16px; }
  .alert-success { background:rgba(0,229,160,0.08); border:1px solid rgba(0,229,160,0.3); color:var(--success); }
  .alert-error   { background:rgba(255,77,109,0.08); border:1px solid rgba(255,77,109,0.3); color:var(--danger); }

  /* Section */
  .section-title {
    font-size:13px; font-weight:600; color:var(--muted);
    text-transform:uppercase; letter-spacing:1px;
    margin-bottom:12px; margin-top:24px;
  }

  /* Job card */
  .job-card {
    background:var(--surface); border:1px solid var(--border);
    border-radius:14px; margin-bottom:12px; overflow:hidden;
  }
  .job-card.pickup-card  { border-left:3px solid var(--warning); }
  .job-card.dropoff-card { border-left:3px solid var(--accent2); }
  .job-card.done-card    { border-left:3px solid var(--border); opacity:0.7; }

  .job-header {
    display:flex; justify-content:space-between; align-items:center;
    padding:14px 16px; border-bottom:1px solid var(--border);
  }
  .job-type-badge {
    display:inline-flex; align-items:center; gap:6px;
    font-size:12px; font-weight:600; padding:4px 10px; border-radius:6px;
  }
  .type-pickup  { background:rgba(255,181,71,0.12);  color:var(--warning); border:1px solid rgba(255,181,71,0.3); }
  .type-dropoff { background:rgba(0,212,255,0.08);   color:var(--accent2); border:1px solid rgba(0,212,255,0.2); }
  .type-done    { background:rgba(0,229,160,0.08);   color:var(--success); border:1px solid rgba(0,229,160,0.2); }

  .job-order { font-size:13px; color:var(--muted); }

  .job-body { padding:14px 16px; }

  .info-row { display:flex; gap:8px; align-items:flex-start; margin-bottom:10px; font-size:13px; }
  .info-icon { opacity:0.5; flex-shrink:0; margin-top:1px; }
  .info-text { flex:1; }
  .info-label { font-size:11px; color:var(--muted); text-transform:uppercase; letter-spacing:0.5px; margin-bottom:2px; }

  .job-date { font-size:12px; color:var(--muted); }

  /* Confirm button */
  .btn-confirm {
    width:100%; padding:11px;
    background:linear-gradient(135deg,var(--warning),#e59500);
    border:none; border-radius:8px; color:#000;
    font-family:'Sarabun',sans-serif; font-size:14px; font-weight:700;
    cursor:pointer; margin-top:12px; transition:all 0.3s;
  }
  .btn-confirm.dropoff {
    background:linear-gradient(135deg,var(--accent),#8b85ff); color:#fff;
  }
  .btn-confirm:hover { transform:translateY(-1px); box-shadow:0 4px 15px rgba(0,0,0,0.3); }

  .done-label { text-align:center; color:var(--success); font-size:13px; padding:8px 0 0; }

  /* Empty */
  .empty-state {
    text-align:center; padding:40px 20px;
    background:var(--surface); border:1px solid var(--border); border-radius:14px;
  }
  .empty-icon  { font-size:40px; margin-bottom:12px; }
  .empty-title { font-size:16px; font-weight:600; margin-bottom:6px; }
  .empty-sub   { font-size:13px; color:var(--muted); }

  /* Mini map in job cards */
  .job-map-wrap { margin:10px 0 4px; }
  .job-map {
    width:100%; height:180px; border-radius:10px; overflow:hidden;
    border:1px solid var(--border);
  }
  .btn-navigate {
    display:inline-flex; align-items:center; gap:6px;
    margin-top:8px; padding:8px 14px;
    background:linear-gradient(135deg,#1a73e8,#1557b0);
    color:#fff; border-radius:8px; text-decoration:none;
    font-size:13px; font-weight:600; transition:all 0.2s;
  }
  .btn-navigate:hover { transform:translateY(-1px); box-shadow:0 4px 12px rgba(26,115,232,0.4); }

  /* Pagination */
  .page-btn {
    width:36px; height:36px; border:1px solid var(--border);
    border-radius:8px; background:var(--surface2);
    color:var(--muted); font-family:'Sarabun',sans-serif;
    font-size:13px; font-weight:600; cursor:pointer;
    display:grid; place-items:center; transition:all 0.15s;
  }
  .page-btn:hover { background:var(--surface); color:var(--text); border-color:var(--accent); }
  .page-btn.active { background:rgba(108,99,255,0.15); color:var(--accent2); border-color:var(--accent); }
  .page-btn:disabled { opacity:0.3; cursor:not-allowed; }
  .page-info { font-size:12px; color:var(--muted); padding:0 6px; }
</style>
</head>
<body>

<nav>
  <div>
    <div class="nav-brand">KLEEN</div>
    <div class="nav-role">🛵 Rider Panel</div>
  </div>
  <div class="nav-user">
    <div class="avatar"><?= mb_substr($_SESSION['user_name'],0,1) ?></div>
    <?= htmlspecialchars($_SESSION['user_name']) ?>
    <a href="logout.php" class="nav-logout">ออกจากระบบ</a>
  </div>
</nav>

<div class="main">
  <div class="page-label">Rider Dashboard</div>
  <div class="page-title">งานของฉัน</div>

  <?php if (!empty($_GET['success'])): ?>
    <div class="alert alert-success">✅ <?= htmlspecialchars($_GET['success']) ?></div>
  <?php endif; ?>
  <?php if (!empty($_GET['error'])): ?>
    <div class="alert alert-error">⚠️ <?= htmlspecialchars($_GET['error']) ?></div>
  <?php endif; ?>

  <!-- Stats -->
  <div class="stats">
    <div class="stat-card orange">
      <div class="stat-icon">📦</div>
      <div class="stat-val"><?= count($pendingJobs) ?></div>
      <div class="stat-label">งานที่รอดำเนินการ</div>
    </div>
    <div class="stat-card green">
      <div class="stat-icon">✅</div>
      <div class="stat-val"><?= count($completedJobs) ?></div>
      <div class="stat-label">งานที่เสร็จแล้ว</div>
    </div>
  </div>

  <!-- งานที่รอ -->
  <?php if (!empty($pendingJobs)): ?>
    <div class="section-title">📌 งานที่ต้องทำ</div>
    <?php foreach ($pendingJobs as $d):
      $isPickup = $d['DeliveryType'] === 'Pickup';
    ?>
    <div class="job-card <?= $isPickup ? 'pickup-card' : 'dropoff-card' ?>">
      <div class="job-header">
        <span class="job-type-badge <?= $isPickup ? 'type-pickup' : 'type-dropoff' ?>">
          <?= $isPickup ? '🛵 รับผ้า' : '🏠 ส่งผ้า' ?>
        </span>
        <span class="job-order">#<?= $d['OrderID'] ?></span>
      </div>
      <div class="job-body">
        <div class="info-row">
          <span class="info-icon">👤</span>
          <div class="info-text">
            <div class="info-label">ลูกค้า</div>
            <strong><?= htmlspecialchars($d['CustomerName']) ?></strong>
            · <?= $d['CusPhone'] ?>
          </div>
        </div>
        <div class="info-row">
          <span class="info-icon">📍</span>
          <div class="info-text">
            <div class="info-label">ที่อยู่</div>
            <?= htmlspecialchars($d['OrderAddress'] ?? $d['CustomerAddress'] ?? '—') ?>
          </div>
        </div>
        <?php if (!empty($d['Latitude']) && !empty($d['Longitude'])): ?>
        <div class="job-map-wrap">
          <div class="job-map" id="map-<?= $d['DeliveryID'] ?>"
               data-lat="<?= $d['Latitude'] ?>" data-lng="<?= $d['Longitude'] ?>"></div>
          <a class="btn-navigate"
             href="https://www.google.com/maps/dir/?api=1&destination=<?= $d['Latitude'] ?>,<?= $d['Longitude'] ?>"
             target="_blank">
            🧭 นำทาง Google Maps
          </a>
        </div>
        <?php endif; ?>
        <div class="job-date">
          📅 นัด <?= formatDate($d['ScheduledTime']) ?>
        </div>

        <!-- ปุ่มยืนยัน -->
        <form method="POST" action="process_confirm_delivery.php">
          <input type="hidden" name="delivery_id" value="<?= $d['DeliveryID'] ?>">
          <button type="submit" class="btn-confirm <?= $isPickup ? '' : 'dropoff' ?>">
            <?= $isPickup ? '✅ ยืนยันรับผ้าแล้ว' : '✅ ยืนยันส่งผ้าแล้ว' ?>
          </button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>

  <?php else: ?>
    <div class="empty-state">
      <div class="empty-icon">🎉</div>
      <div class="empty-title">ไม่มีงานที่รอ</div>
      <div class="empty-sub">ทุกงานเสร็จสิ้นแล้ว</div>
    </div>
  <?php endif; ?>

  <!-- งานที่เสร็จแล้ว + Pagination -->
  <?php if (!empty($completedJobs)):
    $completedArr = array_values($completedJobs);
    $perPage      = 6;
    $totalDone    = count($completedArr);
    $totalPages   = max(1, ceil($totalDone / $perPage));
  ?>
    <div class="section-title" style="display:flex;justify-content:space-between;align-items:center;">
      <span>✅ งานที่เสร็จแล้ว</span>
      <span style="font-size:11px;color:var(--muted);font-weight:400"><?= $totalDone ?> งาน</span>
    </div>

    <div id="done-list"></div>
    <div id="pagination" style="display:flex;justify-content:center;align-items:center;gap:6px;margin-top:16px;flex-wrap:wrap;"></div>

  <?php endif; ?>

</div>

<script>
// ============================================================
// Pagination งานเสร็จแล้ว
// ============================================================
<?php if (!empty($completedArr)): ?>
const doneJobs = <?= json_encode(array_map(fn($d) => [
  'deliveryID'   => $d['DeliveryID'],
  'orderID'      => $d['OrderID'],
  'deliveryType' => $d['DeliveryType'],
  'customerName' => $d['CustomerName'],
  'cusPhone'     => $d['CusPhone'],
  'actualTime'   => ($d['ActualTime'] instanceof DateTime)
                      ? $d['ActualTime']->format('d/m/Y')
                      : (is_string($d['ActualTime']) ? $d['ActualTime'] : '—'),
], $completedArr), JSON_UNESCAPED_UNICODE) ?>;

const perPage    = 6;
const totalPages = Math.ceil(doneJobs.length / perPage);
let currentPage  = 1;

function renderDone(page) {
  currentPage = page;
  const start = (page - 1) * perPage;
  const items = doneJobs.slice(start, start + perPage);

  let html = '';
  items.forEach(d => {
    const isPickup = d.deliveryType === 'Pickup';
    html += `
    <div class="job-card done-card">
      <div class="job-header">
        <span class="job-type-badge type-done">
          ${isPickup ? '🛵 รับผ้า' : '🏠 ส่งผ้า'} · เสร็จแล้ว
        </span>
        <span class="job-order">#${d.orderID}</span>
      </div>
      <div class="job-body">
        <div class="info-row">
          <span class="info-icon">👤</span>
          <div>${d.customerName} · ${d.cusPhone}</div>
        </div>
        <div class="done-label">เสร็จสิ้นเมื่อ ${d.actualTime}</div>
      </div>
    </div>`;
  });
  document.getElementById('done-list').innerHTML = html;
  renderPagination();
}

function renderPagination() {
  const box = document.getElementById('pagination');
  if (totalPages <= 1) { box.innerHTML = ''; return; }

  let html = '';

  // ปุ่ม ก่อนหน้า
  html += `<button class="page-btn" onclick="renderDone(${currentPage-1})"
            ${currentPage===1?'disabled':''}>‹</button>`;

  // ปุ่มเลข
  for (let i = 1; i <= totalPages; i++) {
    html += `<button class="page-btn ${i===currentPage?'active':''}"
              onclick="renderDone(${i})">${i}</button>`;
  }

  // ปุ่ม ถัดไป
  html += `<button class="page-btn" onclick="renderDone(${currentPage+1})"
            ${currentPage===totalPages?'disabled':''}>›</button>`;

  // ข้อความ
  const start = (currentPage-1)*perPage + 1;
  const end   = Math.min(currentPage*perPage, doneJobs.length);
  html += `<span class="page-info">${start}–${end} จาก ${doneJobs.length}</span>`;

  box.innerHTML = html;
}

// แสดงหน้าแรกทันที
renderDone(1);
<?php endif; ?>
</script>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script>
document.addEventListener('DOMContentLoaded', function() {
  document.querySelectorAll('.job-map').forEach(el => {
    const lat = parseFloat(el.dataset.lat);
    const lng = parseFloat(el.dataset.lng);
    if (isNaN(lat) || isNaN(lng)) return;

    const miniMap = L.map(el, {
      center: [lat, lng],
      zoom: 16,
      zoomControl: true,
      scrollWheelZoom: false,
      attributionControl: false
    });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19
    }).addTo(miniMap);

    // Marker สีม่วง
    const icon = L.divIcon({
      className: '',
      html: '<div style="width:18px;height:18px;background:#6c63ff;border:3px solid #fff;border-radius:50%;box-shadow:0 2px 6px rgba(0,0,0,0.4)"></div>',
      iconSize: [18, 18],
      iconAnchor: [9, 9]
    });

    L.marker([lat, lng], { icon }).addTo(miniMap);
  });
});
</script>

</body>
</html>
