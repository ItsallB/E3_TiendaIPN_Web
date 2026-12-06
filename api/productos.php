<?php
// api/productos.php — catálogo e inventario.
//
// GET    ?q=&categoria=&color=&precio_max=&ofertas=1   lista pública con filtros
// GET    ?accion=stats                                 estadísticas (Administrador)
// GET    ?codigo=IPN-001                               detalle de un producto
// POST   (Trabajador o Administrador)                   crear producto
// PATCH  (Administrador)                               actualizar producto completo
// DELETE ?codigo=IPN-001 (Administrador)               eliminar producto
// POST   ?accion=reabastecer (Trabajador o Admin)      sumar stock + movimiento
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

function filaProducto($fila) {
    $fila['id'] = $fila['codigo'];
    $fila['precio'] = (float) $fila['precio'];
    $fila['precio_final'] = precioFinal($fila);
    $fila['stock'] = (int) $fila['stock'];
    $fila['en_oferta'] = (int) $fila['en_oferta'] === 1;
    $fila['porcentaje_descuento'] = (int) $fila['porcentaje_descuento'];
    $fila['activo'] = (int) $fila['activo'] === 1;
    unset($fila['codigo']);
    return $fila;
}

function consultaProductos($pdo) {
    return 'SELECT p.id_producto, p.codigo, c.nombre AS categoria, co.nombre AS color,
        p.nombre, p.descripcion, p.precio, p.stock, p.imagen, p.en_oferta,
        p.porcentaje_descuento, p.activo
        FROM productos p
        JOIN categorias c ON c.id_categoria = p.id_categoria
        JOIN colores co ON co.id_color = p.id_color';
}

$metodo = $_SERVER['REQUEST_METHOD'];
$accion = $_GET['accion'] ?? '';

// ---------- Estadísticas (Administrador) ----------
if ($metodo === 'GET' && $accion === 'stats') {
    $usuario = exigirRol('Administrador');
    $stats = [];
    $stats['productos'] = (int) $pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn();
    $stats['valor_inventario'] = (float) $pdo->query('SELECT COALESCE(SUM(precio * stock), 0) FROM productos')->fetchColumn();
    $stats['stock_bajo'] = (int) $pdo->query('SELECT COUNT(*) FROM productos WHERE stock <= 5')->fetchColumn();
    $stats['categorias'] = (int) $pdo->query('SELECT COUNT(*) FROM categorias')->fetchColumn();
    $stats['pedidos'] = (int) $pdo->query('SELECT COUNT(*) FROM pedidos')->fetchColumn();
    ok(['stats' => $stats]);
}

// ---------- Detalle ----------
if ($metodo === 'GET' && isset($_GET['codigo'])) {
    $stmt = $pdo->prepare(consultaProductos($pdo) . ' WHERE p.codigo = ?');
    $stmt->execute([$_GET['codigo']]);
    $producto = $stmt->fetch();
    if (!$producto) {
        error(404, 'Producto no encontrado.');
    }
    ok(['producto' => filaProducto($producto)]);
}

// ---------- Lista pública con filtros ----------
if ($metodo === 'GET') {
    $filtros = [];
    $params = [];
    $sql = consultaProductos($pdo) . ' WHERE p.activo = 1';
    if (!empty($_GET['q'])) {
        $sql .= ' AND (p.nombre LIKE ? OR p.descripcion LIKE ?)';
        $q = '%' . $_GET['q'] . '%';
        $params[] = $q;
        $params[] = $q;
    }
    if (!empty($_GET['categoria'])) {
        $sql .= ' AND c.nombre = ?';
        $params[] = $_GET['categoria'];
    }
    if (!empty($_GET['color'])) {
        $sql .= ' AND co.nombre = ?';
        $params[] = $_GET['color'];
    }
    if (!empty($_GET['ofertas'])) {
        $sql .= ' AND p.en_oferta = 1';
    }
    $sql .= ' ORDER BY p.nombre';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $productos = array_map('filaProducto', $stmt->fetchAll());
    if (!empty($_GET['precio_max'])) {
        $max = (float) $_GET['precio_max'];
        $productos = array_values(array_filter($productos, function ($p) use ($max) {
            return $p['precio_final'] <= $max;
        }));
    }
    ok(['productos' => $productos]);
}

// ---------- Reabastecer (Trabajador o Administrador) ----------
if ($metodo === 'POST' && $accion === 'reabastecer') {
    $usuario = exigirRol(['Trabajador', 'Administrador']);
    $datos = cuerpoJson();
    $codigo = trim($datos['codigo'] ?? '');
    $cantidad = (int) ($datos['cantidad'] ?? 0);
    if ($cantidad <= 0) {
        error(400, 'Ingresa una cantidad mayor que cero.');
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT id_producto, stock FROM productos WHERE codigo = ? FOR UPDATE');
        $stmt->execute([$codigo]);
        $producto = $stmt->fetch();
        if (!$producto) {
            $pdo->rollBack();
            error(404, 'Producto no encontrado.');
        }
        $nuevoStock = (int) $producto['stock'] + $cantidad;
        $pdo->prepare('UPDATE productos SET stock = ? WHERE id_producto = ?')->execute([$nuevoStock, $producto['id_producto']]);
        $pdo->prepare('INSERT INTO movimientos_inventario (id_producto, id_usuario, tipo, cantidad) VALUES (?, ?, ?, ?)')
            ->execute([$producto['id_producto'], $usuario['id_usuario'], 'REABASTECIMIENTO', $cantidad]);
        $pdo->commit();
        ok(['mensaje' => 'Reabastecimiento registrado.', 'stock' => $nuevoStock]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error(500, 'No se pudo reabastecer. Inténtalo de nuevo.');
    }
}

// ---------- Crear producto (Trabajador o Administrador) ----------
if ($metodo === 'POST') {
    $usuario = exigirRol(['Trabajador', 'Administrador']);
    $datos = cuerpoJson();
    $codigo      = strtoupper(trim($datos['codigo'] ?? ''));
    $nombre      = trim($datos['nombre'] ?? '');
    $descripcion = trim($datos['descripcion'] ?? '');
    $categoria   = trim($datos['categoria'] ?? '');
    $color       = trim($datos['color'] ?? '');
    $precio      = $datos['precio'] ?? null;
    $stock       = $datos['stock'] ?? null;
    $imagen      = trim($datos['imagen'] ?? '');
    $enOferta    = !empty($datos['en_oferta']) ? 1 : 0;
    $descuento   = (int) ($datos['porcentaje_descuento'] ?? 0);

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
    if ($imagen === '' || !preg_match('/\.(png|jpe?g|gif|svg)$/i', $imagen)) {
        error(400, 'Selecciona una imagen válida (PNG, JPG, GIF o SVG).');
    }
    if ($enOferta && ($descuento <= 0 || $descuento > 100)) {
        error(400, 'Si el producto está en oferta, el descuento debe ser entre 1 y 100.');
    }
    if (!$enOferta) {
        $descuento = 0;
    }

    try {
        $stmt = $pdo->prepare('SELECT id_categoria FROM categorias WHERE nombre = ?');
        $stmt->execute([$categoria]);
        $cat = $stmt->fetch();
        if (!$cat) {
            error(400, 'Esa categoría no existe.');
        }
        $stmt = $pdo->prepare('SELECT id_color FROM colores WHERE nombre = ?');
        $stmt->execute([$color]);
        $col = $stmt->fetch();
        if (!$col) {
            error(400, 'Ese color no existe.');
        }
        $stmt = $pdo->prepare('SELECT id_producto FROM productos WHERE codigo = ?');
        $stmt->execute([$codigo]);
        if ($stmt->fetch()) {
            error(409, 'Ya existe un producto con ese código.');
        }
        $stmt = $pdo->prepare('INSERT INTO productos (codigo, id_categoria, id_color, nombre, descripcion, precio, stock, imagen, en_oferta, porcentaje_descuento) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$codigo, $cat['id_categoria'], $col['id_color'], $nombre, $descripcion, (float) $precio, (int) $stock, $imagen, $enOferta, $descuento]);
        ok(['mensaje' => 'Producto registrado correctamente.']);
    } catch (PDOException $e) {
        error(500, 'No se pudo registrar el producto. Inténtalo de nuevo.');
    }
}

// ---------- Actualizar producto (Administrador) ----------
// Acepta la actualización completa del CRUD. Si solo llega el precio, se
// conserva el comportamiento anterior para no romper clientes existentes.
if ($metodo === 'PATCH') {
    $usuario = exigirRol('Administrador');
    $datos = cuerpoJson();
    $codigo = strtoupper(trim($datos['codigo'] ?? ''));
    if (!preg_match('/^IPN-\d+$/', $codigo)) {
        error(400, 'Falta el código del producto.');
    }

    $stmt = $pdo->prepare('SELECT * FROM productos WHERE codigo = ?');
    $stmt->execute([$codigo]);
    $actual = $stmt->fetch();
    if (!$actual) {
        error(404, 'Producto no encontrado.');
    }

    $nombre = array_key_exists('nombre', $datos) ? trim($datos['nombre']) : $actual['nombre'];
    $descripcion = array_key_exists('descripcion', $datos) ? trim($datos['descripcion']) : $actual['descripcion'];
    $precio = array_key_exists('precio', $datos) ? $datos['precio'] : $actual['precio'];
    $stock = array_key_exists('stock', $datos) ? $datos['stock'] : $actual['stock'];
    $imagen = array_key_exists('imagen', $datos) && trim($datos['imagen']) !== '' ? trim($datos['imagen']) : $actual['imagen'];
    $enOferta = array_key_exists('en_oferta', $datos) ? (!empty($datos['en_oferta']) ? 1 : 0) : (int) $actual['en_oferta'];
    $descuento = array_key_exists('porcentaje_descuento', $datos) ? (int) $datos['porcentaje_descuento'] : (int) $actual['porcentaje_descuento'];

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
    if ($enOferta && ($descuento <= 0 || $descuento > 100)) {
        error(400, 'Si el producto está en oferta, el descuento debe ser entre 1 y 100.');
    }
    if (!$enOferta) {
        $descuento = 0;
    }

    try {
        $idCategoria = (int) $actual['id_categoria'];
        if (array_key_exists('categoria', $datos)) {
            $stmt = $pdo->prepare('SELECT id_categoria FROM categorias WHERE nombre = ?');
            $stmt->execute([trim($datos['categoria'])]);
            $cat = $stmt->fetch();
            if (!$cat) {
                error(400, 'Esa categoría no existe.');
            }
            $idCategoria = (int) $cat['id_categoria'];
        }
        $idColor = (int) $actual['id_color'];
        if (array_key_exists('color', $datos)) {
            $stmt = $pdo->prepare('SELECT id_color FROM colores WHERE nombre = ?');
            $stmt->execute([trim($datos['color'])]);
            $col = $stmt->fetch();
            if (!$col) {
                error(400, 'Ese color no existe.');
            }
            $idColor = (int) $col['id_color'];
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('UPDATE productos SET id_categoria = ?, id_color = ?, nombre = ?, descripcion = ?, precio = ?, stock = ?, imagen = ?, en_oferta = ?, porcentaje_descuento = ? WHERE id_producto = ?');
        $stmt->execute([$idCategoria, $idColor, $nombre, $descripcion, (float) $precio, (int) $stock, $imagen, $enOferta, $descuento, $actual['id_producto']]);
        $diferenciaStock = (int) $stock - (int) $actual['stock'];
        if ($diferenciaStock !== 0) {
            $pdo->prepare('INSERT INTO movimientos_inventario (id_producto, id_usuario, tipo, cantidad) VALUES (?, ?, ?, ?)')
                ->execute([$actual['id_producto'], $usuario['id_usuario'], 'AJUSTE', $diferenciaStock]);
        }
        $pdo->commit();
        ok(['mensaje' => 'Producto actualizado correctamente.']);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error(500, 'No se pudo actualizar el producto. Inténtalo de nuevo.');
    }
}

// ---------- Eliminar producto (Administrador) ----------
if ($metodo === 'DELETE') {
    $usuario = exigirRol('Administrador');
    $codigo = trim($_GET['codigo'] ?? '');
    if ($codigo === '') {
        error(400, 'Falta el código del producto.');
    }
    try {
        $stmt = $pdo->prepare('DELETE FROM productos WHERE codigo = ?');
        $stmt->execute([$codigo]);
        if ($stmt->rowCount() === 0) {
            error(404, 'Producto no encontrado.');
        }
        ok(['mensaje' => 'Producto eliminado.']);
    } catch (PDOException $e) {
        // La llave foránea impide borrar productos con historial de pedidos.
        error(409, 'No se puede eliminar: el producto ya tiene pedidos registrados.');
    }
}

error(405, 'Método no permitido.');
