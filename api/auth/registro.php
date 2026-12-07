<?php
// POST api/auth/registro.php
// Crea una cuenta nueva. Siempre queda como Cliente.

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../conexion.php';

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    error(405, 'Método no permitido.');
}

$datos = cuerpoJson();
$nombre = textoDato($datos, 'nombre');
$correo = textoDato($datos, 'correo');
$telefono = textoDato($datos, 'telefono');
$password = '';
$confirmar = '';
if (isset($datos['password']) && is_string($datos['password'])) {
    $password = $datos['password'];
}
if (isset($datos['confirmar']) && is_string($datos['confirmar'])) {
    $confirmar = $datos['confirmar'];
}

// Validaciones en el servidor, además de las de JavaScript.
if (!preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{3,}$/', $nombre)) {
    error(400, 'Ingresa un nombre válido.');
}
if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    error(400, 'Ingresa un correo válido.');
}
if (!preg_match('/^\d{10}$/', $telefono)) {
    error(400, 'El teléfono debe tener 10 dígitos.');
}
if (!preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $password)) {
    error(400, 'La contraseña debe tener al menos 8 caracteres, una letra y un dígito.');
}
if ($password != $confirmar) {
    error(400, 'Las contraseñas no coinciden.');
}

// 1. Revisar que el correo no exista.
$sql = 'SELECT id_usuario FROM usuarios WHERE correo = ?';
$consulta = ejecutarConsulta($conexion, $sql, 's', array($correo));
if ($consulta == false) {
    error(500, 'No se pudo crear la cuenta. Inténtalo de nuevo.');
}
$resultado = mysqli_stmt_get_result($consulta);
if (mysqli_fetch_assoc($resultado) != null) {
    error(409, 'Ese correo ya está registrado. Inicia sesión.');
}

// 2. Buscar el id del rol Cliente.
$rolNombre = 'Cliente';
$sql = 'SELECT id_rol FROM roles WHERE nombre = ?';
$consulta = ejecutarConsulta($conexion, $sql, 's', array($rolNombre));
if ($consulta == false) {
    error(500, 'No se pudo crear la cuenta. Inténtalo de nuevo.');
}
$resultado = mysqli_stmt_get_result($consulta);
$rol = mysqli_fetch_assoc($resultado);
if ($rol == null) {
    error(500, 'No existe el rol Cliente en la base de datos. Importa database/IPN_STORE_mysql.sql.');
}

// 3. Guardar el usuario con la contraseña cifrada.
$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$idRol = (int) $rol['id_rol'];
$sql = 'INSERT INTO usuarios (id_rol, nombre_completo, correo, password_hash, telefono)
        VALUES (?, ?, ?, ?, ?)';
$valores = array($idRol, $nombre, $correo, $passwordHash, $telefono);
$consulta = ejecutarConsulta($conexion, $sql, 'issss', $valores);
if ($consulta == false) {
    error(500, 'No se pudo crear la cuenta. Inténtalo de nuevo.');
}

ok(array('mensaje' => 'Cuenta creada correctamente. Ahora inicia sesión.'));
