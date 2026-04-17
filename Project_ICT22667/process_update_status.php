<?php
// ============================================================
// process_update_status.php — อัปเดตสถานะออเดอร์
// ============================================================
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'employee') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบด้วยบัญชีพนักงาน");
    exit;
}

require_once 'config.php';

$orderID   = $_POST['order_id']   ?? '';
$newStatus = $_POST['new_status'] ?? '';

$allowed = ['Pending','Picking Up','In Progress','Done'];
if (empty($orderID) || !in_array($newStatus, $allowed)) {
    header("Location: dashboard.php?error=ข้อมูลไม่ถูกต้อง");
    exit;
}

$stmt = sqlsrv_query($conn,
    "EXEC sp_UpdateOrderStatus ?, ?",
    array($orderID, $newStatus)
);

if ($stmt === false) {
    $err = sqlsrv_errors();
    header("Location: dashboard.php?error=" . urlencode($err[0]['message']));
    exit;
}

$ref = $_SERVER['HTTP_REFERER'] ?? 'dashboard.php';
header("Location: " . $ref . "?success=อัปเดตสถานะ " . $orderID . " เป็น " . $newStatus . " แล้ว");
exit;
?>
