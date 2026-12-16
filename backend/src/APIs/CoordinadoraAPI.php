<?php
/**
 * US-015 - Validación Geográfica COD
 * CoordinadoraAPI - Consulta cobertura COD con Coordinadora
 * 
 * HT-143: Implementar CoordinadoraAPI.php
 * HT-144: Implementar validarCOD() consultando BD
 * HT-146: Cachear resultado en Redis SETEX 86400 (24h)
 * HT-147: Verificar cache antes de consultar BD
 * HT-148: Retornar "no disponible" si no encontrado
 * 
 * @author David09z10 - LuxorCollection
 * @version 1.0
 * @since 2026-04-18
 */

namespace LuxorCollection\APIs;

require_once __DIR__ . '/../Database.php';
require_once __DIR__ . '/../Cache/Redis.php';

use LuxorCollection\Database;
use LuxorCollection\Cache\Redis;
use Exception;

class CoordinadoraAPI
{
    private Database $db;
    private ?Redis $redis;

    // Fallback: lista estática de ciudades si Redis falla
    private static array $CIUDADES_FALLBACK = [
        'bogota' => ['permite_cod' => true, 'costo' => 5000],
        'medellin' => ['permite_cod' => true, 'costo' => 5000],
        'cali' => ['permite_cod' => true, 'costo' => 4500],
        'barranquilla' => ['permite_cod' => true, 'costo' => 4500],
        'cartagena' => ['permite_cod' => true, 'costo' => 6000],
    ];

    /**
     * Inicializa la consulta de cobertura y conecta Redis si está disponible.
     * Lo utilizan las rutas de validación COD y de listado de ciudades.
     */
    public function __construct()
    {
        $this->db = Database::getInstance();
        try {
            $this->redis = Redis::isDisponible() ? Redis::getInstance() : null;
        } catch (Exception $e) {
            $this->redis = null;
        }
    }

    /**
     * HT-144, HT-147, HT-146: validarCOD() con cache Redis
     * 
     * 1. Verificar cache en Redis (HT-147)
     * 2. Si no está → Consultar BD (HT-145)
     * 3. Cachear por 24h (HT-146: SETEX 86400)
     * 4. Retornar disponibilidad
     * 
     * @param string $ciudad Nombre de la ciudad
     * @return array ['disponible' => bool, 'costo' => float, 'mensaje' => string]
     */
    public function validarCOD(string $ciudad): array
    {
        try {
            $ciudad_normalizada = mb_strtolower(trim($ciudad), 'UTF-8');
            $cache_key = "cod_ciudad:{$ciudad_normalizada}";

            // ═══════════════════════════════════════════════════
            // HT-147: Verificar cache antes de consultar BD
            // ═══════════════════════════════════════════════════

            if ($this->redis) {
                $cache_result = $this->redis->get($cache_key);
                
                if ($cache_result !== null) {
                    error_log("[CoordinadoraAPI] Cache HIT para: {$ciudad}");
                    return $cache_result;
                }

                error_log("[CoordinadoraAPI] Cache MISS para: {$ciudad}");
            }

            // ═══════════════════════════════════════════════════
            // HT-145: Query SELECT permite_cod
            // ═══════════════════════════════════════════════════

            $sql = "SELECT id, ciudad, departamento, permite_cod, costo_cod 
                    FROM cobertura_cod 
                    WHERE LOWER(ciudad) = LOWER(:ciudad) AND activo = 1
                    LIMIT 1";

            $resultado = $this->db->select($sql, [':ciudad' => trim($ciudad)]);

            // ═══════════════════════════════════════════════════
            // HT-148: Retornar no disponible si no encontrado
            // ═══════════════════════════════════════════════════

            if (empty($resultado)) {
                $respuesta = [
                    'disponible' => false,
                    'costo' => 0,
                    'ciudad' => $ciudad,
                    'mensaje' => 'Ciudad no disponible para COD'
                ];

                // Cachear también las negativas
                if ($this->redis) {
                    $this->redis->set($cache_key, $respuesta, 86400); // 24h
                }

                error_log("[CoordinadoraAPI] Ciudad no encontrada: {$ciudad}");
                return $respuesta;
            }

            // ═══════════════════════════════════════════════════
            // Procesar resultado
            // ═══════════════════════════════════════════════════

            $ciudad_data = $resultado[0];
            $respuesta = [
                'disponible' => (bool)$ciudad_data['permite_cod'],
                'costo' => (float)$ciudad_data['costo_cod'],
                'ciudad' => $ciudad_data['ciudad'],
                'departamento' => $ciudad_data['departamento'],
                'mensaje' => $ciudad_data['permite_cod'] 
                    ? "COD disponible en {$ciudad_data['ciudad']}"
                    : "COD no disponible en {$ciudad_data['ciudad']}"
            ];

            // ═══════════════════════════════════════════════════
            // HT-146: Cachear en Redis por 24h (SETEX 86400)
            // ═══════════════════════════════════════════════════

            if ($this->redis) {
                $this->redis->set($cache_key, $respuesta, 86400); // 86400 = 24 horas
                error_log("[CoordinadoraAPI] Resultado cacheado por 24h: {$ciudad}");
            }

            return $respuesta;

        } catch (Exception $e) {
            error_log("[CoordinadoraAPI Error] " . $e->getMessage());

            // HT-148 Fallback: Retornar de lista estática si todo falla
            return $this->validarCODFallback($ciudad);
        }
    }

    /**
     * Fallback: Validar COD desde lista estática
     * Se usa si Redis y BD no están disponibles
     */
    private function validarCODFallback(string $ciudad): array
    {
        $ciudad_normalizada = strtolower(trim($ciudad));

        if (isset(self::$CIUDADES_FALLBACK[$ciudad_normalizada])) {
            $data = self::$CIUDADES_FALLBACK[$ciudad_normalizada];
            return [
                'disponible' => $data['permite_cod'],
                'costo' => $data['costo'],
                'ciudad' => ucfirst($ciudad),
                'mensaje' => 'Resultado desde fallback (BD no disponible)',
                'desde_fallback' => true
            ];
        }

        return [
            'disponible' => false,
            'costo' => 0,
            'ciudad' => $ciudad,
            'mensaje' => 'Ciudad no disponible (modo fallback)',
            'desde_fallback' => true
        ];
    }

    /**
     * Obtener todas las ciudades disponibles
     */
    public function obtenerCiudadesDisponibles(): array
    {
        try {
            $sql = "SELECT ciudad, departamento, permite_cod, costo_cod 
                    FROM cobertura_cod 
                    WHERE activo = 1 
                    ORDER BY ciudad ASC";

            return $this->db->select($sql);

        } catch (Exception $e) {
            error_log("[CoordinadoraAPI Error] " . $e->getMessage());
            return [];
        }
    }

    /**
     * Limpiar cache de una ciudad
     */
    public function limpiarCacheCiudad(string $ciudad): bool
    {
        if (!$this->redis) {
            return false;
        }

        $ciudad_normalizada = strtolower(trim($ciudad));
        $cache_key = "cod_ciudad:{$ciudad_normalizada}";

        return $this->redis->delete($cache_key);
    }
}