<?php
/**
 * TEST US-017 Generación de Guías Discretas
 * Ejecutar: php tests/guia_test.php
 */
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/Database.php';

use LuxorCollection\Models\Logistica;
use LuxorCollection\Database;

const GREEN = "\033[32m";
const RED = "\033[31m";
const YELLOW = "\033[33m";
const RESET = "\033[0m";

echo YELLOW . "📦 TEST US-017: GUÍAS DISCRETAS\n\n" . RESET;

$logistica = new Logistica();
$db = Database::getInstance();

// Asegurarse de usar la orden #9 (que ya tiene checklist aprobado gracias a tu test anterior)
$orden_id = 9; 

// ===========================================
// PRUEBA 1: Filtrado de palabras (HT-197)
// ===========================================
echo "Prueba 1: Filtrado de Descripciones... ";
$descripcionReal = "Anillo de Oro 18 Quilates con Diamante central. Joya de Lujo.";
$filtrada = $logistica->filtrarDescripcion($descripcionReal);

// Validamos que NO existan las palabras
$contieneProhibidas = preg_match('/(oro|diamante|joya|lujo|quilates)/i', $filtrada);

if (!$contieneProhibidas && str_contains($filtrada, 'Accesorio')) {
    echo GREEN . "✅ OK\n" . RESET;
    echo "  > Original: $descripcionReal\n";
    echo "  > Segura:   $filtrada\n\n";
} else {
    echo RED . "❌ Falló el filtro de palabras.\n" . RESET;
}

// ===========================================
// PRUEBA 2: Generación Completa (HT-202 a HT-207)
// ===========================================
echo "Prueba 2: Generación de Guía PDF... \n";
try {
    // Para que el test sea confiable, ponemos temporalmente un nombre "peligroso" al producto de la orden 9
    $db->execute("UPDATE productos SET nombre = 'Cadena de Oro Fino' WHERE id = (SELECT producto_id FROM ordenes WHERE id = 9)");
    
    $resultado = $logistica->generarGuia($orden_id);
    
    if ($resultado['success']) {
        echo "  " . GREEN . "✅ PDF Generado con éxito\n" . RESET;
        echo "  > Mock Guía: {$resultado['guia']}\n";
        echo "  > Ruta: {$resultado['ruta']}\n";
        echo "  > Contenido impreso: {$resultado['descripcion_segura']}\n";
        
        // Validar que el archivo físico exista
        if (file_exists($resultado['ruta'])) {
            echo "  " . GREEN . "✅ El archivo PDF existe físicamente en storage.\n" . RESET;
        } else {
            echo "  " . RED . "❌ El PDF no se guardó en el disco.\n" . RESET;
        }
    }
} catch (Exception $e) {
    echo "  " . RED . "❌ Error: " . $e->getMessage() . "\n" . RESET;
}