<?php
// api/perfil.php — perfil del usuario con sesión activa.
//
// GET    devuelve nombre, correo, teléfono, número de empleado, registro y rol.
// PATCH  actualiza los datos editables. La contraseña solo cambia si se
//        envía la actual correcta junto con la nueva y su confirmación.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$usuario = exigirSesion();
$metodo = $_SERVER['REQUEST_METHOD'];

function datosPerfil($pdo, $idUsuario) {
    $stmt = $pdo->prepare('SELECT u.nombre_completo AS nombre, u.correo, u.telefono, u.numero_empleado, u.fecha_registro, r.nombre AS rol
        FROM usuarios u JOIN roles r ON r.id_rol = u.id_rol WHERE u.id_usuario = ?');
    $stmt->execute([$idUsuario]);
    return $stmt->fetch();
}

if ($metodo === 'GET') {
    $datos = datosPerfil($pdo, $usuario['id_usuario']);
    if (!$datos) {
        error(404, 'Usuario no encontrado.');
    }
    ok(['usuario' => $datos]);
}

if ($metodo === 'PATCH') {
    $datos = cuerpoJson();
    $actual = datosPerfil($pdo, $usuario['id_usuario']);
    if (!$actual) {
        error(404, 'Usuario no encontrado.');
    }

    $nombre = trim($datos['nombre'] ?? '');
    $correo = trim($datos['correo'] ?? '');
    $telefono = trim($datos['telefono'] ?? '');
    $empleado = trim($datos['numero_empleado'] ?? '');
    $passwordActual = $datos['password_actual'] ?? '';
    $passwordNueva = $datos['password_nueva'] ?? '';
    $passwordConfirmar = $datos['password_confirmar'] ?? '';
    $esCliente = $actual['rol'] === 'Cliente';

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
        $empleado = null;
    } else {
        if (!preg_match('/^[a-zA-Z0-9._%+-]+@ipn\.mx$/', $correo)) {
            error(400, 'El correo debe pertenecer al dominio @ipn.mx.');
        }
        if (!preg_match('/^\d{4,10}$/', $empleado)) {
            error(400, 'El número de empleado debe tener entre 4 y 10 dígitos.');
        }
        if ($telefono !== '' && !preg_match('/^\d{10}$/', $telefono)) {
            error(400, 'El teléfono debe tener 10 dígitos.');
        }
        $telefono = $telefono === '' ? null : $telefono;
    }

    $cambiaPassword = $passwordActual !== '' || $passwordNueva !== '' || $passwordConfirmar !== '';
    if ($cambiaPassword) {
        if ($passwordActual === '' || $passwordNueva === '' || $passwordConfirmar === '') {
            error(400, 'Para cambiar la contraseña completa la actual, la nueva y su confirmación.');
        }
        if (!preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $passwordNueva)) {
            error(400, 'La nueva contraseña debe tener al menos 8 caracteres, una letra y un dígito.');
        }
        if ($passwordNueva !== $passwordConfirmar) {
            error(400, 'Las contraseñas nuevas no coinciden.');
        }
    }

    try {
        $stmt = $pdo->prepare('SELECT id_usuario FROM usuarios WHERE correo = ? AND id_usuario <> ?');
        $stmt->execute([$correo, $usuario['id_usuario']]);
        if ($stmt->fetch()) {
            error(409, 'Ese correo ya está registrado por otro usuario.');
        }
        if (!$esCliente) {
            $stmt = $pdo->prepare('SELECT id_usuario FROM usuarios WHERE numero_empleado = ? AND id_usuario <> ?');
            $stmt->execute([$empleado, $usuario['id_usuario']]);
            if ($stmt->fetch()) {
                error(409, 'Ese número de empleado ya está registrado por otro usuario.');
            }
        }

        if ($cambiaPassword) {
            $stmt = $pdo->prepare('SELECT password_hash FROM usuarios WHERE id_usuario = ?');
            $stmt->execute([$usuario['id_usuario']]);
            $fila = $stmt->fetch();
            if (!$fila || !password_verify($passwordActual, $fila['password_hash'])) {
                error(403, 'La contraseña actual no es correcta.');
            }
            $stmt = $pdo->prepare('UPDATE usuarios SET nombre_completo = ?, correo = ?, telefono = ?, numero_empleado = ?, password_hash = ? WHERE id_usuario = ?');
            $stmt->execute([$nombre, $correo, $telefono, $empleado, password_hash($passwordNueva, PASSWORD_DEFAULT), $usuario['id_usuario']]);
        } else {
            $stmt = $pdo->prepare('UPDATE usuarios SET nombre_completo = ?, correo = ?, telefono = ?, numero_empleado = ? WHERE id_usuario = ?');
            $stmt->execute([$nombre, $correo, $telefono, $empleado, $usuario['id_usuario']]);
        }

        $_SESSION['usuario']['nombre'] = $nombre;
        $_SESSION['usuario']['correo'] = $correo;
        ok(['mensaje' => 'Tus datos fueron guardados correctamente.', 'usuario' => datosPerfil($pdo, $usuario['id_usuario'])]);
    } catch (PDOException $e) {
        error(500, 'No se pudieron guardar tus datos. Inténtalo de nuevo.');
    }
}

error(405, 'Método no permitido.');
