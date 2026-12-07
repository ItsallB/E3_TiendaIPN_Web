<?php
// api/productos.php — catálogo e inventario.
//
// GET                         lista pública con filtros
// GET ?codigo=IPN-001         detalle de un producto
// GET ?accion=stats           estadísticas (Administrador)
// POST                        crear producto (Trabajador/Admin)
// POST ?accion=reabastecer    sumar stock (Trabajador/Admin)
// PATCH                       editar producto (Administrador)
// DELETE ?codigo=IPN-001      eliminar producto (Administrador)

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$metodo = $_SERVER['REQUEST_METHOD'];
$accion = '';
if (isset($_GET['accion'])) {
    $accion = $_GET['accion'];
}

// Consulta base de productos con categoría y color.
$sqlProductos = 'SELECT p.id_producto, p.codigo, c.nombre AS categoria,
        co.nombre AS color, p.nombre, p.descripcion, p.precio, p.stock,
        p.imagen, p.en_oferta, p.porcentaje_descuento, p.activo
        FROM productos p
        JOIN categorias c ON c.id_categoria = p.id_categoria
        JOIN colores co ON co.id_color = p.id_color';

// Deja la fila como la espera JavaScript: id es el código,
// precios son números y en_oferta/activo son true o false.
function prepararProducto($fila) {
    $producto = array();
    $producto['id_producto'] = (int) $fila['id_producto'];
    $producto['categoria'] = $fila['categoria'];
    $producto['color'] = $fila['color'];
    $producto['nombre'] = $fila['nombre'];
    $producto['descripcion'] = $fila['descripcion'];
    $producto['precio'] = (float) $fila['precio'];
    $producto['stock'] = (int) $fila['stock'];
    $producto['imagen'] = $fila['imagen'];
    $producto['en_oferta'] = false;
    if ($fila['en_oferta'] == 1) {
        $producto['en_oferta'] = true;
    }
    $producto['porcentaje_descuento'] = (int) $fila['porcentaje_descuento'];
    $producto['activo'] = false;
    if ($fila['activo'] == 1) {
        $producto['activo'] = true;
    }
    $producto['id'] = $fila['codigo'];
    $producto['precio_final'] = precioFinal($fila);
    return $producto;
}

// 1. GET ?accion=stats: números para el panel del administrador.
if ($metodo == 'GET' && $accion == 'stats') {
    $usuario = exigirRol('Administrador');

    $sql = 'SELECT COUNT(*) AS total FROM productos';
    $resultado = mysqli_query($conexion, $sql);
    if ($resultado == false) {
        error(500, 'No se pudieron leer las estadísticas. Inténtalo de nuevo.');
    }
    $fila = mysqli_fetch_assoc($resultado);
    $totalProductos = (int) $fila['total'];

    $sql = 'SELECT COALESCE(SUM(precio * stock), 0) AS total FROM productos';
    $resultado = mysqli_query($conexion, $sql);
    if ($resultado == false) {
        error(500, 'No se pudieron leer las estadísticas. Inténtalo de nuevo.');
    }
    $fila = mysqli_fetch_assoc($resultado);
    $valorInventario = (float) $fila['total'];

    $sql = 'SELECT COUNT(*) AS total FROM productos WHERE stock <= 5';
    $resultado = mysqli_query($conexion, $sql);
    if ($resultado == false) {
        error(500, 'No se pudieron leer las estadísticas. Inténtalo de nuevo.');
    }
    $fila = mysqli_fetch_assoc($resultado);
    $stockBajo = (int) $fila['total'];

    $sql = 'SELECT COUNT(*) AS total FROM categorias';
    $resultado = mysqli_query($conexion, $sql);
    if ($resultado == false) {
        error(500, 'No se pudieron leer las estadísticas. Inténtalo de nuevo.');
    }
    $fila = mysqli_fetch_assoc($resultado);
    $totalCategorias = (int) $fila['total'];

    $sql = 'SELECT COUNT(*) AS total FROM pedidos';
    $resultado = mysqli_query($conexion, $sql);
    if ($resultado == false) {
        error(500, 'No se pudieron leer las estadísticas. Inténtalo de nuevo.');
    }
    $fila = mysqli_fetch_assoc($resultado);
    $totalPedidos = (int) $fila['total'];

    $stats = array();
    $stats['productos'] = $totalProductos;
    $stats['valor_inventario'] = $valorInventario;
    $stats['stock_bajo'] = $stockBajo;
    $stats['categorias'] = $totalCategorias;
    $stats['pedidos'] = $totalPedidos;
    ok(array('stats' => $stats));
}

// 2. GET ?codigo=IPN-001: un solo producto.
if ($metodo == 'GET' && isset($_GET['codigo'])) {
    $codigo = $_GET['codigo'];
    $sql = $sqlProductos . ' WHERE p.codigo = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($codigo));
    if ($consulta == false) {
        error(500, 'No se pudo leer el producto. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $fila = mysqli_fetch_assoc($resultado);
    if ($fila == null) {
        error(404, 'Producto no encontrado.');
    }
    ok(array('producto' => prepararProducto($fila)));
}

// 3. GET: catálogo público con filtros opcionales.
if ($metodo == 'GET') {
    $sql = $sqlProductos . ' WHERE p.activo = 1';
    $tipos = '';
    $valores = array();

    if (isset($_GET['q']) && $_GET['q'] != '') {
        $sql = $sql . ' AND (p.nombre LIKE ? OR p.descripcion LIKE ?)';
        $busqueda = '%' . $_GET['q'] . '%';
        $tipos = $tipos . 'ss';
        $valores[] = $busqueda;
        $valores[] = $busqueda;
    }
    if (isset($_GET['categoria']) && $_GET['categoria'] != '') {
        $sql = $sql . ' AND c.nombre = ?';
        $tipos = $tipos . 's';
        $valores[] = $_GET['categoria'];
    }
    if (isset($_GET['color']) && $_GET['color'] != '') {
        $sql = $sql . ' AND co.nombre = ?';
        $tipos = $tipos . 's';
        $valores[] = $_GET['color'];
    }
    if (isset($_GET['ofertas']) && $_GET['ofertas'] != '') {
        $sql = $sql . ' AND p.en_oferta = 1';
    }
    $sql = $sql . ' ORDER BY p.nombre';

    $consulta = ejecutarConsulta($conexion, $sql, $tipos, $valores);
    if ($consulta == false) {
        error(500, 'No se pudo leer el catálogo. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);

    $hayPrecioMaximo = false;
    $precioMaximo = 0;
    if (isset($_GET['precio_max']) && $_GET['precio_max'] != '') {
        $hayPrecioMaximo = true;
        $precioMaximo = (float) $_GET['precio_max'];
    }

    $productos = array();
    while ($fila = mysqli_fetch_assoc($resultado)) {
        $producto = prepararProducto($fila);
        if ($hayPrecioMaximo == false || $producto['precio_final'] <= $precioMaximo) {
            $productos[] = $producto;
        }
    }
    ok(array('productos' => $productos));
}

// 4. POST ?accion=reabastecer: sumar existencias y registrar movimiento.
if ($metodo == 'POST' && $accion == 'reabastecer') {
    $usuario = exigirRol(array('Trabajador', 'Administrador'));
    $datos = cuerpoJson();
    $codigo = textoDato($datos, 'codigo');
    $cantidad = 0;
    if (isset($datos['cantidad'])) {
        $cantidad = (int) $datos['cantidad'];
    }
    if ($cantidad <= 0) {
        error(400, 'Ingresa una cantidad mayor que cero.');
    }

    mysqli_begin_transaction($conexion);

    $sql = 'SELECT id_producto, stock FROM productos WHERE codigo = ? FOR UPDATE';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($codigo));
    if ($consulta == false) {
        mysqli_rollback($conexion);
        error(500, 'No se pudo reabastecer. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $producto = mysqli_fetch_assoc($resultado);
    if ($producto == null) {
        mysqli_rollback($conexion);
        error(404, 'Producto no encontrado.');
    }

    $nuevoStock = (int) $producto['stock'] + $cantidad;
    $sql = 'UPDATE productos SET stock = ? WHERE id_producto = ?';
    $valores = array($nuevoStock, $producto['id_producto']);
    $consulta = ejecutarConsulta($conexion, $sql, 'ii', $valores);
    if ($consulta == false) {
        mysqli_rollback($conexion);
        error(500, 'No se pudo reabastecer. Inténtalo de nuevo.');
    }

    $sql = 'INSERT INTO movimientos_inventario
            (id_producto, id_usuario, tipo, cantidad)
            VALUES (?, ?, ?, ?)';
    $tipo = 'REABASTECIMIENTO';
    $valores = array($producto['id_producto'], $usuario['id_usuario'], $tipo, $cantidad);
    $consulta = ejecutarConsulta($conexion, $sql, 'iisi', $valores);
    if ($consulta == false) {
        mysqli_rollback($conexion);
        error(500, 'No se pudo reabastecer. Inténtalo de nuevo.');
    }

    mysqli_commit($conexion);

    $respuesta = array();
    $respuesta['mensaje'] = 'Reabastecimiento registrado.';
    $respuesta['stock'] = $nuevoStock;
    ok($respuesta);
}

// 5. POST: crear un producto nuevo.
if ($metodo == 'POST') {
    $usuario = exigirRol(array('Trabajador', 'Administrador'));
    $datos = cuerpoJson();

    $codigo = strtoupper(textoDato($datos, 'codigo'));
    $nombre = textoDato($datos, 'nombre');
    $descripcion = textoDato($datos, 'descripcion');
    $categoria = textoDato($datos, 'categoria');
    $color = textoDato($datos, 'color');
    $imagen = textoDato($datos, 'imagen');

    $precio = null;
    if (isset($datos['precio'])) {
        $precio = $datos['precio'];
    }
    $stock = null;
    if (isset($datos['stock'])) {
        $stock = $datos['stock'];
    }
    $enOferta = 0;
    if (isset($datos['en_oferta']) && $datos['en_oferta']) {
        $enOferta = 1;
    }
    $descuento = 0;
    if (isset($datos['porcentaje_descuento'])) {
        $descuento = (int) $datos['porcentaje_descuento'];
    }

    if (!preg_match('/^IPN-\d+$/', $codigo)) {
        error(400, 'Usa el formato IPN-016 seguido de uno o más números.');
    }
    if (!preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ0-9\s=².\-]{3,}$/u', $nombre)) {
        error(400, 'Ingresa un nombre válido.');
    }
    if (mb_strlen($descripcion) < 10) {
        error(400, 'Escribe una descripción de al menos 10 caracteres.');
    }
    if (!is_numeric($precio) || (float) $precio <= 0) {
        error(400, 'Ingresa un precio positivo con hasta dos decimales.');
    }
    if (!is_numeric($stock) || (int) $stock < 0 || (float) $stock != (int) $stock) {
        error(400, 'Ingresa una cantidad entera.');
    }
    if ($imagen == '' || !preg_match('/\.(png|jpe?g|gif|svg)$/i', $imagen)) {
        error(400, 'Selecciona una imagen válida (PNG, JPG, GIF o SVG).');
    }
    if ($enOferta == 1 && ($descuento <= 0 || $descuento > 100)) {
        error(400, 'Si el producto está en oferta, el descuento debe ser entre 1 y 100.');
    }
    if ($enOferta == 0) {
        $descuento = 0;
    }

    // La categoría debe existir; se guarda su id, no su nombre.
    $sql = 'SELECT id_categoria FROM categorias WHERE nombre = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($categoria));
    if ($consulta == false) {
        error(500, 'No se pudo registrar el producto. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $filaCategoria = mysqli_fetch_assoc($resultado);
    if ($filaCategoria == null) {
        error(400, 'Esa categoría no existe.');
    }

    // El color también debe existir.
    $sql = 'SELECT id_color FROM colores WHERE nombre = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($color));
    if ($consulta == false) {
        error(500, 'No se pudo registrar el producto. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $filaColor = mysqli_fetch_assoc($resultado);
    if ($filaColor == null) {
        error(400, 'Ese color no existe.');
    }

    // El código no puede repetirse.
    $sql = 'SELECT id_producto FROM productos WHERE codigo = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($codigo));
    if ($consulta == false) {
        error(500, 'No se pudo registrar el producto. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    if (mysqli_fetch_assoc($resultado) != null) {
        error(409, 'Ya existe un producto con ese código.');
    }

    $sql = 'INSERT INTO productos
            (codigo, id_categoria, id_color, nombre, descripcion, precio,
             stock, imagen, en_oferta, porcentaje_descuento)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $valores = array(
        $codigo,
        $filaCategoria['id_categoria'],
        $filaColor['id_color'],
        $nombre,
        $descripcion,
        (float) $precio,
        (int) $stock,
        $imagen,
        $enOferta,
        $descuento
    );
    $consulta = ejecutarConsulta($conexion, $sql, 'siissdisii', $valores);
    if ($consulta == false) {
        error(500, 'No se pudo registrar el producto. Inténtalo de nuevo.');
    }

    ok(array('mensaje' => 'Producto registrado correctamente.'));
}

// 6. PATCH: editar un producto. Solo Administrador.
//    Si un dato no viene, se conserva el que ya tenía.
if ($metodo == 'PATCH') {
    $usuario = exigirRol('Administrador');
    $datos = cuerpoJson();
    $codigo = strtoupper(textoDato($datos, 'codigo'));
    if (!preg_match('/^IPN-\d+$/', $codigo)) {
        error(400, 'Falta el código del producto.');
    }

    $sql = 'SELECT * FROM productos WHERE codigo = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($codigo));
    if ($consulta == false) {
        error(500, 'No se pudo actualizar el producto. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $actual = mysqli_fetch_assoc($resultado);
    if ($actual == null) {
        error(404, 'Producto no encontrado.');
    }

    $nombre = $actual['nombre'];
    if (array_key_exists('nombre', $datos)) {
        $nombre = textoDato($datos, 'nombre');
    }
    $descripcion = $actual['descripcion'];
    if (array_key_exists('descripcion', $datos)) {
        $descripcion = textoDato($datos, 'descripcion');
    }
    $precio = $actual['precio'];
    if (array_key_exists('precio', $datos)) {
        $precio = $datos['precio'];
    }
    $stock = $actual['stock'];
    if (array_key_exists('stock', $datos)) {
        $stock = $datos['stock'];
    }
    $imagen = $actual['imagen'];
    if (array_key_exists('imagen', $datos) && textoDato($datos, 'imagen') != '') {
        $imagen = textoDato($datos, 'imagen');
    }
    $enOferta = (int) $actual['en_oferta'];
    if (array_key_exists('en_oferta', $datos)) {
        $enOferta = 0;
        if ($datos['en_oferta']) {
            $enOferta = 1;
        }
    }
    $descuento = (int) $actual['porcentaje_descuento'];
    if (array_key_exists('porcentaje_descuento', $datos)) {
        $descuento = (int) $datos['porcentaje_descuento'];
    }

    if (!preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ0-9\s=².\-]{3,}$/u', $nombre)) {
        error(400, 'Ingresa un nombre válido.');
    }
    if (mb_strlen($descripcion) < 10) {
        error(400, 'Escribe una descripción de al menos 10 caracteres.');
    }
    if (!is_numeric($precio) || (float) $precio <= 0) {
        error(400, 'Ingresa un precio positivo con hasta dos decimales.');
    }
    if (!is_numeric($stock) || (int) $stock < 0 || (float) $stock != (int) $stock) {
        error(400, 'Ingresa una cantidad entera de existencias.');
    }
    if (!preg_match('/\.(png|jpe?g|gif|svg)$/i', $imagen)) {
        error(400, 'Selecciona una imagen válida (PNG, JPG, GIF o SVG).');
    }
    if ($enOferta == 1 && ($descuento <= 0 || $descuento > 100)) {
        error(400, 'Si el producto está en oferta, el descuento debe ser entre 1 y 100.');
    }
    if ($enOferta == 0) {
        $descuento = 0;
    }

    $idCategoria = (int) $actual['id_categoria'];
    if (array_key_exists('categoria', $datos)) {
        $categoria = textoDato($datos, 'categoria');
        $sql = 'SELECT id_categoria FROM categorias WHERE nombre = ?';
        $consulta = ejecutarConsulta($conexion, $sql, 's', array($categoria));
        if ($consulta == false) {
            error(500, 'No se pudo actualizar el producto. Inténtalo de nuevo.');
        }
        $resultado = mysqli_stmt_get_result($consulta);
        $filaCategoria = mysqli_fetch_assoc($resultado);
        if ($filaCategoria == null) {
            error(400, 'Esa categoría no existe.');
        }
        $idCategoria = (int) $filaCategoria['id_categoria'];
    }

    $idColor = (int) $actual['id_color'];
    if (array_key_exists('color', $datos)) {
        $color = textoDato($datos, 'color');
        $sql = 'SELECT id_color FROM colores WHERE nombre = ?';
        $consulta = ejecutarConsulta($conexion, $sql, 's', array($color));
        if ($consulta == false) {
            error(500, 'No se pudo actualizar el producto. Inténtalo de nuevo.');
        }
        $resultado = mysqli_stmt_get_result($consulta);
        $filaColor = mysqli_fetch_assoc($resultado);
        if ($filaColor == null) {
            error(400, 'Ese color no existe.');
        }
        $idColor = (int) $filaColor['id_color'];
    }

    mysqli_begin_transaction($conexion);

    $sql = 'UPDATE productos
            SET id_categoria = ?, id_color = ?, nombre = ?, descripcion = ?,
                precio = ?, stock = ?, imagen = ?, en_oferta = ?,
                porcentaje_descuento = ?
            WHERE id_producto = ?';
    $valores = array(
        $idCategoria, $idColor, $nombre, $descripcion, (float) $precio,
        (int) $stock, $imagen, $enOferta, $descuento, $actual['id_producto']
    );
    $consulta = ejecutarConsulta($conexion, $sql, 'iissdisiii', $valores);
    if ($consulta == false) {
        mysqli_rollback($conexion);
        error(500, 'No se pudo actualizar el producto. Inténtalo de nuevo.');
    }

    // Si cambió el stock, se registra el ajuste en movimientos.
    $diferenciaStock = (int) $stock - (int) $actual['stock'];
    if ($diferenciaStock != 0) {
        $sql = 'INSERT INTO movimientos_inventario
                (id_producto, id_usuario, tipo, cantidad)
                VALUES (?, ?, ?, ?)';
        $tipo = 'AJUSTE';
        $valores = array($actual['id_producto'], $usuario['id_usuario'], $tipo, $diferenciaStock);
        $consulta = ejecutarConsulta($conexion, $sql, 'iisi', $valores);
        if ($consulta == false) {
            mysqli_rollback($conexion);
            error(500, 'No se pudo actualizar el producto. Inténtalo de nuevo.');
        }
    }

    mysqli_commit($conexion);
    ok(array('mensaje' => 'Producto actualizado correctamente.'));
}

// 7. DELETE: eliminar un producto. Solo Administrador.
if ($metodo == 'DELETE') {
    $usuario = exigirRol('Administrador');
    $codigo = '';
    if (isset($_GET['codigo'])) {
        $codigo = trim($_GET['codigo']);
    }
    if ($codigo == '') {
        error(400, 'Falta el código del producto.');
    }

    $sql = 'DELETE FROM productos WHERE codigo = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($codigo));
    if ($consulta == false) {
        // La BD no deja borrar productos que ya tienen pedidos.
        error(409, 'No se puede eliminar: el producto ya tiene pedidos registrados.');
    }
    if (mysqli_stmt_affected_rows($consulta) == 0) {
        error(404, 'Producto no encontrado.');
    }

    ok(array('mensaje' => 'Producto eliminado.'));
}

error(405, 'Método no permitido.');
