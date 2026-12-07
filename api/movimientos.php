<?php
// GET api/movimientos.php
// Historial de movimientos de inventario. Solo Trabajador o Administrador.

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$usuario = exigirRol(array('Trabajador', 'Administrador'));

$sql = 'SELECT m.id_movimiento, p.codigo, p.nombre AS producto,
        u.nombre_completo AS usuario, m.tipo, m.cantidad, m.fecha_movimiento
        FROM movimientos_inventario m
        JOIN productos p ON p.id_producto = m.id_producto
        JOIN usuarios u ON u.id_usuario = m.id_usuario
        ORDER BY m.fecha_movimiento DESC, m.id_movimiento DESC
        LIMIT 100';

$resultado = mysqli_query($conexion, $sql);
if ($resultado == false) {
    error(500, 'No se pudieron leer los movimientos. Inténtalo de nuevo.');
}
$movimientos = array();
while ($fila = mysqli_fetch_assoc($resultado)) {
    $fila['id_movimiento'] = (int) $fila['id_movimiento'];
    $fila['cantidad'] = (int) $fila['cantidad'];
    $movimientos[] = $fila;
}

ok(array('movimientos' => $movimientos));
