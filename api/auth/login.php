<?php
// POST api/auth/login.php
// Verifica el correo y la contraseña contra la base de datos y, si son
// correctos, guarda la sesión como "pendiente": el captcha simulado la
// activa (ver api/auth/captcha.php). El rol viene de la base de datos;
// el dominio del correo NUNCA otorga un rol por sí solo.
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    error(405, 'Método no permitido.');
}

$datos = cuerpoJson();
$correo   = trim($datos['correo'] ?? '');
$password = $datos['password'] ?? '';

if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || $password === '') {
    error(400, 'Ingresa tu correo y tu contraseña.');
}

try {
    $stmt = $pdo->prepare('SELECT u.id_usuario, u.nombre_completo, u.correo, u.password_hash, r.nombre AS rol FROM usuarios u JOIN roles r ON r.id_rol = u.id_rol WHERE u.correo = ?');
    $stmt->execute([$correo]);
    $usuario = $stmt->fetch();

    if (!$usuario || !password_verify($password, $usuario['password_hash'])) {
        error(401, 'Correo o contraseña incorrectos.');
    }

    // Sesión pendiente de verificación (captcha). Todavía no es sesión activa.
    $_SESSION['pendiente'] = [
        'id_usuario' => (int) $usuario['id_usuario'],
        'nombre'     => $usuario['nombre_completo'],
        'correo'     => $usuario['correo'],
        'rol'        => $usuario['rol'],
    ];
    unset($_SESSION['usuario']);

    ok(['mensaje' => 'Credenciales correctas. Completa la verificación.']);
} catch (PDOException $e) {
    error(500, 'No se pudo iniciar sesión. Inténtalo de nuevo.');
}
