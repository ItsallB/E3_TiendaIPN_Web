<?php
// POST api/subir_imagen.php — sube la imagen de un producto nuevo a imgs/.
// Recibe un campo de formulario "imagen" (multipart/form-data).
// Solo acepta PNG, JPG, JPEG, GIF y SVG de máximo 2 MB. El nombre del
// archivo se genera en el servidor para evitar colisiones y rutas raras.
// Responde con el nombre del archivo guardado, listo para crear el producto.
require_once __DIR__ . '/helpers.php';

$usuario = exigirRol(['Trabajador', 'Administrador']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    error(405, 'Método no permitido.');
}

if (empty($_FILES['imagen']) || $_FILES['imagen']['error'] !== UPLOAD_ERR_OK) {
    error(400, 'Selecciona una imagen válida.');
}

$archivo = $_FILES['imagen'];
if ($archivo['size'] > 2 * 1024 * 1024) {
    error(400, 'La imagen no debe pesar más de 2 MB.');
}

$extension = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
$permitidas = ['png', 'jpg', 'jpeg', 'gif', 'svg'];
if (!in_array($extension, $permitidas, true)) {
    error(400, 'Solo se permiten imágenes PNG, JPG, GIF o SVG.');
}

// Verificación extra para imágenes de mapa de bits (el SVG es texto).
if ($extension !== 'svg' && getimagesize($archivo['tmp_name']) === false) {
    error(400, 'El archivo no es una imagen válida.');
}

$nombre = 'prod_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
$destino = __DIR__ . '/../imgs/' . $nombre;
if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
    error(500, 'No se pudo guardar la imagen. Inténtalo de nuevo.');
}

ok(['mensaje' => 'Imagen subida.', 'imagen' => $nombre]);
