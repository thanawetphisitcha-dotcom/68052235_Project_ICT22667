<?php
// ============================================================
// process_confirm_delivery.php — Rider ยืนยันรับ/ส่งผ้า
// ============================================================
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'rider') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบด้วยบัญชีไรเดอร์");
    exit;
}

require_once 'config.php';

$deliveryID = $_POST['delivery_id'] ?? '';
$riderID    = $_SESSION['user_id'];

if (empty($deliveryID)) {
    header("Location: rider_dashboard.php?error=ข้อมูลไม่ถูกต้อง");
    exit;
}

$stmt = sqlsrv_query($conn,
    "EXEC sp_ConfirmDelivery ?, ?",
    array($deliveryID, $riderID)
);

if ($stmt === false) {
    $err = sqlsrv_errors();
    header("Location: rider_dashboard.php?error=" . urlencode($err[0]['message']));
    exit;
}

$row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
if ($row['Result'] === 'Error') {
    header("Location: rider_dashboard.php?error=" . urlencode($row['ErrorMessage']));
    exit;
}

header("Location: rider_dashboard.php?success=ยืนยันงาน " . $deliveryID . " สำเร็จ!");
exit;
?>
