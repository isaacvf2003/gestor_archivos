<?php
require_once __DIR__.'/session_boot.php';
require_once __DIR__.'/db.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['usuario_id'])) {
  http_response_code(401);
  echo json_encode(['ok'=>false,'msg'=>'No autorizado']);
  exit;
}

$ruta_base = __DIR__ . "/../archivos/";

/** Normaliza nombre para FS */
function safe_name($s){ return preg_replace('/[^a-zA-Z0-9_\-]/','_', $s); }

/** Sube por la jerarquía y arma la ruta relativa (sin incluir el nombre actual) */
function obtenerRutaCompleta($pdo, $id_padre){
    $ruta = [];
    while ($id_padre !== null){
        $st = $pdo->prepare("SELECT nombre,id_padre FROM carpetas WHERE id=?");
        $st->execute([$id_padre]);
        $c = $st->fetch(PDO::FETCH_ASSOC);
        if (!$c) break;
        array_unshift($ruta, safe_name($c['nombre']));
        $id_padre = $c['id_padre'];
    }
    return implode('/', $ruta); // "" si raiz
}

/** Obtiene registro de carpeta */
function getCarpeta($pdo, $id) {
  $st = $pdo->prepare("SELECT id,nombre,id_padre FROM carpetas WHERE id=?");
  $st->execute([$id]);
  return $st->fetch(PDO::FETCH_ASSOC);
}

/** Devuelve IDs de todo el subárbol (incluye $id) */
/** Recorre y bloquea el subárbol de carpetas dentro de la transacción. */
function idsSubarbol(PDO $pdo, int $id): array {
  $ids = [];
  $vistos = [];
  $stack = [$id];
  $hijos = $pdo->prepare("SELECT id FROM carpetas WHERE id_padre=? ORDER BY id FOR UPDATE");
  while ($stack) {
    $cur = array_pop($stack);
    if (isset($vistos[$cur])) {
      throw new RuntimeException('Jerarquía de carpetas inválida');
    }
    $vistos[$cur] = true;
    $ids[] = $cur;
    $hijos->execute([$cur]);
    foreach ($hijos->fetchAll(PDO::FETCH_COLUMN, 0) as $hijo) {
      $stack[] = (int)$hijo;
    }
  }
  return $ids;
}

/* ===================== LISTAR ===================== */
if ($_SERVER['REQUEST_METHOD']==='GET'){
    $id_padre = isset($_GET['id_padre']) ? intval($_GET['id_padre']) : null;
    if ($id_padre===null){
        $res = $pdo->query("SELECT * FROM carpetas WHERE id_padre IS NULL");
    } else {
        $st = $pdo->prepare("SELECT * FROM carpetas WHERE id_padre=?");
        $st->execute([$id_padre]);
        $res = $st;
    }
    echo json_encode($res->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

/* ===================== CREAR (admin) ===================== */
if ($_SERVER['REQUEST_METHOD']==='POST'){
    if (empty($_SESSION['es_admin'])) {
      http_response_code(401); echo 'No autorizado'; exit;
    }
    $d = json_decode(file_get_contents('php://input'), true);

    // 1) Inserta en BD
    $st = $pdo->prepare("INSERT INTO carpetas (nombre,id_padre) VALUES (?,?)");
    $st->execute([$d['nombre'], $d['id_padre'] ?? null]);

    // 2) Crea carpeta física en la “plantilla global”
    $ruta_padre = !empty($d['id_padre']) ? obtenerRutaCompleta($pdo, $d['id_padre']) : '';
    $nombre_carpeta = safe_name($d['nombre']);
    $ruta_global = rtrim($ruta_base . ($ruta_padre ? $ruta_padre.'/' : '') . $nombre_carpeta, '/');
    if (!is_dir($ruta_global)) mkdir($ruta_global, 0777, true);

    // 3) Replica en cada usuario existente (si tienen su carpeta)
    $usuarios = $pdo->query("SELECT nombre FROM usuarios")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($usuarios as $u){
        $user_dir = rtrim($ruta_base . safe_name($u['nombre']), '/');
        if (!is_dir($user_dir)) continue; // por si falta
        $ruta_usuario = rtrim($user_dir . '/' . ($ruta_padre ? $ruta_padre.'/' : '') . $nombre_carpeta, '/');
        if (!is_dir($ruta_usuario)) mkdir($ruta_usuario, 0777, true);
    }

    echo json_encode(['ok'=>true,'msg'=>'Carpeta creada (BD + plantilla + usuarios).']);
    exit;
}

/* ELIMINAR (admin): solo registros; nunca modificar el sistema de archivos. */
if ($_SERVER['REQUEST_METHOD']==='DELETE') {
  if (empty($_SESSION['es_admin'])) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'msg'=>'No autorizado']);
    exit;
  }
  $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
  if ($id === false) {
    http_response_code(400);
    echo json_encode(['ok'=>false,'msg'=>'ID de carpeta inválido']);
    exit;
  }
  try {
    $pdo->beginTransaction();
    $raiz = $pdo->prepare("SELECT id FROM carpetas WHERE id=? FOR UPDATE");
    $raiz->execute([$id]);
    if ($raiz->fetchColumn() === false) {
      $pdo->rollBack();
      http_response_code(404);
      echo json_encode(['ok'=>false,'msg'=>'La carpeta no existe']);
      exit;
    }
    $raiz->closeCursor();
    $ids = idsSubarbol($pdo, $id);
    $borrarArchivos = $pdo->prepare("DELETE FROM archivos WHERE id_carpeta=?");
    $borrarCarpeta = $pdo->prepare("DELETE FROM carpetas WHERE id=?");
    $totalArchivos = 0;

    // InnoDB verifica la FK id_padre inmediatamente: primero los descendientes.
    foreach (array_reverse($ids) as $carpetaId) {
      $borrarArchivos->execute([$carpetaId]);
      $totalArchivos += $borrarArchivos->rowCount();
      $borrarCarpeta->execute([$carpetaId]);
      if ($borrarCarpeta->rowCount() !== 1) {
        throw new RuntimeException('No se pudo eliminar una carpeta del subárbol');
      }
    }
    $pdo->commit();
    echo json_encode([
      'ok'=>true,
      'msg'=>'Carpeta y subcarpetas eliminadas del gestor. Los archivos físicos permanecen en el servidor.',
      'ids_eliminados'=>$ids,
      'carpetas_eliminadas'=>count($ids),
      'registros_eliminados'=>$totalArchivos
    ]);
  } catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Error al eliminar carpeta: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok'=>false,'msg'=>'No se pudo eliminar la carpeta. Se canceló el borrado de registros.']);
  }
  exit;
}

/* ===================== RENOMBRAR (admin) ===================== */
/* PATCH { id, nombre } */
if ($_SERVER['REQUEST_METHOD']==='PATCH') {
    if (empty($_SESSION['es_admin'])) { http_response_code(401); echo json_encode(['ok'=>false,'msg'=>'No autorizado']); exit; }
    $d = json_decode(file_get_contents('php://input'), true);
    $id     = (int)($d['id'] ?? 0);
    $nuevo  = trim($d['nombre'] ?? '');

    if (!$id || $nuevo==='') { echo json_encode(['ok'=>false,'msg'=>'Datos incompletos']); exit; }

    $carp = getCarpeta($pdo, $id);
    if (!$carp) { echo json_encode(['ok'=>false,'msg'=>'Carpeta no encontrada']); exit; }

    $ruta_padre = $carp['id_padre'] ? obtenerRutaCompleta($pdo, $carp['id_padre']) : '';
    $oldName = safe_name($carp['nombre']);
    $newName = safe_name($nuevo);

    $oldRel = rtrim(($ruta_padre ? $ruta_padre.'/' : '') . $oldName, '/');
    $newRel = rtrim(($ruta_padre ? $ruta_padre.'/' : '') . $newName, '/');

    $oldAbsGlobal = rtrim($ruta_base . ($oldRel ? $oldRel : ''), '/');
    $newAbsGlobal = rtrim($ruta_base . ($newRel ? $newRel : ''), '/');

    if ($oldAbsGlobal === $newAbsGlobal) {
      echo json_encode(['ok'=>true,'msg'=>'Sin cambios']); exit;
    }

    // 1) Renombrar plantilla global si existe
    if (is_dir($oldAbsGlobal)) {
      if (is_dir($newAbsGlobal)) {
        echo json_encode(['ok'=>false,'msg'=>'Ya existe una carpeta con ese nombre en la plantilla global']); exit;
      }
      if (!@rename($oldAbsGlobal, $newAbsGlobal)) {
        echo json_encode(['ok'=>false,'msg'=>'No se pudo renombrar en la plantilla global']); exit;
      }
    }

    // 2) Renombrar en cada usuario (si existe esa ruta)
    $usuarios = $pdo->query("SELECT nombre FROM usuarios")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($usuarios as $u) {
      $user_dir = rtrim($ruta_base . safe_name($u['nombre']), '/');
      $oldU = rtrim($user_dir . '/' . $oldRel, '/');
      $newU = rtrim($user_dir . '/' . $newRel, '/');
      if (is_dir($oldU)) {
        // si ya existe el nuevo dir, no lo renombres para no chocar
        if (!is_dir($newU)) {
          @rename($oldU, $newU);
        }
        // Update rutas de archivos de ese usuario que empiecen con $oldU
        $sql = "UPDATE archivos SET ruta = REPLACE(ruta, ?, ?) WHERE ruta LIKE ?";
        $stU = $pdo->prepare($sql);
        $stU->execute([$oldU, $newU, $oldU.'%']);
      }
    }

    // 3) Actualizar nombre en BD
    $stUp = $pdo->prepare("UPDATE carpetas SET nombre=? WHERE id=?");
    $stUp->execute([$nuevo, $id]);

    // 4) (Opcional) Ajustar rutas que apunten a la plantilla global
    if (is_dir($newAbsGlobal)) {
      $sql = "UPDATE archivos SET ruta = REPLACE(ruta, ?, ?) WHERE ruta LIKE ?";
      $stG = $pdo->prepare($sql);
      $stG->execute([$oldAbsGlobal, $newAbsGlobal, $oldAbsGlobal.'%']);
    }

    echo json_encode(['ok'=>true,'msg'=>'Carpeta renombrada']);
    exit;
}

http_response_code(405);
echo json_encode(['ok'=>false,'msg'=>'Método no permitido']);
