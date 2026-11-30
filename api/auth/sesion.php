<?php
// GET api/auth/sesion.php — devuelve la sesión activa (o null si no hay).
require_once __DIR__ . '/../helpers.php';

$usuario = usuarioActual();
if (!$usuario) {
    ok(['usuario' => null]);
}
ok(['usuario' => [
    'id_usuario' => (int) $usuario['id_usuario'],
    'nombre'     => $usuario['nombre'],
    'correo'     => $usuario['correo'],
    'rol'        => $usuario['rol'],
    'rol_js'     => rolJs($usuario['rol']),
]]);
