<?php
// ============================================================
// process_request_member.php — ลูกค้าขอสมัคร Member
// ============================================================
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'customer') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบก่อน"); exit;
}
require_once 'config.php';

$cusID = $_SESSION['user_id'];

// เรียก sp_RequestMembership (SP อัปเดต CustomerMemberships แล้ว)
$stmt = sqlsrv_query($conn,
    "EXEC sp_RequestMembership ?",
    array($cusID)
);

if ($stmt === false) {
    $err = sqlsrv_errors();
    header("Location: profile.php?error=" . urlencode($err[0]['message'])); exit;
}

$row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
if (isset($row['Result']) && $row['Result'] === 'Success') {
    header("Location: profile.php?success=" . urlencode($row['Message'])); exit;
} else {
    header("Location: profile.php?error=" . urlencode($row['Message'] ?? 'เกิดข้อผิดพลาด')); exit;
}
?>
