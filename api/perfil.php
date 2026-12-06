<?php
// GET api/perfil.php — datos del usuario con sesión activa (página "Mi perfil").
//
// Devuelve nombre, correo, teléfono, fecha de registro y rol. Las compras
// del usuario se consultan aparte en api/pedidos.php?accion=mis-pedidos.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    error(405, 'Método no permitido.');
}

$usuario = exigirSesion();
$stmt = $pdo->prepare('SELECT u.nombre_completo AS nombre, u.correo, u.telefono, u.fecha_registro, r.nombre AS rol
    FROM usuarios u JOIN roles r ON r.id_rol = u.id_rol WHERE u.id_usuario = ?');
$stmt->execute([$usuario['id_usuario']]);
$datos = $stmt->fetch();
if (!$datos) {
    error(404, 'Usuario no encontrado.');
}
ok(['usuario' => $datos]);
