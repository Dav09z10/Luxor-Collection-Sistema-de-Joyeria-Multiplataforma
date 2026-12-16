<?php
// ============================================
// US-029.2: Implementar Alerta.php
// Ubicación: src/Models/Alerta.php
// ============================================

namespace LuxorCollection\Models;

use LuxorCollection\Database;
use Exception;

class Alerta
{
    private Database $db;

    /** Comparte la conexión para crear y consultar alertas administrativas. */
    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * ============================================
     * US-029.3: Implementar verificarStockCritico()
     * ============================================
     * Verifica si hay stock crítico después de descontar packaging
     * 
     * @param array $descuentos Lista de materiales descontados con stock_restante
     * @return array Alertas creadas
     */
    public function verificarStockCritico(array $descuentos): array
    {
        $alertas_creadas = [];
        
        foreach ($descuentos as $desc) {
            $material = $desc['material'] ?? '';
            $stock_restante = $desc['stock_restante'] ?? 0;
            
            // Obtener stock mínimo del material
            $stock_minimo = $this->obtenerStockMinimo($material);
            
            // ============================================
            // US-029.5: Verificar alerta no duplicada (últimas 24h)
            // ============================================
            $nivel = $this->determinarNivel($stock_restante, $stock_minimo);
            
            if ($nivel !== 'normal') {
                
                // Verificar si ya existe alerta no leída para este material
                $alerta_existente = $this->db->select(
                    "SELECT id FROM alertas_admin 
                     WHERE tipo = 'stock_critico' 
                     AND leida = 0
                     AND JSON_EXTRACT(datos_extra, '$.material') = :material
                     AND creado_en > DATE_SUB(NOW(), INTERVAL 24 HOUR)",
                    [':material' => $material]
                );
                
                if (!empty($alerta_existente)) {
                    continue; // Ya hay alerta reciente
                }
                
                // ============================================
                // US-029.6: Calcular sugerencia reorden
                // ============================================
                $sugerencia = $this->calcularSugerenciaReorden($stock_restante, $stock_minimo);
                
                // ============================================
                // US-029.7: Insertar alerta
                // ============================================
                $alerta_id = $this->insertarAlerta($material, $stock_restante, $stock_minimo, $nivel, $sugerencia);
                
                // ============================================
                // US-029.8: Encolar notificación email
                // ============================================
                $this->encolarNotificacionEmail($alerta_id, $material, $stock_restante);
                
                $alertas_creadas[] = [
                    'id' => $alerta_id,
                    'material' => $material,
                    'stock_restante' => $stock_restante,
                    'nivel' => $nivel,
                    'sugerencia_reorden' => $sugerencia
                ];
            }
        }
        
        return $alertas_creadas;
    }

    /**
     * Obtener stock mínimo de un material
     */
    private function obtenerStockMinimo(string $material): int
    {
       $resultado = $this->db->select(   
        "SELECT stock_minimo FROM inventario_packaging WHERE insumo = :material",
        [':material' => $material]
    );
        
        return $resultado[0]['stock_minimo'] ?? 5;
    }

    /**
     * Determinar nivel de alerta según stock
     */
    private function determinarNivel(int $stock_restante, int $stock_minimo): string
    {
        if ($stock_restante <= 0) return 'critical';
        if ($stock_restante < $stock_minimo) return 'critical';
        if ($stock_restante < $stock_minimo * 2) return 'warning';
        return 'normal';
    }

    /**
     * US-029.6: Calcular sugerencia de reorden
     */
    private function calcularSugerenciaReorden(int $stock_restante, int $stock_minimo): int
    {
        // Sugerir reordenar para tener stock_minimo * 3 unidades
        return max(0, ($stock_minimo * 3) - $stock_restante);
    }

    /**
     * Insertar alerta en BD
     */
    private function insertarAlerta(string $material, int $stock_restante, int $stock_minimo, string $nivel, int $sugerencia): int
    {
        $datos_extra = json_encode([
            'material' => $material,
            'stock_actual' => $stock_restante,
            'stock_minimo' => $stock_minimo,
            'sugerencia_reorden' => $sugerencia
        ]);
        
        $titulo = $stock_restante <= 0 
            ? "⚠️ AGOTADO: {$material}" 
            : "⚠️ Stock crítico: {$material}";
            
        $descripcion = "El material '{$material}' tiene {$stock_restante} unidades disponibles. "
                      . "Mínimo requerido: {$stock_minimo}. "
                      . "Sugerencia: Reordenar {$sugerencia} unidades.";
        
        $this->db->execute(
            "INSERT INTO alertas_admin (tipo, nivel, titulo, descripcion, datos_extra)
             VALUES ('stock_critico', :nivel, :titulo, :descripcion, :datos)",
            [
                ':nivel' => $nivel,
                ':titulo' => $titulo,
                ':descripcion' => $descripcion,
                ':datos' => $datos_extra
            ]
        );
        
        return $this->db->lastInsertId();
    }

   /**
   * US-029.8: Encolar notificación email (adaptado a tu tabla)
   */
private function encolarNotificacionEmail(int $alerta_id, string $material, int $stock_restante): void
{
    $asunto = "Alerta Stock: {$material}";
    $cuerpo_html = "<h2>⚠️ Alerta de Stock Crítico</h2>
                    <p><strong>Material:</strong> {$material}</p>
                    <p><strong>Stock restante:</strong> {$stock_restante} unidades</p>
                    <p><strong>Alerta ID:</strong> {$alerta_id}</p>
                    <hr>
                    <p>Por favor revise el panel de administración para tomar acción.</p>";
    
    $this->db->execute(
        "INSERT INTO cola_notificaciones (destinatario, asunto, cuerpo_html, estado, intentos)
         VALUES (:destinatario, :asunto, :cuerpo_html, 'pendiente', 0)",
        [
            ':destinatario' => 'admin@luxorcollection.com',
            ':asunto' => $asunto,
            ':cuerpo_html' => $cuerpo_html
        ]
    );
}

    /**
     * ============================================
     * US-029.10: Implementar marcarLeida()
     * ============================================
     */
    public function marcarLeida(int $alerta_id): bool
    {
        $this->db->execute(
            "UPDATE alertas_admin SET leida = TRUE WHERE id = :id",
            [':id' => $alerta_id]
        );
        return true;
    }

    /**
     * ============================================
     * US-029.11: Obtener alertas (no leídas o todas)
     * ============================================
     */
    public function obtenerAlertas(bool $solo_no_leidas = true): array
    {
        $sql = $solo_no_leidas
            ? "SELECT * FROM alertas_admin WHERE leida = FALSE ORDER BY creado_en DESC"
            : "SELECT * FROM alertas_admin ORDER BY creado_en DESC";
        
        return $this->db->select($sql);
    }

    /**
     * ============================================
     * Obtener estadísticas de alertas
     * ============================================
     */
    public function obtenerEstadisticas(): array
    {
        return $this->db->select("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN leida = 0 THEN 1 ELSE 0 END) as no_leidas,
                SUM(CASE WHEN nivel = 'critical' AND leida = 0 THEN 1 ELSE 0 END) as criticas_no_leidas
            FROM alertas_admin
        ")[0];
    }
}