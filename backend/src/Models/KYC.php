<?php
/**
 * US-016 - KYC.php - Modelo de Gestión de Solicitudes KYC
 */

namespace LuxorCollection\Models;

use LuxorCollection\Database;
use LuxorCollection\Cache\Redis;
use LuxorCollection\Exceptions\InvalidArgumentException;

class KYC {

    private static $db;
    private static $cache;
    
    /** Inicializa conexiones compartidas para verificar y consultar estados documentales. */
    public function __construct() {
        self::$db = Database::getInstance();
        self::$cache = Redis::getInstance();
    }

    /**
     * Creates or reuses a document-verification request associated with an order.
     *
     * @param int|string $usuario_id Owner of the verification request.
     * @param int|string $orden_id Order that triggered the request.
     * @param float|int $monto Declared order amount stored for audit.
     * @return array Checkout-verification requirement and request state.
     */
    public static function evaluarNecesidad($usuario_id, $orden_id, $monto): array {
        
        self::$db = Database::getInstance();
        
        error_log("[KYC] Evaluando verificación documental obligatoria - Monto: {$monto}");
        
        // Verificar si ya existe solicitud para esta orden
        $sql = "SELECT id FROM kyc_solicitudes WHERE orden_id = :orden_id";
        $existe = self::$db->select($sql, [':orden_id' => $orden_id]);
        
        if (!empty($existe)) {
            error_log("[KYC] Solicitud ya existe para orden {$orden_id}");
            return [
                'requiere_kyc' => true,
                'solicitud_id' => $existe[0]['id'],
                'estado' => $existe[0]['estado'] ?? 'pendiente_documento',
                'monto' => $monto
            ];
        }
        
        // Crear nueva solicitud KYC
        $sql = "INSERT INTO kyc_solicitudes 
                (usuario_id, orden_id, monto_declarado, tipo_documento, numero_documento, estado)
                VALUES (:usuario_id, :orden_id, :monto, 'pendiente', 'pendiente', 'pendiente_documento')";
        
        self::$db->execute($sql, [
            ':usuario_id' => $usuario_id,
            ':orden_id' => $orden_id,
            ':monto' => $monto
        ]);
        
        $solicitud_id = self::$db->lastInsertId();
        
        error_log("[KYC] Solicitud creada: {$solicitud_id}");
        
        return [
            'requiere_kyc' => true,
            'solicitud_id' => $solicitud_id,
            'estado' => 'pendiente_documento',
            'monto' => $monto
        ];
    }

    /**
     * Indica si el OCR confirmó la coincidencia documental requerida para comprar.
     *
     * @param string $estado Estado guardado de la solicitud KYC.
     */
    public static function estadoPermiteCheckout(string $estado): bool
    {
        return $estado === 'ocr_coincide';
    }

    /**
     * Applies an allowed state transition and records the administrative decision.
     *
     * @param int|string $solicitud_id Request to update.
     * @param string $nuevo_estado Requested next state.
     * @param int|string|null $admin_id Administrator responsible for the transition.
     * @param string|null $razon Optional rejection explanation.
     */
    public function cambiarEstado($solicitud_id, $nuevo_estado, $admin_id = null, $razon = null): void {
        
        self::$db = Database::getInstance();
        
        // Estados válidos
        $estados_validos = [
            'pendiente_documento',
            'documento_subido',
            'en_revision',
            'rechazado',
            'ocr_coincide'
        ];
        
        if (!in_array($nuevo_estado, $estados_validos)) {
            throw new InvalidArgumentException("Estado inválido: {$nuevo_estado}");
        }
        
        // Obtener estado actual
        $sql = "SELECT estado FROM kyc_solicitudes WHERE id = :id";
        $resultado = self::$db->select($sql, [':id' => $solicitud_id]);
        
        if (empty($resultado)) {
            throw new InvalidArgumentException("Solicitud KYC no encontrada");
        }
        
        $estado_actual = $resultado[0]['estado'];
        
        // Transiciones válidas
        $transiciones_validas = [
            'pendiente_documento' => ['documento_subido'],
            'documento_subido' => ['en_revision', 'pendiente_documento'],
            'en_revision' => ['rechazado'],
            'rechazado' => [],
            'ocr_coincide' => []
        ];
        
        if (!in_array($nuevo_estado, $transiciones_validas[$estado_actual])) {
            throw new InvalidArgumentException(
                "Transición no permitida: {$estado_actual} → {$nuevo_estado}"
            );
        }
        
        // Actualizar
        $sql = "UPDATE kyc_solicitudes 
                SET estado = :estado,
                    validado_por_admin_id = :admin_id,
                    fecha_validacion = NOW(),
                    razon_rechazo = :razon
                WHERE id = :id";
        
        self::$db->execute($sql, [
            ':estado' => $nuevo_estado,
            ':admin_id' => $admin_id,
            ':razon' => $razon,
            ':id' => $solicitud_id
        ]);
        
        error_log("[KYC] Estado cambió: {$estado_actual} → {$nuevo_estado} (Solicitud: {$solicitud_id})");
    }

    /** Loads one verification request by its primary key, or returns null when absent. */
    public static function obtenerPorId($solicitud_id): ?array {
        
        self::$db = Database::getInstance();
        
        $sql = "SELECT * FROM kyc_solicitudes WHERE id = :id";
        $resultado = self::$db->select($sql, [':id' => $solicitud_id]);
        
        return $resultado[0] ?? null;
    }

    /**
     * Checks whether a customer's stored verification state permits checkout.
     *
     * @param int|string $usuario_id Customer owning the request.
     * @param int|string|null $solicitud_id Optional request to check explicitly.
     * @return array Decision, reason, current state, and request identifier.
     */
    public static function puedeCheckout($usuario_id, $solicitud_id = null): array {
        
        self::$db = Database::getInstance();
        
        // Si se pasa solicitud_id, validar esa específica
        if ($solicitud_id) {
            $sql = "SELECT estado FROM kyc_solicitudes WHERE id = :id AND usuario_id = :usuario_id";
            $resultado = self::$db->select($sql, [
                ':id' => $solicitud_id,
                ':usuario_id' => $usuario_id
            ]);
            
            if (empty($resultado)) {
                return [
                    'puede_checkout' => false,
                    'motivo' => 'Solicitud KYC no encontrada',
                    'estado_kyc' => null,
                    'solicitud_id' => $solicitud_id
                ];
            }
            
            $estado = $resultado[0]['estado'];
            
            if (self::estadoPermiteCheckout($estado)) {
                return [
                    'puede_checkout' => true,
                    'motivo' => 'Número documental coincide con OCR',
                    'estado_kyc' => $estado,
                    'solicitud_id' => $solicitud_id
                ];
            }
            
            return [
                'puede_checkout' => false,
                'motivo' => 'Tienes una solicitud KYC pendiente',
                'estado_kyc' => $estado,
                'solicitud_id' => $solicitud_id
            ];
        }
        
        // Si NO se pasa solicitud_id, buscar la ÚLTIMA solicitud del usuario
        $sql = "SELECT id, estado FROM kyc_solicitudes 
                WHERE usuario_id = :usuario_id 
                ORDER BY creado_en DESC 
                LIMIT 1";
        
        $resultado = self::$db->select($sql, [':usuario_id' => $usuario_id]);
        
        // Todas las compras requieren una solicitud con resultado positivo.
        if (empty($resultado)) {
            return [
                'puede_checkout' => false,
                'motivo' => 'Debes verificar tu documento antes de comprar',
                'estado_kyc' => null,
                'solicitud_id' => null
            ];
        }
        
        $solicitud = $resultado[0];
        $estado = $solicitud['estado'];
        
        // Solo una solicitud con resultado positivo permite comprar.
        if (self::estadoPermiteCheckout($estado)) {
            return [
                'puede_checkout' => true,
                'motivo' => 'Número documental coincide con OCR',
                'estado_kyc' => $estado,
                'solicitud_id' => $solicitud['id']
            ];
        }
        
        // Si tiene solicitud pero NO está aprobada = BLOQUEADO
        return [
            'puede_checkout' => false,
            'motivo' => 'Tienes una solicitud KYC pendiente',
            'estado_kyc' => $estado,
            'solicitud_id' => $solicitud['id']
        ];
    }
}