<?php
// ============================================
// US-026.13: Crear endpoint importar
// Ubicación: public/api/conciliacion/importar.php
// Metodo: GET o POST
// ============================================

require_once __DIR__ . '/../../../vendor/autoload.php';

use LuxorCollection\Models\Conciliacion;

header('Content-Type: application/json');

try {
    // Soporte para archivo subido o ruta por parámetro
    if (isset($_FILES['csv']) && $_FILES['csv']['error'] === UPLOAD_ERR_OK) {
        // Archivo subido por POST
        $upload_dir = __DIR__ . '/../../../storage/app/temp/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $filename = $upload_dir . uniqid() . '.csv';
        move_uploaded_file($_FILES['csv']['tmp_name'], $filename);
        $ruta = $filename;
        
    } elseif (isset($_GET['ruta'])) {
        // Ruta pasada por GET
        $ruta = $_GET['ruta'];
        
    } else {
        throw new Exception("Debe enviar un archivo CSV o especificar una ruta");
    }

    $conciliacion = new Conciliacion();
    $resultado = $conciliacion->importarCSV($ruta);

    // Limpiar archivo temporal si se subió
    if (isset($filename) && file_exists($filename)) {
        unlink($filename);
    }

    echo json_encode([
        'ok' => true,
        'importados' => $resultado['importados'],
        'errores' => $resultado['errores']
    ]);

} catch (Exception $e) {
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage()
    ]);
}