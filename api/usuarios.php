<?php
// api/usuarios.php — solo Administrador.
// GET lista usuarios, POST crea Cliente/Trabajador, DELETE elimina.

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$usuario = exigirRol('Administrador');
$metodo = $_SERVER['REQUEST_METHOD'];

// 1. GET: lista de todos los usuarios con su rol.
if ($metodo == 'GET') {
    $sql = 'SELECT u.id_usuario, u.nombre_completo AS nombre, u.correo,
            u.telefono, u.fecha_registro, r.nombre AS rol
            FROM usuarios u
            JOIN roles r ON r.id_rol = u.id_rol
            ORDER BY r.nombre, u.nombre_completo';
    $resultado = mysqli_query($conexion, $sql);
    if ($resultado == false) {
        error(500, 'No se pudieron leer los usuarios. Inténtalo de nuevo.');
    }
    $usuarios = array();
    while ($fila = mysqli_fetch_assoc($resultado)) {
        $fila['id_usuario'] = (int) $fila['id_usuario'];
        $usuarios[] = $fila;
    }
    ok(array('usuarios' => $usuarios));
}

// 2. POST: crear un Cliente o un Trabajador.
if ($metodo == 'POST') {
    $datos = cuerpoJson();
    $nombre = textoDato($datos, 'nombre');
    $correo = textoDato($datos, 'correo');
    $rolNombre = textoDato($datos, 'rol');
    $telefono = textoDato($datos, 'telefono');
    $empleado = textoDato($datos, 'numero_empleado');
    $password = '';
    if (isset($datos['password']) && is_string($datos['password'])) {
        $password = $datos['password'];
    }

    if ($rolNombre != 'Cliente' && $rolNombre != 'Trabajador') {
        error(400, 'Selecciona si el usuario será cliente o trabajador.');
    }
    if (!preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{3,}$/', $nombre)) {
        error(400, 'Ingresa un nombre válido.');
    }

    if ($rolNombre == 'Trabajador') {
        if (!preg_match('/^[a-zA-Z0-9._%+-]+@ipn\.mx$/', $correo)) {
            error(400, 'El correo del trabajador debe pertenecer al dominio @ipn.mx.');
        }
        if (!preg_match('/^\d{4,10}$/', $empleado)) {
            error(400, 'El número de empleado debe tener entre 4 y 10 dígitos.');
        }
        $telefono = '';
    } else {
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            error(400, 'Ingresa un correo válido.');
        }
        if (!preg_match('/^\d{10}$/', $telefono)) {
            error(400, 'El teléfono debe tener 10 dígitos.');
        }
        $empleado = '';
    }

    if (!preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $password)) {
        error(400, 'La contraseña debe tener al menos 8 caracteres, una letra y un dígito.');
    }

    // Revisar que el correo no exista.
    $sql = 'SELECT id_usuario FROM usuarios WHERE correo = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($correo));
    if ($consulta == false) {
        error(500, 'No se pudo registrar al usuario. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    if (mysqli_fetch_assoc($resultado) != null) {
        error(409, 'Ese correo ya está registrado.');
    }

    // Buscar el id del rol elegido.
    $sql = 'SELECT id_rol FROM roles WHERE nombre = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 's', array($rolNombre));
    if ($consulta == false) {
        error(500, 'No se pudo registrar al usuario. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    $rol = mysqli_fetch_assoc($resultado);
    if ($rol == null) {
        error(500, 'No existe el rol seleccionado en la base de datos.');
    }

    // NULLIF guarda NULL cuando teléfono o empleado no aplican.
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $idRol = (int) $rol['id_rol'];
    $sql = 'INSERT INTO usuarios
            (id_rol, nombre_completo, correo, password_hash, telefono, numero_empleado)
            VALUES (?, ?, ?, ?, NULLIF(?, \'\'), NULLIF(?, \'\'))';
    $valores = array($idRol, $nombre, $correo, $passwordHash, $telefono, $empleado);
    $consulta = ejecutarConsulta($conexion, $sql, 'isssss', $valores);
    if ($consulta == false) {
        error(500, 'No se pudo registrar al usuario. Inténtalo de nuevo.');
    }

    ok(array('mensaje' => 'Usuario registrado correctamente.'));
}

// 3. DELETE ?id=12: eliminar un usuario.
if ($metodo == 'DELETE') {
    $id = 0;
    if (isset($_GET['id'])) {
        $id = (int) $_GET['id'];
    }
    if ($id <= 0) {
        error(400, 'Falta el usuario a eliminar.');
    }
    if ($id == (int) $usuario['id_usuario']) {
        error(403, 'No puedes eliminar tu propia cuenta.');
    }

    $sql = 'DELETE FROM usuarios WHERE id_usuario = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 'i', array($id));
    if ($consulta == false) {
        // La BD no deja borrar usuarios con pedidos o movimientos.
        error(409, 'No se puede eliminar: el usuario ya tiene pedidos o movimientos registrados.');
    }
    if (mysqli_stmt_affected_rows($consulta) == 0) {
        error(404, 'Usuario no encontrado.');
    }

    ok(array('mensaje' => 'Usuario eliminado.'));
}

error(405, 'Método no permitido.');
