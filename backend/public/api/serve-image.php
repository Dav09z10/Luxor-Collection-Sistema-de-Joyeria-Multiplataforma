<?php
/**
 * Publica imágenes del catálogo desde el almacenamiento del backend.
 * Lo invocan las interfaces que necesitan mostrar imágenes guardadas localmente.
 */

header('Access-Control-Allow-Origin: *');

$file = basename($_GET['file'] ?? '');
$subdir = basename($_GET['dir'] ?? 'productos');

if ($file === '') {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Archivo no especificado']);
    exit;
}

$nuevaUbicacion = __DIR__ . '/../storage/' . $subdir . '/' . $file;
$viejaUbicacion = __DIR__ . '/../../storage/' . $subdir . '/' . $file;

if (file_exists($nuevaUbicacion)) {
    $path = $nuevaUbicacion;
} elseif (file_exists($viejaUbicacion)) {
    $path = $viejaUbicacion;
} else {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Imagen no encontrada']);
    exit;
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$mimeTypes = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
    'avif' => 'image/avif',
    'svg' => 'image/svg+xml',
    'bmp' => 'image/bmp',
    'ico' => 'image/x-icon',
    'tiff' => 'image/tiff',
    'tif' => 'image/tiff',
    'heic' => 'image/heic',
    'heif' => 'image/heif',
];
$mime = $mimeTypes[$ext] ?? mime_content_type($path) ?: 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
