<?php
// POST api/subir_imagen.php
// Sube la imagen de un producto a la carpeta imgs/.
// Solo Trabajador o Administrador. Máximo 2 MB.

require_once __DIR__ . '/helpers.php';

$usuario = exigirRol(array('Trabajador', 'Administrador'));

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    error(405, 'Método no permitido.');
}

if (!isset($_FILES['imagen']) || $_FILES['imagen']['error'] != UPLOAD_ERR_OK) {
    error(400, 'Selecciona una imagen válida.');
}

$archivo = $_FILES['imagen'];
if ($archivo['size'] > 2 * 1024 * 1024) {
    error(400, 'La imagen no debe pesar más de 2 MB.');
}

$extension = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
$permitidas = array('png', 'jpg', 'jpeg', 'gif', 'svg');
if (!in_array($extension, $permitidas)) {
    error(400, 'Solo se permiten imágenes PNG, JPG, GIF o SVG.');
}

// PNG/JPG/GIF deben ser imagen de verdad. SVG es texto, por eso se salta.
if ($extension != 'svg' && getimagesize($archivo['tmp_name']) == false) {
    error(400, 'El archivo no es una imagen válida.');
}

// Nombre nuevo para que no se repita con otra imagen.
// Ejemplo: prod_20261207080000_a1b2c3d4.png
$nombre = 'prod_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
$destino = __DIR__ . '/../imgs/' . $nombre;

if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
    error(500, 'No se pudo guardar la imagen. Inténtalo de nuevo.');
}

$respuesta = array();
$respuesta['mensaje'] = 'Imagen subida.';
$respuesta['imagen'] = $nombre;
ok($respuesta);
