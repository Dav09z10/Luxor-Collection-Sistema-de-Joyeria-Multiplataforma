<?php
/**
 * Ruta heredada de registro que delega en la acción central auth/registro.
 * Conserva compatibilidad con clientes que aún llaman esta URL.
 */

$_GET['action'] = 'auth/registro';
require_once dirname(__DIR__) . '/index.php';
