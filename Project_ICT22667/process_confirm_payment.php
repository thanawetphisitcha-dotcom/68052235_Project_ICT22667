<?php
// ============================================================
// process_confirm_payment.php — ยืนยันการชำระเงิน
// ============================================================
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'employee') {
    header("Location: login.php?error=กรุณาเข้าสู่ระบบด้วยบัญชีพนักงาน");
    exit;
}

require_once 'config.php';

$paymentID = $_POST['payment_id'] ?? '';
$orderID   = $_POST['order_id']   ?? '';
$amount    = (float)($_POST['amount'] ?? 0);
$method    = $_POST['method'] ?? 'Cash';

if (empty($paymentID) || empty($orderID)) {
    header("Location: manage_payments.php?error=ข้อมูลไม่ถูกต้อง");
    exit;
}

// เรียก sp_ConfirmPayment
$stmt = sqlsrv_query($conn,
    "EXEC sp_ConfirmPayment ?, ?, ?, ?",
    array($paymentID, $orderID, $amount, $method)
);

if ($stmt === false) {
    $err = sqlsrv_errors();
    header("Location: manage_payments.php?error=" . urlencode($err[0]['message']));
    exit;
}

header("Location: manage_payments.php?success=ยืนยันการชำระเงิน " . $paymentID . " สำเร็จ!");
exit;
?>
