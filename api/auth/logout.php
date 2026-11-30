<?php
// POST api/auth/logout.php — cierra la sesión activa.
require_once __DIR__ . '/../helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    error(405, 'Método no permitido.');
}

unset($_SESSION['usuario'], $_SESSION['pendiente']);
session_destroy();
ok(['mensaje' => 'Sesión cerrada.']);
