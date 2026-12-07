<?php
// Conexión a MySQL en XAMPP, como en clase:
// servidor localhost, usuario root, sin contraseña.
// La base del proyecto se llama ipn_store.

mysqli_report(MYSQLI_REPORT_OFF);

$servidor = 'localhost';
$usuario = 'root';
$pass = '';
$bd = 'ipn_store';

$conexion = mysqli_connect($servidor, $usuario, $pass, $bd);

if ($conexion == false) {
    http_response_code(500);
    $mensaje = 'Error de conexión a la base de datos. Revisa que en XAMPP estén corriendo Apache y MySQL, y que la base ipn_store exista (impórtala desde phpMyAdmin con database/IPN_STORE_mysql.sql).';

    // Los archivos de la API responden JSON.
    // test_conexion.php se abre en el navegador y muestra texto.
    if (defined('ES_API')) {
        header('Content-Type: application/json; charset=utf-8');
        $respuesta = array();
        $respuesta['ok'] = false;
        $respuesta['error'] = $mensaje;
        echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
        exit;
    }
    die($mensaje);
}

mysqli_set_charset($conexion, 'utf8mb4');
