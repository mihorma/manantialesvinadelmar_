<?php
// Usuarios y testimonios. Requiere PHP 7.4 o superior y permiso de escritura en /datos.
ini_set('display_errors', '0');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
ini_set('session.gc_maxlifetime', '900');
ini_set('session.use_strict_mode', '1');
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
const DURACION = 900; // 15 minutos sin actividad

function responder($datos, $codigo = 200) { http_response_code($codigo); echo json_encode($datos, JSON_UNESCAPED_UNICODE); exit; }
function error($msg, $codigo = 400) { responder(['error' => $msg], $codigo); }

// Los datos se guardan en archivos .php que empiezan con exit: no se pueden leer desde el navegador
const GUARDA = "<?php exit; ?>\n";
function ruta($n) { return __DIR__ . "/datos/$n.php"; }
function leer($n) {
  $t = @file_get_contents(ruta($n));
  return $t === false ? [] : (json_decode(substr($t, strlen(GUARDA)), true) ?: []);
}
function guardar($n, $d) {
  if (@file_put_contents(ruta($n), GUARDA . json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX) === false)
    error('No se pudo guardar. Revisa los permisos de la carpeta datos.', 500);
}

if (!is_dir(__DIR__ . '/datos')) @mkdir(__DIR__ . '/datos', 0750);
$candado = @fopen(__DIR__ . '/datos/.candado', 'c');
if (!$candado) error('No se pudo escribir en la carpeta datos.', 500);
flock($candado, LOCK_EX);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) error('Solicitud no válida.', 405);
$in = json_decode(file_get_contents('php://input', false, null, 0, 60000), true);
if (!is_array($in)) error('Solicitud no válida.');
function campo($k, $max = 3000) {
  global $in;
  $v = isset($in[$k]) && is_string($in[$k]) ? trim($in[$k]) : '';
  return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
}
function claveValida($k) { $p = campo($k, 200); if (strlen($p) < 8) error('La contraseña debe tener al menos 8 caracteres.'); return password_hash($p, PASSWORD_DEFAULT); }

$accion = campo('accion', 30);
$usuarios = leer('usuarios');

// ---- Público: enviar testimonio ----
if ($accion === 'enviar') {
  if (campo('web') !== '') responder(['ok' => true]); // trampa para robots
  $t = ['id' => bin2hex(random_bytes(8)), 'fecha' => date('c')];
  foreach (['nombre','edad','telefono','correo','tiempo','tipo','relacion','inicio','antes','momento','detalle','testimonio','contacto','publicar'] as $k) $t[$k] = campo($k);
  if ($t['nombre'] === '' || $t['telefono'] === '' || $t['testimonio'] === '') error('Completa nombre, teléfono y testimonio.');
  if (campo('acepto') !== 'si') error('Debes autorizar el uso de tus datos.');
  $lista = leer('testimonios');
  if (count($lista) >= 2000) error('No se pueden recibir más testimonios por ahora.', 503);
  $lista[] = $t;
  guardar('testimonios', $lista);
  responder(['ok' => true]);
}

// ---- Ingreso ----
if ($accion === 'ingresar') {
  $u = strtolower(campo('usuario', 25)); $p = campo('clave', 200);
  if (!$usuarios) { // Primera vez: se crea la cuenta admin con la clave que se escriba
    if ($u !== 'admin') error('Primera vez: ingresa como "admin" y elige una contraseña.');
    $usuarios = ['admin' => claveValida('clave')];
    guardar('usuarios', $usuarios);
  }
  if (!isset($usuarios[$u]) || !password_verify($p, $usuarios[$u])) { flock($candado, LOCK_UN); sleep(1); error('Usuario o contraseña incorrectos.', 401); }
  session_regenerate_id(true);
  $_SESSION = ['usuario' => $u, 'visto' => time()];
  responder(['usuario' => $u]);
}
if ($accion === 'salir') { $_SESSION = []; session_destroy(); responder(['ok' => true]); }

// ---- Desde aquí, solo usuarios con sesión ----
$yo = $_SESSION['usuario'] ?? '';
if (!isset($usuarios[$yo]) || time() - ($_SESSION['visto'] ?? 0) > DURACION) { $_SESSION = []; session_destroy(); error('Sesión expirada.', 401); }
$_SESSION['visto'] = time();

switch ($accion) {
  case 'sesion': responder(['usuario' => $yo]);
  case 'usuarios': responder(['usuarios' => array_map('strval', array_keys($usuarios))]);
  case 'crear':
    $u = strtolower(campo('usuario', 25));
    if (!preg_match('/^[a-z0-9_.-]{3,25}$/', $u)) error('Usa entre 3 y 25 caracteres (letras, números, punto o guion).');
    if (isset($usuarios[$u])) error('Ese usuario ya existe.');
    $usuarios[$u] = claveValida('clave'); guardar('usuarios', $usuarios); responder(['ok' => true]);
  case 'clave':
    $u = campo('usuario', 25);
    if (!isset($usuarios[$u])) error('El usuario no existe.');
    $usuarios[$u] = claveValida('clave'); guardar('usuarios', $usuarios); responder(['ok' => true]);
  case 'eliminar':
    $u = campo('usuario', 25);
    if ($u === 'admin' || $u === $yo) error('No se puede eliminar esa cuenta.');
    unset($usuarios[$u]); guardar('usuarios', $usuarios); responder(['ok' => true]);
  case 'testimonios': responder(['testimonios' => array_reverse(leer('testimonios'))]);
  case 'borrar':
    $id = campo('id', 40);
    guardar('testimonios', array_values(array_filter(leer('testimonios'), fn($t) => $t['id'] !== $id)));
    responder(['ok' => true]);
}
error('Acción desconocida.');
