<?php
// api/carrito.php — carrito de compras guardado en la base de datos.
//
// GET     lista los artículos del usuario con precios finales y totales
// POST    {codigo, cantidad}  agrega (o suma) un producto
// PATCH   {codigo, cantidad}  cambia la cantidad
// DELETE  ?codigo=IPN-001     quita un artículo
// DELETE  ?accion=vaciar      vacía el carrito
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$usuario = exigirSesion();
$metodo = $_SERVER['REQUEST_METHOD'];

function carritoActual($pdo, $idUsuario) {
    $stmt = $pdo->prepare('SELECT p.codigo AS id, p.nombre, p.precio, p.en_oferta, p.porcentaje_descuento, p.stock, p.imagen, c.cantidad
        FROM carrito_items c JOIN productos p ON p.id_producto = c.id_producto
        WHERE c.id_usuario = ? ORDER BY c.fecha_agregado');
    $stmt->execute([$idUsuario]);
    $items = [];
    $subtotal = 0.0;
    foreach ($stmt->fetchAll() as $fila) {
        $precioFinal = precioFinal($fila);
        $items[] = [
            'id'           => $fila['id'],
            'nombre'       => $fila['nombre'],
            'precio'       => (float) $fila['precio'],
            'precio_final' => $precioFinal,
            'en_oferta'    => (int) $fila['en_oferta'] === 1,
            'stock'        => (int) $fila['stock'],
            'imagen'       => $fila['imagen'],
            'cantidad'     => (int) $fila['cantidad'],
            'importe'      => round($precioFinal * (int) $fila['cantidad'], 2),
        ];
        $subtotal += $precioFinal * (int) $fila['cantidad'];
    }
    $subtotal = round($subtotal, 2);
    $iva = round($subtotal * 0.16, 2);
    return [
        'items'    => $items,
        'cantidad' => array_sum(array_column($items, 'cantidad')),
        'subtotal' => $subtotal,
        'iva'      => $iva,
        'total'    => round($subtotal + $iva, 2),
    ];
}

function buscarProducto($pdo, $codigo) {
    $stmt = $pdo->prepare('SELECT id_producto, codigo, stock FROM productos WHERE codigo = ? AND activo = 1');
    $stmt->execute([$codigo]);
    return $stmt->fetch();
}

if ($metodo === 'GET') {
    ok(carritoActual($pdo, $usuario['id_usuario']));
}

if ($metodo === 'DELETE' && ($_GET['accion'] ?? '') === 'vaciar') {
    $pdo->prepare('DELETE FROM carrito_items WHERE id_usuario = ?')->execute([$usuario['id_usuario']]);
    ok(['mensaje' => 'Carrito vaciado.']);
}

if ($metodo === 'DELETE') {
    $codigo = trim($_GET['codigo'] ?? '');
    $pdo->prepare('DELETE FROM carrito_items WHERE id_usuario = ? AND id_producto = (SELECT id_producto FROM productos WHERE codigo = ?)')
        ->execute([$usuario['id_usuario'], $codigo]);
    ok(carritoActual($pdo, $usuario['id_usuario']));
}

if ($metodo === 'POST' || $metodo === 'PATCH') {
    $datos = cuerpoJson();
    $codigo = trim($datos['codigo'] ?? '');
    $cantidad = (int) ($datos['cantidad'] ?? 0);
    if ($cantidad <= 0) {
        error(400, 'Ingresa una cantidad mayor que cero.');
    }
    $producto = buscarProducto($pdo, $codigo);
    if (!$producto) {
        error(404, 'Producto no encontrado o no disponible.');
    }
    $stmt = $pdo->prepare('SELECT cantidad FROM carrito_items WHERE id_usuario = ? AND id_producto = ?');
    $stmt->execute([$usuario['id_usuario'], $producto['id_producto']]);
    $actual = $stmt->fetch();
    $nuevaCantidad = $metodo === 'POST' ? ((int) ($actual['cantidad'] ?? 0) + $cantidad) : $cantidad;
    if ($nuevaCantidad > (int) $producto['stock']) {
        error(409, 'No hay más existencias disponibles.');
    }
    if ($actual) {
        $pdo->prepare('UPDATE carrito_items SET cantidad = ? WHERE id_usuario = ? AND id_producto = ?')
            ->execute([$nuevaCantidad, $usuario['id_usuario'], $producto['id_producto']]);
    } else {
        $pdo->prepare('INSERT INTO carrito_items (id_usuario, id_producto, cantidad) VALUES (?, ?, ?)')
            ->execute([$usuario['id_usuario'], $producto['id_producto'], $nuevaCantidad]);
    }
    ok(carritoActual($pdo, $usuario['id_usuario']));
}

error(405, 'Método no permitido.');
