<?php
// 1) Escribe aquí una clave de al menos 8 caracteres
const CLAVE = '';
session_start();
$dir = __DIR__.'/img/galeria';
if (!is_dir($dir)) mkdir($dir, 0755, true);
if (empty($_SESSION['t'])) $_SESSION['t'] = bin2hex(random_bytes(16));
$msg = '';
if (strlen(CLAVE) < 8) exit('Primero escribe una clave de 8 o más caracteres en subir.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($_SESSION['t'], $_POST['t'] ?? '')) exit('Sesión vencida o fotos demasiado pesadas. Vuelve a cargar la página.');
  if (isset($_POST['clave'])) {
    if (hash_equals(CLAVE, $_POST['clave'])) { session_regenerate_id(true); $_SESSION['ok'] = true; }
    else { sleep(3); $msg = 'Clave incorrecta'; }
  } elseif (!empty($_SESSION['ok']) && isset($_POST['borrar'])) {
    $f = $dir.'/'.basename($_POST['borrar']);
    if (is_file($f)) unlink($f);
    $msg = 'Foto borrada';
  } elseif (!empty($_SESSION['ok']) && !empty($_FILES['foto']['tmp_name'])) {
    $tmp = $_FILES['foto']['tmp_name'];
    $i = @getimagesize($tmp);
    if ($i && in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG]) && $i[0]*$i[1] <= 25000000) {
      $im = imagecreatefromstring(file_get_contents($tmp));
      if ($i[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = @exif_read_data($tmp)['Orientation'] ?? 1;
        $g = [3=>180, 6=>-90, 8=>90][$o] ?? 0;
        if ($g) $im = imagerotate($im, $g, 0);
      }
      if (imagesx($im) > 1200) $im = imagescale($im, 1200);
      imagejpeg($im, $dir.'/'.date('Ymd-His').'-'.bin2hex(random_bytes(4)).'.jpg', 82);
      $msg = 'Foto subida';
    } else $msg = 'Usa una foto JPG o PNG de hasta 25 megapíxeles';
  } else $msg = 'No se recibió la foto (quizá pesa demasiado)';
}
$t = $_SESSION['t'];
?><!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Subir fotos</title>
<body style="font:16px system-ui;max-width:480px;margin:30px auto;padding:0 16px">
<h1>Fotos de la galería</h1><p><?= $msg ?></p>
<?php if (empty($_SESSION['ok'])): ?>
<form method="post"><input type="hidden" name="t" value="<?= $t ?>"><input type="password" name="clave" placeholder="Clave" required> <button>Entrar</button></form>
<?php else: ?>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="t" value="<?= $t ?>"><input type="file" name="foto" accept="image/jpeg,image/png" required> <button>Subir</button></form>
<?php foreach (glob($dir.'/*.jpg') as $f): $n = basename($f); ?>
<form method="post" style="margin-top:16px"><input type="hidden" name="t" value="<?= $t ?>"><img src="img/galeria/<?= htmlspecialchars($n) ?>" width="160" alt=""> <button name="borrar" value="<?= htmlspecialchars($n) ?>">Borrar</button></form>
<?php endforeach; endif; ?>
<p><a href="index.html">Ver la página</a></p>
