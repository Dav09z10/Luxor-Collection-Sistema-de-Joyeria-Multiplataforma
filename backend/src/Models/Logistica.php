<?php
/**
 * US-017 Generación de Guías Discretas
 */
namespace LuxorCollection\Models;

use LuxorCollection\Database;
use LuxorCollection\Models\ChecklistCalidad;
use Exception;
use FPDF; // HT-200: Importar FPDF (espacio global por defecto en setasign/fpdf)

class Logistica {
    // HT-198 y HT-199: Constantes de seguridad
    const REMITENTE_GUIA = 'LuxorCollection Accesorios';
    const DESCRIPCION_CONTENIDO = 'Accesorios de moda y complementos genéricos';

    private $db;

    /** Prepara la conexión para crear guías y guardar el número en la orden. */
    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * HT-196 y HT-197: Filtra palabras que insinúen valor
     */
    public function filtrarDescripcion(string $descripcionReal): string {
        // HT-196: Array de palabras prohibidas
        $palabrasProhibidas = [
            'oro', 'plata', 'diamante', 'joya', 'lujo', 
            'quilates', 'esmeralda', 'zafiro', 'rolex'
        ];
        
        // HT-197: Reemplazar por "Accesorio" (str_ireplace ignora mayúsculas/minúsculas)
        $reemplazos = array_fill(0, count($palabrasProhibidas), 'Accesorio');
        
        return str_ireplace($palabrasProhibidas, $reemplazos, $descripcionReal);
    }

    /**
     * HT-201 y HT-202: Generador principal
     */
    public function generarGuia(int $orden_id): array {
        // HT-203: Verificar que el checklist esté aprobado
        if (!ChecklistCalidad::estaAprobado($orden_id)) {
            throw new Exception("Bloqueo de Seguridad: La orden no tiene un checklist de calidad aprobado.");
        }

        $sql = "SELECT o.id, p.nombre as producto_nombre 
                FROM ordenes o 
                JOIN productos p ON o.producto_id = p.id 
                WHERE o.id = :id";
        $orden = $this->db->select($sql, [':id' => $orden_id]);
        
        if (empty($orden)) {
            throw new Exception("Orden no encontrada");
        }

        // HT-207: Mock número de guía "777{id}" con padding
        $numero_guia = "777" . str_pad($orden_id, 5, "0", STR_PAD_LEFT);
        
        // Limpiar la descripción del producto real
        $textoLimpio = $this->filtrarDescripcion($orden[0]['producto_nombre']);
        $descripcionFinal = $textoLimpio . " - " . self::DESCRIPCION_CONTENIDO;

        // HT-204: Generar PDF con FPDF
        $pdf = new FPDF();
        $pdf->AddPage();
        
        // Encabezado
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(0, 10, utf8_decode('GUÍA DE DESPACHO'), 0, 1, 'C');
        $pdf->Ln(10);
        
        // Datos de la guía
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(40, 10, utf8_decode('Tracking # : '));
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(0, 10, $numero_guia, 0, 1);
        
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(40, 10, utf8_decode('Remitente : '));
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(0, 10, utf8_decode(self::REMITENTE_GUIA), 0, 1);
        
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(40, 10, utf8_decode('Contenido : '));
        $pdf->SetFont('Arial', '', 10);
        $pdf->MultiCell(0, 10, utf8_decode($descripcionFinal));

        // HT-205: Guardar en storage/app/guias/
        $directorio = __DIR__ . '/../../storage/app/guias';
        if (!is_dir($directorio)) {
            mkdir($directorio, 0777, true);
        }
        
        $ruta_pdf = $directorio . '/guia_' . $numero_guia . '.pdf';
        $pdf->Output('F', $ruta_pdf);

        // HT-206: Actualizar orden
        $this->db->execute("UPDATE ordenes SET guia_transporte = :guia WHERE id = :id", [
            ':guia' => $numero_guia,
            ':id' => $orden_id
        ]);

        return [
            'success' => true,
            'guia' => $numero_guia,
            'ruta' => $ruta_pdf,
            'descripcion_segura' => $descripcionFinal
        ];
    }
}