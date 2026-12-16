<?php

namespace LuxorCollection\Services;

use Exception;
use LuxorCollection\Database;

/**
 * Servicio LuxorCollection - Actualización de precios con metales en vivo y TRM.
 */
class PrecioMercadoService
{
    private Database $db;
    
    // Configuración de APIs Reales
    private string $apiMetalBase = 'https://www.goldapi.io/api/price';
    private string $apiTrm  = 'https://www.datos.gov.co/resource/32sa-8pi3.json?$limit=1&$order=vigenciahasta%20DESC';
    private string $goldApiKey;
    private const METALES = [
        'XAU' => 'oro',
        'XAG' => 'plata',
        'XPT' => 'platino',
        'XPD' => 'paladio',
    ];

    /** Inicializa la persistencia y carga la clave externa sin exponerla en respuestas. */
    public function __construct()
    {
        $this->db = Database::getInstance();
        $apiKey = $_ENV['GOLDAPI_API_KEY'] ?? getenv('GOLDAPI_API_KEY');
        $this->goldApiKey = is_string($apiKey) ? trim($apiKey) : '';
    }

    /**
     * Obtiene las cotizaciones de metales en USD por gramo y la TRM oficial.
     */
    public function obtenerCotizacionActual(bool $forzarActualizacion = false): array
    {
        if (!$forzarActualizacion) {
            $cache = $this->db->select(
                "SELECT valor FROM configuracion WHERE clave = 'cotizacion_metales_cache' LIMIT 1"
            );
            $cotizacionCache = isset($cache[0]['valor']) ? json_decode((string)$cache[0]['valor'], true) : null;
            $cacheValida = is_array($cotizacionCache) &&
                isset($cotizacionCache['consultado_en_unix'], $cotizacionCache['trm'], $cotizacionCache['metales']) &&
                time() >= (int)$cotizacionCache['consultado_en_unix'] &&
                time() - (int)$cotizacionCache['consultado_en_unix'] < 300 &&
                is_numeric($cotizacionCache['trm']) && (float)$cotizacionCache['trm'] > 0;
            foreach (self::METALES as $nombre) {
                $precioGramo = $cotizacionCache['metales'][$nombre]['precio_gramo'] ?? null;
                $cacheValida = $cacheValida && is_numeric($precioGramo) && (float)$precioGramo > 0;
            }
            if ($cacheValida) {
                return $cotizacionCache;
            }
        }

        $metales = [];
        foreach (self::METALES as $simbolo => $nombre) {
            $metales[$nombre] = $this->obtenerPrecioMetalReal($simbolo);
        }
        $trm = $this->obtenerTrmReal();

        $cotizacion = [
            'trm' => $trm['valor'],
            'precio_oro_gramo' => $metales['oro']['precio_gramo'],
            'metales' => $metales,
            'fuente_oro' => $metales['oro']['fuente'],
            'fuente_trm' => $trm['fuente'],
            'actualizado_en' => date('Y-m-d H:i:s'),
            'consultado_en_unix' => time(),
        ];
        $this->guardarConfiguracion('cotizacion_metales_cache', json_encode($cotizacion, JSON_UNESCAPED_UNICODE));
        $this->guardarConfiguracion('trm', (string)$trm['valor']);
        $this->guardarConfiguracion('precio_oro_gramo', (string)$metales['oro']['precio_gramo']);
        return $cotizacion;
    }

    /** Construye el resumen por proveedor para mostrar la fuente de cada cotización. */
    public function obtenerHistorialProveedores(?array $cotizacion = null): array
    {
        $cotizacion = $cotizacion ?? $this->obtenerCotizacionActual();
        $consultadoEn = $cotizacion['actualizado_en'] ?? date('Y-m-d H:i:s');

        $proveedores = [
            [
                'proveedor' => 'Datos Abiertos Colombia',
                'endpoint' => $this->apiTrm,
                'valor' => $cotizacion['trm'] ?? null,
                'fuente' => $cotizacion['fuente_trm'] ?? 'No disponible',
                'estado' => isset($cotizacion['trm']) ? 'OK' : 'ERROR',
                'ultima_consulta' => $consultadoEn,
            ],
        ];
        foreach (self::METALES as $simbolo => $nombre) {
            $precio = $cotizacion['metales'][$nombre]['precio_gramo'] ?? null;
            $proveedores[] = [
                'proveedor' => 'GoldAPI',
                'metal' => ucfirst($nombre),
                'endpoint' => $this->apiMetalBase . '/' . $simbolo . '/USD',
                'valor' => $precio,
                'fuente' => $cotizacion['metales'][$nombre]['fuente'] ?? 'No disponible',
                'estado' => $precio !== null ? 'OK' : 'ERROR',
                'ultima_consulta' => $consultadoEn,
            ];
        }
        return $proveedores;
    }

    /**
     * Consulta el precio spot de un metal en USD por gramo.
     */
    private function obtenerPrecioMetalReal(string $simbolo): array
    {
        if ($this->goldApiKey === '') {
            throw new \RuntimeException('Configura GOLDAPI_API_KEY en el entorno del backend para consultar metales en vivo.');
        }

        if (!function_exists('curl_init')) {
            throw new \RuntimeException('La extensión cURL de PHP es necesaria para consultar GoldAPI.');
        }

        $endpoint = $this->apiMetalBase . '/' . rawurlencode($simbolo) . '/USD?melt_price=false&currency_info=false';
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'x-access-token: ' . $this->goldApiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_FAILONERROR => true,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            throw new \RuntimeException('No fue posible consultar GoldAPI: ' . ($curlError ?: 'respuesta HTTP ' . $httpCode));
        }

        $data = json_decode($response, true);
        if (!is_array($data)) {
            throw new \RuntimeException('GoldAPI devolvió una respuesta inválida.');
        }

        $precioGramo = (float)($data['price_per_unit']['gram'] ?? 0);

        if ($precioGramo <= 0) {
            throw new \RuntimeException('GoldAPI no devolvió un precio por gramo válido para ' . $simbolo . '.');
        }

        return [
            'precio_gramo' => round($precioGramo, 4),
            'fuente' => 'GoldAPI.io (cotización spot en vivo, ' . $simbolo . ')',
            'simbolo' => $simbolo,
            'actualizado_en' => $data['datetime'] ?? null,
        ];
    }

    /**
     * Consulta la TRM oficial de Colombia (SFC)
     */
    private function obtenerTrmReal(): array
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('La extensión cURL de PHP es necesaria para consultar la TRM oficial.');
        }

        $ch = curl_init($this->apiTrm);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_FAILONERROR => true,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            throw new \RuntimeException('No fue posible consultar la TRM oficial: ' . ($curlError ?: 'respuesta HTTP ' . $httpCode));
        }

        $data = json_decode($response, true);
        if (!is_array($data) || !isset($data[0])) {
            throw new \RuntimeException('La fuente oficial de TRM devolvió una respuesta inválida.');
        }

        $row = $data[0];
        $valor = $row['valor'] ?? $row['TRM'] ?? $row['trm'] ?? null;
        if ($valor === null) {
            throw new \RuntimeException('La respuesta de TRM no contiene un valor reconocible.');
        }

        $valor = is_string($valor) ? str_replace([',', ' '], ['', ''], $valor) : $valor;
        if (!is_numeric($valor) || (float)$valor <= 0) {
            throw new \RuntimeException('La fuente oficial de TRM devolvió un valor inválido.');
        }

        return [
            'valor' => (float)$valor,
            'fuente' => 'Datos Abiertos Colombia (TRM Oficial)',
        ];
    }

    /**
     * Actualiza productos de metales preciosos con cotizaciones reales y reglas configuradas.
     */
    public function actualizarPreciosOro(?array $ajustes = null): array
    {
        try {
            $cotizacion = $this->obtenerCotizacionActual();
            $this->db->beginTransaction();

            $resMargen = $this->db->select("SELECT valor FROM configuracion WHERE clave = 'margen' LIMIT 1");
            $factorGuardado = isset($resMargen[0]['valor']) ? (float)$resMargen[0]['valor'] : 1.25;
            $margenPorcentual = max(0, ($factorGuardado - 1) * 100);
            $ivaGuardado = $this->db->select("SELECT valor FROM configuracion WHERE clave = 'iva_porcentual' LIMIT 1");
            $ivaPorcentual = isset($ivaGuardado[0]['valor']) ? (float)$ivaGuardado[0]['valor'] : 0;

            if ($ajustes !== null && array_key_exists('margen_porcentual', $ajustes)) {
                $margenPorcentual = (float)$ajustes['margen_porcentual'];
                if ($margenPorcentual < 0 || $margenPorcentual > 1000) {
                    throw new \InvalidArgumentException('La ganancia debe estar entre 0% y 1000%.');
                }
                $this->guardarConfiguracion('margen', (string)(1 + $margenPorcentual / 100));
            }

            if ($ajustes !== null && array_key_exists('iva_porcentual', $ajustes)) {
                $ivaPorcentual = (float)$ajustes['iva_porcentual'];
                if ($ivaPorcentual < 0 || $ivaPorcentual > 100) {
                    throw new \InvalidArgumentException('El IVA debe estar entre 0% y 100%.');
                }
                $this->guardarConfiguracion('iva_porcentual', (string)$ivaPorcentual);
            }

            $productos = $this->db->select(
                "SELECT id, nombre, precio, peso_neto, pureza, material, costo_produccion
                 FROM productos
                 WHERE activo = 1 AND (
                    LOWER(material) LIKE '%oro%' OR LOWER(material) LIKE '%gold%'
                    OR LOWER(material) LIKE '%plata%' OR LOWER(material) LIKE '%silver%'
                    OR LOWER(material) LIKE '%platino%' OR LOWER(material) LIKE '%platinum%'
                    OR LOWER(material) LIKE '%paladio%' OR LOWER(material) LIKE '%palladium%'
                 )"
            );
            $actualizados = [];
            $omitidos = [];

            foreach ($productos as $producto) {
                $simboloMetal = $this->obtenerSimboloMetal($producto);
                $factorPureza = $this->obtenerFactorPureza($producto);
                if ($simboloMetal === null || $factorPureza === null) {
                    $omitidos[] = [
                        'id' => $producto['id'],
                        'nombre' => $producto['nombre'],
                        'motivo' => $simboloMetal === null
                            ? 'No se pudo identificar el metal.'
                            : 'No se pudo determinar la pureza del metal.',
                    ];
                    continue;
                }

                $nombreMetal = self::METALES[$simboloMetal];
                $precioGramoUsd = (float)$cotizacion['metales'][$nombreMetal]['precio_gramo'];
                $costoMetal = (float)$producto['peso_neto']
                    * $factorPureza
                    * $precioGramoUsd
                    * $cotizacion['trm'];
                $costoBase = $costoMetal + (float)($producto['costo_produccion'] ?? 0);
                $nuevo_precio = round(
                    $costoBase
                    * (1 + $margenPorcentual / 100)
                    * (1 + $ivaPorcentual / 100),
                    0
                );

                $this->db->execute(
                    "UPDATE productos SET precio = :precio WHERE id = :id",
                    [
                        ':precio' => $nuevo_precio,
                        ':id' => $producto['id']
                    ]
                );

                $actualizados[] = [
                    'id' => $producto['id'],
                    'nombre' => $producto['nombre'],
                    'metal' => $nombreMetal,
                    'precio_anterior' => $producto['precio'],
                    'precio_nuevo' => $nuevo_precio,
                    'anterior' => $producto['precio'],
                    'nuevo' => $nuevo_precio
                ];
            }

            $this->db->commit();

            return [
                'ok' => true,
                'cotizacion_usada' => $cotizacion,
                'margen_porcentual' => $margenPorcentual,
                'iva_porcentual' => $ivaPorcentual,
                'productos_procesados' => count($actualizados),
                'productos_omitidos' => $omitidos,
                'detalle' => $actualizados
            ];

        } catch (Exception $e) {
            if ($this->db && $this->db->getConnection()->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    /** Inserta o actualiza un valor de configuración cacheado en la base de datos. */
    private function guardarConfiguracion(string $clave, string $valor): void
    {
        $this->db->execute(
            'UPDATE configuracion SET valor = :valor WHERE clave = :clave',
            [':valor' => $valor, ':clave' => $clave]
        );

        $existe = $this->db->select(
            'SELECT id FROM configuracion WHERE clave = :clave LIMIT 1',
            [':clave' => $clave]
        );
        if (empty($existe)) {
            $this->db->execute(
                'INSERT INTO configuracion (clave, valor) VALUES (:clave, :valor)',
                [':clave' => $clave, ':valor' => $valor]
            );
        }
    }

    /** Convierte purezas expresadas como decimal, milésimas o quilates a un factor. */
    private function obtenerFactorPureza(array $producto): ?float
    {
        $pureza = trim((string)($producto['pureza'] ?? ''));
        if (is_numeric($pureza)) {
            $valor = (float)$pureza;
            if ($valor > 0 && $valor <= 1) {
                return $valor;
            }
            if ($valor > 1 && $valor <= 1000) {
                return $valor / 1000;
            }
        }

        $texto = strtolower($pureza . ' ' . (string)($producto['material'] ?? ''));
        if (preg_match('/(?:^|\\D)(\\d{3})(?:\\D|$)/', $texto, $coincidencia)) {
            $valor = (int)$coincidencia[1];
            if ($valor > 0 && $valor <= 1000) {
                return $valor / 1000;
            }
        }

        if (preg_match('/\\b(10|14|18|22|24)\\s*k\\b/', $texto, $coincidencia)) {
            return min(1, (int)$coincidencia[1] / 24);
        }

        return null;
    }

    /** Asocia el material del producto al símbolo consultado por el proveedor de metales. */
    private function obtenerSimboloMetal(array $producto): ?string
    {
        $material = strtolower((string)($producto['material'] ?? ''));
        if (strpos($material, 'oro') !== false || strpos($material, 'gold') !== false) {
            return 'XAU';
        }
        if (strpos($material, 'plata') !== false || strpos($material, 'silver') !== false) {
            return 'XAG';
        }
        if (strpos($material, 'platino') !== false || strpos($material, 'platinum') !== false) {
            return 'XPT';
        }
        if (strpos($material, 'paladio') !== false || strpos($material, 'palladium') !== false) {
            return 'XPD';
        }
        return null;
    }
}