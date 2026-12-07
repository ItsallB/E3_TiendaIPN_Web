<?php
// Funciones cortas que usan los demás PHP.
// La idea es no repetir en cada archivo lo mismo: responder JSON,
// leer los datos que manda JavaScript y revisar sesión/rol.

if (!isset($_SESSION)) {
    session_start();
}

define('ES_API', true);
header('Content-Type: application/json; charset=utf-8');

// Manda una respuesta JSON y termina el archivo.
function responder($codigo, $datos) {
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

// Respuesta de error con el formato que ya espera JavaScript.
function error($codigo, $mensaje) {
    $respuesta = array();
    $respuesta['ok'] = false;
    $respuesta['error'] = $mensaje;
    responder($codigo, $respuesta);
}

// Respuesta correcta. Siempre agrega ok = true.
function ok($datos = array()) {
    $respuesta = array();
    $respuesta['ok'] = true;
    foreach ($datos as $clave => $valor) {
        $respuesta[$clave] = $valor;
    }
    responder(200, $respuesta);
}

// JavaScript manda los datos en JSON. Esta función los convierte
// en un arreglo de PHP, parecido a usar $_POST en un formulario normal.
function cuerpoJson() {
    $texto = file_get_contents('php://input');
    $datos = json_decode($texto, true);
    if (is_array($datos)) {
        return $datos;
    }
    return array();
}

// Lee un dato de texto del JSON. Si no viene, regresa texto vacío.
function textoDato($datos, $campo) {
    if (!isset($datos[$campo])) {
        return '';
    }
    if (is_array($datos[$campo])) {
        return '';
    }
    return trim((string) $datos[$campo]);
}

// Ejecuta una consulta preparada con mysqli.
//
// En el SQL se ponen signos ?. Por ejemplo:
//   SELECT * FROM usuarios WHERE correo = ?
// $tipos dice qué es cada valor: s = texto, i = entero, d = decimal.
// $valores es la lista de valores que reemplazan los signos ?.
// Así el dato del usuario no se pega directo en el SQL.
function ejecutarConsulta($conexion, $sql, $tipos, $valores) {
    $consulta = mysqli_prepare($conexion, $sql);
    if ($consulta == false) {
        return false;
    }

    if ($tipos != '') {
        // mysqli_stmt_bind_param pide referencias a las variables.
        // Este bloque solo pasa la lista $valores a esa función.
        $referencias = array();
        $referencias[] = $consulta;
        $referencias[] = $tipos;
        for ($i = 0; $i < count($valores); $i++) {
            $referencias[] = &$valores[$i];
        }
        $sePudo = call_user_func_array('mysqli_stmt_bind_param', $referencias);
        if ($sePudo == false) {
            return false;
        }
    }

    $sePudo = mysqli_stmt_execute($consulta);
    if ($sePudo == false) {
        return false;
    }
    return $consulta;
}

function usuarioActual() {
    if (isset($_SESSION['usuario'])) {
        return $_SESSION['usuario'];
    }
    return null;
}

// Si no hay sesión activa, se detiene con error 401.
function exigirSesion() {
    $usuario = usuarioActual();
    if ($usuario == null) {
        error(401, 'Inicia sesión para continuar.');
    }
    return $usuario;
}

// $roles puede ser un texto ('Administrador') o una lista de roles.
function exigirRol($roles) {
    $usuario = exigirSesion();
    if (is_string($roles)) {
        $roles = array($roles);
    }
    if (!in_array($usuario['rol'], $roles)) {
        error(403, 'No tienes permiso para hacer esto.');
    }
    return $usuario;
}

// La BD guarda Administrador/Trabajador/Cliente.
// JavaScript usa admin/worker/cliente.
function rolJs($rol) {
    if ($rol == 'Administrador') {
        return 'admin';
    }
    if ($rol == 'Trabajador') {
        return 'worker';
    }
    return 'cliente';
}

// Precio con descuento, si el producto está en oferta.
function precioFinal($producto) {
    $precio = (float) $producto['precio'];
    $descuento = (int) $producto['porcentaje_descuento'];
    if ($producto['en_oferta'] == 1 && $descuento > 0) {
        $precio = $precio - ($precio * $descuento / 100);
    }
    return round($precio, 2);
}
