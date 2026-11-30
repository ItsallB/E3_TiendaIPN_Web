<?php
// Prueba rápida de la conexión. Ábrelo en el navegador:
//   http://localhost/E3_TiendaIPN_Web/api/test_conexion.php
// Si todo está bien, muestra "Conexión OK" y cuántas filas hay por tabla.

require_once __DIR__ . '/conexion.php';

$tablas = ['roles', 'categorias', 'colores', 'metodos_pago', 'usuarios',
           'productos', 'carrito_items', 'pedidos', 'detalle_pedido',
           'movimientos_inventario'];

echo "<h1>Conexión OK a ipn_store</h1><ul>";
foreach ($tablas as $tabla) {
    $n = $pdo->query("SELECT COUNT(*) FROM `$tabla`")->fetchColumn();
    echo "<li>$tabla: $n filas</li>";
}
echo "</ul>";
echo "<p>Si ves 10 tablas con sus filas, la base está lista. Ahora puedes registrarte o entrar con las cuentas demo del README.</p>";
