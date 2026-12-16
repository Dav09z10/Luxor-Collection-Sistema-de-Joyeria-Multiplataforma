<?php
/**
 * US-016 - Mini Test KYC de Seguridad (Parte 1)
 * ...
 */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Models/KYC.php';
require_once __DIR__ . '/../vendor/autoload.php';

use LuxorCollection\Models\KYC;

// Colores
const GREEN = "\033[32m";
const RED = "\033[31m";
const YELLOW = "\033[33m";
const CYAN = "\033[36m";
const RESET = "\033[0m";

// ═══════════════════════════════════════════════════════════════════════════════
// LIMPIAR BD ANTES DE EJECUTAR TESTS
// ═══════════════════════════════════════════════════════════════════════════════

try {
    $db = \LuxorCollection\Database::getInstance();
    
    // Limpiar tabla kyc_solicitudes para tests limpios
    $db->execute("DELETE FROM kyc_solicitudes WHERE usuario_id = 1 AND orden_id >= 100");
    error_log("[TEST] Tabla kyc_solicitudes limpiada para usuario 1");
    
} catch (Exception $e) {
    error_log("[TEST] Error limpiando BD: " . $e->getMessage());
}

echo CYAN . "╔════════════════════════════════════════════════════════════════╗\n";
echo "║  MINI TEST US-016 - KYC DE SEGURIDAD (SPRINT 5)               ║\n";
echo "║  (Test completo en SPRINT 6 - Parte 2)                        ║\n";
echo "╚════════════════════════════════════════════════════════════════╝\n" . RESET;

$testsPasados = 0;
$testsFallidos = 0;

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 1: HT-154, HT-155 - Evaluar necesidad (monto < umbral)
// ════════════════════════════════════════════════════════════��══════════════════

echo YELLOW . "TEST 1: HT-154, HT-155 - Monto NO supera umbral\n" . RESET;

try {
    // Monto: $2M (umbral: $5M)
    $resultado = KYC::evaluarNecesidad(1, 1, 2000000);

    if (!$resultado['requiere_kyc']) {
        echo GREEN . "✓ Correctamente NO requiere KYC\n";
        echo "  - Monto: \$2,000,000\n";
        echo "  - Umbral: \${$resultado['umbral']}\n";
        echo "  - Requiere KYC: No\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Debería NO requerir KYC");
    }

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 2: HT-154, HT-155 - Evaluar necesidad (monto > umbral)
// ═══════════════════════════════════════════════════════════════════════════════

echo YELLOW . "TEST 2: HT-154, HT-155 - Monto SUPERA umbral (crea solicitud)\n" . RESET;

try {
    // Monto: $6M (umbral: $5M) → Requiere KYC
    // Usar orden_id diferente para evitar conflicto
    $resultado = KYC::evaluarNecesidad(1, 100, 6000000);

    if ($resultado['requiere_kyc'] && !empty($resultado['solicitud_id'])) {
        echo GREEN . "✓ Solicitud KYC creada correctamente\n";
        echo "  - Monto: \$6,000,000\n";
        echo "  - Requiere KYC: Sí\n";
        echo "  - Solicitud ID: {$resultado['solicitud_id']}\n";
        echo "  - Estado: {$resultado['estado']}\n\n";
        
        $solicitud_id = $resultado['solicitud_id'];
        $testsPasados++;
    } else {
        throw new Exception("Debería crear solicitud KYC");
    }

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
    $solicitud_id = null;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 3: HT-156, HT-157 - Cambiar estado (válido)
// ═══════════════════════════════════════════════════════════════════════════════

echo YELLOW . "TEST 3: HT-156, HT-157 - Cambiar estado (válido)\n" . RESET;

try {
    if (!isset($solicitud_id)) {
        throw new Exception("Necesita solicitud_id del test 2");
    }

    $kyc = new KYC();
    
    // Primera transición: pendiente_documento → documento_subido
    $kyc->cambiarEstado($solicitud_id, 'documento_subido');
    
    // Segunda transición: documento_subido → en_revision
    $kyc->cambiarEstado($solicitud_id, 'en_revision');

    echo GREEN . "✓ Estados cambiados correctamente\n";
    echo "  - Transición 1: pendiente_documento → documento_subido\n";
    echo "  - Transición 2: documento_subido → en_revision\n";
    echo "  - Solicitud ID: {$solicitud_id}\n\n";
    $testsPasados++;

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 4: HT-159 - Retornar requiere_kyc y solicitud_id
// ═══════════════════════════════════════════════════════════════════════════════

echo YELLOW . "TEST 4: HT-159 - Obtener datos de solicitud\n" . RESET;

try {
    if (!isset($solicitud_id)) {
        throw new Exception("Necesita solicitud_id del test 2");
    }

    $solicitud = KYC::obtenerPorId($solicitud_id);

    if ($solicitud && $solicitud['estado'] === 'en_revision') {
        echo GREEN . "✓ Datos de solicitud obtenidos\n";
        echo "  - Solicitud ID: {$solicitud['id']}\n";
        echo "  - Usuario ID: {$solicitud['usuario_id']}\n";
        echo "  - Monto: \${$solicitud['monto_declarado']}\n";
        echo "  - Estado: {$solicitud['estado']}\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Datos incorrectos o estado no es en_revision. Estado actual: " . ($solicitud['estado'] ?? 'null'));
    }

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 5: HT-158 - Verificar checkout (bloqueado)
// ═══════════════════════════════════════════════════════════════════════════════

echo YELLOW . "TEST 5: HT-158 - Verificar checkout (bloqueado)\n" . RESET;

try {
    // Usuario con solicitud pendiente NO puede hacer checkout
    $resultado = KYC::puedeCheckout(1);

    if (!$resultado['puede_checkout']) {
        echo GREEN . "✓ Checkout bloqueado correctamente\n";
        echo "  - Puede hacer checkout: No\n";
        echo "  - Motivo: {$resultado['motivo']}\n";
        echo "  - Estado KYC: {$resultado['estado_kyc']}\n";
        echo "  - Solicitud ID: {$resultado['solicitud_id']}\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Debería estar bloqueado");
    }

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 6: HT-156 - Transiciones inválidas
// ═══════════════════════════════════════════════════════════════════════════════

echo YELLOW . "TEST 6: HT-156 - Validar transiciones inválidas\n" . RESET;

try {
    if (!isset($solicitud_id)) {
        throw new Exception("Necesita solicitud_id del test 2");
    }

    $kyc = new KYC();
    
    // Intentar transición inválida: en_revision → documento_subido (hacia atrás)
    try {
        $kyc->cambiarEstado($solicitud_id, 'documento_subido');
        throw new Exception("Debería rechazar transición inválida");
    } catch (\LuxorCollection\Exceptions\InvalidArgumentException $e) {
        // Esperado: transición inválida
        echo GREEN . "✓ Transiciones inválidas rechazadas correctamente\n";
        echo "  - Intentó: en_revision → documento_subido (inválido)\n";
        echo "  - Error capturado: " . $e->getMessage() . "\n\n";
        $testsPasados++;
    }

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 7: HT-157 - Cambiar a estado aprobado
// ═══════════════════════════════════════════════════════════════════════════════

echo YELLOW . "TEST 7: HT-157 - Cambiar a estado aprobado\n" . RESET;

try {
    if (!isset($solicitud_id)) {
        throw new Exception("Necesita solicitud_id del test 2");
    }

    $kyc = new KYC();
    
    // Transición: en_revision → aprobado
    $kyc->cambiarEstado($solicitud_id, 'aprobado', admin_id: 2);

    $solicitud = KYC::obtenerPorId($solicitud_id);

    if ($solicitud['estado'] === 'aprobado') {
        echo GREEN . "✓ Solicitud aprobada correctamente\n";
        echo "  - Estado: {$solicitud['estado']}\n";
        echo "  - Validado por admin ID: {$solicitud['validado_por_admin_id']}\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Estado debería ser aprobado, es: " . $solicitud['estado']);
    }

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 8: HT-158 - Verificar checkout (desbloqueado)
// ═══════════════════════════════════════════════════════════════════════════════

echo YELLOW . "TEST 8: HT-158 - Verificar checkout después de aprobación\n" . RESET;

try {
    // Usuario con KYC aprobado SÍ puede hacer checkout
    $resultado = KYC::puedeCheckout(1);

    if ($resultado['puede_checkout']) {
        echo GREEN . "✓ Checkout desbloqueado correctamente\n";
        echo "  - Puede hacer checkout: Sí\n";
        echo "  - Motivo: {$resultado['motivo']}\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Debería estar desbloqueado después de aprobación. Motivo: " . $resultado['motivo']);
    }

} catch (Exception $e) {
    echo RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// RESUMEN
// ═══════════════════════════════════════════════════════════════════════════════

echo CYAN . "╔════════════════════════════════════════════════════════════════╗\n";
echo "║  RESUMEN MINI TEST US-016                                      ║\n";
echo "╚════════════════════════════════════════════════════════════════╝\n" . RESET;

echo GREEN . "✓ Tests Pasados: {$testsPasados}\n" . RESET;
if ($testsFallidos > 0) {
    echo RED . "✗ Tests Fallidos: {$testsFallidos}\n" . RESET;
}

$total = $testsPasados + $testsFallidos;
$porcentaje = ($total > 0) ? ($testsPasados / $total) * 100 : 0;

echo "\n" . CYAN . "Progreso: {$testsPasados}/{$total} ({$porcentaje}%)\n" . RESET;

if ($testsFallidos === 0) {
    echo "\n" . GREEN . "🎉 ¡US-016 Parte 1 completada exitosamente!\n" . RESET;
    echo YELLOW . "📋 Test completo será en SPRINT 6 (Parte 2)\n" . RESET;
    echo CYAN . "\nSubtareas completadas:\n";
    echo "  ✓ HT-151: Tabla kyc_solicitudes creada\n";
    echo "  ✓ HT-152: Config kyc_umbral_pesos insertada\n";
    echo "  ✓ HT-153: Modelo KYC.php implementado\n";
    echo "  ✓ HT-154: evaluarNecesidad() funcional\n";
    echo "  ✓ HT-155: Crea solicitud si supera umbral\n";
    echo "  ✓ HT-156: Estados válidos y transiciones\n";
    echo "  ✓ HT-157: cambiarEstado() funcional\n";
    echo "  ✓ HT-158: Bloqueo de checkout implementado\n";
    echo "  ✓ HT-159: Retorna requiere_kyc y solicitud_id\n" . RESET;
} else {
    echo "\n" . RED . "⚠️  Hay tests fallidos\n" . RESET;
}

echo "\n" . CYAN . "════════════════════════════════════════════════════════════════\n\n" . RESET;
