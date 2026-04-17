<?php
// ============================================================
// process_approve_member.php — พนักงานอนุมัติ Member
// ============================================================
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'employee') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบด้วยบัญชีพนักงาน"); exit;
}
require_once 'config.php';

$cusID = $_POST['cus_id'] ?? '';
$empID = $_SESSION['user_id'];

if (empty($cusID)) {
    header("Location: manage_customers.php?error=ข้อมูลไม่ถูกต้อง"); exit;
}

// เรียก sp_ApproveMembership
// SP จะอัปเดตทั้ง Customers.MemberType และ CustomerMemberships
// แล้ว Trigger trg_SetMemberSinceDate จะบันทึก MemberSince อัตโนมัติ
$stmt = sqlsrv_query($conn,
    "EXEC sp_ApproveMembership ?, ?",
    array($cusID, $empID)
);

if ($stmt === false) {
    $err = sqlsrv_errors();
    header("Location: manage_customers.php?error=" . urlencode($err[0]['message'])); exit;
}

$row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
if (isset($row['Result']) && $row['Result'] === 'Success') {
    header("Location: manage_customers.php?success=อนุมัติ Member ให้ " . $cusID . " สำเร็จ!");
} else {
    header("Location: manage_customers.php?success=อนุมัติ Member สำเร็จ!");
}
exit;
?>
