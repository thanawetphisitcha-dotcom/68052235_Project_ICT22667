<?php
// ============================================================
// process_register.php — บันทึกสมาชิกใหม่ลง DB
// ============================================================
session_start();
require_once 'config.php';

// รับค่าจาก form
$name       = trim($_POST['name']             ?? '');
$email      = trim($_POST['email']            ?? '');
$phone      = trim($_POST['phone']            ?? '');
$address    = trim($_POST['address']          ?? '');
$memberType = trim($_POST['member_type']      ?? 'Normal');
$password   = $_POST['password']              ?? '';
$confirm    = $_POST['confirm_password']      ?? '';

// ============================================================
// Validate
// ============================================================
if (empty($name) || empty($email) || empty($phone) || empty($password)) {
    header("Location: register.php?error=กรุณากรอกข้อมูลให้ครบ");
    exit;
}

if ($password !== $confirm) {
    header("Location: register.php?error=รหัสผ่านไม่ตรงกัน");
    exit;
}

if (strlen($password) < 8) {
    header("Location: register.php?error=รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร");
    exit;
}
if (!preg_match('/[A-Z]/', $password)) {
    header("Location: register.php?error=รหัสผ่านต้องมีตัวพิมพ์ใหญ่ (A-Z) อย่างน้อย 1 ตัว");
    exit;
}
if (!preg_match('/[a-z]/', $password)) {
    header("Location: register.php?error=รหัสผ่านต้องมีตัวพิมพ์เล็ก (a-z) อย่างน้อย 1 ตัว");
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header("Location: register.php?error=รูปแบบอีเมลไม่ถูกต้อง");
    exit;
}

// ============================================================
// เช็คเบอร์โทรซ้ำ (ห้ามซ้ำ)
// ============================================================
$checkStmt = sqlsrv_query($conn,
    "SELECT CusID FROM Customers WHERE CusPhone = ?",
    array($phone)
);
if (sqlsrv_fetch_array($checkStmt, SQLSRV_FETCH_ASSOC)) {
    header("Location: register.php?error=เบอร์โทรนี้ถูกใช้งานแล้ว");
    exit;
}

// ============================================================
// สร้าง CusID อัตโนมัติ (cus04, cus05, ...)
// ============================================================
$countRow = sqlsrv_fetch_array(
    sqlsrv_query($conn, "SELECT COUNT(*) AS cnt FROM Customers"),
    SQLSRV_FETCH_ASSOC
);
$cusID = 'cus' . str_pad($countRow['cnt'] + 1, 2, '0', STR_PAD_LEFT);

// ดึง EmpID สำหรับ assign ให้ลูกค้าใหม่ (สุ่ม)
$empRow = sqlsrv_fetch_array(
    sqlsrv_query($conn, "SELECT TOP 1 EmpID FROM Employees ORDER BY NEWID()"),
    SQLSRV_FETCH_ASSOC
);
$empID = $empRow['EmpID'];

// ============================================================
// INSERT ลง Customers
// ============================================================
$insertStmt = sqlsrv_query($conn,
    "INSERT INTO Customers (CusID, CustomerName, Address, CusPhone, CusEmail, RegisterDate, EmpID, MemberType, Password)
     VALUES (?, ?, ?, ?, ?, CAST(GETDATE() AS DATE), ?, ?, ?)",
    array($cusID, $name, $address, $phone, $email, $empID, $memberType, $password)
);

if ($insertStmt === false) {
    $err = sqlsrv_errors();
    header("Location: register.php?error=สมัครสมาชิกไม่สำเร็จ: " . urlencode($err[0]['message']));
    exit;
}

// ============================================================
// INSERT ลง CustomerMemberships (ทุกคนที่สมัครใหม่ต้องมีแถวนี้)
// ============================================================
$mbrCountRow = sqlsrv_fetch_array(
    sqlsrv_query($conn, "SELECT COUNT(*) AS cnt FROM CustomerMemberships"),
    SQLSRV_FETCH_ASSOC
);
$membershipID = 'mbr' . str_pad($mbrCountRow['cnt'] + 1, 3, '0', STR_PAD_LEFT);

$mbrStmt = sqlsrv_query($conn,
    "INSERT INTO CustomerMemberships (MembershipID, CusID, MemberRequest, MemberSince, RequestDate, ApprovedByEmp)
     VALUES (?, ?, 'None', NULL, NULL, NULL)",
    array($membershipID, $cusID)
);

if ($mbrStmt === false) {
    $err = sqlsrv_errors();
    header("Location: register.php?error=สร้างข้อมูล Membership ไม่สำเร็จ: " . urlencode($err[0]['message']));
    exit;
}

// ============================================================
// สมัครสำเร็จ → redirect ไปหน้า login
// ============================================================
header("Location: login.php?success=สมัครสมาชิกสำเร็จ! กรุณาเข้าสู่ระบบ");
exit;
?>
