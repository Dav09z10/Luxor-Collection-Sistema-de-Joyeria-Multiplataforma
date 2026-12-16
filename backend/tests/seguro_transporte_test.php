<?php
/**
 * US-014 - Test Cálculo de Seguro de Transporte
 * 
 * HT-135: Test bcmul() con 2 decimales
 * HT-136: Test 1M → seguro 10K
 * HT-137: Test calcularTotal()
 * HT-140: Test end-to-end orden de 1M con seguro 10K
 * 
 * Ejecutar: php tests/seguro_transporte_test.php
 */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Utils/CalculadoraEnvio.php';
require_once __DIR__ . '/../src/Models/Orden.php';
require_once __DIR__ . '/../vendor/autoload.php';

use LuxorCollection\Utils\CalculadoraEnvio;
use LuxorCollection\Models\Orden;

// Colores
const GREEN = "\033[32m";
const RED = "\033[31m";
const YELLOW = "\033[33m";
const CYAN = "\033[36m";
const RESET = "\033[0m";

echo CYAN . "╔════════════════════════════════════════════════════════════════╗\n";
echo "║  TEST US-014 - CÁLCULO DE SEGURO DE TRANSPORTE (SPRINT 5)     ��\n";
echo "╚════════════════════════════════════════════════════════════════╝\n" . RESET;

$testsPasados = 0;
$testsFallidos = 0;

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 1: HT-135 - bcmul() con 2 decimales
// ═══════════════════════════════════════════════════════════════════════════════

echo YELLOW . "TEST 1: HT-135 - bcmul() precisión 2 decimales\n" . RESET;

try {
    // Asegurar que bcmath está disponible
    if (!function_exists('bcmul')) {
        throw new Exception("Extensión bcmath no está habilitada");
    }

    $resultado = bcmul('100.5', '2.3', 2);
    
    if ($resultado === '231.15') {
        echo GREEN . "✓ bcmul() funciona correctamente\n";
        echo "  - 100.5 * 2.3 = {$resultado}\n";
        echo "  - Precisión: 2 decimales\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Resultado incorrecto: {$resultado}");
    }

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 2: HT-136 - Test 1M → seguro 10K
// ═══════════════════════════════════════════════════════════════════════════════

echo YELLOW . "TEST 2: HT-136 - Fórmula: valor * 0.01 (1M → 10K)\n" . RESET;

try {
    $valor = 1000000;
    $seguro = CalculadoraEnvio::calcularSeguro($valor);
    
    // Validar: 1000000 * 0.01 = 10000.00
    if ($seguro === '10000.00') {
        echo GREEN . "✓ Seguro calculado correctamente\n";
        echo "  - Valor: \${$valor}\n";
        echo "  - Seguro (1%): \${$seguro}\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Seguro incorrecto: esperado 10000.00, obtenido {$seguro}");
    }

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 3: HT-137 - calcularTotal() suma todo
// ═══════════════════════════════════════════════════════════════════════════════

echo YELLOW . "TEST 3: HT-137 - calcularTotal() = subtotal + seguro + flete\n" . RESET;

try {
    $subtotal = 1000000;
    $seguro = 10000;
    $flete = 30000; // 3% de 1M

    $total = CalculadoraEnvio::calcularTotal($subtotal, $seguro, $flete);
    
    // Esperado: 1000000 + 10000 + 30000 = 1040000.00
    $esperado = '1040000.00';
    
    if ($total === $esperado) {
        echo GREEN . "✓ Total calculado correctamente\n";
        echo "  - Subtotal: \${$subtotal}\n";
        echo "  - Seguro: \${$seguro}\n";
        echo "  - Flete: \${$flete}\n";
        echo "  - TOTAL: \${$total}\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Total incorrecto: esperado {$esperado}, obtenido {$total}");
    }

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 4: HT-140 - Test end-to-end: Orden de 1M con seguro 10K
// ═══════════════════════════════════════════════════════════════════════════════

echo YELLOW . "TEST 4: HT-140 - End-to-end orden de 1M con seguro 10K\n" . RESET;

try {
    $orden = new Orden();
    
    // Crear orden de 1M
    $orden->setProductoId(11)  // Anillo
          ->setCantidad(1)
          ->setPrecioUnitario(1000000); // 1M

    // Procesar pago (calcula montos automáticamente)
    $orden_id = $orden->procesarPago();

    // Validaciones
    $subtotal = $orden->getSubtotal();
    $seguro = $orden->getSeguroTransporte();
    $flete = $orden->getFlete();
    $total = $orden->getTotal();

    echo GREEN . "✓ Orden procesada exitosamente (ID: {$orden_id})\n";
    echo "  - Subtotal: \${$subtotal}\n";
    echo "  - Seguro (1%): \${$seguro}\n";
    echo "  - Flete (3%): \${$flete}\n";
    echo "  - TOTAL: \${$total}\n\n";

    // Validar que seguro sea 10K
    if ($seguro == 10000) {
        echo GREEN . "✓ Seguro validado: 10000.00\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Seguro incorrecto: {$seguro}");
    }

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 5: Validar ordenes en BD
// ═══════════════════════════════════════════════════════════════════════════════

echo YELLOW . "TEST 5: Validar ordenes en BD\n" . RESET;

try {
    $db = \LuxorCollection\Database::getInstance();
    
    $sql = "SELECT * FROM ordenes ORDER BY creado_en DESC LIMIT 1";
    $resultado = $db->select($sql);
    
    if (!empty($resultado)) {
        $orden_bd = $resultado[0];
        
        echo GREEN . "✓ Orden encontrada en BD\n";
        echo "  - ID: {$orden_bd['id']}\n";
        echo "  - Subtotal: \${$orden_bd['subtotal']}\n";
        echo "  - Seguro: \${$orden_bd['seguro_transporte']}\n";
        echo "  - Flete: \${$orden_bd['flete']}\n";
        echo "  - Total: \${$orden_bd['total']}\n\n";
        
        $testsPasados++;
    } else {
        throw new Exception("No hay órdenes en la BD");
    }

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// RESUMEN
// ═══════════════════════════════════════════════════════════════════════════════

echo CYAN . "╔════════════════════════════════════════════════════════════════╗\n";
echo "║  RESUMEN DE TESTS US-014                                       ║\n";
echo "╚════════════════════════════════════════════════════════════════╝\n" . RESET;

echo GREEN . "✓ Tests Pasados: {$testsPasados}\n" . RESET;
if ($testsFallidos > 0) {
    echo RED . "✗ Tests Fallidos: {$testsFallidos}\n" . RESET;
}

$total = $testsPasados + $testsFallidos;
$porcentaje = ($total > 0) ? ($testsPasados / $total) * 100 : 0;

echo "\n" . CYAN . "Progreso: {$testsPasados}/{$total} ({$porcentaje}%)\n" . RESET;

if ($testsFallidos === 0) {
    echo "\n" . GREEN . "🎉 ¡US-014 completada exitosamente!\n" . RESET;
} else {
    echo "\n" . RED . "⚠️  Hay tests fallidos\n" . RESET;
}

echo "\n" . CYAN . "════════════════════════════════════════════════════════════════\n\n" . RESET;