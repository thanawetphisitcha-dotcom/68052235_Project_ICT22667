<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'mrwave2019@gmail.com';
    $mail->Password   = 'awat yotm jlka fcch';
    $mail->SMTPSecure = 'tls';
    $mail->Port       = 587;
    $mail->CharSet    = 'UTF-8';

    $mail->setFrom('mrwave2019@gmail.com', 'Kleen System');
    $mail->addAddress('mrwave2019@gmail.com');
    $mail->Subject = 'ทดสอบ Kleen';
    $mail->Body    = 'ทดสอบส่งอีเมลจากระบบ Kleen';

    $mail->send();
    echo 'ส่งสำเร็จ!';
} catch (Exception $e) {
    echo 'Error: ' . $mail->ErrorInfo;
}
?>