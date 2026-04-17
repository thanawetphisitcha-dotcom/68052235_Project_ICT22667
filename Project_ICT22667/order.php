<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'customer') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบก่อน"); exit;
}
require_once 'config.php';

$cusID = $_SESSION['user_id'];

// ดึง MemberType ของลูกค้า
$cusRow      = sqlsrv_fetch_array(
    sqlsrv_query($conn, "SELECT MemberType FROM Customers WHERE CusID = ?", array($cusID)),
    SQLSRV_FETCH_ASSOC
);
$isMember    = ($cusRow['MemberType'] ?? 'Normal') === 'Member';
$discountPct = $isMember ? 10 : 0;

$stmt = sqlsrv_query($conn,
    "SELECT s.ServiceID, s.ServiceName, s.ServiceNameTH, s.PricePerUnit, s.Unit, s.ReturnDays,
            s.ServiceTypeID, st.ServiceTypeName
     FROM Services s JOIN ServiceTypes st ON s.ServiceTypeID = st.ServiceTypeID
     ORDER BY s.ServiceTypeID, s.ServiceID");
$services = [];
$grouped  = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $services[] = $row;
    $grouped[$row['ServiceTypeID']][] = $row;
}

// Map ServiceTypeID → label & icon class
$typeInfo = [
    'svt01' => ['label'=>'ซักรีดตามน้ำหนัก', 'icon'=>'weight',  'desc'=>'คิดราคาตามน้ำหนัก (กก.)'],
    'svt02' => ['label'=>'ซักผ้าทีละชิ้น',   'icon'=>'hanger',  'desc'=>'คิดราคาต่อชิ้น'],
    'svt03' => ['label'=>'ซักผ้านวม',        'icon'=>'bedding', 'desc'=>'ผ้านวม ผ้าปู หมอน ปลอก'],
];

// Map ServiceName → SVG icon id
$svcIcons = [
    'Wash & Fold'       => 'ico-washfold',
    'Wash & Iron'       => 'ico-iron',
    'Wash & Iron & Hanger' => 'ico-hanger',
    'Under Garments'    => 'ico-undergarment',
    'Socks'             => 'ico-socks',
    'Shirt'             => 'ico-shirt',
    'Polo-Tee'          => 'ico-polo',
    'Dress'             => 'ico-dress',
    'Trousers'          => 'ico-trousers',
    'Jeans'             => 'ico-jeans',
    'Blouse'            => 'ico-blouse',
    'Short'             => 'ico-short',
    'Skirt'             => 'ico-skirt',
    'Jacket'            => 'ico-jacket',
    'Duvet 3.5ft (Single)'      => 'ico-duvet',
    'Duvet 5.0ft (Queen)'       => 'ico-duvet',
    'Duvet 6.0ft (King)'        => 'ico-duvet',
    'Duvet Cover 3.5ft (Single)'=> 'ico-duvetcover',
    'Duvet Cover 5.0ft (Queen)' => 'ico-duvetcover',
    'Duvet Cover 6.0ft (King)'  => 'ico-duvetcover',
    'Bed Sheet 3.5ft (Single)'  => 'ico-bedsheet',
    'Bed Sheet 5.0ft (Queen)'   => 'ico-bedsheet',
    'Bed Sheet 6.0ft (King)'    => 'ico-bedsheet',
    'Comforter 3.5ft (Single)'  => 'ico-comforter',
    'Comforter 5.0ft (Queen)'   => 'ico-comforter',
    'Comforter 6.0ft (King)'    => 'ico-comforter',
    'Pillow Case'  => 'ico-pillowcase',
    'Bolster Case' => 'ico-pillowcase',
    'Pillow'       => 'ico-pillow',
    'Bolster'      => 'ico-pillow',
];
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kleen — จองบริการ</title>
<link rel="stylesheet" href="customer-theme.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
/* ===== Layout ===== */
.layout { max-width:1100px; margin:0 auto; padding:28px 20px; display:grid; grid-template-columns:1fr 320px; gap:20px; align-items:start; }
@media(max-width:820px){ .layout{grid-template-columns:1fr;} }

.form-section { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius-lg); padding:18px 20px; margin-bottom:12px; box-shadow:var(--shadow-sm); }
.form-section-title { font-size:14px; font-weight:600; color:var(--text); margin-bottom:14px; display:flex; align-items:center; gap:8px; }
.step-num { width:22px; height:22px; background:var(--primary); color:#fff; border-radius:50%; display:grid; place-items:center; font-size:11px; font-weight:700; flex-shrink:0; }

/* ===== Category Tabs ===== */
.cat-tabs { display:flex; gap:8px; margin-bottom:16px; flex-wrap:wrap; }
.cat-tab { display:flex; align-items:center; gap:7px; padding:9px 16px; border-radius:10px; border:1.5px solid var(--border);
  background:var(--surface); cursor:pointer; transition:all .2s; font-size:13px; font-weight:500; color:var(--text-muted); user-select:none; }
.cat-tab:hover { border-color:var(--primary); color:var(--primary); }
.cat-tab.active { border-color:var(--primary); background:rgba(59,130,246,.07); color:var(--primary); font-weight:600; }
.cat-tab .cat-icon { width:20px; height:20px; opacity:.6; }
.cat-tab.active .cat-icon { opacity:1; }
.cat-tab .cat-count { background:var(--border); color:var(--text-muted); font-size:10px; font-weight:700;
  padding:1px 7px; border-radius:99px; margin-left:2px; }
.cat-tab.active .cat-count { background:var(--primary); color:#fff; }

.cat-desc { font-size:12px; color:var(--text-muted); margin-bottom:14px; padding-left:2px; }

/* ===== Service Grid — compact ===== */
.cat-panel { display:none; }
.cat-panel.active { display:block; }

.svc-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(200px, 1fr)); gap:10px; }

.svc-card { position:relative; border:1.5px solid var(--border); border-radius:12px; padding:14px 14px 12px;
  cursor:pointer; transition:all .18s; background:var(--surface); }
.svc-card:hover { border-color:#93b4f5; box-shadow:0 2px 8px rgba(59,130,246,.08); }
.svc-card.selected { border-color:var(--primary); background:rgba(59,130,246,.04); box-shadow:0 0 0 3px rgba(59,130,246,.12); }

.svc-card .svc-check { position:absolute; top:10px; right:10px; width:18px; height:18px; border-radius:50%;
  border:2px solid var(--border); display:grid; place-items:center; transition:all .15s; }
.svc-card.selected .svc-check { background:var(--primary); border-color:var(--primary); }
.svc-card.selected .svc-check::after { content:''; width:6px; height:6px; background:#fff; border-radius:50%; }

.svc-card .svc-icon { width:32px; height:32px; margin-bottom:8px; color:var(--primary); }
.svc-card.selected .svc-icon { color:var(--primary); }
.svc-card .svc-name-th { font-size:13.5px; font-weight:600; color:var(--text); line-height:1.3; }
.svc-card .svc-name-en { font-size:10.5px; color:var(--text-muted); margin-top:1px; }
.svc-card .svc-price { font-size:13px; font-weight:700; color:var(--primary); margin-top:6px; }
.svc-card .svc-price .svc-unit { font-weight:400; font-size:11px; color:var(--text-muted); }

/* qty row */
.svc-qty { display:flex; align-items:center; gap:6px; margin-top:8px; padding-top:8px; border-top:1px solid var(--border); }
.svc-qty label { font-size:11px; color:var(--text-muted); white-space:nowrap; }
.svc-qty input { width:64px; padding:5px 8px; border:1px solid var(--border); border-radius:7px; font-size:13px;
  text-align:center; background:var(--bg); outline:none; transition:border .15s; }
.svc-qty input:focus { border-color:var(--primary); }

/* ===== Return days badge ===== */
.svc-return { font-size:10px; color:var(--text-muted); margin-top:4px; }
.svc-return span { background:rgba(59,130,246,.08); color:var(--primary); padding:1px 6px; border-radius:4px; font-weight:500; }
</style>
</head>
<body>

<!-- ===== SVG Icon Sprites (hidden) ===== -->
<svg xmlns="http://www.w3.org/2000/svg" style="display:none">
  <!-- Weight / Wash & Fold -->
  <symbol id="ico-washfold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <rect x="2" y="3" width="20" height="18" rx="3"/><circle cx="12" cy="13" r="5"/><circle cx="12" cy="13" r="2"/>
    <line x1="6" y1="7" x2="6" y2="7.01"/><line x1="10" y1="7" x2="18" y2="7"/>
  </symbol>
  <!-- Iron -->
  <symbol id="ico-iron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M4 18h16l-4-8H4l0 8z"/><path d="M8 10V4h4l2 6"/><line x1="6" y1="14" x2="18" y2="14"/>
  </symbol>
  <!-- Hanger -->
  <symbol id="ico-hanger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M12 2a2 2 0 0 1 2 2c0 1.1-.9 2-2 2"/><path d="M12 6l9 8H3l9-8z"/><line x1="3" y1="14" x2="3" y2="18"/><line x1="21" y1="14" x2="21" y2="18"/><line x1="3" y1="18" x2="21" y2="18"/>
  </symbol>
  <!-- Under Garments -->
  <symbol id="ico-undergarment" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M6 4h12v4c0 2-2 4-6 4s-6-2-6-4V4z"/><path d="M6 8l-2 8h4l2-4 2 4h4l2-4 2 4h4l-2-8"/>
  </symbol>
  <!-- Socks -->
  <symbol id="ico-socks" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M8 2v8l-4 4a3 3 0 0 0 0 4h0a3 3 0 0 0 4 0l6-6V2"/><line x1="8" y1="6" x2="14" y2="6"/>
  </symbol>
  <!-- Shirt -->
  <symbol id="ico-shirt" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M14.5 2L18 6l3-1-1 5h-3v10H7V10H4L3 5l3 1 3.5-4"/><path d="M9.5 2a2.5 2.5 0 0 0 5 0"/>
  </symbol>
  <!-- Polo -->
  <symbol id="ico-polo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M14.5 2L18 6l3-1-1 5h-3v10H7V10H4L3 5l3 1 3.5-4"/><path d="M9.5 2a2.5 2.5 0 0 0 5 0"/><line x1="12" y1="2" x2="12" y2="7"/>
  </symbol>
  <!-- Dress -->
  <symbol id="ico-dress" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M9 2h6l-1 6 4 12H6l4-12-1-6z"/><path d="M9 2a3 3 0 0 0 6 0"/>
  </symbol>
  <!-- Trousers -->
  <symbol id="ico-trousers" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M6 2h12v7l-2 13h-3l-1-10-1 10H8L6 9V2z"/><line x1="6" y1="6" x2="18" y2="6"/>
  </symbol>
  <!-- Jeans -->
  <symbol id="ico-jeans" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M6 2h12v7l-2 13h-3l-1-10-1 10H8L6 9V2z"/><line x1="6" y1="6" x2="18" y2="6"/>
    <path d="M10 2v4" /><path d="M14 2v4"/>
  </symbol>
  <!-- Blouse -->
  <symbol id="ico-blouse" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M14.5 2L18 5l2 0-1 5h-2v10H7V10H5L4 5l2 0 3.5-3"/><path d="M9.5 2a2.5 2.5 0 0 0 5 0"/>
    <path d="M10 10c1 2 3 2 4 0"/>
  </symbol>
  <!-- Short -->
  <symbol id="ico-short" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M5 4h14v4l-2 8h-3l-2-5-2 5H7L5 8V4z"/><line x1="5" y1="7" x2="19" y2="7"/>
  </symbol>
  <!-- Skirt -->
  <symbol id="ico-skirt" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M8 4h8l2 16H6L8 4z"/><line x1="8" y1="4" x2="16" y2="4"/><line x1="12" y1="4" x2="12" y2="10"/>
  </symbol>
  <!-- Jacket -->
  <symbol id="ico-jacket" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M14.5 2L19 6l2-1-1 5h-3v10H7V10H4L3 5l2 1L9.5 2"/><path d="M9.5 2a2.5 2.5 0 0 0 5 0"/>
    <line x1="12" y1="6" x2="12" y2="20"/><rect x="10" y="13" width="4" height="3" rx="0.5"/>
  </symbol>
  <!-- Duvet -->
  <symbol id="ico-duvet" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <rect x="2" y="6" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M8 10v10"/><path d="M16 10v10"/>
  </symbol>
  <!-- Duvet Cover -->
  <symbol id="ico-duvetcover" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <rect x="2" y="6" width="20" height="14" rx="2"/><path d="M2 10h20"/><circle cx="12" cy="16" r="2"/>
  </symbol>
  <!-- Bed Sheet -->
  <symbol id="ico-bedsheet" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <rect x="2" y="4" width="20" height="16" rx="2"/><path d="M2 8c4 2 8-2 12 0s6 2 8 0"/><path d="M2 14c4 2 8-2 12 0s6 2 8 0"/>
  </symbol>
  <!-- Comforter -->
  <symbol id="ico-comforter" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <rect x="2" y="5" width="20" height="14" rx="3"/><path d="M2 9h20"/><path d="M6 9v10"/><path d="M12 9v10"/><path d="M18 9v10"/>
  </symbol>
  <!-- Pillow Case -->
  <symbol id="ico-pillowcase" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <rect x="3" y="7" width="18" height="10" rx="4"/><line x1="7" y1="7" x2="7" y2="17"/>
  </symbol>
  <!-- Pillow -->
  <symbol id="ico-pillow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <rect x="3" y="7" width="18" height="10" rx="5"/><path d="M7 9c2 2 8 2 10 0"/><path d="M7 15c2-2 8-2 10 0"/>
  </symbol>
  <!-- Tab icons -->
  <symbol id="tab-weight" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <rect x="2" y="3" width="20" height="18" rx="3"/><circle cx="12" cy="13" r="5"/><circle cx="12" cy="13" r="2"/>
    <line x1="6" y1="7" x2="6" y2="7.01"/><line x1="10" y1="7" x2="18" y2="7"/>
  </symbol>
  <symbol id="tab-hanger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path d="M14.5 2L18 5l2 0-1 5h-2v10H7V10H5L4 5l2 0 3.5-3"/><path d="M9.5 2a2.5 2.5 0 0 0 5 0"/>
  </symbol>
  <symbol id="tab-bedding" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <rect x="2" y="6" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M8 10v10"/><path d="M16 10v10"/>
  </symbol>
</svg>

<nav class="c-nav">
  <a href="order.php" class="c-nav-brand"><span class="c-nav-name">Kleen</span></a>
  <div class="c-nav-links">
    <a href="order.php" class="c-nav-link active">จองบริการ</a>
    <a href="track.php" class="c-nav-link">ติดตามออเดอร์</a>
    <a href="history.php" class="c-nav-link">ประวัติ</a>
    <a href="profile.php" class="c-nav-link">โปรไฟล์</a>
  </div>
  <div class="c-nav-user">
    <?php if ($isMember): ?>
      <span style="display:inline-flex;align-items:center;gap:4px;background:#fef3c7;color:#92400e;border:1px solid #fcd34d;border-radius:20px;padding:3px 10px;font-size:11px;font-weight:700;">⭐ Member</span>
    <?php endif; ?>
    <div class="c-avatar"><?= mb_substr($_SESSION['user_name'],0,1) ?></div>
    <span><?= htmlspecialchars($_SESSION['user_name']) ?></span>
    <a href="logout.php" class="c-nav-logout">ออกจากระบบ</a>
  </div>
</nav>

<div class="layout">
  <div>
    <div class="c-page-header">
      <div class="c-page-tag">New Order</div>
      <div class="c-page-title">จองบริการซักรีด</div>
    </div>

    <?php if (!empty($_GET['error'])): ?>
      <div class="c-alert c-alert-error">⚠️ <?= htmlspecialchars($_GET['error']) ?></div>
    <?php endif; ?>
    <?php if (!empty($_GET['success'])): ?>
      <div class="c-alert c-alert-success">✅ <?= htmlspecialchars($_GET['success']) ?></div>
    <?php endif; ?>

    <form action="process_order.php" method="POST" id="orderForm">
      <input type="hidden" name="cus_id"      value="<?= $_SESSION['user_id'] ?>">
      <input type="hidden" name="member_type" value="<?= $isMember ? 'Member' : 'Normal' ?>">

      <div class="form-section">
        <div class="form-section-title"><span class="step-num">0</span> เลือกบริการที่ต้องการ</div>

        <!-- Category Tabs -->
        <div class="cat-tabs">
          <?php $first=true; foreach ($grouped as $tid => $items):
            $info = $typeInfo[$tid] ?? ['label'=>$tid,'icon'=>'weight','desc'=>''];
          ?>
          <div class="cat-tab <?= $first?'active':'' ?>" onclick="switchTab('<?= $tid ?>', this)">
            <svg class="cat-icon"><use href="#tab-<?= $info['icon'] ?>"/></svg>
            <?= $info['label'] ?>
          </div>
          <?php $first=false; endforeach; ?>
        </div>

        <!-- Category Panels -->
        <?php $first=true; foreach ($grouped as $tid => $items):
          $info = $typeInfo[$tid] ?? ['label'=>$tid,'icon'=>'weight','desc'=>''];
        ?>
        <div class="cat-panel <?= $first?'active':'' ?>" id="panel-<?= $tid ?>">
          <div class="cat-desc"><?= $info['desc'] ?></div>
          <div class="svc-grid">
            <?php foreach ($items as $sv):
              $nameTH = !empty($sv['ServiceNameTH']) ? $sv['ServiceNameTH'] : $sv['ServiceName'];
              $nameEN = $sv['ServiceName'];
              $icoId  = $svcIcons[$nameEN] ?? 'ico-washfold';
            ?>
            <div class="svc-card"
                 data-id="<?= $sv['ServiceID'] ?>"
                 data-name="<?= htmlspecialchars($nameTH) ?>"
                 data-price="<?= $sv['PricePerUnit'] ?>"
                 data-unit="<?= $sv['Unit'] ?>"
                 data-return="<?= $sv['ReturnDays'] ?>"
                 onclick="toggleService(this)">

              <div class="svc-check"></div>
              <svg class="svc-icon"><use href="#<?= $icoId ?>"/></svg>
              <div class="svc-name-th"><?= htmlspecialchars($nameTH) ?></div>
              <div class="svc-name-en"><?= htmlspecialchars($nameEN) ?></div>
              <div class="svc-price"><?= number_format($sv['PricePerUnit'],0) ?> <span class="svc-unit">฿/<?= $sv['Unit'] ?></span></div>
              <div class="svc-return"><span><?= $sv['ReturnDays'] > 0 ? $sv['ReturnDays'].' วัน' : 'วันเดียวกัน' ?></span></div>

              <div class="svc-qty" onclick="event.stopPropagation()">
                <?php if ($sv['Unit']==='kg'): ?>
                  <label>น้ำหนัก (kg)</label>
                  <input type="number" name="weight_<?= $sv['ServiceID'] ?>" id="input_<?= $sv['ServiceID'] ?>"
                         placeholder="0.0" step="0.1" min="0.1" oninput="updateSummary()">
                <?php else: ?>
                  <label>จำนวน (ชิ้น)</label>
                  <input type="number" name="qty_<?= $sv['ServiceID'] ?>" id="input_<?= $sv['ServiceID'] ?>"
                         placeholder="0" min="0" value="0" oninput="updateSummary()">
                <?php endif; ?>
              </div>

              <input type="checkbox" name="services[]" value="<?= $sv['ServiceID'] ?>" style="display:none">
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php $first=false; endforeach; ?>
      </div>

      <div class="form-section">
        <div class="form-section-title"><span class="step-num">2</span> กำหนดวันรับผ้า</div>
        <div class="c-form-row">
          <div class="c-field">
            <label class="c-label">วันที่นัดรับผ้า</label>
            <input type="date" name="pickup_date" id="pickup_date" class="c-input" required onchange="updateSummary()">
          </div>
          <div class="c-field">
            <label class="c-label">ช่วงเวลา</label>
            <select name="pickup_time" class="c-select">
              <option value="morning">เช้า (08:00–12:00)</option>
              <option value="afternoon">บ่าย (12:00–17:00)</option>
              <option value="evening">เย็น (17:00–20:00)</option>
            </select>
          </div>
        </div>
        <div class="c-field">
          <label class="c-label">📍 ตำแหน่งรับผ้า</label>

          <!-- สถานะตำแหน่งปัจจุบัน -->
          <div id="location-status" style="margin-bottom:8px;padding:10px 14px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;font-size:13px;color:#1e40af;display:flex;align-items:center;gap:8px;">
            <span id="location-icon">⏳</span>
            <span id="location-text">กำลังดึงตำแหน่งปัจจุบันของคุณ...</span>
          </div>

          <!-- แผนที่ -->
          <div id="map-picker" style="width:100%;height:300px;border-radius:12px;border:1px solid var(--border);overflow:hidden;"></div>

          <!-- ที่อยู่ที่เลือก -->
          <div id="map-address-display" style="margin-top:8px;padding:10px 14px;background:rgba(59,130,246,.04);border:1px solid rgba(59,130,246,.15);border-radius:8px;font-size:13px;color:var(--text);display:none;">
            <span style="color:var(--primary);font-weight:600;">📍 ตำแหน่งรับผ้า:</span>
            <span id="map-address-text"></span>
          </div>

          <!-- ปุ่มเปลี่ยนตำแหน่ง -->
          <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" onclick="useCurrentLocation()"
              style="display:flex;align-items:center;gap:6px;padding:8px 14px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;color:#1e40af;font-family:'DM Sans','Noto Sans Thai',sans-serif;font-size:13px;font-weight:600;cursor:pointer;transition:all 0.15s;">
              📍 ใช้ตำแหน่งปัจจุบัน
            </button>
            <button type="button" onclick="enablePinMode()"
              id="pin-btn"
              style="display:flex;align-items:center;gap:6px;padding:8px 14px;background:#f9fafb;border:1px solid var(--border);border-radius:8px;color:var(--text-sub);font-family:'DM Sans','Noto Sans Thai',sans-serif;font-size:13px;font-weight:600;cursor:pointer;transition:all 0.15s;">
              🗺️ เลือกตำแหน่งอื่นบนแผนที่
            </button>
          </div>
          <div id="pin-hint" style="display:none;margin-top:6px;font-size:12px;color:var(--primary);">
            👆 คลิกบนแผนที่เพื่อเลือกตำแหน่งใหม่
          </div>

          <input type="hidden" name="address"   id="address-input">
          <input type="hidden" name="latitude"  id="lat-input">
          <input type="hidden" name="longitude" id="lng-input">
        </div>
        <div id="map-error" style="display:none;margin-top:6px;padding:8px 12px;background:#fee2e2;border:1px solid #fca5a5;border-radius:8px;font-size:12px;color:#dc2626;">
          ⚠️ ตำแหน่งนี้อยู่นอกเขตกรุงเทพฯ กรุณาเลือกตำแหน่งในพื้นที่ให้บริการ
        </div>
        <div class="c-notice" style="margin-top:8px;">📌 วันส่งคืนจะคำนวณจาก ReturnDays ของบริการที่เลือก · Rider จะโทรยืนยันก่อนมารับ</div>
      </div>
    </form>
  </div>

  <!-- Summary Sidebar -->
  <div>
    <div class="c-summary" style="position:sticky;top:20px;">
      <div class="c-summary-header">
        <div class="c-summary-title">สรุปคำสั่ง</div>
        <div class="c-summary-sub"><?= htmlspecialchars($_SESSION['user_name']) ?></div>
      </div>
      <div class="c-summary-body">
        <?php if ($isMember): ?>
        <div style="background:#f0fdf4;border:1px solid #6ee7b7;border-radius:8px;padding:9px 12px;font-size:12px;color:#065f46;margin-bottom:10px;display:flex;align-items:center;gap:6px;">
          ⭐ Member — ได้ส่วนลด <strong>10%</strong> อัตโนมัติ
        </div>
        <?php endif; ?>
        <div id="sum-services">
          <p style="color:var(--text-muted);font-size:13px;text-align:center;padding:12px 0">ยังไม่ได้เลือกบริการ</p>
        </div>
        <div class="c-sum-item"><span class="c-sum-key">จำนวนบริการ</span><span class="c-sum-val" id="sum-count">—</span></div>
        <div class="c-sum-item"><span class="c-sum-key">วันรับผ้า</span><span class="c-sum-val" id="sum-date">—</span></div>
        <div class="c-sum-item"><span class="c-sum-key">วันส่งคืน (ประมาณ)</span><span class="c-sum-val" id="sum-return">—</span></div>
        <!-- ราคาก่อนลด + ส่วนลด (Member เท่านั้น) -->
        <div id="sum-original-row" style="display:none;justify-content:space-between;padding:6px 0;border-bottom:1px solid var(--border);font-size:13px;">
          <span style="color:var(--text-muted)">ราคาปกติ</span>
          <span id="sum-original" style="color:var(--text-muted);text-decoration:line-through">—</span>
        </div>
        <div id="sum-discount-row" style="display:none;justify-content:space-between;padding:6px 0;border-bottom:1px solid var(--border);font-size:13px;">
          <span style="color:#059669;font-weight:500;">⭐ ส่วนลด Member 10%</span>
          <span id="sum-discount" style="color:#059669;font-weight:700;">— ฿</span>
        </div>
      </div>
      <div class="c-sum-total">
        <span><?= $isMember ? 'ราคาสุทธิ (หลังลด)' : 'ราคารวม' ?></span>
        <span class="c-sum-total-price" id="sum-total">0 ฿</span>
      </div>
      <div class="c-summary-footer">
        <button class="c-btn c-btn-primary c-btn-full" id="submit-btn" disabled
                onclick="submitOrder()">ยืนยันการจอง →</button>
        <div class="c-notice" style="margin-top:10px">💳 ชำระเงินหลังรับผ้าคืน · รองรับโอน / เงินสด</div>
      </div>
    </div>
  </div>
</div>

<script>
/* --- Tab switching --- */
function switchTab(tid, el) {
  document.querySelectorAll('.cat-tab').forEach(t => t.classList.remove('active'));
  document.querySelectorAll('.cat-panel').forEach(p => p.classList.remove('active'));
  el.classList.add('active');
  document.getElementById('panel-'+tid).classList.add('active');
}

/* --- Service selection (works across tabs, persists) --- */
const selected = {};

function toggleService(card) {
  const {id, name, price, unit} = card.dataset;
  const returnDays = parseInt(card.dataset.return) || 0;
  const cb  = card.querySelector('input[type=checkbox]');
  const inp = card.querySelector('.svc-qty input');

  if (selected[id]) {
    delete selected[id];
    card.classList.remove('selected');
    cb.checked = false;
    if (inp) inp.value = unit === 'kg' ? '' : 1;
  } else {
    selected[id] = { name, price: parseFloat(price), unit, amount: unit === 'kg' ? 0 : 1, returnDays };
    card.classList.add('selected');
    cb.checked = true;
  }
  updateSummary();
}

/* --- Summary --- */
const isMember    = <?= $isMember ? 'true' : 'false' ?>;
const discountPct = <?= $discountPct ?>;

function updateSummary() {
  Object.keys(selected).forEach(id => {
    const inp = document.getElementById('input_' + id);
    if (inp) selected[id].amount = parseFloat(inp.value) || 0;
  });

  const keys = Object.keys(selected);
  const box = document.getElementById('sum-services');

  if (!keys.length) {
    box.innerHTML = '<p style="color:var(--text-muted);font-size:13px;text-align:center;padding:12px 0">ยังไม่ได้เลือกบริการ</p>';
    document.getElementById('sum-total').textContent = '0 ฿';
    document.getElementById('sum-count').textContent = '—';
    document.getElementById('sum-original-row').style.display = 'none';
    document.getElementById('sum-discount-row').style.display = 'none';
    document.getElementById('submit-btn').disabled = true;
    updateReturnDate();
    return;
  }

  let html = '', grossTotal = 0;
  keys.forEach(id => {
    const s = selected[id];
    const sub = s.price * s.amount;
    grossTotal += sub;
    const ul = s.unit === 'kg' ? s.amount + ' kg' : s.amount + ' ชิ้น';
    html += `<div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid var(--border);font-size:13px">
      <div><div style="font-weight:500;color:var(--text)">${s.name}</div>
      <div style="font-size:11px;color:var(--text-muted)">${ul} × ${s.price.toLocaleString()} ฿</div></div>
      <div style="font-weight:700;color:var(--primary)">${sub > 0 ? sub.toLocaleString() : '—'} ฿</div></div>`;
  });

  box.innerHTML = html;
  document.getElementById('sum-count').textContent = keys.length + ' รายการ';

  // คำนวณส่วนลด Member
  const discountAmt = isMember ? Math.round(grossTotal * discountPct / 100) : 0;
  const netTotal    = grossTotal - discountAmt;

  if (isMember && grossTotal > 0) {
    document.getElementById('sum-original-row').style.display = 'flex';
    document.getElementById('sum-discount-row').style.display = 'flex';
    document.getElementById('sum-original').textContent = grossTotal.toLocaleString() + ' ฿';
    document.getElementById('sum-discount').textContent = '- ' + discountAmt.toLocaleString() + ' ฿';
    document.getElementById('sum-total').textContent    = netTotal.toLocaleString() + ' ฿';
  } else {
    document.getElementById('sum-original-row').style.display = 'none';
    document.getElementById('sum-discount-row').style.display = 'none';
    document.getElementById('sum-total').textContent = grossTotal > 0 ? grossTotal.toLocaleString() + ' ฿' : '0 ฿';
  }

  document.getElementById('submit-btn').disabled = !keys.every(id => selected[id].amount > 0);
  updateReturnDate();
}

function updateReturnDate() {
  const pickupVal = document.getElementById('pickup_date').value;
  if (!pickupVal) { document.getElementById('sum-return').textContent = '—'; return; }

  const keys = Object.keys(selected);
  if (!keys.length) { document.getElementById('sum-return').textContent = '—'; return; }

  const maxReturn = Math.max(...keys.map(id => selected[id].returnDays));
  const d = new Date(pickupVal);

  if (maxReturn === 0) {
    document.getElementById('sum-return').textContent =
      d.toLocaleDateString('th-TH', { day:'numeric', month:'short', year:'numeric' }) + ' (วันเดียวกัน)';
  } else {
    d.setDate(d.getDate() + maxReturn);
    document.getElementById('sum-return').textContent =
      d.toLocaleDateString('th-TH', { day:'numeric', month:'short', year:'numeric' });
  }
}

document.getElementById('pickup_date').addEventListener('change', function() {
  const d = new Date(this.value);
  document.getElementById('sum-date').textContent =
    d.toLocaleDateString('th-TH', { day:'numeric', month:'short', year:'numeric' });
  updateReturnDate();
});
document.getElementById('pickup_date').min = new Date().toISOString().split('T')[0];

function submitOrder() {
  const lat = document.getElementById('lat-input').value;
  const lng = document.getElementById('lng-input').value;

  if (!lat || !lng) {
    alert('กรุณารอให้ระบบดึงตำแหน่งของคุณก่อน หรือกด "เลือกตำแหน่งอื่นบนแผนที่"');
    return;
  }

  document.getElementById('orderForm').submit();
}
</script>

<!-- Leaflet -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const BKK_CENTER = [13.7563, 100.5018];
const BKK_BOUNDS = { north:13.9557, south:13.4940, east:100.9385, west:100.3278 };

let leafletMap, leafletMarker, pinModeActive = false;

const pinIcon = L.divIcon({
  className: '',
  html: '<div style="width:20px;height:20px;background:#1a6ef5;border:3px solid #fff;border-radius:50%;box-shadow:0 2px 8px rgba(0,0,0,0.35)"></div>',
  iconSize: [20, 20], iconAnchor: [10, 10]
});

document.addEventListener('DOMContentLoaded', function() {
  // สร้างแผนที่
  leafletMap = L.map('map-picker', {
    center: BKK_CENTER, zoom: 12,
    scrollWheelZoom: true, attributionControl: false,
    maxBounds: [[BKK_BOUNDS.south, BKK_BOUNDS.west],[BKK_BOUNDS.north, BKK_BOUNDS.east]],
    maxBoundsViscosity: 1.0
  });
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom:19 }).addTo(leafletMap);

  // คลิกแผนที่ (ใช้ได้เฉพาะ pin mode)
  leafletMap.on('click', function(e) {
    if (!pinModeActive) return;
    placePin(e.latlng.lat, e.latlng.lng);
    disablePinMode();
  });

  // ดึงตำแหน่งปัจจุบันอัตโนมัติ
  useCurrentLocation();
});

function useCurrentLocation() {
  setStatus('⏳', 'กำลังดึงตำแหน่งปัจจุบัน...', '#1e40af', '#eff6ff', '#bfdbfe');
  if (!navigator.geolocation) {
    setStatus('⚠️', 'เบราว์เซอร์ไม่รองรับ Geolocation กรุณาเลือกตำแหน่งบนแผนที่', '#92400e', '#fef3c7', '#fcd34d');
    return;
  }
  navigator.geolocation.getCurrentPosition(
    function(pos) {
      const lat = pos.coords.latitude;
      const lng = pos.coords.longitude;
      // เช็ค BKK bounds
      if (lat < BKK_BOUNDS.south || lat > BKK_BOUNDS.north ||
          lng < BKK_BOUNDS.west  || lng > BKK_BOUNDS.east) {
        setStatus('⚠️', 'ตำแหน่งปัจจุบันอยู่นอกเขตกรุงเทพฯ กรุณาเลือกตำแหน่งบนแผนที่', '#92400e', '#fef3c7', '#fcd34d');
        leafletMap.setView(BKK_CENTER, 12);
        return;
      }
      placePin(lat, lng);
      setStatus('✅', 'ใช้ตำแหน่งปัจจุบันของคุณ', '#065f46', '#d1fae5', '#6ee7b7');
    },
    function(err) {
      let msg = 'ไม่สามารถดึงตำแหน่งได้ กรุณาเลือกตำแหน่งบนแผนที่';
      if (err.code === 1) msg = 'กรุณาอนุญาตการเข้าถึงตำแหน่งในเบราว์เซอร์ก่อน';
      setStatus('⚠️', msg, '#92400e', '#fef3c7', '#fcd34d');
    },
    { enableHighAccuracy: true, timeout: 8000 }
  );
}

function enablePinMode() {
  pinModeActive = true;
  document.getElementById('pin-btn').style.background   = '#eff6ff';
  document.getElementById('pin-btn').style.borderColor  = '#1a6ef5';
  document.getElementById('pin-btn').style.color        = '#1e40af';
  document.getElementById('pin-hint').style.display     = 'block';
  leafletMap.getContainer().style.cursor = 'crosshair';
}

function disablePinMode() {
  pinModeActive = false;
  document.getElementById('pin-btn').style.background   = '';
  document.getElementById('pin-btn').style.borderColor  = '';
  document.getElementById('pin-btn').style.color        = '';
  document.getElementById('pin-hint').style.display     = 'none';
  leafletMap.getContainer().style.cursor = '';
}

function placePin(lat, lng) {
  // เช็ค BKK bounds
  const errEl = document.getElementById('map-error');
  if (lat < BKK_BOUNDS.south || lat > BKK_BOUNDS.north ||
      lng < BKK_BOUNDS.west  || lng > BKK_BOUNDS.east) {
    errEl.style.display = 'block';
    clearAddress();
    return;
  }
  errEl.style.display = 'none';

  // วาง/ย้าย marker
  if (leafletMarker) {
    leafletMarker.setLatLng([lat, lng]);
  } else {
    leafletMarker = L.marker([lat, lng], { icon: pinIcon, draggable: true }).addTo(leafletMap);
    leafletMarker.on('dragend', function() {
      const p = leafletMarker.getLatLng();
      placePin(p.lat, p.lng);
    });
  }
  leafletMap.setView([lat, lng], 16);
  setAddress(lat, lng, 'พิกัด: ' + lat.toFixed(6) + ', ' + lng.toFixed(6));
}

function setStatus(icon, text, color, bg, border) {
  const box  = document.getElementById('location-status');
  box.style.background   = bg;
  box.style.borderColor  = border;
  box.style.color        = color;
  document.getElementById('location-icon').textContent = icon;
  document.getElementById('location-text').textContent = text;
}

function setAddress(lat, lng, text) {
  document.getElementById('lat-input').value     = lat;
  document.getElementById('lng-input').value     = lng;
  document.getElementById('address-input').value = text;
  document.getElementById('map-address-text').textContent = text;
  document.getElementById('map-address-display').style.display = 'block';
}

function clearAddress() {
  document.getElementById('lat-input').value     = '';
  document.getElementById('lng-input').value     = '';
  document.getElementById('address-input').value = '';
  document.getElementById('map-address-display').style.display = 'none';
}
</script>
</body>
</html>