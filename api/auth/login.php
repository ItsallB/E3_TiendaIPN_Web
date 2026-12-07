<?php
// POST api/auth/login.php
// Revisa correo y contraseña. Si están bien, guarda una sesión
// "pendiente". Todavía falta pasar el captcha simulado.

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../conexion.php';

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    error(405, 'Método no permitido.');
}

$datos = cuerpoJson();
$correo = textoDato($datos, 'correo');
$password = '';
if (isset($datos['password']) && is_string($datos['password'])) {
    $password = $datos['password'];
}

if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || $password == '') {
    error(400, 'Ingresa tu correo y tu contraseña.');
}

// Se busca el usuario y su rol. El rol sale de la base de datos,
// no del dominio del correo.
$sql = 'SELECT u.id_usuario, u.nombre_completo, u.correo, u.password_hash,
        r.nombre AS rol
        FROM usuarios u
        JOIN roles r ON r.id_rol = u.id_rol
        WHERE u.correo = ?';
$consulta = ejecutarConsulta($conexion, $sql, 's', array($correo));
if ($consulta == false) {
    error(500, 'No se pudo iniciar sesión. Inténtalo de nuevo.');
}

$resultado = mysqli_stmt_get_result($consulta);
$usuario = mysqli_fetch_assoc($resultado);

if ($usuario == null || !password_verify($password, $usuario['password_hash'])) {
    error(401, 'Correo o contraseña incorrectos.');
}

// Sesión pendiente de captcha. Aún no es la sesión activa.
$pendiente = array();
$pendiente['id_usuario'] = (int) $usuario['id_usuario'];
$pendiente['nombre'] = $usuario['nombre_completo'];
$pendiente['correo'] = $usuario['correo'];
$pendiente['rol'] = $usuario['rol'];
$_SESSION['pendiente'] = $pendiente;
unset($_SESSION['usuario']);

ok(array('mensaje' => 'Credenciales correctas. Completa la verificación.'));
