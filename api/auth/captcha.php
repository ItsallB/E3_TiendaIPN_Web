<?php
// POST api/auth/captcha.php
// Después del captcha simulado, la sesión pendiente se vuelve activa.

require_once __DIR__ . '/../helpers.php';

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    error(405, 'Método no permitido.');
}

if (!isset($_SESSION['pendiente'])) {
    error(401, 'Primero inicia sesión.');
}

$pendiente = $_SESSION['pendiente'];
$_SESSION['usuario'] = $pendiente;
unset($_SESSION['pendiente']);

$usuario = array();
$usuario['nombre'] = $pendiente['nombre'];
$usuario['correo'] = $pendiente['correo'];
$usuario['rol'] = $pendiente['rol'];
$usuario['rol_js'] = rolJs($pendiente['rol']);

ok(array('usuario' => $usuario));
