<?php
// Funciones comunes de la API de IPN Store: sesiones, respuestas JSON y
// control de roles. Todos los endpoints requieren este archivo primero y
// después api/conexion.php (que crea $pdo).
//
// Roles en la base de datos: Administrador, Trabajador, Cliente.
// En el frontend se usan: admin, worker, cliente.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('ES_API', true);

header('Content-Type: application/json; charset=utf-8');

function responder($codigo, $datos) {
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function error($codigo, $mensaje) {
    responder($codigo, ['ok' => false, 'error' => $mensaje]);
}

function ok($datos = []) {
    responder(200, array_merge(['ok' => true], $datos));
}

// Lee el cuerpo JSON de la petición (devuelve [] si no hay o no es válido).
function cuerpoJson() {
    $raw = file_get_contents('php://input');
    $datos = json_decode($raw, true);
    return is_array($datos) ? $datos : [];
}

function usuarioActual() {
    return $_SESSION['usuario'] ?? null;
}

function exigirSesion() {
    $usuario = usuarioActual();
    if (!$usuario) {
        error(401, 'Inicia sesión para continuar.');
    }
    return $usuario;
}

function exigirRol($roles) {
    $usuario = exigirSesion();
    if (!in_array($usuario['rol'], (array) $roles, true)) {
        error(403, 'No tienes permiso para hacer esto.');
    }
    return $usuario;
}

// Convierte el rol de la base de datos al rol que usa el frontend.
function rolJs($rolDb) {
    $mapa = ['Administrador' => 'admin', 'Trabajador' => 'worker', 'Cliente' => 'cliente'];
    return $mapa[$rolDb] ?? 'cliente';
}

// Precio final de un producto según su oferta (10 % en los productos en oferta).
function precioFinal($producto) {
    $precio = (float) $producto['precio'];
    if (!empty($producto['en_oferta']) && (int) $producto['porcentaje_descuento'] > 0) {
        $precio = $precio * (1 - (int) $producto['porcentaje_descuento'] / 100);
    }
    return round($precio, 2);
}
