<?php
// api/trabajadores.php — alta y lista de trabajadores (Administrador).
//
// GET   lista los usuarios con rol Trabajador
// POST  {nombre, correo, numero_empleado, password} crea un trabajador
//       con la contraseña cifrada. El correo debe ser @ipn.mx.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$usuario = exigirRol('Administrador');
$metodo = $_SERVER['REQUEST_METHOD'];

if ($metodo === 'GET') {
    $stmt = $pdo->query("SELECT u.id_usuario, u.nombre_completo AS nombre, u.correo, u.numero_empleado, u.fecha_registro
        FROM usuarios u JOIN roles r ON r.id_rol = u.id_rol
        WHERE r.nombre = 'Trabajador' ORDER BY u.nombre_completo");
    ok(['trabajadores' => $stmt->fetchAll()]);
}

if ($metodo === 'POST') {
    $datos = cuerpoJson();
    $nombre    = trim($datos['nombre'] ?? '');
    $correo    = trim($datos['correo'] ?? '');
    $empleado  = trim($datos['numero_empleado'] ?? '');
    $password  = $datos['password'] ?? '';

    if (!preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{3,}$/', $nombre)) {
        error(400, 'Ingresa un nombre válido.');
    }
    if (!preg_match('/^[a-zA-Z0-9._%+-]+@ipn\.mx$/', $correo)) {
        error(400, 'El correo debe pertenecer al dominio @ipn.mx.');
    }
    if (!preg_match('/^\d{4,10}$/', $empleado)) {
        error(400, 'El número de empleado debe tener entre 4 y 10 dígitos.');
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
        $stmt->execute(['Trabajador']);
        $rol = $stmt->fetch();
        if (!$rol) {
            error(500, 'No existe el rol Trabajador en la base de datos.');
        }
        $stmt = $pdo->prepare('INSERT INTO usuarios (id_rol, nombre_completo, correo, password_hash, numero_empleado) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$rol['id_rol'], $nombre, $correo, password_hash($password, PASSWORD_DEFAULT), $empleado]);
        ok(['mensaje' => 'Trabajador registrado correctamente.']);
    } catch (PDOException $e) {
        error(500, 'No se pudo registrar al trabajador. Inténtalo de nuevo.');
    }
}

error(405, 'Método no permitido.');
