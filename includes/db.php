<?php
$host = 'localhost';
$dbname = 'trjlsgnv_crm_system';
$username = 'trjlsgnv_crm_system8222';
$password = 'crm_system8222';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    date_default_timezone_set('Asia/Karachi');
$offset = date('P'); // Will give "+05:00"
$conn->exec("SET time_zone = '$offset'");
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
?>