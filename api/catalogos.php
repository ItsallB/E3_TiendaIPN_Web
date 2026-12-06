<?php
// GET api/catalogos.php?tipo=categorias|colores|metodos_pago
// Listas para llenar los selects de los formularios.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

$mapa = [
    'categorias'   => ['tabla' => 'categorias',   'id' => 'id_categoria'],
    'colores'      => ['tabla' => 'colores',      'id' => 'id_color'],
    'metodos_pago' => ['tabla' => 'metodos_pago', 'id' => 'id_metodo_pago'],
];

$tipo = $_GET['tipo'] ?? '';
if (!isset($mapa[$tipo])) {
    error(400, 'Tipo de catálogo no válido.');
}

$tabla = $mapa[$tipo]['tabla'];
$colId = $mapa[$tipo]['id'];
$stmt = $pdo->query("SELECT $colId AS id, nombre FROM $tabla ORDER BY nombre");
ok(['items' => $stmt->fetchAll()]);
