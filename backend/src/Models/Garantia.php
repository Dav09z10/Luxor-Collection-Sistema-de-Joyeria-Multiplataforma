<?php

namespace LuxorCollection\Models;

use LuxorCollection\Database;
use DateTime;
use DateInterval;
use Exception;

/**
 * US-018 - Garantía Legal
 * 
 * Maneja:
 * ✔ Registro de entrega
 * ✔ Cálculo de garantía (3 años)
 * ✔ Validación de garantía
 * ✔ Solicitud de reparación
 */
class Garantia
{
    private Database $db;

    /** Prepara el acceso a órdenes y solicitudes de garantía. */
    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * US-018.3 - Webhook de entrega
     * 
     * Se ejecuta cuando el sistema externo confirma la entrega
     * 
     * ✔ Guarda fecha de entrega
     * ✔ Calcula garantía (+3 años)
     */
    public function registrarEntrega(int $orden_id): bool
    {
        try {
            // Fecha actual
            $fechaEntrega = new DateTime();

            // US-018.5 → Calcular vencimiento +3 años
            $fechaGarantia = (clone $fechaEntrega)->add(new DateInterval('P3Y'));

            // Guardar en BD
            $sql = "
                UPDATE ordenes
                SET fecha_entrega_confirmada = :entrega,
                    fecha_garantia_vencimiento = :garantia
                WHERE id = :id
            ";

            $this->db->execute($sql, [
                ':entrega' => $fechaEntrega->format('Y-m-d H:i:s'),
                ':garantia' => $fechaGarantia->format('Y-m-d H:i:s'),
                ':id' => $orden_id
            ]);

            echo "[Garantia] Entrega registrada\n";

            return true;

        } catch (Exception $e) {
            echo "[Error Garantia] " . $e->getMessage();
            return false;
        }
    }

    /**
     * US-018.7 - Validar garantía
     * 
     * ✔ Compara fecha actual vs vencimiento
     */
    public function validar(int $orden_id): array
    {
        $sql = "SELECT fecha_garantia_vencimiento FROM ordenes WHERE id = :id";
        $res = $this->db->select($sql, [':id' => $orden_id]);

        if (empty($res)) {
            return ['valida' => false, 'mensaje' => 'Orden no encontrada'];
        }

        $vencimiento = new DateTime($res[0]['fecha_garantia_vencimiento']);
        $hoy = new DateTime();

        if ($hoy <= $vencimiento) {
            return [
                'valida' => true,
                'mensaje' => 'Garantía vigente',
                'vence' => $vencimiento->format('Y-m-d')
            ];
        }

        return [
            'valida' => false,
            'mensaje' => 'Garantía vencida',
            'vence' => $vencimiento->format('Y-m-d')
        ];
    }

    /**
     * US-018.9 - Solicitar reparación
     * 
     * ✔ Solo si la garantía está activa
     */
    public function solicitarReparacion(int $orden_id, string $motivo): bool
    {
        $validacion = $this->validar($orden_id);

        if (!$validacion['valida']) {
            throw new Exception("No tiene garantía vigente");
        }

        $sql = "
            INSERT INTO solicitudes_garantia (orden_id, motivo, estado)
            VALUES (:orden_id, :motivo, 'pendiente')
        ";

        $this->db->execute($sql, [
            ':orden_id' => $orden_id,
            ':motivo' => $motivo
        ]);

        echo "[Garantia] Reparación solicitada\n";

        return true;
    }
}
