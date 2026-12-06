<?php
// api/usuarios.php — gestión de usuarios registrados (Administrador).
//
// GET    lista todos los usuarios con su rol (clientes, trabajadores y admins)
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
