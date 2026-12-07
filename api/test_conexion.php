<?php
// Prueba rápida de la conexión. Ábrelo en el navegador:
//   http://localhost/E3_TiendaIPN_Web/api/test_conexion.php
// Si todo está bien, muestra "Conexión OK" y cuántas filas hay por tabla.

require_once __DIR__ . '/conexion.php';

$tablas = array(
    'roles', 'categorias', 'colores', 'metodos_pago', 'usuarios',
    'productos', 'carrito_items', 'pedidos', 'detalle_pedido',
    'movimientos_inventario'
);

echo '<h1>Conexión OK a ipn_store</h1><ul>';
for ($i = 0; $i < count($tablas); $i++) {
    $tabla = $tablas[$i];
    $sql = "SELECT COUNT(*) AS total FROM `$tabla`";
    $resultado = mysqli_query($conexion, $sql);
    if ($resultado == false) {
        die('No se pudo leer la tabla ' . $tabla . '.');
    }
    $fila = mysqli_fetch_assoc($resultado);
    $n = $fila['total'];
    echo "<li>$tabla: $n filas</li>";
}
echo '</ul>';
echo '<p>Si ves 10 tablas con sus filas, la base está lista. Ahora puedes registrarte o entrar con las cuentas demo del README.</p>';
