<?php
/**
 * ReservaInventario - Gestiona reservas de stock con Redis
 * 
 * Cumple: HT-63, HT-64, HT-65, HT-66, HT-67, HT-68, HT-69, HT-70, HT-71
 * 
 * Características:
 * - Reserva stock por 15 minutos (900 segundos)
 * - Verifica si el producto ya está reservado
 * - Puede extender +5 minutos (máximo 1 vez = 300s)
 * - Liberación automática por TTL o manual
 */

namespace LuxorCollection\Models;

use LuxorCollection\Cache\Redis;
use LuxorCollection\Database;
use LuxorCollection\Exceptions\InvalidArgumentException;
use Exception;

class ReservaInventario
{
    const TTL_RESERVA = 900;           // 15 minutos en segundos
    const EXTENSION_MAXIMA = 300;       // 5 minutos máximo de extensión
    const EXTENSION_PERMITIDA = 1;      // Solo se puede extender 1 vez

    private Redis $redis;
    private Database $db;

    /** Inicializa Redis para TTL de reservas y la base de datos para verificar stock. */
    public function __construct()
    {
        $this->redis = Redis::getInstance();
        $this->db = Database::getInstance();
    }

    /**
     * HT-65: Genera la clave única de reserva
     * Formato: reserva:producto:{producto_id}:usuario:{usuario_id}
     * 
     * @param int $producto_id ID del producto
     * @param int $usuario_id ID del usuario
     * @return string Clave Redis
     */
    private function generarClave(int $producto_id, int $usuario_id): string
    {
        return "reserva:producto:{$producto_id}:usuario:{$usuario_id}";
    }

    /**
     * HT-65: Genera clave global de reserva (verifica si algún usuario lo reservó)
     * Formato: reserva_global:producto:{producto_id}
     * 
     * @param int $producto_id ID del producto
     * @return string Clave Redis global
     */
    private function generarClaveGlobal(int $producto_id): string
    {
        return "reserva_global:producto:{$producto_id}";
    }

    /**
     * HT-66 y HT-67: Verifica si el producto está reservado por otro usuario
     * 
     * @param int $producto_id ID del producto
     * @param int $usuario_id ID del usuario actual
     * @throws InvalidArgumentException Si otro usuario lo reservó
     */
    private function verificarReservaExistente(int $producto_id, int $usuario_id): void
    {
        $clave_global = $this->generarClaveGlobal($producto_id);

        if ($this->redis->exists($clave_global)) {
            $usuario_que_reservo = $this->redis->get($clave_global);

            // Si el usuario actual es quien lo reservó, está bien
            if ($usuario_que_reservo == $usuario_id) {
                return;
            }

            // Otro usuario lo reservó
            throw new InvalidArgumentException(
                "Este producto está reservado por otro usuario. Intente más tarde."
            );
        }
    }

    /**
     * HT-64 y HT-68: Reserva un producto por 15 minutos
     * 
     * @param int $producto_id ID del producto a reservar
     * @param int $cantidad Cantidad a reservar
     * @param int $usuario_id ID del usuario que reserva
     * @return array Datos de la reserva creada
     * @throws InvalidArgumentException Si hay conflicto
     */
    public function reservar(int $producto_id, int $cantidad, int $usuario_id): array
    {
        try {
            // Validar que el producto exista
            $producto = Producto::obtenerPorId($producto_id);
            if (!$producto) {
                throw new InvalidArgumentException("Producto no encontrado");
            }

            // Validar stock disponible
            if ($producto['stock'] < $cantidad) {
                throw new InvalidArgumentException(
                    "Stock insuficiente. Disponible: {$producto['stock']}, Solicitado: {$cantidad}"
                );
            }

            // HT-66: Verificar que no esté reservado por otro usuario
            $this->verificarReservaExistente($producto_id, $usuario_id);

            // HT-65: Generar clave de reserva
            $clave = $this->generarClave($producto_id, $usuario_id);
            $clave_global = $this->generarClaveGlobal($producto_id);

            // Preparar datos de reserva
            $datos_reserva = [
                'producto_id' => $producto_id,
                'usuario_id' => $usuario_id,
                'cantidad' => $cantidad,
                'precio_unitario' => $producto['precio'],
                'total' => $producto['precio'] * $cantidad,
                'reservado_en' => date('Y-m-d H:i:s'),
                'extensiones_usadas' => 0
            ];

            // HT-68: Guardar en Redis con SET EX 900 (15 minutos)
            $this->redis->set($clave, $datos_reserva, self::TTL_RESERVA);
            $this->redis->set($clave_global, $usuario_id, self::TTL_RESERVA);

            error_log("[ReservaInventario] Producto {$producto_id} reservado por usuario {$usuario_id}");

            return $datos_reserva;

        } catch (InvalidArgumentException $e) {
            error_log("[ReservaInventario Error] " . $e->getMessage());
            throw $e;
        } catch (Exception $e) {
            error_log("[ReservaInventario Error] " . $e->getMessage());
            throw new Exception("Error al reservar: " . $e->getMessage());
        }
    }

    /**
     * HT-69: Verifica si hay una reserva activa
     * 
     * @param int $producto_id ID del producto
     * @param int $usuario_id ID del usuario
     * @return array|null Datos de la reserva o null si no existe
     */
    public function verificar(int $producto_id, int $usuario_id): ?array
    {
        try {
            $clave = $this->generarClave($producto_id, $usuario_id);

            if (!$this->redis->exists($clave)) {
                return null;
            }

            $reserva = $this->redis->get($clave);
            
            // Obtener TTL restante
            $ttl = $this->redis->ttl($clave);
            $reserva['ttl_restante'] = $ttl;

            return $reserva;

        } catch (Exception $e) {
            error_log("[ReservaInventario Error] " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * HT-70: Libera una reserva eliminando la clave de Redis
     * 
     * @param int $producto_id ID del producto
     * @param int $usuario_id ID del usuario
     * @return bool true si se liberó
     */
    public function liberar(int $producto_id, int $usuario_id): bool
    {
        try {
            $clave = $this->generarClave($producto_id, $usuario_id);
            $clave_global = $this->generarClaveGlobal($producto_id);

            // Eliminar ambas claves
            $resultado1 = $this->redis->delete($clave);
            $resultado2 = $this->redis->delete($clave_global);

            error_log("[ReservaInventario] Reserva liberada para producto {$producto_id}");

            return $resultado1 || $resultado2;

        } catch (Exception $e) {
            error_log("[ReservaInventario Error] " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * HT-71: Extiende la reserva máximo 300 segundos (5 minutos) y solo 1 vez
     * 
     * @param int $producto_id ID del producto
     * @param int $usuario_id ID del usuario
     * @param int $segundos_adicionales Segundos a agregar (máximo 300)
     * @return bool true si se extendió
     * @throws InvalidArgumentException Si ya se extendió o parámetro inválido
     */
    public function extender(int $producto_id, int $usuario_id, int $segundos_adicionales = 300): bool
    {
        try {
            $clave = $this->generarClave($producto_id, $usuario_id);

            // Validar que existe la reserva
            if (!$this->redis->exists($clave)) {
                throw new InvalidArgumentException("No hay reserva activa para este producto");
            }

            // Obtener datos de reserva
            $reserva = $this->redis->get($clave);

            // Validar que no se haya extendido ya
            if ($reserva['extensiones_usadas'] >= self::EXTENSION_PERMITIDA) {
                throw new InvalidArgumentException(
                    "No se puede extender más. Máximo 1 extensión permitida."
                );
            }

            // Validar tiempo adicional
            if ($segundos_adicionales > self::EXTENSION_MAXIMA) {
                throw new InvalidArgumentException(
                    "Extensión máxima: " . self::EXTENSION_MAXIMA . " segundos"
                );
            }

            // Actualizar contador de extensiones
            $reserva['extensiones_usadas']++;
            $reserva['extendido_en'] = date('Y-m-d H:i:s');

            // Guardar con TTL extendido
            $this->redis->set($clave, $reserva, self::TTL_RESERVA + $segundos_adicionales);

            error_log("[ReservaInventario] Reserva extendida +{$segundos_adicionales}s");

            return true;

        } catch (InvalidArgumentException $e) {
            error_log("[ReservaInventario Error] " . $e->getMessage());
            throw $e;
        } catch (Exception $e) {
            error_log("[ReservaInventario Error] " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Obtiene todas las reservas activas (para debugging)
     * 
     * @return array
     */
    public function obtenerTodasLasReservas(): array
    {
        try {
            $redis_conn = $this->redis->getConnection();
            $keys = $redis_conn->keys('reserva:producto:*');
            $reservas = [];

            foreach ($keys as $clave) {
                $reservas[$clave] = $this->redis->get($clave);
            }

            return $reservas;

        } catch (Exception $e) {
            error_log("[ReservaInventario Error] " . $e->getMessage());
            throw $e;
        }
    }
}
