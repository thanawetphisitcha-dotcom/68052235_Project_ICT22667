<?php
$serverName = "TAEXERO\\SQLEXPRESS";
$connectionOptions = array(
    "Database"               => "Project _ICT_22667",
    "Uid"                    => "phpuser",
    "PWD"                    => "Php@1234",
    "TrustServerCertificate" => true,
    "CharacterSet"           => "UTF-8"
);

$conn = sqlsrv_connect($serverName, $connectionOptions);

if ($conn === false) {
    die("เชื่อมต่อ DB ไม่ได้: " . print_r(sqlsrv_errors(), true));
}
?>