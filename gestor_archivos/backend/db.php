<?php
// backend/db.php
$host = "localhost";
$db = "gestor_archivos";
$user = "root";       // Cambia si tienes otra config
$pass = "";           // Cambia si tienes otra config

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    die("Error de conexión: " . $e->getMessage());
}
?>
