<?php
// ============================================================
// process_login.php — ตรวจสอบ login แล้ว redirect
// ============================================================
session_start();
require_once 'config.php';

$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');
$role     = $_POST['role'] ?? 'customer';

if (empty($username) || empty($password)) {
    header("Location: login.php?error=กรุณากรอกข้อมูลให้ครบ");
    exit;
}

// ============================================================
// ลูกค้า — Customers (ใช้ CusPhone)
// ============================================================
if ($role === 'customer') {
    $stmt = sqlsrv_query($conn,
        "SELECT CusID, CustomerName, CusEmail, Password FROM Customers WHERE CusPhone = ?",
        array($username)
    );
    if ($stmt === false) { header("Location: login.php?error=เกิดข้อผิดพลาด"); exit; }

    $user = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
    if (!$user) { header("Location: login.php?error=ไม่พบเบอร์โทรนี้ในระบบ&role=customer"); exit; }
    if ($user['Password'] !== $password) { header("Location: login.php?error=รหัสผ่านไม่ถูกต้อง&role=customer"); exit; }

    $_SESSION['user_id']    = $user['CusID'];
    $_SESSION['user_name']  = $user['CustomerName'];
    $_SESSION['user_email'] = $user['CusEmail'];
    $_SESSION['role']       = 'customer';

    header("Location: order.php"); exit;
}

// ============================================================
// พนักงาน — Employees (ใช้ EmpID)
// ============================================================
if ($role === 'employee') {
    $stmt = sqlsrv_query($conn,
        "SELECT EmpID, EmployeeName, Position, Password FROM Employees WHERE EmpID = ?",
        array($username)
    );
    if ($stmt === false) { header("Location: login.php?error=เกิดข้อผิดพลาด"); exit; }

    $user = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
    if (!$user) { header("Location: login.php?error=ไม่พบรหัสพนักงานนี้&role=employee"); exit; }
    if ($user['Password'] !== $password) { header("Location: login.php?error=รหัสผ่านไม่ถูกต้อง&role=employee"); exit; }

    $_SESSION['user_id']   = $user['EmpID'];
    $_SESSION['user_name'] = $user['EmployeeName'];
    $_SESSION['user_pos']  = $user['Position'];
    $_SESSION['role']      = 'employee';

    header("Location: dashboard.php"); exit;
}

// ============================================================
// ไรเดอร์ — Riders (ใช้ RiderID)
// ============================================================
if ($role === 'rider') {
    $stmt = sqlsrv_query($conn,
        "SELECT RiderID, RiderName, Password FROM Riders WHERE RiderID = ?",
        array($username)
    );
    if ($stmt === false) { header("Location: login.php?error=เกิดข้อผิดพลาด"); exit; }

    $user = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
    if (!$user) { header("Location: login.php?error=ไม่พบรหัสไรเดอร์นี้&role=rider"); exit; }
    if ($user['Password'] !== $password) { header("Location: login.php?error=รหัสผ่านไม่ถูกต้อง&role=rider"); exit; }

    $_SESSION['user_id']   = $user['RiderID'];
    $_SESSION['user_name'] = $user['RiderName'];
    $_SESSION['role']      = 'rider';

    header("Location: rider_dashboard.php"); exit;
}

header("Location: login.php?error=เกิดข้อผิดพลาด"); exit;
?>
