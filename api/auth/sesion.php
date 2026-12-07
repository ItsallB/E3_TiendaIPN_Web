<?php
// GET api/auth/sesion.php
// Devuelve el usuario de la sesión activa, o null si no hay sesión.

require_once __DIR__ . '/../helpers.php';

$usuario = usuarioActual();
if ($usuario == null) {
    ok(array('usuario' => null));
}

$datos = array();
$datos['id_usuario'] = (int) $usuario['id_usuario'];
$datos['nombre'] = $usuario['nombre'];
$datos['correo'] = $usuario['correo'];
$datos['rol'] = $usuario['rol'];
$datos['rol_js'] = rolJs($usuario['rol']);

ok(array('usuario' => $datos));
