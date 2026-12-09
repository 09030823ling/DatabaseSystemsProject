<?php
session_start();
$host = "localhost";
$user = "root";
$pass = "";
$db   = "party_game_system"; // 建議連結你設計的團康資料庫名稱

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("資料庫連線失敗: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

function test_input($data) {
    return htmlspecialchars(stripslashes(trim($data)));
}
?>