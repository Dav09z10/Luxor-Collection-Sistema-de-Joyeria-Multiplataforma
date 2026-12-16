<?php
// ============================================
// US-028.9: Crear endpoint descarga CSV
// Ubicación: public/api/reportes/exportar.php
// Método: GET
//
// Ejemplo: http://localhost:8000/api/reportes/exportar.php
// ============================================

require_once __DIR__ . '/../../../vendor/autoload.php';

use LuxorCollection\Models\Reporte;

try {
    $reporte = new Reporte();
    $filename = $reporte->exportarCSV();
    
    // ============================================
    // Headers para descarga de archivo CSV
    // ============================================
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="rentabilidad_productos.csv"');
    header('Cache-Control: no-cache, must-revalidate');
    
    // Leer y enviar archivo
    readfile($filename);
    
    // Opcional: eliminar archivo temporal después de descargar
    // unlink($filename);

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}