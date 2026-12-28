<?php
header('Content-Type: application/json');
$f = array_map('basename', glob(__DIR__.'/img/galeria/*.jpg') ?: []);
rsort($f);
echo json_encode($f);
