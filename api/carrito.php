<?php
// api/carrito.php — carrito guardado en la base de datos.
//
// GET     lista el carrito del usuario
// POST    agrega o suma un producto
// PATCH   cambia la cantidad de un producto
// DELETE  quita un producto, o vacía todo con ?accion=vaciar

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$usuario = exigirSesion();
$metodo = $_SERVER['REQUEST_METHOD'];

// Lee el carrito y calcula subtotal, IVA y total.
function carritoActual($conexion, $idUsuario) {
    $sql = 'SELECT p.codigo AS id, p.nombre, p.precio, p.en_oferta,
            p.porcentaje_descuento, p.stock, p.imagen, c.cantidad
            FROM carrito_items c
            JOIN productos p ON p.id_producto = c.id_producto
            WHERE c.id_usuario = ?
            ORDER BY c.fecha_agregado';
    $consulta = ejecutarConsulta($conexion, $sql, 'i', array($idUsuario));
    if ($consulta == false) {
        error(500, 'No se pudo leer el carrito. Inténtalo de nuevo.');
    }

    $resultado = mysqli_stmt_get_result($consulta);
    $items = array();
    $cantidadTotal = 0;
    $subtotal = 0;

    while ($fila = mysqli_fetch_assoc($resultado)) {
        $precioConDescuento = precioFinal($fila);
        $cantidad = (int) $fila['cantidad'];

        $item = array();
        $item['id'] = $fila['id'];
        $item['nombre'] = $fila['nombre'];
        $item['precio'] = (float) $fila['precio'];
        $item['precio_final'] = $precioConDescuento;
        $item['en_oferta'] = false;
        if ($fila['en_oferta'] == 1) {
            $item['en_oferta'] = true;
        }
        $item['stock'] = (int) $fila['stock'];
        $item['imagen'] = $fila['imagen'];
        $item['cantidad'] = $cantidad;
        $item['importe'] = round($precioConDescuento * $cantidad, 2);
        $items[] = $item;

        $cantidadTotal = $cantidadTotal + $cantidad;
        $subtotal = $subtotal + ($precioConDescuento * $cantidad);
    }

    $subtotal = round($subtotal, 2);
    $iva = round($subtotal * 0.16, 2);

    $respuesta = array();
    $respuesta['items'] = $items;
    $respuesta['cantidad'] = $cantidadTotal;
    $respuesta['subtotal'] = $subtotal;
    $respuesta['iva'] = $iva;
    $respuesta['total'] = round($subtotal + $iva, 2);
    return $respuesta;
}

// 1. GET: mostrar el carrito.
if ($metodo == 'GET') {
    ok(carritoActual($conexion, $usuario['id_usuario']));
}

// 2. DELETE ?accion=vaciar: borrar todo el carrito.
if ($metodo == 'DELETE' && isset($_GET['accion']) && $_GET['accion'] == 'vaciar') {
    $sql = 'DELETE FROM carrito_items WHERE id_usuario = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 'i', array($usuario['id_usuario']));
    if ($consulta == false) {
        error(500, 'No se pudo vaciar el carrito. Inténtalo de nuevo.');
    }
    ok(array('mensaje' => 'Carrito vaciado.'));
}

// 3. DELETE ?codigo=IPN-001: quitar un producto.
if ($metodo == 'DELETE') {
    $codigo = '';
    if (isset($_GET['codigo'])) {
        $codigo = trim($_GET['codigo']);
    }
    $sql = 'DELETE FROM carrito_items
            WHERE id_usuario = ?
            AND id_producto = (SELECT id_producto FROM productos WHERE codigo = ?)';
    $valores = array($usuario['id_usuario'], $codigo);
    $consulta = ejecutarConsulta($conexion, $sql, 'is', $valores);
    if ($consulta == false) {
        error(500, 'No se pudo actualizar el carrito. Inténtalo de nuevo.');
    }
    ok(carritoActual($conexion, $usuario['id_usuario']));
}

// 4. POST agrega/suma. PATCH deja la cantidad exacta.
if ($metodo == 'POST' || $metodo == 'PATCH') {
    $datos = cuerpoJson();
    $codigo = textoDato($datos, 'codigo');
    $cantidad = 0;
    if (isset($datos['cantidad'])) {
        $cantidad = (int) $datos['cantidad'];
    }
    if ($cantidad <= 0) {
        error(400, 'Ingresa una cantidad mayor que cero.');
    }

    // Buscar el producto y su stock.
    $sql = 'SELECT id_producto, codigo, stock FROM productos
            WHERE codigo = ? AND activo = 1';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($codigo));
    if ($consulta == false) {
        error(500, 'No se pudo actualizar el carrito. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $producto = mysqli_fetch_assoc($resultado);
    if ($producto == null) {
        error(404, 'Producto no encontrado o no disponible.');
    }

    // Revisar si ya estaba en el carrito.
    $sql = 'SELECT cantidad FROM carrito_items
            WHERE id_usuario = ? AND id_producto = ?';
    $valores = array($usuario['id_usuario'], $producto['id_producto']);
    $consulta = ejecutarConsulta($conexion, $sql, 'ii', $valores);
    if ($consulta == false) {
        error(500, 'No se pudo actualizar el carrito. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $actual = mysqli_fetch_assoc($resultado);

    if ($metodo == 'POST') {
        $nuevaCantidad = $cantidad;
        if ($actual != null) {
            $nuevaCantidad = (int) $actual['cantidad'] + $cantidad;
        }
    } else {
        $nuevaCantidad = $cantidad;
    }

    if ($nuevaCantidad > (int) $producto['stock']) {
        error(409, 'No hay más existencias disponibles.');
    }

    if ($actual != null) {
        $sql = 'UPDATE carrito_items SET cantidad = ?
                WHERE id_usuario = ? AND id_producto = ?';
        $valores = array($nuevaCantidad, $usuario['id_usuario'], $producto['id_producto']);
        $consulta = ejecutarConsulta($conexion, $sql, 'iii', $valores);
    } else {
        $sql = 'INSERT INTO carrito_items (id_usuario, id_producto, cantidad)
                VALUES (?, ?, ?)';
        $valores = array($usuario['id_usuario'], $producto['id_producto'], $nuevaCantidad);
        $consulta = ejecutarConsulta($conexion, $sql, 'iii', $valores);
    }
    if ($consulta == false) {
        error(500, 'No se pudo actualizar el carrito. Inténtalo de nuevo.');
    }

    ok(carritoActual($conexion, $usuario['id_usuario']));
}

error(405, 'Método no permitido.');
