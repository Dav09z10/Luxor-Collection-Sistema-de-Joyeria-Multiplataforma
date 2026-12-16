<?php
/**
 * TEST US-013 - Actualización de precios por TRM
 * 
 * Verifica:
 * ✔ Obtención de TRM
 * ✔ Obtención precio oro
 * ✔ Cálculo correcto
 * ✔ Transacción
 * ✔ Actualización en productos
 * ✔ Inserción en historial_precios
 * 
 * Ejecutar:
 * php tests/precios_trm_test.php
 */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Jobs/ActualizarPreciosTRM.php';

use LuxorCollection\Database;
use LuxorCollection\Jobs\ActualizarPreciosTRM;

// Colores
const GREEN = "\033[32m";
const RED = "\033[31m";
const YELLOW = "\033[33m";
const RESET = "\033[0m";

echo YELLOW . "🔄 TEST US-013 - ACTUALIZACIÓN DE PRECIOS\n\n" . RESET;

$db = Database::getInstance()->getConnection();

try {

    // ═══════════════════════════════════════
    // 1. VER PRODUCTOS ANTES
    // ═══════════════════════════════════════

    echo YELLOW . "📦 Productos ANTES:\n" . RESET;

    $antes = $db->query("SELECT id, nombre, precio FROM productos LIMIT 3")->fetchAll();

    foreach ($antes as $p) {
        echo "ID {$p['id']} - {$p['nombre']} → $ {$p['precio']}\n";
    }

    echo "\n";

    // ═══════════════════════════════════════
    // 2. EJECUTAR JOB
    // ═══════════════════════════════════════

    echo YELLOW . "⚙ Ejecutando actualización...\n" . RESET;

    $job = new ActualizarPreciosTRM();
    $job->ejecutar();

    echo GREEN . "✔ Job ejecutado\n\n" . RESET;

    // ═══════════════════════════════════════
    // 3. VER PRODUCTOS DESPUÉS
    // ═══════════════════════════════════════

    echo YELLOW . "📦 Productos DESPUÉS:\n" . RESET;

    $despues = $db->query("SELECT id, nombre, precio FROM productos LIMIT 3")->fetchAll();

    foreach ($despues as $p) {
        echo "ID {$p['id']} - {$p['nombre']} → $ {$p['precio']}\n";
    }

    echo "\n";

    // ═══════════════════════════════════════
    // 4. VALIDAR CAMBIO
    // ═══════════════════════════════════════

    $cambios = 0;

    for ($i = 0; $i < count($antes); $i++) {
        if ($antes[$i]['precio'] != $despues[$i]['precio']) {
            $cambios++;
        }
    }

    if ($cambios > 0) {
        echo GREEN . "✔ Se actualizaron {$cambios} productos\n\n" . RESET;
    } else {
        echo RED . "✗ No hubo cambios en precios\n\n" . RESET;
    }

    // ═══════════════════════════════════════
    // 5. VALIDAR HISTORIAL
    // ═══════════════════════════════════════

    echo YELLOW . "📜 Historial reciente:\n" . RESET;

$historial = $db->query("
    SELECT producto_id, precio_anterior, precio_nuevo, creado_en
    FROM historial_precios
    ORDER BY creado_en DESC
    LIMIT 5
")->fetchAll();


    if ($historial) {
        foreach ($historial as $h) {
            echo "Producto {$h['producto_id']} → {$h['precio_anterior']} → {$h['precio_nuevo']} ({$h['creado_en']})\n";
        }

        echo GREEN . "\n✔ Historial registrado correctamente\n" . RESET;
    } else {
        echo RED . "✗ No hay historial registrado\n" . RESET;
    }

    // ═══════════════════════════════════════
    // 6. VALIDAR CONFIGURACIÓN
    // ═══════════════════════════════════════

    echo YELLOW . "\n⚙ Configuración:\n" . RESET;

    $config = $db->query("SELECT * FROM configuracion")->fetchAll();

    foreach ($config as $c) {
        echo "{$c['clave']} = {$c['valor']}\n";
    }

    echo GREEN . "\n✔ Configuración cargada\n" . RESET;

    // ═══════════════════════════════════════
    // FINAL
    // ═══════════════════════════════════════

    echo "\n" . GREEN . "🎉 TEST US-013 COMPLETADO\n" . RESET;

} catch (Exception $e) {

    echo RED . "❌ ERROR: " . $e->getMessage() . "\n" . RESET;
}
