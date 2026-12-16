<?php
/**
 * Script de Prueba - REQF021
 * Crea 5 productos de prueba con validación completa
 * 
 * Categorías válidas: Anillos, Cadenas, Relojes, Perfumes
 * 
 * Ejecutar: php tests/crear_producto_test.php
 */

// Incluir autoloader
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Models/Producto.php';
require_once __DIR__ . '/../src/Exceptions/InvalidArgumentException.php';

use LuxorCollection\Models\Producto;
use LuxorCollection\Exceptions\InvalidArgumentException;

// Colores para output en consola
const COLOR_RESET = "\033[0m";
const COLOR_GREEN = "\033[32m";
const COLOR_RED = "\033[31m";
const COLOR_YELLOW = "\033[33m";
const COLOR_BLUE = "\033[34m";
const COLOR_CYAN = "\033[36m";

echo COLOR_CYAN . "╔════════════════════════════════════════════════════════════════╗\n";
echo "║  PRUEBA DE CREACION DE PRODUCTOS - LUXOR COLLECTION (SPRINT 1)   ║\n";
echo "║  Categorías: Anillos, Cadenas, Relojes, Perfumes                ║\n";
echo "╚════════════════════════════════════════════════════════════════╝\n" . COLOR_RESET;

// Array con datos de 5 productos de prueba - Solo categorías válidas
$productosTest = [
    // Producto 1: Anillo de Oro Blanco
    [
        'sku' => 'ANILLO-ORO-001',
        'nombre' => 'Anillo Diamante Solitario',
        'descripcion' => 'Anillo de compromiso con diamante de 1.5 quilates',
        'material' => 'Oro Blanco Ley.750',
        'peso_neto' => 4.25,
        'pureza' => '750',
        'numero_serie' => 'ORO-BL-001-2026',
        'precio' => 2500.00,
        'stock' => 1,
        'categoria' => 'Anillos'
    ],
    // Producto 2: Cadena de Oro Amarillo
    [
        'sku' => 'CADENA-ORO-001',
        'nombre' => 'Cadena Clasica Eslabon Cubano',
        'descripcion' => 'Cadena de 45cm con eslabones cubanos entrelazados',
        'material' => 'Oro Amarillo Ley.750',
        'peso_neto' => 18.50,
        'pureza' => '750',
        'numero_serie' => 'CADENA-AM-001-2026',
        'precio' => 1200.00,
        'stock' => 3,
        'categoria' => 'Cadenas'
    ],
    // Producto 3: Reloj de Lujo Rolex
    [
        'sku' => 'RELOJ-ROLEX-001',
        'nombre' => 'Rolex Datejust Automatico',
        'descripcion' => 'Reloj suizo automatico con fecha y correa de oro',
        'material' => 'Acero Inoxidable con detalles en Oro',
        'peso_neto' => 145.00,
        'pureza' => 'Acero 316L',
        'numero_serie' => 'RX-DATEJUST-2026-001',
        'precio' => 12000.00,
        'stock' => 1,
        'categoria' => 'Relojes'
    ],
    // Producto 4: Reloj de Pulsera Omega
    [
        'sku' => 'RELOJ-OMEGA-001',
        'nombre' => 'Omega Seamaster Aqua Terra',
        'descripcion' => 'Reloj deportivo acuatico con resistencia 150m',
        'material' => 'Titanio con detalles en Oro',
        'peso_neto' => 125.00,
        'pureza' => 'Titanio Grado 5',
        'numero_serie' => 'OM-SEAMASTER-2026-001',
        'precio' => 8500.00,
        'stock' => 2,
        'categoria' => 'Relojes'
    ],
    // Producto 5: Perfume de Lujo
    [
        'sku' => 'PERFUME-CREED-001',
        'nombre' => 'Creed Aventus for Men',
        'descripcion' => 'Perfume concentrado con notas de piña tropical y madera',
        'material' => 'Extracto de Perfume 100ml',
        'peso_neto' => 110.00,
        'pureza' => '100% Natural',
        'numero_serie' => 'CREED-AVENTUS-2026-001',
        'precio' => 450.00,
        'stock' => 10,
        'categoria' => 'Perfumes'
    ]
];

$productosCreados = 0;
$productosError = 0;

echo "\n" . COLOR_BLUE . "▶ Iniciando creacion de 5 productos de prueba...\n\n" . COLOR_RESET;

foreach ($productosTest as $index => $datos) {
    $numero = $index + 1;
    echo COLOR_YELLOW . "Producto {$numero}/5: {$datos['nombre']}\n" . COLOR_RESET;
    
    try {
        // Crear instancia del producto
        $producto = new Producto();
        
        // Asignar datos usando setters (permite encadenamiento)
        $id = $producto
            ->setSku($datos['sku'])
            ->setNombre($datos['nombre'])
            ->setDescripcion($datos['descripcion'])
            ->setMaterial($datos['material'])
            ->setPesoNeto($datos['peso_neto'])
            ->setPureza($datos['pureza'])
            ->setNumeroSerie($datos['numero_serie'])
            ->setPrecio($datos['precio'])
            ->setStock($datos['stock'])
            ->setCategoria($datos['categoria'])
            ->crear();
        
        echo COLOR_GREEN . "  ✓ Creado exitosamente\n";
        echo "    ID: {$id}\n";
        echo "    SKU: {$datos['sku']}\n";
        echo "    Categoria: {$datos['categoria']}\n";
        echo "    Material: {$datos['material']}\n";
        echo "    Peso: {$datos['peso_neto']}g\n";
        echo "    Precio: \${$datos['precio']}\n";
        
        $productosCreados++;
        
    } catch (InvalidArgumentException $e) {
        echo COLOR_RED . "  ✗ Error de Validacion\n";
        echo "    Mensaje: " . $e->getMessage() . "\n";
        $productosError++;
        
    } catch (\Exception $e) {
        echo COLOR_RED . "  ✗ Error General\n";
        echo "    Mensaje: " . $e->getMessage() . "\n";
        $productosError++;
    }
    
    echo "\n";
}

// Resumen final
echo COLOR_CYAN . "╔════════════════════════════════════════════════════════════════╗\n";
echo "║  RESUMEN DE PRUEBA                                             ║\n";
echo "╚════════════════════════════════════════════════════════════════╝\n" . COLOR_RESET;

echo COLOR_GREEN . "✓ Productos Creados: {$productosCreados}\n" . COLOR_RESET;
if ($productosError > 0) {
    echo COLOR_RED . "✗ Errores: {$productosError}\n" . COLOR_RESET;
}

// Mostrar productos creados en la BD
echo "\n" . COLOR_BLUE . "▶ Productos en la Base de Datos:\n\n" . COLOR_RESET;

try {
    $productos = Producto::obtenerTodos();
    
    if (empty($productos)) {
        echo COLOR_YELLOW . "No hay productos en la base de datos\n" . COLOR_RESET;
    } else {
        echo sprintf(
            "%-3s | %-15s | %-25s | %-12s | %-10s | %-10s\n",
            "ID",
            "SKU",
            "Nombre",
            "Categoria",
            "Peso (g)",
            "Precio"
        );
        echo str_repeat("-", 95) . "\n";
        
        foreach ($productos as $prod) {
            echo sprintf(
                "%-3d | %-15s | %-25s | %-12s | %-10.2f | \$%-9.2f\n",
                $prod['id'],
                substr($prod['sku'], 0, 14),
                substr($prod['nombre'], 0, 24),
                substr($prod['categoria'], 0, 11),
                $prod['peso_neto'],
                $prod['precio']
            );
        }
    }
    
} catch (\Exception $e) {
    echo COLOR_RED . "Error al obtener productos: " . $e->getMessage() . "\n" . COLOR_RESET;
}

echo "\n" . COLOR_CYAN . "═══════════════════════════════════════════════════════════════\n" . COLOR_RESET;

// Test de Validaciones
echo "\n" . COLOR_BLUE . "▶ Pruebas de Validacion:\n\n" . COLOR_RESET;

// Test 1: Crear producto SIN SKU
echo COLOR_YELLOW . "Test 1: Crear producto SIN SKU\n" . COLOR_RESET;
try {
    $producto = new Producto();
    $producto->setNombre("Producto Incompleto")
             ->setMaterial("Oro")
             ->setPesoNeto(5.0)
             ->setPureza("750")
             ->setNumeroSerie("TEST-001")
             ->setCategoria("Anillos")
             ->crear();
} catch (InvalidArgumentException $e) {
    echo COLOR_GREEN . "✓ Validacion correcta: " . $e->getMessage() . "\n\n" . COLOR_RESET;
}

// Test 2: Numero de serie duplicado
echo COLOR_YELLOW . "Test 2: Crear producto CON serie duplicada\n" . COLOR_RESET;
try {
    $producto = new Producto();
    $producto->setSku("SKU-TEST-DUP")
             ->setNombre("Duplicado")
             ->setMaterial("Oro")
             ->setPesoNeto(5.0)
             ->setPureza("750")
             ->setNumeroSerie("ORO-BL-001-2026")
             ->setCategoria("Anillos")
             ->crear();
} catch (InvalidArgumentException $e) {
    echo COLOR_GREEN . "✓ Validacion correcta: " . $e->getMessage() . "\n\n" . COLOR_RESET;
}

// Test 3: SKU duplicado
echo COLOR_YELLOW . "Test 3: Crear producto CON SKU duplicado\n" . COLOR_RESET;
try {
    $producto = new Producto();
    $producto->setSku("ANILLO-ORO-001")
             ->setNombre("SKU Duplicado")
             ->setMaterial("Oro")
             ->setPesoNeto(5.0)
             ->setPureza("750")
             ->setNumeroSerie("UNIQUE-TEST-001")
             ->setCategoria("Anillos")
             ->crear();
} catch (InvalidArgumentException $e) {
    echo COLOR_GREEN . "✓ Validacion correcta: " . $e->getMessage() . "\n\n" . COLOR_RESET;
}

// Test 4: Peso negativo
echo COLOR_YELLOW . "Test 4: Peso neto negativo\n" . COLOR_RESET;
try {
    $producto = new Producto();
    $producto->setSku("NEG-WEIGHT-TEST")
             ->setNombre("Peso Negativo")
             ->setMaterial("Oro")
             ->setPesoNeto(-5.0)
             ->setPureza("750")
             ->setNumeroSerie("NEG-001")
             ->setCategoria("Anillos")
             ->crear();
} catch (InvalidArgumentException $e) {
    echo COLOR_GREEN . "✓ Validacion correcta: " . $e->getMessage() . "\n\n" . COLOR_RESET;
}

// Test 5: Categoria invalida
echo COLOR_YELLOW . "Test 5: Categoria invalida (Brazaletes no vendemos)\n" . COLOR_RESET;
try {
    $producto = new Producto();
    $producto->setSku("BRAZALETE-TEST")
             ->setNombre("Brazalete No Vendemos")
             ->setMaterial("Plata")
             ->setPesoNeto(32.0)
             ->setPureza("925")
             ->setNumeroSerie("INVALID-CAT-001")
             ->setCategoria("Brazaletes")
             ->crear();
} catch (InvalidArgumentException $e) {
    echo COLOR_GREEN . "✓ Validacion correcta: " . $e->getMessage() . "\n\n" . COLOR_RESET;
}

echo COLOR_CYAN . "════════════════════════════════════════════════════════════════\n" . COLOR_RESET;
echo COLOR_GREEN . "✓ Pruebas completadas exitosamente\n" . COLOR_RESET;
echo COLOR_CYAN . "════════════════════════════════════════════════════════════════\n\n" . COLOR_RESET;

