<?php
session_start();
$host = "localhost";
$user = "uccum1oo9ko4y";
$password = "ahad@server";
$dbname = "dbcdrqrz6hhiqu";

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname", $user, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo "Connection failed: " . $e->getMessage();
}
?>