<?php
/**
 * Diagnóstico de consola para consultar los roles y usuarios almacenados en la base activa.
 * Se ejecuta manualmente durante soporte; no forma parte de las rutas HTTP de producción.
 */

require 'vendor/autoload.php';
require 'config/database.php';

use LuxorCollection\Database;

$db = Database::getInstance();

echo "Roles actuales en la tabla usuarios:\n";
$roles = $db->select('SELECT DISTINCT rol FROM usuarios');
foreach ($roles as $rol) {
    echo "- " . $rol['rol'] . "\n";
}

$totalUsuarios = $db->select('SELECT COUNT(*) as c FROM usuarios');
echo "\nTotal de usuarios: " . $totalUsuarios[0]['c'] . "\n";

echo "\nUsuarios existentes:\n";
$usuarios = $db->select('SELECT id, email, nombre, rol FROM usuarios');
foreach ($usuarios as $u) {
    echo "ID: {$u['id']} | Email: {$u['email']} | Nombre: {$u['nombre']} | Rol: {$u['rol']}\n";
}