<?php
// GET api/catalogos.php?tipo=categorias
// GET api/catalogos.php?tipo=colores
// GET api/catalogos.php?tipo=metodos_pago
// Sirve para llenar listas de los formularios.

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$tipo = '';
if (isset($_GET['tipo'])) {
    $tipo = $_GET['tipo'];
}

// Solo se permiten estas tres tablas. El nombre de la tabla no viene
// directo del usuario, por eso se elige con if.
if ($tipo == 'categorias') {
    $sql = 'SELECT id_categoria AS id, nombre FROM categorias ORDER BY nombre';
} else if ($tipo == 'colores') {
    $sql = 'SELECT id_color AS id, nombre FROM colores ORDER BY nombre';
} else if ($tipo == 'metodos_pago') {
    $sql = 'SELECT id_metodo_pago AS id, nombre FROM metodos_pago ORDER BY nombre';
} else {
    error(400, 'Tipo de catálogo no válido.');
}

$resultado = mysqli_query($conexion, $sql);
if ($resultado == false) {
    error(500, 'No se pudo leer el catálogo. Inténtalo de nuevo.');
}
$items = array();
while ($fila = mysqli_fetch_assoc($resultado)) {
    $item = array();
    $item['id'] = (int) $fila['id'];
    $item['nombre'] = $fila['nombre'];
    $items[] = $item;
}

ok(array('items' => $items));
