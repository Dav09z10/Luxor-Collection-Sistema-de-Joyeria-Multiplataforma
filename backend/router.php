<?php
/**
 * Router de desarrollo de PHP integrado.
 * Sirve archivos existentes y dirige API y monitor a sus puntos de entrada públicos.
 */

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $path;

if (file_exists($file) && !is_dir($file)) {
    return false;
}

// APIs
if (strpos($path, '/api') === 0) {
    include __DIR__ . '/public/api/index.php';
    return true;
}

// Frontend
if ($path === '/' || strpos($path, '/public') === 0) {
    include __DIR__ . '/public/index.php';
    return true;
}

http_response_code(404);
echo "404 - El recurso no existe en LuxorCollection";