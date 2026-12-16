<?php
/**
 * Registra operaciones relevantes y sus huellas de integridad para auditoría posterior.
 * Los servicios y controladores lo consultan al persistir cambios administrativos.
 */

namespace LuxorCollection\Audit;

use LuxorCollection\Database;
use Exception;

class Auditor {

    private static $instance;
    private $db;

    /** Crea el auditor con la conexión PDO compartida por la aplicación. */
    private function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    /** Devuelve la instancia única para registrar auditoría en el proceso actual. */
    public static function getInstance() {
        if (!self::$instance) {
            self::$instance = new Auditor();
        }
        return self::$instance;
    }

    /**
     * Registra el cambio y su hash de integridad para permitir auditoría posterior.
     *
     * @param string $tabla Tabla afectada por la operación.
     * @param int|string $registroId Identificador de la fila modificada.
     * @param string $accion Tipo de operación realizada.
     * @param array|null $datosAntes Estado previo de la fila.
     * @param array|null $datosNuevos Estado resultante de la fila.
     */
    public function registrar($tabla, $registroId, $accion, $datosAntes = null, $datosNuevos = null) {

        $jsonAntes = $datosAntes ? json_encode($datosAntes) : null;
        $jsonNuevos = $datosNuevos ? json_encode($datosNuevos) : null;

        // 🔐 HASH
        $hash = hash('sha256', $jsonAntes . $jsonNuevos);

        // 🌐 IP
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'CLI';

        // 👤 Usuario
        $usuarioId = $_SESSION['usuario_id'] ?? null;

        $sql = "INSERT INTO auditoria_cambios 
        (tabla_afectada, registro_id, tipo_cambio, datos_anteriores, datos_nuevos, usuario_id, ip_address, hash_integridad)
        VALUES (:tabla, :registro_id, :accion, :antes, :despues, :usuario, :ip, :hash)";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'tabla' => $tabla,
            'registro_id' => $registroId,
            'accion' => $accion,
            'antes' => $jsonAntes,
            'despues' => $jsonNuevos,
            'usuario' => $usuarioId,
            'ip' => $ip,
            'hash' => $hash
        ]);
    }
}
