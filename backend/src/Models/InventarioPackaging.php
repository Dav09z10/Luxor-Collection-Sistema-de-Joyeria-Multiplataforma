<?php

namespace LuxorCollection\Models;

use LuxorCollection\Database;
use LuxorCollection\Models\Alerta;
use Exception;

class InventarioPackaging
{
    /**
     * US-027.6: Descontar packaging por venta
     * US-029.9: Integrar verificación de stock crítico
     * 
     * @param int $producto_id ID del producto vendido
     * @return array ['ok' => bool, 'mensaje' => string, 'alertas_generadas' => array]
     */
    public static function descontarPorVenta(int $producto_id): array
    {
        $db = Database::getInstance();

        try {
            // Obtener categoría del producto
            $producto = $db->select("SELECT categoria FROM productos WHERE id = :id", [
                ':id' => $producto_id
            ]);

            if (empty($producto)) {
                throw new Exception("Producto no existe");
            }

            $categoria = $producto[0]['categoria'];

            // Obtener BOM (lista de materiales)
            $bom = $db->select("
                SELECT insumo, cantidad 
                FROM bom_packaging 
                WHERE categoria = :cat
            ", [':cat' => $categoria]);

            // ============================================
            // US-027.8: Verificar stock suficiente
            // ============================================
            $descuentos = [];
            
            foreach ($bom as $item) {
                $stock = $db->select("
                    SELECT stock, stock_minimo FROM inventario_packaging WHERE insumo = :i
                ", [':i' => $item['insumo']]);

                if (empty($stock)) {
                    throw new Exception("Insumo no encontrado: " . $item['insumo']);
                }
                
                if ($stock[0]['stock'] < $item['cantidad']) {
                    throw new Exception("Stock insuficiente: " . $item['insumo'] . ". Disponible: " . $stock[0]['stock']);
                }
                
                // ============================================
                // US-029.3: Guardar datos para verificar alertas
                // ============================================
                $descuentos[] = [
                    'material' => $item['insumo'],
                    'cantidad' => $item['cantidad'],
                    'stock_restante' => $stock[0]['stock'] - $item['cantidad'],
                    'stock_minimo' => $stock[0]['stock_minimo'] ?? 5
                ];
            }

            // ============================================
            // US-027.9: Descontar stock
            // ============================================
            foreach ($bom as $item) {
                $db->execute("
                    UPDATE inventario_packaging
                    SET stock = stock - :cantidad
                    WHERE insumo = :insumo
                ", [
                    ':cantidad' => $item['cantidad'],
                    ':insumo' => $item['insumo']
                ]);
            }

            // ============================================
            // US-029.9: Integrar verificación de stock crítico
            // ============================================
            $alertas_creadas = [];
            
            if (!empty($descuentos)) {
                $alerta = new Alerta();
                $alertas_creadas = $alerta->verificarStockCritico($descuentos);
            }

            // ============================================
            // Retornar éxito con alertas generadas
            // ============================================
            return [
                'ok' => true,
                'mensaje' => 'Packaging descontado correctamente',
                'alertas_generadas' => $alertas_creadas
            ];

        } catch (Exception $e) {
            // ============================================
            // Relanzar excepción para que Orden.php maneje el rollback
            // ============================================
            throw $e;
        }
    }
}