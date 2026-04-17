<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = 'smtp.spumail.net'; // ลองค่านี้ก่อน
    $mail->SMTPAuth   = true;
    $mail->Username   = 'pongsiri.pha@spumail.net';
    $mail->Password   = 'ใส่รหัสผ่านเมลนี้';
    $mail->SMTPSecure = 'tls';
    $mail->Port       = 587;
    $mail->CharSet    = 'UTF-8';

    $mail->setFrom('pongsiri.pha@spumail.net', 'Kleen System');
    $mail->addAddress('mrwave2019@gmail.com');
    $mail->Subject = 'ทดสอบ';
    $mail->Body    = 'ทดสอบส่งอีเมล';

    $mail->send();
    echo 'ส่งสำเร็จ!';
} catch (Exception $e) {
    echo 'Error: ' . $mail->ErrorInfo;
}
?>