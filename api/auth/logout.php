<?php
// POST api/auth/logout.php
// Cierra la sesión.

require_once __DIR__ . '/../helpers.php';

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    error(405, 'Método no permitido.');
}

unset($_SESSION['usuario']);
unset($_SESSION['pendiente']);
session_destroy();

ok(array('mensaje' => 'Sesión cerrada.'));
