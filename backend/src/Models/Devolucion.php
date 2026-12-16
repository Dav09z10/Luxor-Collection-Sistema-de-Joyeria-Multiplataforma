<?php

namespace LuxorCollection\Models;

use LuxorCollection\Database;
use Exception;

class Devolucion
{
    /**
     * US-020.4
     * Solicitar devolución
     * 
     * Ahora guarda TANTO los aprobados como los rechazados automáticos
     */
    public static function solicitar(int $orden_id, string $motivo, bool $es_defecto): array
    {
        try {
            $db = Database::getInstance();

            // ==========================
            // US-020.1 → Obtener producto
            // ==========================
            $sql = "
                SELECT p.es_grabado, p.es_personalizado
                FROM ordenes o
                JOIN productos p ON o.producto_id = p.id
                WHERE o.id = :id
            ";

            $res = $db->select($sql, [':id' => $orden_id]);

            if (empty($res)) {
                throw new Exception("Orden no encontrada");
            }

            $producto = $res[0];

            // ==========================
            // US-020.5 → Reglas
            // ==========================
            if (($producto['es_grabado'] || $producto['es_personalizado']) && !$es_defecto) {
                
                // ✅ GUARDAR EL RECHAZO EN BD (para auditoría)
                $sql_insert = "
                    INSERT INTO solicitudes_devolucion (orden_id, motivo, es_defecto, estado, razon_rechazo)
                    VALUES (:orden_id, :motivo, :es_defecto, 'rechazado', :razon_rechazo)
                ";
                
                $db->execute($sql_insert, [
                    ':orden_id' => $orden_id,
                    ':motivo' => $motivo,
                    ':es_defecto' => 0,
                    ':razon_rechazo' => 'Producto grabado o personalizado sin defecto de fábrica - No aplica devolución'
                ]);
                
                return [
                    'ok' => false,
                    'mensaje' => 'Este producto no admite devoluciones por ser grabado o personalizado'
                ];
            }

            // ==========================
            // US-020.7 → Crear solicitud como pendiente
            // ==========================
            $sql = "
                INSERT INTO solicitudes_devolucion (orden_id, motivo, es_defecto, estado)
                VALUES (:orden_id, :motivo, :es_defecto, 'pendiente')
            ";

            $db->execute($sql, [
                ':orden_id' => $orden_id,
                ':motivo' => $motivo,
                ':es_defecto' => $es_defecto ? 1 : 0
            ]);

            return [
                'ok' => true,
                'mensaje' => 'Solicitud creada correctamente'
            ];

        } catch (Exception $e) {
            return [
                'ok' => false,
                'mensaje' => $e->getMessage()
            ];
        }
    }
}