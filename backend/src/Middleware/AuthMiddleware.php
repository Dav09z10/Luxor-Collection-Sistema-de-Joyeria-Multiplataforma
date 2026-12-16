<?php
/**
 * Valida la identidad y el rol asociado a cada acción protegida del API.
 * El router central lo usa antes de ejecutar operaciones autenticadas.
 */

namespace LuxorCollection\Middleware;

use LuxorCollection\Auth\Auth;
use LuxorCollection\Database;

class AuthMiddleware
{
    private Auth $auth;
    private ?array $usuario = null;

    // Roles permitidos por acción
    private array $rolesRequeridos = [
        'precios' => ['admin'],
        'alertas' => ['admin'],
        'reportes' => ['admin'],
        'conciliacion' => ['admin'],
        'productos' => ['admin'],
        'productos/actualizar' => ['admin'],
        'productos/eliminar' => ['admin'],
        'productos/archivados' => ['admin'],
        'productos/restaurar' => ['admin'],
        'productos/subir-imagen' => ['admin'],
        'administradores/crear' => ['admin'],
        'repartidores/crear' => ['admin'],
        'repartidores/departamentos' => ['admin'],
        'repartidor/pedidos' => ['repartidor', 'admin'],
        'repartidor/entregar' => ['repartidor', 'admin'],
        'repartidor/evidencia' => ['repartidor', 'admin'],
        'correos/cliente' => ['cliente', 'admin'],
        'ordenes' => ['cliente', 'admin'],
        'ordenes/factura' => ['cliente', 'admin'],
        'rastreo/actualizar' => ['admin'],
        'clientes/listar' => ['admin'],
        'clientes/obtener' => ['admin'],
        'clientes/actualizar' => ['admin'],
        'clientes/crear' => ['admin'],
        'clientes/saldo' => ['admin'],
        'dashboard/resumen' => ['admin'],
        'notificaciones/enviar-confirmacion' => ['admin'],
        'notificaciones/enviar-rastreo' => ['admin'],
        'kyc/listar' => ['admin', 'cliente'],
        'kyc/estado' => ['admin', 'cliente'],
        'kyc/upload' => ['admin', 'cliente'],
        'kyc/solicitar' => ['admin', 'cliente'],
        'kyc/reutilizar' => ['admin', 'cliente'],
        'kyc/evaluar' => ['admin'],
        'kyc/actualizar-estado' => ['admin'],
        'kyc/documento' => ['admin', 'cliente'],
        'kyc/eliminar' => ['admin', 'cliente'],
        'kyc/reemplazar' => ['admin', 'cliente'],
        'backend/eventos' => ['admin'],
    ];

    // Acciones públicas (sin requerir autenticación)
    private array $accionesPublicas = [
        'health' => ['GET'],
        'auth/login' => ['POST'],
        'auth/registro' => ['POST'],
        'auth/logout' => ['POST'],
        'productos' => ['GET'],
        'carrito/cotizar' => ['POST'],
        'conserje/consultar' => ['POST'],
        'precios/estado' => ['GET'],
        'validaciones/cod' => ['POST'],
        'validaciones/ciudades' => ['GET'],
        'rastreo/orden' => ['GET'],
        'stock/estado' => ['GET'],
        'imagen' => ['GET'],
    ];

    /** Crea el proveedor de autenticación usado para verificar sesiones y tokens. */
    public function __construct()
    {
        $this->auth = new Auth();
    }

    /**
     * Intenta autenticar usuario via Bearer token
     */
    private function autenticarPorToken(): ?array
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (empty($header)) {
            return null;
        }

        if (!preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            return null;
        }

        $token = $matches[1];

        if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
            return null;
        }

        try {
            $db = Database::getInstance();
            $row = $db->select(
                'SELECT u.id, u.email, u.nombre, u.rol, u.activo
                 FROM auth_tokens t
                 JOIN usuarios u ON u.id = t.usuario_id
                 WHERE t.token_hash = :token_hash
                   AND t.expires_at > UNIX_TIMESTAMP()
                 LIMIT 1',
                [':token_hash' => hash('sha256', $token)]
            );

            if (empty($row) || !$row[0]['activo']) {
                return null;
            }

            return [
                'usuario_id' => (int)$row[0]['id'],
                'email' => $row[0]['email'],
                'nombre' => $row[0]['nombre'],
                'rol' => $row[0]['rol'],
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Autoriza una acción pública o verifica identidad y rol para una ruta protegida.
     *
     * @param string $accion Nombre de acción recibido por el router central.
     * @param string $metodo Método HTTP solicitado.
     * @return array Estado de autenticación, usuario validado y error de autorización.
     */
    public function validar(string $accion, string $metodo = 'GET'): array
    {
        // Verificar si la acción es pública
        if ($this->esAccionPublica($accion, $metodo)) {
            return ['autenticado' => true, 'usuario' => null, 'error' => null];
        }

        // Intentar autenticar por token primero
        $usuario = $this->autenticarPorToken();

        // Fallback: sesión PHP
        if (!$usuario) {
            $usuario = Auth::obtenerUsuarioActual();
        }

        if (!$usuario) {
            return [
                'autenticado' => false,
                'usuario' => null,
                'error' => 'No autenticado. Inicie sesión primero.',
            ];
        }

        $this->usuario = $usuario;

        // Verificar rol requerido
        if (!$this->tieneRolRequerido($accion)) {
            return [
                'autenticado' => true,
                'usuario' => $this->usuario,
                'error' => 'Permisos insuficientes. Se requiere rol: ' . implode(', ', $this->rolesRequeridos[$accion] ?? ['admin']),
            ];
        }

        return ['autenticado' => true, 'usuario' => $this->usuario, 'error' => null];
    }

    /** Comprueba que la acción y el método estén explícitamente permitidos sin token. */
    private function esAccionPublica(string $accion, string $metodo): bool
    {
        if (!isset($this->accionesPublicas[$accion])) {
            return false;
        }
        return in_array($metodo, $this->accionesPublicas[$accion]);
    }

    /** Compara el rol autenticado con la lista configurada para la acción o su grupo. */
    private function tieneRolRequerido(string $accion): bool
    {
        // Extraer prefijo para agrupar (ej: 'kyc/listar' → 'kyc')
        $grupo = explode('/', $accion)[0];

        if (!isset($this->rolesRequeridos[$accion]) && !isset($this->rolesRequeridos[$grupo])) {
            return isset($this->usuario['rol']) && in_array($this->usuario['rol'], ['admin', 'cliente', 'repartidor']);
        }

        $rolesPermitidos = $this->rolesRequeridos[$accion] ?? $this->rolesRequeridos[$grupo] ?? ['admin'];

        return isset($this->usuario['rol']) && in_array($this->usuario['rol'], $rolesPermitidos);
    }

    /** Devuelve la identidad establecida por la última llamada a validar(). */
    public function obtenerUsuario(): ?array
    {
        return $this->usuario;
    }

    /**
     * Registra el resultado de una acción de API para el historial administrativo.
     *
     * @param string $accion Nombre de la acción ejecutada.
     * @param string $estado Resultado de la acción.
     * @param string|null $detalles Información complementaria no sensible.
     * @param int|null $usuarioId Usuario que realizó la acción, si se conoce.
     */
    public static function registrarAuditoria(string $accion, string $estado, ?string $detalles = null, ?int $usuarioId = null): void
    {
        try {
            $db = Database::getInstance();

            $db->execute(
                "INSERT INTO auditoria (usuario_id, accion, estado, detalles, ip, fecha) 
                 VALUES (:usuario_id, :accion, :estado, :detalles, :ip, NOW())",
                [
                    ':usuario_id' => $usuarioId ?? ($_SESSION['usuario_id'] ?? null),
                    ':accion' => $accion,
                    ':estado' => $estado,
                    ':detalles' => $detalles,
                    ':ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                ]
            );
        } catch (\Exception $e) {
            error_log("Error registrando auditoría: " . $e->getMessage());
        }
    }
}
