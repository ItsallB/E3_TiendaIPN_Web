<?php
// api/perfil.php — datos del usuario con sesión activa.
//
// GET    devuelve los datos del perfil
// PATCH  actualiza nombre, correo, teléfono/número de empleado
//        y, si se pide, la contraseña

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$usuario = exigirSesion();
$metodo = $_SERVER['REQUEST_METHOD'];

// Lee los datos actuales del usuario desde la BD.
function datosPerfil($conexion, $idUsuario) {
    $sql = 'SELECT u.nombre_completo AS nombre, u.correo, u.telefono,
            u.numero_empleado, u.fecha_registro, r.nombre AS rol
            FROM usuarios u
            JOIN roles r ON r.id_rol = u.id_rol
            WHERE u.id_usuario = ?';
    $consulta = ejecutarConsulta($conexion, $sql, 'i', array($idUsuario));
    if ($consulta == false) {
        return null;
    }
    $resultado = mysqli_stmt_get_result($consulta);
    return mysqli_fetch_assoc($resultado);
}

// 1. GET: mostrar el perfil.
if ($metodo == 'GET') {
    $datos = datosPerfil($conexion, $usuario['id_usuario']);
    if ($datos == null) {
        error(404, 'Usuario no encontrado.');
    }
    ok(array('usuario' => $datos));
}

// 2. PATCH: guardar cambios del perfil.
if ($metodo == 'PATCH') {
    $datos = cuerpoJson();
    $actual = datosPerfil($conexion, $usuario['id_usuario']);
    if ($actual == null) {
        error(404, 'Usuario no encontrado.');
    }

    $nombre = textoDato($datos, 'nombre');
    $correo = textoDato($datos, 'correo');
    $telefono = textoDato($datos, 'telefono');
    $empleado = textoDato($datos, 'numero_empleado');
    $passwordActual = '';
    $passwordNueva = '';
    $passwordConfirmar = '';
    if (isset($datos['password_actual']) && is_string($datos['password_actual'])) {
        $passwordActual = $datos['password_actual'];
    }
    if (isset($datos['password_nueva']) && is_string($datos['password_nueva'])) {
        $passwordNueva = $datos['password_nueva'];
    }
    if (isset($datos['password_confirmar']) && is_string($datos['password_confirmar'])) {
        $passwordConfirmar = $datos['password_confirmar'];
    }

    $esCliente = false;
    if ($actual['rol'] == 'Cliente') {
        $esCliente = true;
    }

    if (!preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{3,}$/', $nombre)) {
        error(400, 'Ingresa un nombre válido.');
    }

    if ($esCliente) {
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            error(400, 'Ingresa un correo válido.');
        }
        if (!preg_match('/^\d{10}$/', $telefono)) {
            error(400, 'El teléfono debe tener 10 dígitos.');
        }
        $empleado = '';
    } else {
        if (!preg_match('/^[a-zA-Z0-9._%+-]+@ipn\.mx$/', $correo)) {
            error(400, 'El correo debe pertenecer al dominio @ipn.mx.');
        }
        if (!preg_match('/^\d{4,10}$/', $empleado)) {
            error(400, 'El número de empleado debe tener entre 4 y 10 dígitos.');
        }
        if ($telefono != '' && !preg_match('/^\d{10}$/', $telefono)) {
            error(400, 'El teléfono debe tener 10 dígitos.');
        }
    }

    // La contraseña solo cambia si se llena alguno de sus tres campos.
    $cambiaPassword = false;
    if ($passwordActual != '' || $passwordNueva != '' || $passwordConfirmar != '') {
        $cambiaPassword = true;
    }
    if ($cambiaPassword) {
        if ($passwordActual == '' || $passwordNueva == '' || $passwordConfirmar == '') {
            error(400, 'Para cambiar la contraseña completa la actual, la nueva y su confirmación.');
        }
        if (!preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $passwordNueva)) {
            error(400, 'La nueva contraseña debe tener al menos 8 caracteres, una letra y un dígito.');
        }
        if ($passwordNueva != $passwordConfirmar) {
            error(400, 'Las contraseñas nuevas no coinciden.');
        }
    }

    // El correo no puede ser de otro usuario.
    $sql = 'SELECT id_usuario FROM usuarios WHERE correo = ? AND id_usuario <> ?';
    $valores = array($correo, $usuario['id_usuario']);
    $consulta = ejecutarConsulta($conexion, $sql, 'si', $valores);
    if ($consulta == false) {
        error(500, 'No se pudieron guardar tus datos. Inténtalo de nuevo.');
    }
    $resultado = mysqli_stmt_get_result($consulta);
    if (mysqli_fetch_assoc($resultado) != null) {
        error(409, 'Ese correo ya está registrado por otro usuario.');
    }

    // El número de empleado tampoco puede repetirse.
    if (!$esCliente) {
        $sql = 'SELECT id_usuario FROM usuarios
                WHERE numero_empleado = ? AND id_usuario <> ?';
        $valores = array($empleado, $usuario['id_usuario']);
        $consulta = ejecutarConsulta($conexion, $sql, 'si', $valores);
        if ($consulta == false) {
            error(500, 'No se pudieron guardar tus datos. Inténtalo de nuevo.');
        }
        $resultado = mysqli_stmt_get_result($consulta);
        if (mysqli_fetch_assoc($resultado) != null) {
            error(409, 'Ese número de empleado ya está registrado por otro usuario.');
        }
    }

    // NULLIF convierte texto vacío en NULL en la base de datos.
    if ($cambiaPassword) {
        $sql = 'SELECT password_hash FROM usuarios WHERE id_usuario = ?';
        $consulta = ejecutarConsulta($conexion, $sql, 'i', array($usuario['id_usuario']));
        if ($consulta == false) {
            error(500, 'No se pudieron guardar tus datos. Inténtalo de nuevo.');
        }
        $resultado = mysqli_stmt_get_result($consulta);
        $fila = mysqli_fetch_assoc($resultado);
        if ($fila == null || !password_verify($passwordActual, $fila['password_hash'])) {
            error(403, 'La contraseña actual no es correcta.');
        }

        $passwordHash = password_hash($passwordNueva, PASSWORD_DEFAULT);
        $sql = 'UPDATE usuarios
                SET nombre_completo = ?, correo = ?,
                    telefono = NULLIF(?, \'\'),
                    numero_empleado = NULLIF(?, \'\'),
                    password_hash = ?
                WHERE id_usuario = ?';
        $valores = array($nombre, $correo, $telefono, $empleado, $passwordHash, $usuario['id_usuario']);
        $consulta = ejecutarConsulta($conexion, $sql, 'sssssi', $valores);
    } else {
        $sql = 'UPDATE usuarios
                SET nombre_completo = ?, correo = ?,
                    telefono = NULLIF(?, \'\'),
                    numero_empleado = NULLIF(?, \'\')
                WHERE id_usuario = ?';
        $valores = array($nombre, $correo, $telefono, $empleado, $usuario['id_usuario']);
        $consulta = ejecutarConsulta($conexion, $sql, 'ssssi', $valores);
    }

    if ($consulta == false) {
        error(500, 'No se pudieron guardar tus datos. Inténtalo de nuevo.');
    }

    $_SESSION['usuario']['nombre'] = $nombre;
    $_SESSION['usuario']['correo'] = $correo;

    $respuesta = array();
    $respuesta['mensaje'] = 'Tus datos fueron guardados correctamente.';
    $respuesta['usuario'] = datosPerfil($conexion, $usuario['id_usuario']);
    ok($respuesta);
}

error(405, 'Método no permitido.');
