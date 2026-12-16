<?php
// ============================================
// US-028.1: Implementar Reporte.php
// Ubicación: src/Models/Reporte.php
// ============================================

namespace LuxorCollection\Models;

use LuxorCollection\Database;
use Exception;

class Reporte
{
    private Database $db;
    private string $cache_dir;

    /** Prepara la conexión y la carpeta temporal para informes de rentabilidad. */
    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->cache_dir = __DIR__ . '/../../storage/cache/';
        
        // Crear directorio de caché si no existe
        if (!is_dir($this->cache_dir)) {
            mkdir($this->cache_dir, 0777, true);
        }
    }

    /**
     * ============================================
     * US-028.2: Implementar rentabilidadPorCategoria()
     * US-028.3: Query SQL agregada
     * US-028.4: Calcular margen bruto
     * US-028.5: Calcular margen porcentual
     * US-028.10: Implementar cache 1 hora
     * ============================================
     * 
     * Calcula la rentabilidad agrupada por categoría de productos
     * 
     * @param bool $forzar_actualizacion Si es true, ignora caché y recalcula
     * @return array Datos de rentabilidad por categoría
     */
    public function rentabilidadPorCategoria(bool $forzar_actualizacion = false): array
    {
        $cache_file = $this->cache_dir . 'rentabilidad_categorias.json';
        
        // ============================================
        // US-028.10: Implementar cache 1 hora
        // ============================================
        if (!$forzar_actualizacion && file_exists($cache_file)) {
            $cache_time = filemtime($cache_file);
            if (time() - $cache_time < 3600) { // 1 hora = 3600 segundos
                return json_decode(file_get_contents($cache_file), true);
            }
        }
        
        // ============================================
        // US-028.3: Query SQL agregada (usando costo_produccion si existe)
        // ============================================
        $ordenColumns = array_column($this->db->select('SHOW COLUMNS FROM ordenes'), 'Field');
        $paidFilter = in_array('estado_pago', $ordenColumns, true)
            ? "o.estado_pago = 'pagado'"
            : "o.estado = 'pagado'";
        $sql = "
            SELECT 
                p.categoria as categoria,
                COUNT(o.id) as total_ventas,
                COALESCE(SUM(o.total), 0) as ingresos_totales,
                COALESCE(SUM(COALESCE(p.costo_produccion, p.precio * 0.4)), 0) as costo_ventas,
                COALESCE(SUM(o.total), 0) - COALESCE(SUM(COALESCE(p.costo_produccion, p.precio * 0.4)), 0) as ganancia_bruta
            FROM ordenes o
            JOIN productos p ON o.producto_id = p.id
            WHERE {$paidFilter}
            GROUP BY p.categoria
            ORDER BY ganancia_bruta DESC
        ";

        $resultados = $this->db->select($sql);
        
        // ============================================
        // US-028.4: Calcular margen bruto (ya está como ganancia_bruta)
        // US-028.5: Calcular margen porcentual
        // ============================================
        foreach ($resultados as &$row) {
            // Asegurar que son números
            $row['ingresos_totales'] = (float)$row['ingresos_totales'];
            $row['costo_ventas'] = (float)$row['costo_ventas'];
            $row['ganancia_bruta'] = (float)$row['ganancia_bruta'];
            
            // Calcular margen porcentual = (ganancia / ingresos) * 100
            $row['margen_porcentual'] = $row['ingresos_totales'] > 0 
                ? round(($row['ganancia_bruta'] / $row['ingresos_totales']) * 100, 2)
                : 0;
        }
        
        // Guardar en caché
        file_put_contents($cache_file, json_encode($resultados));
        
        return $resultados;
    }

    /**
     * ============================================
     * US-028.6: Implementar exportarCSV()
     * US-028.7: Headers CSV
     * ============================================
     * Exporta el reporte de rentabilidad a CSV
     * 
     * @return string Ruta del archivo CSV generado
     */
    public function exportarCSV(): string
    {
        $data = $this->rentabilidadPorCategoria(true);
        
        $filename = $this->cache_dir . 'rentabilidad_' . date('Ymd_His') . '.csv';
        $handle = fopen($filename, 'w');
        
        // BOM UTF-8 para que Excel reconozca la codificación
        fwrite($handle, "\xEF\xBB\xBF");
        
        // ============================================
        // US-028.7: Headers CSV (CORREGIDO - escape agregado)
        // ============================================
        fputcsv($handle, [
            'Producto ID',
            'Producto',
            'Categoría',
            'Total Ventas',
            'Ingresos Totales',
            'Costo Ventas',
            'Ganancia Bruta',
            'Margen Porcentual'
        ], ',', '"', '\\');
        
        foreach ($data as $row) {
            // ============================================
            // Datos CSV (CORREGIDO - escape agregado)
            // ============================================
            fputcsv($handle, [
                $row['producto_id'],
                $row['producto_nombre'],
                $row['categoria'],
                $row['total_ventas'],
                number_format($row['ingresos_totales'], 2, '.', ''),
                number_format($row['costo_ventas'], 2, '.', ''),
                number_format($row['ganancia_bruta'], 2, '.', ''),
                $row['margen_porcentual'] . '%'
            ], ',', '"', '\\');
        }
        
        fclose($handle);
        return $filename;
    }

    /**
     * ============================================
     * US-028.10: Limpiar caché (método auxiliar)
     * ============================================
     */
    public function limpiarCache(): bool
    {
        $cache_file = $this->cache_dir . 'rentabilidad_categorias.json';
        if (file_exists($cache_file)) {
            unlink($cache_file);
        }
        return true;
    }
}