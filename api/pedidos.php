<?php
// api/pedidos.php — pedidos de la tienda.
//
// GET ?accion=mis-pedidos  pedidos del usuario con sesión
// GET ?accion=todos        todos los pedidos (Trabajador/Admin)
// PATCH                    cambia el estado (Trabajador/Admin)
// POST                     crea el pedido desde el carrito (checkout)

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$usuario = exigirSesion();
$metodo = $_SERVER['REQUEST_METHOD'];

// A cada pedido le agrega su detalle: productos, cantidades y precios.
function completarPedidos($conexion, $pedidos) {
    for ($i = 0; $i < count($pedidos); $i++) {
        $pedidos[$i]['id_pedido'] = (int) $pedidos[$i]['id_pedido'];
        $pedidos[$i]['subtotal'] = (float) $pedidos[$i]['subtotal'];
        $pedidos[$i]['iva'] = (float) $pedidos[$i]['iva'];
        $pedidos[$i]['total'] = (float) $pedidos[$i]['total'];

        $sql = 'SELECT pr.codigo, pr.nombre, d.cantidad, d.precio_unitario
                FROM detalle_pedido d
                JOIN productos pr ON pr.id_producto = d.id_producto
                WHERE d.id_pedido = ?';
        $consulta = ejecutarConsulta($conexion, $sql, 'i', array($pedidos[$i]['id_pedido']));
        $detalle = array();
        if ($consulta != false) {
            $resultado = mysqli_stmt_get_result($consulta);
            while ($linea = mysqli_fetch_assoc($resultado)) {
                $linea['cantidad'] = (int) $linea['cantidad'];
                $linea['precio_unitario'] = (float) $linea['precio_unitario'];
                $detalle[] = $linea;
            }
        }
        $pedidos[$i]['detalle'] = $detalle;
    }
    return $pedidos;
}

// 1. GET mis-pedidos: solo los pedidos del usuario actual.
if ($metodo == 'GET' && isset($_GET['accion']) && $_GET['accion'] == 'mis-pedidos') {
    $sql = 'SELECT p.id_pedido, p.fecha_pedido, p.estado, p.subtotal,
            p.iva, p.total, m.nombre AS metodo_pago
            FROM pedidos p
            JOIN metodos_pago m ON m.id_metodo_pago = p.id_metodo_pago
            WHERE p.id_usuario = ?
            ORDER BY p.fecha_pedido DESC';
    $consulta = ejecutarConsulta($conexion, $sql, 'i', array($usuario['id_usuario']));
    if ($consulta == false) {
        error(500, 'No se pudieron leer tus pedidos. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $pedidos = array();
    while ($fila = mysqli_fetch_assoc($resultado)) {
        $pedidos[] = $fila;
    }
    ok(array('pedidos' => completarPedidos($conexion, $pedidos)));
}

// 2. GET todos: para Trabajador o Administrador.
if ($metodo == 'GET' && isset($_GET['accion']) && $_GET['accion'] == 'todos') {
    exigirRol(array('Trabajador', 'Administrador'));

    $sql = 'SELECT p.id_pedido, p.fecha_pedido, p.estado, p.direccion,
            p.ciudad, p.codigo_postal, p.subtotal, p.iva, p.total,
            m.nombre AS metodo_pago,
            u.nombre_completo AS cliente, u.correo AS cliente_correo
            FROM pedidos p
            JOIN metodos_pago m ON m.id_metodo_pago = p.id_metodo_pago
            JOIN usuarios u ON u.id_usuario = p.id_usuario
            ORDER BY p.fecha_pedido DESC';
    $resultado = mysqli_query($conexion, $sql);
    if ($resultado == false) {
        error(500, 'No se pudieron leer los pedidos. Inténtalo de nuevo.');
    }
    $pedidos = array();
    while ($fila = mysqli_fetch_assoc($resultado)) {
        $pedidos[] = $fila;
    }
    ok(array('pedidos' => completarPedidos($conexion, $pedidos)));
}

// 3. PATCH: cambiar estado. Al cancelar se devuelve el stock.
//    Al reactivar un cancelado se vuelve a descontar.
if ($metodo == 'PATCH') {
    $trabajador = exigirRol(array('Trabajador', 'Administrador'));
    $datos = cuerpoJson();
    $idPedido = 0;
    if (isset($datos['id_pedido'])) {
        $idPedido = (int) $datos['id_pedido'];
    }
    $estado = strtoupper(textoDato($datos, 'estado'));
    $estados = array('PENDIENTE', 'PAGADO', 'ENVIADO', 'ENTREGADO', 'CANCELADO');
    if ($idPedido <= 0 || !in_array($estado, $estados)) {
        error(400, 'Selecciona un pedido y un estado válido.');
    }

    // Transacción: o se guardan todos los cambios, o ninguno.
    mysqli_begin_transaction($conexion);

    $sql = 'SELECT id_pedido, estado FROM pedidos WHERE id_pedido = ? FOR UPDATE';
    $consulta = ejecutarConsulta($conexion, $sql, 'i', array($idPedido));
    if ($consulta == false) {
        mysqli_rollback($conexion);
        error(500, 'No se pudo actualizar el estado del pedido.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $pedido = mysqli_fetch_assoc($resultado);
    if ($pedido == null) {
        mysqli_rollback($conexion);
        error(404, 'Pedido no encontrado.');
    }

    $estadoAnterior = $pedido['estado'];
    $hayCambioDeStock = false;
    if ($estadoAnterior != $estado) {
        if ($estadoAnterior == 'CANCELADO' || $estado == 'CANCELADO') {
            $hayCambioDeStock = true;
        }
    }

    if ($hayCambioDeStock) {
        $sql = 'SELECT d.id_producto, d.cantidad, p.nombre, p.stock
                FROM detalle_pedido d
                JOIN productos p ON p.id_producto = d.id_producto
                WHERE d.id_pedido = ? FOR UPDATE';
        $consulta = ejecutarConsulta($conexion, $sql, 'i', array($idPedido));
        if ($consulta == false) {
            mysqli_rollback($conexion);
            error(500, 'No se pudo actualizar el estado del pedido.');
        }
        $resultado = mysqli_stmt_get_result($consulta);
        $lineas = array();
        while ($linea = mysqli_fetch_assoc($resultado)) {
            $lineas[] = $linea;
        }

        for ($i = 0; $i < count($lineas); $i++) {
            $linea = $lineas[$i];
            $cantidad = (int) $linea['cantidad'];

            if ($estado == 'CANCELADO') {
                // Cancelar: regresa el stock y registra AJUSTE positivo.
                $sql = 'UPDATE productos SET stock = stock + ? WHERE id_producto = ?';
                $valores = array($cantidad, $linea['id_producto']);
                $consulta = ejecutarConsulta($conexion, $sql, 'ii', $valores);
                if ($consulta == false) {
                    mysqli_rollback($conexion);
                    error(500, 'No se pudo actualizar el estado del pedido.');
                }

                $sql = 'INSERT INTO movimientos_inventario
                        (id_producto, id_usuario, tipo, cantidad)
                        VALUES (?, ?, ?, ?)';
                $tipo = 'AJUSTE';
                $valores = array($linea['id_producto'], $trabajador['id_usuario'], $tipo, $cantidad);
                $consulta = ejecutarConsulta($conexion, $sql, 'iisi', $valores);
                if ($consulta == false) {
                    mysqli_rollback($conexion);
                    error(500, 'No se pudo actualizar el estado del pedido.');
                }
            } else {
                // Reactivar: primero revisar que sí haya stock.
                if ($cantidad > (int) $linea['stock']) {
                    mysqli_rollback($conexion);
                    error(409, 'No hay existencias suficientes de ' . $linea['nombre'] . ' para reactivar el pedido.');
                }

                $sql = 'UPDATE productos SET stock = stock - ? WHERE id_producto = ?';
                $valores = array($cantidad, $linea['id_producto']);
                $consulta = ejecutarConsulta($conexion, $sql, 'ii', $valores);
                if ($consulta == false) {
                    mysqli_rollback($conexion);
                    error(500, 'No se pudo actualizar el estado del pedido.');
                }

                $sql = 'INSERT INTO movimientos_inventario
                        (id_producto, id_usuario, tipo, cantidad)
                        VALUES (?, ?, ?, ?)';
                $tipo = 'VENTA';
                $cantidadNegativa = -$cantidad;
                $valores = array($linea['id_producto'], $trabajador['id_usuario'], $tipo, $cantidadNegativa);
                $consulta = ejecutarConsulta($conexion, $sql, 'iisi', $valores);
                if ($consulta == false) {
                    mysqli_rollback($conexion);
                    error(500, 'No se pudo actualizar el estado del pedido.');
                }
            }
        }
    }

    $sql = 'UPDATE pedidos SET estado = ? WHERE id_pedido = ?';
    $valores = array($estado, $idPedido);
    $consulta = ejecutarConsulta($conexion, $sql, 'si', $valores);
    if ($consulta == false) {
        mysqli_rollback($conexion);
        error(500, 'No se pudo actualizar el estado del pedido.');
    }

    mysqli_commit($conexion);

    $respuesta = array();
    $respuesta['mensaje'] = 'Estado del pedido actualizado.';
    $respuesta['id_pedido'] = $idPedido;
    $respuesta['estado'] = $estado;
    ok($respuesta);
}

// 4. POST: crear el pedido desde el carrito. Pago solo con tarjeta simulada.
if ($metodo == 'POST') {
    $datos = cuerpoJson();
    $metodoPago = textoDato($datos, 'metodo_pago');
    $direccion = textoDato($datos, 'direccion');
    $ciudad = textoDato($datos, 'ciudad');
    $cp = textoDato($datos, 'codigo_postal');

    if ($metodoPago != 'Tarjeta' || $direccion == '' || $ciudad == '' || $cp == '') {
        error(400, 'El pago debe ser con tarjeta y debes completar la dirección de entrega.');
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

    // Buscar el método de pago Tarjeta en la BD.
    $sql = 'SELECT id_metodo_pago, nombre FROM metodos_pago WHERE nombre = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($metodoPago));
    if ($consulta == false) {
        error(500, 'No se pudo crear el pedido. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $pago = mysqli_fetch_assoc($resultado);
    if ($pago == null) {
        error(400, 'Método de pago no válido.');
    }

    // Transacción: pedido, detalle, stock, movimientos y vaciar carrito
    // se guardan todos juntos, o no se guarda nada.
    mysqli_begin_transaction($conexion);

    $sql = 'SELECT p.id_producto, p.codigo, p.nombre, p.precio, p.en_oferta,
            p.porcentaje_descuento, p.stock, c.cantidad
            FROM carrito_items c
            JOIN productos p ON p.id_producto = c.id_producto
            WHERE c.id_usuario = ? FOR UPDATE';
    $consulta = ejecutarConsulta($conexion, $sql, 'i', array($usuario['id_usuario']));
    if ($consulta == false) {
        mysqli_rollback($conexion);
        error(500, 'No se pudo crear el pedido. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $items = array();
    while ($item = mysqli_fetch_assoc($resultado)) {
        $items[] = $item;
    }
    if (count($items) == 0) {
        mysqli_rollback($conexion);
        error(400, 'Tu carrito está vacío.');
    }

    // Revisar stock y calcular subtotal con precios de la BD.
    $subtotal = 0;
    for ($i = 0; $i < count($items); $i++) {
        if ((int) $items[$i]['cantidad'] > (int) $items[$i]['stock']) {
            mysqli_rollback($conexion);
            error(409, 'Ya no hay suficientes existencias de ' . $items[$i]['nombre'] . '.');
        }
        $subtotal = $subtotal + (precioFinal($items[$i]) * (int) $items[$i]['cantidad']);
    }
    $subtotal = round($subtotal, 2);
    $iva = round($subtotal * 0.16, 2);
    $total = round($subtotal + $iva, 2);
    $estado = 'PAGADO';

    // Guardar el pedido.
    $sql = 'INSERT INTO pedidos
            (id_usuario, id_metodo_pago, direccion, ciudad, codigo_postal,
             subtotal, iva, total, estado)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $valores = array(
        $usuario['id_usuario'], $pago['id_metodo_pago'], $direccion, $ciudad,
        $cp, $subtotal, $iva, $total, $estado
    );
    $consulta = ejecutarConsulta($conexion, $sql, 'iisssddds', $valores);
    if ($consulta == false) {
        mysqli_rollback($conexion);
        error(500, 'No se pudo crear el pedido. Inténtalo de nuevo.');
    }
    $idPedido = (int) mysqli_insert_id($conexion);

    // Por cada producto: detalle, descontar stock y movimiento VENTA.
    for ($i = 0; $i < count($items); $i++) {
        $item = $items[$i];
        $cantidad = (int) $item['cantidad'];
        $precioUnitario = precioFinal($item);

        $sql = 'INSERT INTO detalle_pedido
                (id_pedido, id_producto, cantidad, precio_unitario)
                VALUES (?, ?, ?, ?)';
        $valores = array($idPedido, $item['id_producto'], $cantidad, $precioUnitario);
        $consulta = ejecutarConsulta($conexion, $sql, 'iiid', $valores);
        if ($consulta == false) {
            mysqli_rollback($conexion);
            error(500, 'No se pudo crear el pedido. Inténtalo de nuevo.');
        }

        $sql = 'UPDATE productos SET stock = stock - ? WHERE id_producto = ?';
        $valores = array($cantidad, $item['id_producto']);
        $consulta = ejecutarConsulta($conexion, $sql, 'ii', $valores);
        if ($consulta == false) {
            mysqli_rollback($conexion);
            error(500, 'No se pudo crear el pedido. Inténtalo de nuevo.');
        }

        $sql = 'INSERT INTO movimientos_inventario
                (id_producto, id_usuario, tipo, cantidad)
                VALUES (?, ?, ?, ?)';
        $tipo = 'VENTA';
        $cantidadNegativa = -$cantidad;
        $valores = array($item['id_producto'], $usuario['id_usuario'], $tipo, $cantidadNegativa);
        $consulta = ejecutarConsulta($conexion, $sql, 'iisi', $valores);
        if ($consulta == false) {
            mysqli_rollback($conexion);
            error(500, 'No se pudo crear el pedido. Inténtalo de nuevo.');
        }
    }

    // Vaciar el carrito ya comprado.
    $sql = 'DELETE FROM carrito_items WHERE id_usuario = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 'i', array($usuario['id_usuario']));
    if ($consulta == false) {
        mysqli_rollback($conexion);
        error(500, 'No se pudo crear el pedido. Inténtalo de nuevo.');
    }

    mysqli_commit($conexion);

    $respuesta = array();
    $respuesta['mensaje'] = 'Pedido creado correctamente.';
    $respuesta['id_pedido'] = $idPedido;
    $respuesta['folio'] = 'IPN-' . str_pad((string) $idPedido, 6, '0', STR_PAD_LEFT);
    $respuesta['total'] = $total;
    $respuesta['estado'] = $estado;
    ok($respuesta);
}

error(405, 'Método no permitido.');
