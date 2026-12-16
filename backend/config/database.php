<?php
/**
 * Devuelve los parámetros PDO de MySQL usando las variables de entorno del backend.
 * Lo consume el bootstrap de conexión para mantener las credenciales fuera del código.
 */

return [
    'host' => $_ENV['DB_HOST'] ?? 'localhost',
    'port' => 3306,
    'database' => $_ENV['DB_NAME'] ?? 'luxor_collection',
    'username' => $_ENV['DB_USER'] ?? 'root',
    'password' => $_ENV['DB_PASS'] ?? '',
    'charset' => 'utf8',

    'options' => [
        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        \PDO::ATTR_EMULATE_PREPARES => false,
        \PDO::ATTR_PERSISTENT => true,
    ]
];
