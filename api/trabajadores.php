<?php
// api/trabajadores.php — solo Administrador.
// GET lista trabajadores. POST crea un trabajador.

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$usuario = exigirRol('Administrador');
$metodo = $_SERVER['REQUEST_METHOD'];

// 1. GET: lista de trabajadores.
if ($metodo == 'GET') {
    $sql = 'SELECT u.id_usuario, u.nombre_completo AS nombre, u.correo,
            u.numero_empleado, u.fecha_registro
            FROM usuarios u
            JOIN roles r ON r.id_rol = u.id_rol
            WHERE r.nombre = \'Trabajador\'
            ORDER BY u.nombre_completo';
    $resultado = mysqli_query($conexion, $sql);
    if ($resultado == false) {
        error(500, 'No se pudieron leer los trabajadores. Inténtalo de nuevo.');
    }
    $trabajadores = array();
    while ($fila = mysqli_fetch_assoc($resultado)) {
        $fila['id_usuario'] = (int) $fila['id_usuario'];
        $trabajadores[] = $fila;
    }
    ok(array('trabajadores' => $trabajadores));
}

// 2. POST: crear trabajador.
if ($metodo == 'POST') {
    $datos = cuerpoJson();
    $nombre = textoDato($datos, 'nombre');
    $correo = textoDato($datos, 'correo');
    $empleado = textoDato($datos, 'numero_empleado');
    $password = '';
    if (isset($datos['password']) && is_string($datos['password'])) {
        $password = $datos['password'];
    }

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

    // Revisar que el correo no exista.
    $sql = 'SELECT id_usuario FROM usuarios WHERE correo = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($correo));
    if ($consulta == false) {
        error(500, 'No se pudo registrar al trabajador. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    if (mysqli_fetch_assoc($resultado) != null) {
        error(409, 'Ese correo ya está registrado.');
    }

    // Buscar el id del rol Trabajador.
    $rolNombre = 'Trabajador';
    $sql = 'SELECT id_rol FROM roles WHERE nombre = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($rolNombre));
    if ($consulta == false) {
        error(500, 'No se pudo registrar al trabajador. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $rol = mysqli_fetch_assoc($resultado);
    if ($rol == null) {
        error(500, 'No existe el rol Trabajador en la base de datos.');
    }

    // Guardar con contraseña cifrada.
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $idRol = (int) $rol['id_rol'];
    $sql = 'INSERT INTO usuarios
            (id_rol, nombre_completo, correo, password_hash, numero_empleado)
            VALUES (?, ?, ?, ?, ?)';
    $valores = array($idRol, $nombre, $correo, $passwordHash, $empleado);
    $consulta = ejecutarConsulta($conexion, $sql, 'issss', $valores);
    if ($consulta == false) {
        error(500, 'No se pudo registrar al trabajador. Inténtalo de nuevo.');
    }

    ok(array('mensaje' => 'Trabajador registrado correctamente.'));
}

error(405, 'Método no permitido.');
