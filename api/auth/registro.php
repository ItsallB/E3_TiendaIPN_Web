<?php
// POST api/auth/registro.php
// Registra una cuenta nueva. El rol siempre es Cliente: nadie puede
// registrarse como Trabajador o Administrador desde este formulario.
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    error(405, 'Método no permitido.');
}

$datos = cuerpoJson();
$nombre    = trim($datos['nombre'] ?? '');
$correo    = trim($datos['correo'] ?? '');
$telefono  = trim($datos['telefono'] ?? '');
$password  = $datos['password'] ?? '';
$confirmar = $datos['confirmar'] ?? '';

if (!preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{3,}$/', $nombre)) {
    error(400, 'Ingresa un nombre válido.');
}
if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    error(400, 'Ingresa un correo válido.');
}
if (!preg_match('/^\d{10}$/', $telefono)) {
    error(400, 'El teléfono debe tener 10 dígitos.');
}
// Regla del equipo (patronPassword): mínimo 8 caracteres, al menos una
// letra y un dígito.
if (!preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $password)) {
    error(400, 'La contraseña debe tener al menos 8 caracteres, una letra y un dígito.');
}
if ($password !== $confirmar) {
    error(400, 'Las contraseñas no coinciden.');
}

try {
    $stmt = $pdo->prepare('SELECT id_usuario FROM usuarios WHERE correo = ?');
    $stmt->execute([$correo]);
    if ($stmt->fetch()) {
        error(409, 'Ese correo ya está registrado. Inicia sesión.');
    }

    $stmt = $pdo->prepare('SELECT id_rol FROM roles WHERE nombre = ?');
    $stmt->execute(['Cliente']);
    $rol = $stmt->fetch();
    if (!$rol) {
        error(500, 'No existe el rol Cliente en la base de datos. Importa database/IPN_STORE_mysql.sql.');
    }

    $stmt = $pdo->prepare('INSERT INTO usuarios (id_rol, nombre_completo, correo, password_hash, telefono) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$rol['id_rol'], $nombre, $correo, password_hash($password, PASSWORD_DEFAULT), $telefono]);

    ok(['mensaje' => 'Cuenta creada correctamente. Ahora inicia sesión.']);
} catch (PDOException $e) {
    error(500, 'No se pudo crear la cuenta. Inténtalo de nuevo.');
}
