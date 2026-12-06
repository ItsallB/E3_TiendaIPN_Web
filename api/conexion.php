<?php
// Conexión a la base de datos ipn_store (XAMPP, MySQL/MariaDB en local).
// Host: localhost — Usuario: root — Contraseña: vacía (la de XAMPP por defecto).
// Para usarla en cualquier endpoint: require_once __DIR__ . '/conexion.php';
// y la variable $pdo ya está lista para consultas preparadas.
//
// Si la conexión falla y el archivo se cargó desde un endpoint de la API
// (helpers.php define ES_API), responde con JSON; en caso contrario muestra
// el mensaje en texto plano (por ejemplo, en test_conexion.php).

$host    = 'localhost';
$db      = 'ipn_store';
$user    = 'root';
$pass    = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    http_response_code(500);
    $mensaje = 'Error de conexión a la base de datos. Revisa que en XAMPP estén corriendo Apache y MySQL, y que la base ipn_store exista (impórtala desde phpMyAdmin con database/IPN_STORE_mysql.sql).';
    if (defined('ES_API')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $mensaje], JSON_UNESCAPED_UNICODE);
        exit;
    }
    die($mensaje);
}
