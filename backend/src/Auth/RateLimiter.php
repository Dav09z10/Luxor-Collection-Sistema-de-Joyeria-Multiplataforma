<?php
/**
 * RateLimiter - Control de intentos fallidos
 * 
 * Bloquea usuario después de 5 intentos durante 30 minutos
 * Cumple: HT-53, HT-54, HT-55
 */

namespace LuxorCollection\Auth;

use LuxorCollection\Database;
use Exception;

class RateLimiter
{
    const MAX_INTENTOS = 5;              // Máximo de intentos permitidos
    const TIEMPO_BLOQUEO_MINUTOS = 30;   // 30 minutos de bloqueo
    
    private Database $db;

    /** Prepara el acceso a la tabla que registra intentos de autenticación. */
    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * HT-54: Verifica si la cuenta está bloqueada temporalmente
     * 
     * @param string $email Email del usuario
     * @param string $ip IP del cliente
     * @return bool true si está bloqueado, false si puede intentar
     */
    public function estaBloqueado(string $email, string $ip): bool
    {
        $sql = "SELECT bloqueado_hasta FROM rate_limiting 
                WHERE email = :email AND ip_address = :ip";
        
        $resultado = $this->db->select($sql, [
            ':email' => $email,
            ':ip' => $ip
        ]);

        if (empty($resultado)) {
            return false; // No hay registro de intentos
        }

        $bloqueado_hasta = $resultado[0]['bloqueado_hasta'];
        
        // Si no hay fecha de bloqueo, está desbloqueado
        if (is_null($bloqueado_hasta)) {
            return false;
        }

        // Si la fecha de bloqueo ya pasó, está desbloqueado
        if (strtotime($bloqueado_hasta) < time()) {
            // Limpiar el bloqueo
            $this->limpiarBloqueo($email, $ip);
            return false;
        }

        // Aún está bloqueado
        return true;
    }

    /**
     * HT-54: Registra un intento fallido
     * Bloquea después de 5 intentos durante 30 minutos
     * 
     * @param string $email Email del usuario
     * @param string $ip IP del cliente
     */
    public function registrarIntentoFallido(string $email, string $ip): void
    {
        $sql = "SELECT intentos, bloqueado_hasta FROM rate_limiting 
                WHERE email = :email AND ip_address = :ip";
        
        $resultado = $this->db->select($sql, [
            ':email' => $email,
            ':ip' => $ip
        ]);

        if (empty($resultado)) {
            // Primer intento fallido
            $sql_insert = "INSERT INTO rate_limiting (email, ip_address, intentos) 
                          VALUES (:email, :ip, 1)";
            $this->db->execute($sql_insert, [
                ':email' => $email,
                ':ip' => $ip
            ]);
        } else {
            // Incrementar intentos
            $intentos_actuales = $resultado[0]['intentos'] + 1;
            
            // Si llegó a 5 intentos, bloquear durante 30 minutos
            $bloqueado_hasta = null;
            if ($intentos_actuales >= self::MAX_INTENTOS) {
                $bloqueado_hasta = date('Y-m-d H:i:s', time() + (self::TIEMPO_BLOQUEO_MINUTOS * 60));
            }

            $sql_update = "UPDATE rate_limiting 
                          SET intentos = :intentos, 
                              bloqueado_hasta = :bloqueado_hasta
                          WHERE email = :email AND ip_address = :ip";
            
            $this->db->execute($sql_update, [
                ':intentos' => $intentos_actuales,
                ':bloqueado_hasta' => $bloqueado_hasta,
                ':email' => $email,
                ':ip' => $ip
            ]);

            // Log para auditoría
            if ($bloqueado_hasta) {
                error_log("[RateLimiter] Cuenta '{$email}' bloqueada desde {$ip} hasta {$bloqueado_hasta}");
            }
        }
    }

    /**
     * Limpia el bloqueo de una cuenta
     * 
     * @param string $email Email del usuario
     * @param string $ip IP del cliente
     */
    public function limpiarBloqueo(string $email, string $ip): void
    {
        $sql = "UPDATE rate_limiting 
                SET intentos = 0, bloqueado_hasta = NULL
                WHERE email = :email AND ip_address = :ip";
        
        $this->db->execute($sql, [
            ':email' => $email,
            ':ip' => $ip
        ]);
    }

    /**
     * Obtiene el tiempo restante de bloqueo en minutos
     * 
     * @param string $email Email del usuario
     * @param string $ip IP del cliente
     * @return int Minutos restantes de bloqueo (0 si no está bloqueado)
     */
    public function getTiempoRestante(string $email, string $ip): int
    {
        $sql = "SELECT bloqueado_hasta FROM rate_limiting 
                WHERE email = :email AND ip_address = :ip";
        
        $resultado = $this->db->select($sql, [
            ':email' => $email,
            ':ip' => $ip
        ]);

        if (empty($resultado) || is_null($resultado[0]['bloqueado_hasta'])) {
            return 0;
        }

        $bloqueado_hasta = strtotime($resultado[0]['bloqueado_hasta']);
        $ahora = time();

        if ($bloqueado_hasta <= $ahora) {
            return 0;
        }

        return ceil(($bloqueado_hasta - $ahora) / 60); // Convertir a minutos
    }
}
