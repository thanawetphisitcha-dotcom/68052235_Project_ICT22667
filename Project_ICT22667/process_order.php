<?php
// ============================================================
// process_order.php — บันทึกออเดอร์ลง DB
// ============================================================
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'customer') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบก่อน");
    exit;
}

require_once 'config.php';

$cusID      = $_SESSION['user_id'];
$services   = $_POST['services']    ?? [];
$pickupDate = $_POST['pickup_date'] ?? '';
$pickupTime = $_POST['pickup_time'] ?? 'morning';
$latitude   = !empty($_POST['latitude'])  ? (float)$_POST['latitude']  : null;
$longitude  = !empty($_POST['longitude']) ? (float)$_POST['longitude'] : null;
$address    = $_POST['address'] ?? '';

if (empty($services) || empty($pickupDate)) {
    header("Location: order.php?error=กรุณาเลือกบริการและวันรับผ้า");
    exit;
}

// ============================================================
// ดึง EmpID และ RiderID
// ============================================================
$empRow = sqlsrv_fetch_array(sqlsrv_query($conn,
    "SELECT TOP 1 EmpID FROM Employees ORDER BY NEWID()"),
    SQLSRV_FETCH_ASSOC
);
$empID = $empRow['EmpID'];

// เลือก Rider ที่ว่าง (Available) และมีงานน้อยที่สุด
// โดยใช้ fn_GetRiderWorkload เพื่อความยุติธรรม
$riderRow = sqlsrv_fetch_array(sqlsrv_query($conn,
    "SELECT TOP 1 RiderID
     FROM Riders
     WHERE WorkStatus = 'Available'
     ORDER BY dbo.fn_GetRiderWorkload(RiderID) ASC, NEWID()"),
    SQLSRV_FETCH_ASSOC
);

// ถ้าไม่มี Rider ว่าง ให้เลือก Rider ที่งานน้อยที่สุดแทน
if (!$riderRow) {
    $riderRow = sqlsrv_fetch_array(sqlsrv_query($conn,
        "SELECT TOP 1 RiderID
         FROM Riders
         ORDER BY dbo.fn_GetRiderWorkload(RiderID) ASC, NEWID()"),
        SQLSRV_FETCH_ASSOC
    );
}
$riderID = $riderRow['RiderID'] ?? 'rd001';

// ============================================================
// เรียก SP สร้างออเดอร์ + delivery (เพิ่ม $pickupTime เป็น parameter ที่ 5)
// ============================================================
$spStmt = sqlsrv_query($conn,
    "EXEC sp_CreateOrderWithDelivery ?, ?, ?, ?, ?",
    array($cusID, $empID, $riderID, $pickupDate, $pickupTime)
);

if ($spStmt === false) {
    $err = sqlsrv_errors();
    header("Location: order.php?error=สร้างออเดอร์ไม่สำเร็จ: " . urlencode($err[0]['message']));
    exit;
}

// ดึง MemberType เพื่อใช้คำนวณราคาสุทธิ
$memberRow  = sqlsrv_fetch_array(sqlsrv_query($conn,"SELECT MemberType FROM Customers WHERE CusID=?",array($cusID)),SQLSRV_FETCH_ASSOC);
$memberType = $memberRow['MemberType'] ?? 'Normal';

// ดึง OrderID ที่ SP เพิ่งสร้าง
$lastRow = sqlsrv_fetch_array(
    sqlsrv_query($conn, "SELECT TOP 1 OrderID FROM Orders ORDER BY OrderID DESC"),
    SQLSRV_FETCH_ASSOC
);
$orderID = $lastRow['OrderID'];

// ============================================================
// บันทึก Latitude, Longitude, Address ลง Orders
// ============================================================
if ($latitude && $longitude) {
    // มีพิกัดจาก Google Maps — บันทึกพิกัด + ที่อยู่ที่ reverse geocode ได้
    $addressText = !empty($address) ? $address : 'พิกัด: ' . $latitude . ', ' . $longitude;
    sqlsrv_query($conn,
        "UPDATE Orders SET Latitude = ?, Longitude = ?, Address = ? WHERE OrderID = ?",
        array($latitude, $longitude, $addressText, $orderID)
    );
} elseif (!empty($address)) {
    // Fallback — ไม่มีพิกัด แต่กรอกที่อยู่มา
    sqlsrv_query($conn,
        "UPDATE Orders SET Address = ? WHERE OrderID = ?",
        array($address, $orderID)
    );
}

// ============================================================
// บันทึก OrderDetails — qty/weight แยกตาม ServiceID
// ============================================================
foreach ($services as $serviceID) {

    // ดึง Unit ของบริการนี้จาก DB
    $svcRow = sqlsrv_fetch_array(
        sqlsrv_query($conn, "SELECT Unit FROM Services WHERE ServiceID = ?", array($serviceID)),
        SQLSRV_FETCH_ASSOC
    );
    $unit = $svcRow['Unit'];

    // รับ qty หรือ weight ตาม unit
    if ($unit === 'kg') {
        $qty    = 0;
        $weight = isset($_POST['weight_' . $serviceID]) ? (float)$_POST['weight_' . $serviceID] : 0;
    } else {
        $qty    = isset($_POST['qty_' . $serviceID]) ? (int)$_POST['qty_' . $serviceID] : 1;
        $weight = 0;
    }

    // สร้าง OrderDetailID
    $odRow    = sqlsrv_fetch_array(sqlsrv_query($conn, "SELECT COUNT(*) AS c FROM OrderDetails"), SQLSRV_FETCH_ASSOC);
    $detailID = 'odt' . str_pad($odRow['c'] + 1, 2, '0', STR_PAD_LEFT);

    // INSERT — ส่ง Price = 0 ให้ Trigger คำนวณเอง
    $detailStmt = sqlsrv_query($conn,
        "INSERT INTO OrderDetails (OrderDetailID, OrderID, ServiceID, Qty, Weight, Price, ItemStatus)
         VALUES (?, ?, ?, ?, ?, 0, 'unpaid')",
        array($detailID, $orderID, $serviceID, $qty, $weight)
    );

    if ($detailStmt === false) {
        header("Location: order.php?error=บันทึกรายละเอียดไม่สำเร็จ");
        exit;
    }
}

// ============================================================
// สร้าง Payment record (unpaid)
// คำนวณราคาสุทธิผ่าน fn_CalculateNetPrice (Member ลด 10%)
// ============================================================
$pmRow     = sqlsrv_fetch_array(sqlsrv_query($conn, "SELECT COUNT(*) AS cnt FROM Payments"), SQLSRV_FETCH_ASSOC);
$paymentID = 'pm' . str_pad($pmRow['cnt'] + 1, 3, '0', STR_PAD_LEFT);

// รอ Trigger คำนวณ TotalPrice เสร็จก่อน แล้วดึงมาคำนวณส่วนลด
$totalRow   = sqlsrv_fetch_array(
    sqlsrv_query($conn, "SELECT TotalPrice FROM Orders WHERE OrderID = ?", array($orderID)),
    SQLSRV_FETCH_ASSOC
);
$grossPrice = $totalRow['TotalPrice'] ?? 0;

// เรียก fn_CalculateNetPrice — ถ้า Member จะได้ราคาหลังลด 10%
$netRow   = sqlsrv_fetch_array(
    sqlsrv_query($conn, "SELECT dbo.fn_CalculateNetPrice(?, ?) AS NetPrice", array($cusID, $grossPrice)),
    SQLSRV_FETCH_ASSOC
);
$netPrice = $netRow['NetPrice'] ?? $grossPrice;

$pmStmt = sqlsrv_query($conn,
    "INSERT INTO Payments (PaymentID, OrderID, PaymentDate, Amount, PaymentMethod, PaymentStatus)
     VALUES (?, ?, CAST(GETDATE() AS DATE), ?, 'Cash', 'unpaid')",
    array($paymentID, $orderID, $netPrice)
);

if ($pmStmt === false) {
    $err = sqlsrv_errors();
    header("Location: order.php?error=สร้างรายการชำระเงินไม่สำเร็จ: " . urlencode($err[0]['message']));
    exit;
}

// ============================================================
// แจ้งเตือนอีเมลให้ไรเดอร์ที่รับงาน
// ============================================================
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

$cusNameRow = sqlsrv_fetch_array(
    sqlsrv_query($conn, "SELECT CustomerName FROM Customers WHERE CusID = ?", array($cusID)),
    SQLSRV_FETCH_ASSOC
);
$cusName = $cusNameRow['CustomerName'] ?? '—';

// ดึงอีเมลของไรเดอร์ที่ได้รับงาน
$riderEmailRow = sqlsrv_fetch_array(
    sqlsrv_query($conn, "SELECT RiderName, Email FROM Riders WHERE RiderID = ?", array($riderID)),
    SQLSRV_FETCH_ASSOC
);
$riderEmail = $riderEmailRow['Email']     ?? null;
$riderName  = $riderEmailRow['RiderName'] ?? 'ไรเดอร์';

$pickupTimeTH = match($pickupTime) {
    'morning'   => 'เช้า (08:00–12:00)',
    'afternoon' => 'บ่าย (12:00–17:00)',
    'evening'   => 'เย็น (17:00–20:00)',
    default     => $pickupTime
};

if ($riderEmail) {
    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'mrwave2019@gmail.com';
        $mail->Password   = 'awat yotm jlka fcch';
        $mail->SMTPSecure = 'tls';
        $mail->Port       = 587;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom('mrwave2019@gmail.com', 'Kleen System');
        $mail->addAddress($riderEmail, $riderName);
        $mail->Subject = 'มีออเดอร์ใหม่เข้ามา! - ' . $orderID;
        $mail->isHTML(true);
        $mail->Body = "
            <div style='font-family:sans-serif;max-width:480px;margin:0 auto;padding:24px;background:#f9fafb;border-radius:12px;'>
              <h2 style='color:#1a6ef5;margin-bottom:16px;'>🛵 มีออเดอร์ใหม่เข้ามา!</h2>
              <table style='width:100%;border-collapse:collapse;font-size:14px;'>
                <tr><td style='padding:8px 0;color:#6b7280;'>Order</td><td style='padding:8px 0;font-weight:700;'>{$orderID}</td></tr>
                <tr style='background:#fff;'><td style='padding:8px 0;color:#6b7280;'>ลูกค้า</td><td style='padding:8px 0;'>{$cusName}</td></tr>
                <tr><td style='padding:8px 0;color:#6b7280;'>วันรับผ้า</td><td style='padding:8px 0;'>{$pickupDate}</td></tr>
                <tr style='background:#fff;'><td style='padding:8px 0;color:#6b7280;'>ช่วงเวลา</td><td style='padding:8px 0;'>{$pickupTimeTH}</td></tr>
                <tr><td style='padding:8px 0;color:#6b7280;'>ยอดรวม</td><td style='padding:8px 0;font-weight:700;color:#059669;'>" . number_format($netPrice, 0) . " ฿</td></tr>
              </table>
              <p style='margin-top:20px;font-size:12px;color:#9ca3af;'>กรุณาเข้าระบบ Kleen เพื่อดูรายละเอียดและยืนยันรับงาน</p>
            </div>
        ";

        $mail->send();
    } catch (Exception $e) {
        // ไม่ให้ error หยุดระบบ
    }
}

header("Location: order.php?success=" . urlencode("จองบริการสำเร็จแล้ว! 🎉 Rider จะติดต่อกลับเพื่อนัดรับผ้าของคุณเร็วๆ นี้"));
exit;
?>
