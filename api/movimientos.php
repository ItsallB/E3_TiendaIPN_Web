<?php
// GET api/movimientos.php — historial de movimientos de inventario
// (Trabajador o Administrador), los más recientes primero.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$usuario = exigirRol(['Trabajador', 'Administrador']);

$stmt = $pdo->query('SELECT m.id_movimiento, p.codigo, p.nombre AS producto, u.nombre_completo AS usuario,
    m.tipo, m.cantidad, m.fecha_movimiento
    FROM movimientos_inventario m
    JOIN productos p ON p.id_producto = m.id_producto
    JOIN usuarios u ON u.id_usuario = m.id_usuario
    ORDER BY m.fecha_movimiento DESC, m.id_movimiento DESC LIMIT 100');
ok(['movimientos' => $stmt->fetchAll()]);
