<?php
// ============================================
// US-026.4: Implementar Conciliacion.php
// Ubicación: src/Models/Conciliacion.php
// ============================================

namespace LuxorCollection\Models;

use LuxorCollection\Database;
use Exception;

class Conciliacion
{
    private $db;

    /** Inicializa la conexión usada al importar y conciliar recaudos de transporte. */
    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * ============================================
     * US-026.5: Implementar importarCSV()
     * ============================================
     * Lee un archivo CSV de Coordinadora y lo importa
     * a la tabla recaudos_coordinadora
     * 
     * @param string $ruta Ruta del archivo CSV
     * @return array ['importados' => int, 'errores' => array]
     */
    public function importarCSV(string $ruta): array
    {
        // Validar que el archivo existe
        if (!file_exists($ruta)) {
            throw new Exception("Archivo no encontrado: {$ruta}");
        }

        $handle = fopen($ruta, "r");
        if ($handle === false) {
            throw new Exception("No se pudo abrir el archivo");
        }

        $importados = 0;
        $errores = [];

        // Leer fila por fila
        while (($data = fgetcsv($handle, 1000, ",", '"', '\\')) !== false) {
            
            // ============================================
            // US-026.6: Parsear y validar columnas
            // ============================================
            // Espera: [numero_guia, orden_id, monto_recaudado, fecha_recaudo]
            
            if (count($data) < 4) {
                $errores[] = "Fila inválida: " . json_encode($data);
                continue;
            }

            $guia = trim($data[0]);
            $orden_id = (int)trim($data[1]);
            $monto = (float)str_replace(',', '.', trim($data[2]));
            $fecha = trim($data[3]);

            // Validar datos no vacíos
            if (empty($guia) || $orden_id <= 0 || $monto <= 0 || empty($fecha)) {
                $errores[] = "Datos inválidos: guia={$guia}, orden={$orden_id}, monto={$monto}";
                continue;
            }

            // Verificar duplicado (misma guía en misma fecha)
            $existe = $this->db->select(
                "SELECT id FROM recaudos_coordinadora 
                 WHERE numero_guia = :guia AND fecha_recaudo = :fecha",
                [':guia' => $guia, ':fecha' => $fecha]
            );

            if (!empty($existe)) {
                $errores[] = "Duplicado: guía {$guia} ya existe para fecha {$fecha}";
                continue;
            }

            // Insertar registro
            $this->db->execute("
                INSERT INTO recaudos_coordinadora 
                (numero_guia, orden_id, monto_recaudado, fecha_recaudo)
                VALUES (:guia, :orden, :monto, :fecha)
            ", [
                ':guia' => $guia,
                ':orden' => $orden_id,
                ':monto' => $monto,
                ':fecha' => $fecha
            ]);

            $importados++;
        }

        fclose($handle);

        return [
            'importados' => $importados,
            'errores' => $errores
        ];
    }

    /**
     * ============================================
     * US-026.7: Implementar conciliarDia()
     * ============================================
     * Compara recaudos de Coordinadora vs sistema
     * 
     * @param string $fecha Fecha a conciliar (YYYY-MM-DD)
     * @return array Resultado de la conciliación
     */
    public function conciliarDia(string $fecha): array
    {
        // ============================================
        // US-026.8: Query SELECT ordenes
        // ============================================
        // Obtener recaudos del día con JOIN a ordenes para obtener
        // el monto que tiene el sistema
        $recaudos = $this->db->select("
            SELECT r.*, o.total as monto_sistema
            FROM recaudos_coordinadora r
            LEFT JOIN ordenes o ON r.orden_id = o.id
            WHERE r.fecha_recaudo = :fecha
        ", [':fecha' => $fecha]);

        // Si no hay recaudos, retornar vacío
        if (empty($recaudos)) {
            return [
                'total' => 0,
                'correctos' => 0,
                'errores' => 0,
                'mensaje' => 'No hay recaudos para esta fecha',
                'recaudos' => [],
            ];
        }

        $total = count($recaudos);
        $correctos = 0;
        $errores = 0;

        foreach ($recaudos as $r) {
            $montoSistema = (float)($r['monto_sistema'] ?? 0);
            $montoRecaudado = (float)$r['monto_recaudado'];
            
            // ============================================
            // US-026.9: Comparar montos con tolerancia 0.01
            // ============================================
            $diff = abs($montoSistema - $montoRecaudado);

            if ($diff <= 0.01) {
                $correctos++;
            } else {
                // Determinar tipo de discrepancia
                $tipo = ($montoRecaudado < $montoSistema) ? 'faltante' : 'sobrante';

                // ============================================
                // US-026.10: Insertar discrepancia
                // ============================================
                // Verificar si ya existe discrepancia para evitar duplicados
                $existe = $this->db->select(
                    "SELECT id FROM discrepancias_recaudo 
                     WHERE orden_id = :orden",
                    [':orden' => $r['orden_id']]
                );

                if (empty($existe)) {
                    $this->db->execute("
                        INSERT INTO discrepancias_recaudo
                        (orden_id, monto_sistema, monto_recaudado, diferencia, tipo)
                        VALUES (:orden, :sistema, :recaudo, :diff, :tipo)
                    ", [
                        ':orden' => $r['orden_id'],
                        ':sistema' => $montoSistema,
                        ':recaudo' => $montoRecaudado,
                        ':diff' => $diff,
                        ':tipo' => $tipo
                    ]);
                }

                $errores++;
            }
        }

        // ============================================
        // US-026.11: Generar resumen (insertar o actualizar)
        // ============================================
        // Verificar si ya existe conciliación para esta fecha
        $existe_concil = $this->db->select(
            "SELECT id FROM conciliaciones_diarias WHERE fecha = :fecha",
            [':fecha' => $fecha]
        );

        if (!empty($existe_concil)) {
            // Actualizar existente
            $this->db->execute("
                UPDATE conciliaciones_diarias
                SET total_registros = :total,
                    total_correctos = :correctos,
                    total_con_discrepancia = :errores
                WHERE fecha = :fecha
            ", [
                ':total' => $total,
                ':correctos' => $correctos,
                ':errores' => $errores,
                ':fecha' => $fecha
            ]);
        } else {
            // Insertar nuevo
            $this->db->execute("
                INSERT INTO conciliaciones_diarias
                (fecha, total_registros, total_correctos, total_con_discrepancia)
                VALUES (:fecha, :total, :correctos, :errores)
            ", [
                ':fecha' => $fecha,
                ':total' => $total,
                ':correctos' => $correctos,
                ':errores' => $errores
            ]);
        }

        return [
            'total' => $total,
            'correctos' => $correctos,
            'errores' => $errores,
            'recaudos' => $recaudos,
        ];
    }

    /**
     * ============================================
     * US-026.12: Implementar exportarDiscrepancias()
     * ============================================
     * Retorna todas las discrepancias registradas
     * 
     * @return array Lista de discrepancias
     */
    public function exportarDiscrepancias(): array
    {
        return $this->db->select("
            SELECT * FROM discrepancias_recaudo
            ORDER BY creado_en DESC
        ");
    }
}
