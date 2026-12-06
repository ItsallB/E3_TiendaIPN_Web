<?php
// api/pedidos.php — pedidos.
//
// POST   crea el pedido del carrito (checkout). Calcula subtotal, IVA 16 %
//        y total en el servidor, guarda el precio unitario de cada artículo,
//        descuenta el stock en una transacción, registra los movimientos de
//        VENTA (cantidad negativa) y vacía el carrito.
//        Si el método de pago es tarjeta, el pago simulado se considera
//        exitoso y el pedido nace PAGADO; en otro caso nace PENDIENTE.
// GET    ?accion=mis-pedidos  lista los pedidos del usuario con su detalle.
// GET    ?accion=todos        lista todos los pedidos (Trabajador/Admin).
// PATCH  {id_pedido, estado}  cambia el estado (Trabajador/Admin). Al
//        cancelar se devuelve el stock; al reactivar se descuenta otra vez.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$usuario = exigirSesion();
$metodo = $_SERVER['REQUEST_METHOD'];

function completarPedidos($pdo, $pedidos) {
    foreach ($pedidos as &$pedido) {
        $pedido['id_pedido'] = (int) $pedido['id_pedido'];
        $pedido['subtotal'] = (float) $pedido['subtotal'];
        $pedido['iva'] = (float) $pedido['iva'];
        $pedido['total'] = (float) $pedido['total'];
        $stmt = $pdo->prepare('SELECT pr.codigo, pr.nombre, d.cantidad, d.precio_unitario
            FROM detalle_pedido d JOIN productos pr ON pr.id_producto = d.id_producto
            WHERE d.id_pedido = ?');
        $stmt->execute([$pedido['id_pedido']]);
        $pedido['detalle'] = $stmt->fetchAll();
        foreach ($pedido['detalle'] as &$linea) {
            $linea['cantidad'] = (int) $linea['cantidad'];
            $linea['precio_unitario'] = (float) $linea['precio_unitario'];
        }
    }
    return $pedidos;
}

if ($metodo === 'GET' && ($_GET['accion'] ?? '') === 'mis-pedidos') {
    $stmt = $pdo->prepare('SELECT p.id_pedido, p.fecha_pedido, p.estado, p.subtotal, p.iva, p.total, m.nombre AS metodo_pago
        FROM pedidos p JOIN metodos_pago m ON m.id_metodo_pago = p.id_metodo_pago
        WHERE p.id_usuario = ? ORDER BY p.fecha_pedido DESC');
    $stmt->execute([$usuario['id_usuario']]);
    ok(['pedidos' => completarPedidos($pdo, $stmt->fetchAll())]);
}

if ($metodo === 'GET' && ($_GET['accion'] ?? '') === 'todos') {
    exigirRol(['Trabajador', 'Administrador']);
    $stmt = $pdo->query('SELECT p.id_pedido, p.fecha_pedido, p.estado, p.direccion, p.ciudad, p.codigo_postal,
            p.subtotal, p.iva, p.total, m.nombre AS metodo_pago,
            u.nombre_completo AS cliente, u.correo AS cliente_correo
        FROM pedidos p
        JOIN metodos_pago m ON m.id_metodo_pago = p.id_metodo_pago
        JOIN usuarios u ON u.id_usuario = p.id_usuario
        ORDER BY p.fecha_pedido DESC');
    ok(['pedidos' => completarPedidos($pdo, $stmt->fetchAll())]);
}

if ($metodo === 'PATCH') {
    $trabajador = exigirRol(['Trabajador', 'Administrador']);
    $datos = cuerpoJson();
    $idPedido = (int) ($datos['id_pedido'] ?? 0);
    $estado = strtoupper(trim($datos['estado'] ?? ''));
    $estados = ['PENDIENTE', 'PAGADO', 'ENVIADO', 'ENTREGADO', 'CANCELADO'];
    if ($idPedido <= 0 || !in_array($estado, $estados, true)) {
        error(400, 'Selecciona un pedido y un estado válido.');
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT id_pedido, estado FROM pedidos WHERE id_pedido = ? FOR UPDATE');
        $stmt->execute([$idPedido]);
        $pedido = $stmt->fetch();
        if (!$pedido) {
            $pdo->rollBack();
            error(404, 'Pedido no encontrado.');
        }
        $estadoAnterior = $pedido['estado'];
        if ($estadoAnterior !== $estado && ($estadoAnterior === 'CANCELADO' || $estado === 'CANCELADO')) {
            $stmt = $pdo->prepare('SELECT d.id_producto, d.cantidad, p.nombre, p.stock
                FROM detalle_pedido d JOIN productos p ON p.id_producto = d.id_producto
                WHERE d.id_pedido = ? FOR UPDATE');
            $stmt->execute([$idPedido]);
            $lineas = $stmt->fetchAll();
            foreach ($lineas as $linea) {
                if ($estado === 'CANCELADO') {
                    $pdo->prepare('UPDATE productos SET stock = stock + ? WHERE id_producto = ?')
                        ->execute([(int) $linea['cantidad'], $linea['id_producto']]);
                    $pdo->prepare('INSERT INTO movimientos_inventario (id_producto, id_usuario, tipo, cantidad) VALUES (?, ?, ?, ?)')
                        ->execute([$linea['id_producto'], $trabajador['id_usuario'], 'AJUSTE', (int) $linea['cantidad']]);
                } else {
                    if ((int) $linea['cantidad'] > (int) $linea['stock']) {
                        $pdo->rollBack();
                        error(409, 'No hay existencias suficientes de ' . $linea['nombre'] . ' para reactivar el pedido.');
                    }
                    $pdo->prepare('UPDATE productos SET stock = stock - ? WHERE id_producto = ?')
                        ->execute([(int) $linea['cantidad'], $linea['id_producto']]);
                    $pdo->prepare('INSERT INTO movimientos_inventario (id_producto, id_usuario, tipo, cantidad) VALUES (?, ?, ?, ?)')
                        ->execute([$linea['id_producto'], $trabajador['id_usuario'], 'VENTA', -(int) $linea['cantidad']]);
                }
            }
        }
        $pdo->prepare('UPDATE pedidos SET estado = ? WHERE id_pedido = ?')->execute([$estado, $idPedido]);
        $pdo->commit();
        ok(['mensaje' => 'Estado del pedido actualizado.', 'id_pedido' => $idPedido, 'estado' => $estado]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error(500, 'No se pudo actualizar el estado del pedido.');
    }
}

if ($metodo === 'POST') {
    $datos = cuerpoJson();
    $metodoPago = trim($datos['metodo_pago'] ?? '');
    $direccion  = trim($datos['direccion'] ?? '');
    $ciudad     = trim($datos['ciudad'] ?? '');
    $cp         = trim($datos['codigo_postal'] ?? '');

    if ($metodoPago === '' || $direccion === '' || $ciudad === '' || $cp === '') {
        error(400, 'Completa el método de pago y la dirección de entrega.');
    }
    if (!preg_match('/^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑ\s.,#-]{8,}$/', $direccion)) {
        error(400, 'Ingresa una dirección válida.');
    }
    if (!preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{3,}$/', $ciudad)) {
        error(400, 'Ingresa una ciudad válida.');
    }
    if (!preg_match('/^\d{5}$/', $cp)) {
        error(400, 'Usa 5 dígitos para el código postal.');
    }

    try {
        $stmt = $pdo->prepare('SELECT id_metodo_pago, nombre FROM metodos_pago WHERE nombre = ?');
        $stmt->execute([$metodoPago]);
        $pago = $stmt->fetch();
        if (!$pago) {
            error(400, 'Método de pago no válido.');
        }

        $pdo->beginTransaction();

        // Carrito con bloqueo para que el stock no cambie a mitad del pedido.
        $stmt = $pdo->prepare('SELECT p.id_producto, p.codigo, p.nombre, p.precio, p.en_oferta, p.porcentaje_descuento, p.stock, c.cantidad
            FROM carrito_items c JOIN productos p ON p.id_producto = c.id_producto
            WHERE c.id_usuario = ? FOR UPDATE');
        $stmt->execute([$usuario['id_usuario']]);
        $items = $stmt->fetchAll();
        if (!$items) {
            $pdo->rollBack();
            error(400, 'Tu carrito está vacío.');
        }

        $subtotal = 0.0;
        foreach ($items as $item) {
            if ((int) $item['cantidad'] > (int) $item['stock']) {
                $pdo->rollBack();
                error(409, 'Ya no hay suficientes existencias de ' . $item['nombre'] . '.');
            }
            $subtotal += precioFinal($item) * (int) $item['cantidad'];
        }
        $subtotal = round($subtotal, 2);
        $iva = round($subtotal * 0.16, 2);
        $total = round($subtotal + $iva, 2);
        $estado = ($pago['nombre'] === 'Tarjeta') ? 'PAGADO' : 'PENDIENTE';

        $stmt = $pdo->prepare('INSERT INTO pedidos (id_usuario, id_metodo_pago, direccion, ciudad, codigo_postal, subtotal, iva, total, estado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$usuario['id_usuario'], $pago['id_metodo_pago'], $direccion, $ciudad, $cp, $subtotal, $iva, $total, $estado]);
        $idPedido = (int) $pdo->lastInsertId();

        foreach ($items as $item) {
            $precioUnitario = precioFinal($item);
            $pdo->prepare('INSERT INTO detalle_pedido (id_pedido, id_producto, cantidad, precio_unitario) VALUES (?, ?, ?, ?)')
                ->execute([$idPedido, $item['id_producto'], (int) $item['cantidad'], $precioUnitario]);
            $pdo->prepare('UPDATE productos SET stock = stock - ? WHERE id_producto = ?')
                ->execute([(int) $item['cantidad'], $item['id_producto']]);
            $pdo->prepare('INSERT INTO movimientos_inventario (id_producto, id_usuario, tipo, cantidad) VALUES (?, ?, ?, ?)')
                ->execute([$item['id_producto'], $usuario['id_usuario'], 'VENTA', -(int) $item['cantidad']]);
        }

        $pdo->prepare('DELETE FROM carrito_items WHERE id_usuario = ?')->execute([$usuario['id_usuario']]);
        $pdo->commit();

        ok([
            'mensaje'   => 'Pedido creado correctamente.',
            'id_pedido' => $idPedido,
            'folio'     => 'IPN-' . str_pad((string) $idPedido, 6, '0', STR_PAD_LEFT),
            'total'     => $total,
            'estado'    => $estado,
        ]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error(500, 'No se pudo crear el pedido. Inténtalo de nuevo.');
    }
}

error(405, 'Método no permitido.');
