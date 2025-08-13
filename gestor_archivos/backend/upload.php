<?php
// backend/upload.php
require_once __DIR__.'/session_boot.php';
include 'db.php';

if (!isset($_SESSION['usuario_id'])) exit('No autorizado');

$id_usuario = intval($_SESSION['usuario_id']);
$id_carpeta  = intval($_POST['id_carpeta'] ?? 0);
$desc        = $_POST['descripcion'] ?? null;

if (!$id_carpeta) exit('Falta carpeta');

// === config y helpers ===
$ruta_base = __DIR__ . '/../archivos/';
function safe_name($s){ return preg_replace('/[^a-zA-Z0-9_\-]/','_', $s); }
function rutaJerarquicaDesdeId(PDO $pdo, ?int $id): string {
  $p = [];
  while ($id !== null) {
    $st = $pdo->prepare("SELECT nombre,id_padre FROM carpetas WHERE id=?");
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) break;
    array_unshift($p, safe_name($row['nombre']));
    $id = $row['id_padre'];
  }
  return implode('/', $p);
}

// nombre de usuario (para la carpeta)
$st = $pdo->prepare("SELECT nombre FROM usuarios WHERE id=?");
$st->execute([$id_usuario]);
$u = $st->fetch(PDO::FETCH_ASSOC);
if (!$u) exit('Usuario inválido');

$ruta_rel = rutaJerarquicaDesdeId($pdo, $id_carpeta);              // ej "hola/grande"
$folder   = rtrim($ruta_base . safe_name($u['nombre']) . '/' . $ruta_rel, '/'); // archivos/<Usuario>/hola/grande

if (!is_dir($folder)) mkdir($folder, 0777, true);

$nombre  = basename($_FILES['archivo']['name'] ?? '');
$tmp     = $_FILES['archivo']['tmp_name'] ?? '';
if ($nombre==='' || $tmp==='') exit('Archivo inválido');

$destino = $folder . '/' . $nombre;
move_uploaded_file($tmp, $destino);

// guardamos registro
$st = $pdo->prepare("INSERT INTO archivos (nombre_archivo, ruta, id_usuario, id_carpeta, descripcion) VALUES (?,?,?,?,?)");
$st->execute([$nombre, $destino, $id_usuario, $id_carpeta, $desc]);

echo json_encode(['ok'=>true]);
