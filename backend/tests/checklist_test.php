<?php
/**
 * TEST SPRINT 7 - US-025 Checklist Calidad
 */
require_once __DIR__ . '/../vendor/autoload.php';
use LuxorCollection\Models\ChecklistCalidad;

// Colores para consola
const GREEN = "\033[32m";
const RED = "\033[31m";
const RESET = "\033[0m";

echo "🧪 Probando US-025: Checklist de Calidad\n";

$model = new ChecklistCalidad();
$orden_id = 9; // Usando tu orden de prueba recurrente

try {
    // 1. Probar Fallo (HT-190/193)
    echo "Prueba 1 (Fallo parcial): ";
    $items_mal = ['broches' => true, 'limpieza' => false, 'engaste' => true, 'sellado' => true];
    $model->crear($orden_id, 1, $items_mal, "Falla por limpieza");
    
    if (!ChecklistCalidad::estaAprobado($orden_id)) {
        echo GREEN . "✅ BLOQUEO OK\n" . RESET;
    } else {
        echo RED . "❌ FALLÓ: Debió bloquear la guía\n" . RESET;
    }

    // 2. Probar Éxito (HT-190)
    echo "Prueba 2 (Todo OK): ";
    $items_bien = ['broches' => true, 'limpieza' => true, 'engaste' => true, 'sellado' => true];
    $model->crear($orden_id, 1, $items_bien, "Perfecto");
    
    if (ChecklistCalidad::estaAprobado($orden_id)) {
        echo GREEN . "✅ APROBACIÓN OK\n" . RESET;
    } else {
        echo RED . "❌ FALLÓ: Debió aprobar la guía\n" . RESET;
    }

} catch (Exception $e) {
    echo RED . "ERROR: " . $e->getMessage() . RESET . "\n";
}