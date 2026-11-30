<?php
// POST api/auth/captcha.php
// Activa la sesión pendiente después de la verificación simulada.
// Sin una sesión pendiente (es decir, sin haber pasado por el login),
// no hay nada que activar.
require_once __DIR__ . '/../helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    error(405, 'Método no permitido.');
}

$pendiente = $_SESSION['pendiente'] ?? null;
if (!$pendiente) {
    error(401, 'Primero inicia sesión.');
}

$_SESSION['usuario'] = $pendiente;
unset($_SESSION['pendiente']);

ok([
    'usuario' => [
        'nombre' => $pendiente['nombre'],
        'correo' => $pendiente['correo'],
        'rol'    => $pendiente['rol'],
        'rol_js' => rolJs($pendiente['rol']),
    ],
]);
