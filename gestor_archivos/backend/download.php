<?php
// backend/download.php
require_once __DIR__.'/session_boot.php';
include 'db.php';

// SOPORTE: session_id por GET para pruebas y compatibilidad
if (isset($_GET['PHPSESSID'])) {
    session_id($_GET['PHPSESSID']);
}

// DEBUG: Guarda info básica en log (borrar en producción)
file_put_contents(__DIR__."/debug_download.log", json_encode([
    "GET"     => $_GET,
    "POST"    => $_POST,
    "COOKIE"  => $_COOKIE,
    "SESSION" => $_SESSION,
    "TIME"    => date('c'),
    "UA"      => $_SERVER['HTTP_USER_AGENT'] ?? "",
]).PHP_EOL, FILE_APPEND);

// Obtener el ID del archivo por POST (preferido) o GET (compatibilidad)
$id_archivo = 0;
if (isset($_POST['id'])) {
    $id_archivo = intval($_POST['id']);
} elseif (isset($_GET['id'])) {
    $id_archivo = intval($_GET['id']);
}
if (!$id_archivo) exit('No autorizado. Falta ID.');

// Validar login
if (!isset($_SESSION['usuario_id'])) exit('No autorizado. Sin sesión');

// Chequear admin
$is_admin = isset($_SESSION['es_admin']) && $_SESSION['es_admin'];

// Buscar el archivo
$stmt = $pdo->prepare("SELECT * FROM archivos WHERE id=?");
$stmt->execute([$id_archivo]);
$archivo = $stmt->fetch();

if (!$archivo) exit('Archivo no encontrado.');

// Solo el dueño o el admin pueden descargar
if (!$is_admin && $archivo['id_usuario'] != $_SESSION['usuario_id']) {
    exit('No autorizado. No eres dueño ni admin.');
}

// Chequear si existe el archivo en el disco
$filepath = $archivo['ruta'];
if (!file_exists($filepath)) exit('Archivo no disponible en el servidor.');

// Forzar descarga
header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . basename($filepath) . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($filepath));
readfile($filepath);
exit;
?>
