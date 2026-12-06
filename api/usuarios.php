<?php
// api/usuarios.php — gestión de usuarios registrados (Administrador).
//
// GET    lista todos los usuarios con su rol (clientes, trabajadores y admins)
// POST   crea un Cliente o Trabajador desde el panel de administración
// DELETE ?id=12  elimina un usuario. No permite eliminar la propia cuenta;
//        si el usuario ya tiene pedidos o movimientos registrados, la base
//        de datos lo impide (llave foránea) y se responde 409.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$usuario = exigirRol('Administrador');
$metodo = $_SERVER['REQUEST_METHOD'];

if ($metodo === 'GET') {
    $stmt = $pdo->query("SELECT u.id_usuario, u.nombre_completo AS nombre, u.correo, u.telefono, u.fecha_registro, r.nombre AS rol
        FROM usuarios u JOIN roles r ON r.id_rol = u.id_rol ORDER BY r.nombre, u.nombre_completo");
    ok(['usuarios' => $stmt->fetchAll()]);
}

if ($metodo === 'POST') {
    $datos = cuerpoJson();
    $nombre = trim($datos['nombre'] ?? '');
    $correo = trim($datos['correo'] ?? '');
    $rolNombre = trim($datos['rol'] ?? '');
    $telefono = trim($datos['telefono'] ?? '');
    $empleado = trim($datos['numero_empleado'] ?? '');
    $password = $datos['password'] ?? '';

    if (!in_array($rolNombre, ['Cliente', 'Trabajador'], true)) {
        error(400, 'Selecciona si el usuario será cliente o trabajador.');
    }
    if (!preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{3,}$/', $nombre)) {
        error(400, 'Ingresa un nombre válido.');
    }
    if ($rolNombre === 'Trabajador') {
        if (!preg_match('/^[a-zA-Z0-9._%+-]+@ipn\.mx$/', $correo)) {
            error(400, 'El correo del trabajador debe pertenecer al dominio @ipn.mx.');
        }
        if (!preg_match('/^\d{4,10}$/', $empleado)) {
            error(400, 'El número de empleado debe tener entre 4 y 10 dígitos.');
        }
        $telefono = null;
    } else {
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            error(400, 'Ingresa un correo válido.');
        }
        if (!preg_match('/^\d{10}$/', $telefono)) {
            error(400, 'El teléfono debe tener 10 dígitos.');
        }
        $empleado = null;
    }
    if (!preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $password)) {
        error(400, 'La contraseña debe tener al menos 8 caracteres, una letra y un dígito.');
    }

    try {
        $stmt = $pdo->prepare('SELECT id_usuario FROM usuarios WHERE correo = ?');
        $stmt->execute([$correo]);
        if ($stmt->fetch()) {
            error(409, 'Ese correo ya está registrado.');
        }
        $stmt = $pdo->prepare('SELECT id_rol FROM roles WHERE nombre = ?');
        $stmt->execute([$rolNombre]);
        $rol = $stmt->fetch();
        if (!$rol) {
            error(500, 'No existe el rol seleccionado en la base de datos.');
        }
        $stmt = $pdo->prepare('INSERT INTO usuarios (id_rol, nombre_completo, correo, password_hash, telefono, numero_empleado) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$rol['id_rol'], $nombre, $correo, password_hash($password, PASSWORD_DEFAULT), $telefono, $empleado]);
        ok(['mensaje' => 'Usuario registrado correctamente.']);
    } catch (PDOException $e) {
        error(500, 'No se pudo registrar al usuario. Inténtalo de nuevo.');
    }
}

if ($metodo === 'DELETE') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        error(400, 'Falta el usuario a eliminar.');
    }
    if ($id === (int) $usuario['id_usuario']) {
        error(403, 'No puedes eliminar tu propia cuenta.');
    }
    try {
        $stmt = $pdo->prepare('DELETE FROM usuarios WHERE id_usuario = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            error(404, 'Usuario no encontrado.');
        }
        ok(['mensaje' => 'Usuario eliminado.']);
    } catch (PDOException $e) {
        // La llave foránea impide borrar usuarios con pedidos o movimientos.
        error(409, 'No se puede eliminar: el usuario ya tiene pedidos o movimientos registrados.');
    }
}

error(405, 'Método no permitido.');
