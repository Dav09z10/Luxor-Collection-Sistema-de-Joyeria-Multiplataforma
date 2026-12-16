<?php
/**
 * API central de Luxor Collection.
 *
 * Resuelve la acción HTTP, valida identidad/permisos, delega reglas a modelos
 * y servicios, y devuelve respuestas JSON para las interfaces web y otros clientes.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../../vendor/autoload.php';

use LuxorCollection\APIs\CoordinadoraAPI;
use LuxorCollection\Auth\Auth;
use LuxorCollection\Database;
use LuxorCollection\Middleware\AuthMiddleware;
use LuxorCollection\Models\Alerta;
use LuxorCollection\Models\ChecklistCalidad;
use LuxorCollection\Models\Conciliacion;
use LuxorCollection\Models\KYC;
use LuxorCollection\Models\Producto;
use LuxorCollection\Models\Reporte;
use LuxorCollection\Services\ApiEventLogger;
use LuxorCollection\Services\CheckoutQuoteService;
use LuxorCollection\Services\ConciergeService;
use LuxorCollection\Services\DocumentoOCRService;
use LuxorCollection\Services\DocumentoOCRUnavailableException;
use LuxorCollection\Services\PrecioMercadoService;
use LuxorCollection\Services\SimuladorEnvios;
use LuxorCollection\Utils\Notificador;

$requestStartedAt = microtime(true);
$requestId = bin2hex(random_bytes(8));
header('X-Request-ID: ' . $requestId);
$db = Database::getInstance();
$middleware = new AuthMiddleware();
$action = $_GET['action'] ?? 'health';
$metodo = $_SERVER['REQUEST_METHOD'];

/**
 * Completa una solicitud: registra su resultado, asigna el estado HTTP y termina.
 *
 * @param array $payload Datos JSON que recibirá el cliente.
 * @param int $status Código HTTP de respuesta.
 */
function responder(array $payload, int $status = 200): void
{
    global $action, $metodo, $requestStartedAt, $requestId;
    if ($action !== 'backend/eventos' || $status >= 400) {
        try {
            ApiEventLogger::registrar(
                (string)$action,
                (string)$metodo,
                $status,
                (microtime(true) - $requestStartedAt) * 1000,
                (string)$requestId
            );
        } catch (Throwable $error) {
            error_log('No se pudo registrar el evento del API: ' . $error->getMessage());
        }
    }
    http_response_code($status);
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

/** Decodifica el cuerpo JSON y devuelve un arreglo vacío si la entrada no es JSON válida. */
function leerEntradaJson(): array
{
    $datos = json_decode(file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

/** Lee una clave de configuración de la base de datos o entrega su valor predeterminado. */
function obtenerConfiguracion(Database $db, string $clave, $defecto)
{
    $row = $db->select('SELECT valor FROM configuracion WHERE clave = :clave LIMIT 1', [':clave' => $clave]);
    if (empty($row) || !isset($row[0]['valor'])) {
        return $defecto;
    }

    return $row[0]['valor'];
}

/** Comprueba la existencia de una columna para compatibilidad con esquemas en migración. */
function columnaExiste(Database $db, string $tabla, string $columna): bool
{
    $columnas = array_column($db->select("SHOW COLUMNS FROM {$tabla}"), 'Field');
    return in_array($columna, $columnas, true);
}

/** Verifica si una tabla requerida está instalada en la base activa. */
function tablaExiste(Database $db, string $tabla): bool
{
    $resultado = $db->select(
        'SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :tabla',
        [':tabla' => $tabla]
    );
    return (int)($resultado[0]['total'] ?? 0) > 0;
}

/** Devuelve los nombres de columna usados para construir operaciones compatibles. */
function columnasTabla(Database $db, string $tabla): array
{
    return array_column($db->select("SHOW COLUMNS FROM {$tabla}"), 'Field');
}

/** Unifica formato de identificaciones antes de comparar unicidad o coincidencias OCR. */
function normalizarDocumento(string $documento): string
{
    return strtoupper((string)preg_replace('/[^a-zA-Z0-9]/', '', $documento));
}

/** Normaliza nombres de departamentos para asignar pedidos por zona. */
function normalizarDepartamento(string $departamento): string
{
    $ascii = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', trim($departamento)) : false;
    $normalizado = strtolower($ascii === false ? $departamento : $ascii);
    return trim((string)preg_replace('/[^a-z0-9]+/', ' ', $normalizado));
}

/** Devuelve el catálogo de departamentos aceptado al registrar repartidores y envíos. */
function departamentosColombia(): array
{
    return [
        'Amazonas', 'Antioquia', 'Arauca', 'Atlántico', 'Bogotá D.C.', 'Bolívar', 'Boyacá',
        'Caldas', 'Caquetá', 'Casanare', 'Cauca', 'Cesar', 'Chocó', 'Córdoba',
        'Cundinamarca', 'Guainía', 'Guaviare', 'Huila', 'La Guajira', 'Magdalena',
        'Meta', 'Nariño', 'Norte de Santander', 'Putumayo', 'Quindío', 'Risaralda',
        'San Andrés y Providencia', 'Santander', 'Sucre', 'Tolima', 'Valle del Cauca',
        'Vaupés', 'Vichada',
    ];
}

/** Obtiene la URL pública usada por enlaces enviados al cliente por correo. */
function frontendUrl(): string
{
    return rtrim((string)($_ENV['FRONTEND_URL'] ?? 'http://localhost:5173'), '/');
}

try {
    // Validar autenticación y autorización
    $validacion = $middleware->validar($action, $metodo);
    
    if ($validacion['error']) {
        responder([
            'ok' => false,
            'error' => $validacion['error'],
        ], $validacion['autenticado'] ? 403 : 401);
    }

    // Registrar acción en auditoría
    if ($validacion['usuario']) {
        AuthMiddleware::registrarAuditoria($action, 'intento', null, $validacion['usuario']['usuario_id'] ?? $validacion['usuario']['id'] ?? null);
    }

    // Cada caso valida su método HTTP y delega las reglas de negocio al modelo/servicio correspondiente.
    switch ($action) {

        case 'auth/login':
            if ($metodo !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            $input = leerEntradaJson();
            $email = strtolower(trim((string)($input['email'] ?? '')));
            $password = (string)($input['password'] ?? '');
            
            if (empty($email) || empty($password)) {
                responder(['success' => false, 'error' => 'Email y contraseña son requeridos'], 400);
            }
            
            try {
                $auth = new Auth();
                $usuario = $auth->login($email, $password);
                responder([
                    'success' => true,
                    'message' => 'Login exitoso',
                    'usuario_id' => $usuario['usuario_id'],
                    'email' => $usuario['email'],
                    'nombre' => $usuario['nombre'],
                    'rol' => $usuario['rol'],
                    'token' => $usuario['token'],
                ]);
            } catch (Exception $e) {
                responder(['success' => false, 'error' => $e->getMessage()], 401);
            }

        case 'auth/registro':
            if ($metodo !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            $nombre = trim((string)($_POST['nombre'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $rol = trim((string)($_POST['rol'] ?? 'cliente'));
            $tipoDocumento = strtoupper(trim((string)($_POST['tipo_documento'] ?? '')));
            $numeroDocumento = trim((string)($_POST['numero_documento'] ?? ''));
            
            if (empty($nombre) || empty($email) || empty($password)) {
                responder(['success' => false, 'error' => 'Nombre, email y contraseña son requeridos'], 400);
            }
            if (!in_array($tipoDocumento, ['CC', 'CE', 'PA', 'NIT'], true) || $numeroDocumento === '') {
                responder(['success' => false, 'error' => 'Tipo y número de documento son obligatorios para crear la cuenta.'], 400);
            }
            $documentoNormalizado = normalizarDocumento($numeroDocumento);
            if (strlen($documentoNormalizado) < 5 || strlen($documentoNormalizado) > 30) {
                responder(['success' => false, 'error' => 'El número de documento no tiene un formato válido.'], 400);
            }
            if (!in_array('documento_normalizado', columnasTabla($db, 'usuarios'), true)) {
                responder(['success' => false, 'error' => 'La base de datos no contiene el esquema requerido. backend/luxor_collection.sql es solo para instalaciones nuevas; no lo importes sobre datos existentes.'], 500);
            }

            $emailNormalizado = strtolower($email);
            if (!empty($db->select('SELECT id FROM usuarios WHERE LOWER(email) = :email LIMIT 1', [':email' => $emailNormalizado]))) {
                responder(['success' => false, 'error' => 'Este correo ya está registrado. Inicia sesión o usa otro correo.'], 409);
            }
            if (!empty($db->select(
                'SELECT id FROM usuarios WHERE documento_normalizado = :documento LIMIT 1',
                [':documento' => $documentoNormalizado]
            ))) {
                responder(['success' => false, 'error' => 'Este documento ya está registrado. Verifica los datos o inicia sesión.'], 409);
            }
            if (tablaExiste($db, 'kyc_solicitudes')) {
                $documentosAnteriores = $db->select(
                    "SELECT numero_documento FROM kyc_solicitudes
                     WHERE numero_documento IS NOT NULL AND numero_documento <> ''"
                );
                foreach ($documentosAnteriores as $anterior) {
                    if (normalizarDocumento((string)$anterior['numero_documento']) === $documentoNormalizado) {
                        responder(['success' => false, 'error' => 'Este documento ya está registrado. Verifica los datos o inicia sesión.'], 409);
                    }
                }
            }
            
            try {
                $ocr = new DocumentoOCRService();
                $validacionDocumento = $ocr->validarDocumento($_FILES['documento'] ?? [], $numeroDocumento, $tipoDocumento);
                $auth = new Auth();
                $archivoGuardado = null;
                $db->beginTransaction();
                try {
                    $usuario_id = $auth->registrar($email, $nombre, $password, $rol);
                    $db->execute(
                        'UPDATE usuarios SET documento_normalizado = :documento WHERE id = :id',
                        [':documento' => $documentoNormalizado, ':id' => $usuario_id]
                    );
                    $archivoGuardado = $ocr->guardarDocumento(
                        $_FILES['documento'],
                        $usuario_id,
                        $validacionDocumento['extension']
                    );
                    $db->execute(
                        "INSERT INTO kyc_solicitudes
                         (usuario_id, orden_id, monto_declarado, tipo_documento, numero_documento, documento_ruta, documento_hash, estado)
                         VALUES (:usuario_id, NULL, 0, :tipo, :numero, :ruta, :hash, 'ocr_coincide')",
                        [
                            ':usuario_id' => $usuario_id,
                            ':tipo' => $tipoDocumento,
                            ':numero' => $numeroDocumento,
                            ':ruta' => $archivoGuardado,
                            ':hash' => $validacionDocumento['hash'],
                        ]
                    );
                    $usuario = $auth->login($email, $password);
                    $db->commit();
                } catch (\Throwable $error) {
                    if ($db->getConnection()->inTransaction()) {
                        $db->rollback();
                    }
                    if ($archivoGuardado !== null) {
                        $rutaGuardada = dirname(__DIR__, 2) . '/storage/app/kyc/' . basename($archivoGuardado);
                        if (is_file($rutaGuardada)) {
                            unlink($rutaGuardada);
                        }
                    }
                    throw $error;
                }
                responder([
                    'success' => true,
                    'message' => 'Usuario registrado exitosamente',
                    'usuario_id' => $usuario_id,
                    'email' => $email,
                    'nombre' => $nombre,
                    'rol' => 'cliente', // Siempre se crea como cliente
                    'token' => $usuario['token'],
                    'kyc_estado' => 'ocr_coincide',
                ]);
            } catch (\InvalidArgumentException $e) {
                responder(['success' => false, 'error' => $e->getMessage()], 422);
            } catch (\LuxorCollection\Exceptions\InvalidArgumentException $e) {
                responder(['success' => false, 'error' => $e->getMessage()], 400);
            } catch (DocumentoOCRUnavailableException $e) {
                error_log('[Registro] Servicio OCR no disponible: ' . $e->getMessage());
                responder(['success' => false, 'error' => $e->getMessage()], 503);
            } catch (\Throwable $e) {
                error_log('[Registro] Error inesperado al crear cuenta con documento: ' . $e->getMessage());
                if ($e instanceof \PDOException && (string)$e->getCode() === '23000') {
                    responder(['success' => false, 'error' => 'El correo o el documento ya está registrado.'], 409);
                }
                responder(['success' => false, 'error' => 'No fue posible crear la cuenta. Intenta nuevamente.'], 500);
            }

        case 'administradores/crear':
            if ($metodo !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $input = leerEntradaJson();
            $nombre = trim((string)($input['nombre'] ?? ''));
            $email = trim((string)($input['email'] ?? ''));
            $password = (string)($input['password'] ?? '');
            if ($nombre === '' || $email === '' || $password === '') {
                responder(['ok' => false, 'error' => 'Nombre, email y contraseña son requeridos'], 400);
            }

            try {
                $auth = new Auth();
                $usuarioId = $auth->registrarAdministrador($email, $nombre, $password);
                responder([
                    'ok' => true,
                    'usuario_id' => $usuarioId,
                    'mensaje' => 'Administrador creado correctamente.',
                ], 201);
            } catch (\LuxorCollection\Exceptions\InvalidArgumentException $e) {
                responder(['ok' => false, 'error' => $e->getMessage()], 400);
            } catch (Throwable $e) {
                error_log('[Admin create error] ' . $e->getMessage());
                responder(['ok' => false, 'error' => 'No fue posible crear el administrador.'], 500);
            }

        case 'repartidores/departamentos':
            if ($metodo !== 'GET') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            responder(['ok' => true, 'data' => departamentosColombia()]);

        case 'repartidores/crear':
            if ($metodo !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            $input = leerEntradaJson();
            $nombre = trim((string)($input['nombre'] ?? ''));
            $email = trim((string)($input['email'] ?? ''));
            $password = (string)($input['password'] ?? '');
            $departamentosInput = $input['departamentos'] ?? [];
            if ($nombre === '' || $email === '' || $password === '' || !is_array($departamentosInput) || count($departamentosInput) === 0) {
                responder(['ok' => false, 'error' => 'Nombre, correo, contraseña y al menos un departamento son requeridos.'], 400);
            }
            if (!tablaExiste($db, 'repartidor_departamentos')) {
                responder(['ok' => false, 'error' => 'La base de datos no contiene el esquema requerido. backend/luxor_collection.sql es solo para instalaciones nuevas; no lo importes sobre datos existentes.'], 500);
            }
            $catalogoDepartamentos = [];
            foreach (departamentosColombia() as $departamento) {
                $catalogoDepartamentos[normalizarDepartamento($departamento)] = $departamento;
            }
            $departamentos = [];
            foreach ($departamentosInput as $departamentoInput) {
                $normalizado = normalizarDepartamento((string)$departamentoInput);
                if (!isset($catalogoDepartamentos[$normalizado])) {
                    responder(['ok' => false, 'error' => 'Selecciona departamentos válidos de la lista.'], 400);
                }
                $departamentos[$normalizado] = [
                    'nombre' => $catalogoDepartamentos[$normalizado],
                    'normalizado' => $normalizado,
                ];
            }
            try {
                $usuarioId = (new Auth())->registrarRepartidor($email, $nombre, $password, array_values($departamentos));
                responder(['ok' => true, 'usuario_id' => $usuarioId, 'mensaje' => 'Cuenta de repartidor creada con sus departamentos de cobertura.'], 201);
            } catch (\LuxorCollection\Exceptions\InvalidArgumentException $e) {
                responder(['ok' => false, 'error' => $e->getMessage()], 409);
            } catch (Throwable $e) {
                error_log('[Courier create error] ' . $e->getMessage());
                responder(['ok' => false, 'error' => 'No fue posible crear la cuenta de repartidor.'], 500);
            }

        case 'auth/logout':
            $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
            $token = preg_match('/^Bearer\s+(.+)$/i', $header, $matches) ? $matches[1] : null;
            $auth = new Auth();
            $auth->revocarToken($token);
            $auth->logout();
            responder(['success' => true, 'message' => 'Logout exitoso']);

        case 'health':
            // Get cotization with timeout to prevent hanging
            $service = new PrecioMercadoService();
            $cotizacion = null;
            try {
                $cotizacion = $service->obtenerCotizacionActual();
            } catch (Exception $e) {
                $cotizacion = ['error' => 'No disponible'];
            }
            
            responder([
                'ok' => true,
                'app' => 'LuxorCollection Backend',
                'version' => '1.0',
                'resumen' => [
                    'productos' => (int)$db->select('SELECT COUNT(*) as total FROM productos WHERE activo = 1')[0]['total'],
                    'ordenes' => (int)$db->select('SELECT COUNT(*) as total FROM ordenes')[0]['total'],
                    'alertas_pendientes' => (int)$db->select('SELECT COUNT(*) as total FROM alertas_admin WHERE leida = 0')[0]['total'],
                    'kyc_pendientes' => (int)$db->select("SELECT COUNT(*) as total FROM kyc_solicitudes WHERE estado IN ('pendiente_documento','documento_subido','en_revision')")[0]['total'],
                ],
                'cotizacion' => $cotizacion,
            ]);

        case 'backend/eventos':
            if ($metodo !== 'GET') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            responder([
                'ok' => true,
                'data' => ApiEventLogger::ultimos((int)($_GET['limite'] ?? 200)),
            ]);

        case 'precios/actualizar':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $input = leerEntradaJson();
            $ajustes = [];
            foreach (['margen_porcentual' => [0, 1000], 'iva_porcentual' => [0, 100]] as $campo => $rango) {
                if (!array_key_exists($campo, $input)) {
                    continue;
                }
                if (!is_numeric($input[$campo]) || (float)$input[$campo] < $rango[0] || (float)$input[$campo] > $rango[1]) {
                    responder(['ok' => false, 'error' => "El campo {$campo} debe estar entre {$rango[0]} y {$rango[1]}."], 400);
                }
                $ajustes[$campo] = (float)$input[$campo];
            }

            $service = new PrecioMercadoService();
            responder($service->actualizarPreciosOro($ajustes));

        case 'precios/estado':
            $service = new PrecioMercadoService();
            $auto = isset($_GET['auto']) && $_GET['auto'] === 'true';
            $forzarCotizacion = isset($_GET['refresh']) && $_GET['refresh'] === 'true';
            $actualizacion = null;
            $cotizacion = null;
            $cotizacionError = null;
            if ($auto) {
                try {
                    $actualizacion = $service->actualizarPreciosOro();
                } catch (Throwable $e) {
                    $actualizacion = [
                        'ok' => false,
                        'error' => $e->getMessage(),
                    ];
                }
            }
            try {
                $cotizacion = $service->obtenerCotizacionActual($forzarCotizacion);
            } catch (Throwable $e) {
                $cotizacionError = $e->getMessage();
            }

            $factorMargen = (float)obtenerConfiguracion($db, 'margen', 1.25);
            $margenPorcentual = max(0, ($factorMargen - 1) * 100);
            $ivaPorcentual = (float)obtenerConfiguracion($db, 'iva_porcentual', 0);

            responder([
                'ok' => true,
                'cotizacion' => $cotizacion,
                'cotizacion_error' => $cotizacionError,
                'proveedores' => $cotizacion ? $service->obtenerHistorialProveedores($cotizacion) : [],
                'margen_porcentual' => $margenPorcentual,
                'iva_porcentual' => $ivaPorcentual,
                'productos_oro' => $db->select("SELECT id, sku, nombre, material, precio, stock FROM productos WHERE activo = 1 AND LOWER(material) LIKE '%oro%' ORDER BY id ASC"),
                'actualizacion' => $actualizacion,
            ]);

        case 'productos':
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $input = leerEntradaJson();
                $sku = trim((string)($input['sku'] ?? ''));
                $nombre = trim((string)($input['nombre'] ?? ''));
                $material = trim((string)($input['material'] ?? ''));
                $precio = (float)($input['precio'] ?? 0);
                $stock = (int)($input['stock'] ?? 0);
                $descripcion = trim((string)($input['descripcion'] ?? ''));
                $pesoNeto = (float)($input['peso_neto'] ?? 0);
                $categoria = trim((string)($input['categoria'] ?? 'General'));
                $pureza = trim((string)($input['pureza'] ?? ''));
                $numeroSerie = trim((string)($input['numero_serie'] ?? ''));

                if (empty($sku) || empty($nombre) || empty($material) || $precio <= 0) {
                    responder(['ok' => false, 'error' => 'Todos los campos son requeridos'], 400);
                }

                // Verificar si SKU ya existe
                $existente = $db->select('SELECT id FROM productos WHERE sku = :sku LIMIT 1', [':sku' => $sku]);
                if (!empty($existente)) {
                    responder(['ok' => false, 'error' => 'SKU ya existe'], 400);
                }

                $db->execute(
                    'INSERT INTO productos (sku, nombre, material, precio, stock, descripcion, peso_neto, pureza, numero_serie, categoria) VALUES (:sku, :nombre, :material, :precio, :stock, :descripcion, :peso_neto, :pureza, :numero_serie, :categoria)',
                    [
                        ':sku' => $sku,
                        ':nombre' => $nombre,
                        ':material' => $material,
                        ':precio' => $precio,
                        ':stock' => $stock,
                        ':descripcion' => $descripcion,
                        ':peso_neto' => $pesoNeto,
                        ':pureza' => $pureza !== '' ? $pureza : null,
                        ':numero_serie' => $numeroSerie !== '' ? $numeroSerie : 'AUTO-' . time(),
                        ':categoria' => $categoria !== '' ? $categoria : 'General',
                    ]
                );

                $db->invalidateProductosCache();

                responder([
                    'ok' => true,
                    'id' => (int)$db->lastInsertId(),
                ]);
            }

            $productoId = (int)($_GET['id'] ?? 0);
            if ($productoId > 0) {
                // Usar caché para producto específico
                $producto = $db->selectCached('SELECT * FROM productos WHERE id = :id AND activo = 1 LIMIT 1', [':id' => $productoId], 600);
                responder([
                    'ok' => true,
                    'data' => $producto[0] ?? null,
                ]);
            }

            // Filtrar y paginar del lado del servidor si hay parámetros
            $busqueda = trim((string)($_GET['busqueda'] ?? ''));
            $categoria = trim((string)($_GET['categoria'] ?? ''));
            $material = trim((string)($_GET['material'] ?? ''));
            $precioMin = (float)($_GET['precio_min'] ?? 0);
            $precioMax = (float)($_GET['precio_max'] ?? 0);
            $orden = trim((string)($_GET['orden'] ?? ''));
            $page = max(1, (int)($_GET['page'] ?? 1));
            $perPage = max(1, min(100, (int)($_GET['per_page'] ?? 8)));

            $hasFilters = $busqueda !== '' || $categoria !== '' || $material !== '' || $precioMin > 0 || $precioMax > 0 || $orden !== '';

            if ($hasFilters) {
                $where = [];
                $params = [];

                if ($busqueda !== '') {
                    $terminoBusqueda = '%' . mb_strtolower($busqueda) . '%';
                    $where[] = '(LOWER(nombre) LIKE :busqueda_nombre OR LOWER(categoria) LIKE :busqueda_categoria OR LOWER(material) LIKE :busqueda_material)';
                    $params[':busqueda_nombre'] = $terminoBusqueda;
                    $params[':busqueda_categoria'] = $terminoBusqueda;
                    $params[':busqueda_material'] = $terminoBusqueda;
                }
                if ($categoria !== '') {
                    $where[] = 'categoria = :categoria';
                    $params[':categoria'] = $categoria;
                }
                if ($material !== '') {
                    $where[] = 'material = :material';
                    $params[':material'] = $material;
                }
                if ($precioMin > 0) {
                    $where[] = 'precio >= :precio_min';
                    $params[':precio_min'] = $precioMin;
                }
                if ($precioMax > 0) {
                    $where[] = 'precio <= :precio_max';
                    $params[':precio_max'] = $precioMax;
                }

                array_unshift($where, 'activo = 1');
                $whereClause = 'WHERE ' . implode(' AND ', $where);

                $orderClause = '';
                if ($orden === 'precio-asc') $orderClause = 'ORDER BY precio ASC';
                elseif ($orden === 'precio-desc') $orderClause = 'ORDER BY precio DESC';
                elseif ($orden === 'nombre') $orderClause = 'ORDER BY nombre ASC';

                $countSql = "SELECT COUNT(*) AS total FROM productos {$whereClause}";
                $total = (int)($db->select($countSql, $params)[0]['total'] ?? 0);

                $offset = ($page - 1) * $perPage;
                $dataSql = "SELECT * FROM productos {$whereClause} {$orderClause} LIMIT {$perPage} OFFSET {$offset}";
                $items = $db->select($dataSql, $params);

                responder([
                    'ok' => true,
                    'data' => $items,
                    'total' => $total,
                    'page' => $page,
                    'per_page' => $perPage,
                ]);
            } else {
                // Sin filtros: usar caché con paginación
                $allItems = $db->getProductosCached();
                $total = count($allItems);
                $offset = ($page - 1) * $perPage;
                $items = array_slice($allItems, $offset, $perPage);
                responder([
                    'ok' => true,
                    'data' => $items,
                    'total' => $total,
                    'page' => $page,
                    'per_page' => $perPage,
                ]);
            }

        case 'stock/estado':
            $stock = $db->select('SELECT id, stock FROM productos ORDER BY id');
            responder([
                'ok' => true,
                'stock' => array_map(fn($p) => ['id' => (int)$p['id'], 'stock' => (int)$p['stock']], $stock),
                'ts' => time(),
            ]);

        case 'clientes/listar':
            $usuarioColumns = array_column($db->select('SHOW COLUMNS FROM usuarios'), 'Field');
            $hasUsuarioColumn = static fn(string $column): bool => in_array($column, $usuarioColumns, true);
            $ordenColumns = columnasTabla($db, 'ordenes');
            $hasUsuarioOrden = in_array('usuario_id', $ordenColumns, true);
            $hasClientesSaldo = tablaExiste($db, 'clientes_saldo');
            $saldoExpr = $hasClientesSaldo ? 'COALESCE(cs.saldo, 0)' : '0';
            $saldoJoin = $hasClientesSaldo ? "LEFT JOIN clientes_saldo cs ON cs.usuario_id = u.id\n" : '';
            $telefonoExpr = $hasUsuarioColumn('telefono') ? "COALESCE(u.telefono, '')" : "''";
            $departamentoExpr = $hasUsuarioColumn('departamento') ? "COALESCE(u.departamento, '')" : "''";
            $ciudadExpr = $hasUsuarioColumn('ciudad') ? "COALESCE(u.ciudad, '')" : "''";
            $direccionExpr = $hasUsuarioColumn('direccion') ? "COALESCE(u.direccion, '')" : "''";
            $comprasExpr = $hasUsuarioOrden ? "(SELECT COUNT(*) FROM ordenes o WHERE o.usuario_id = u.id)" : "0";
            $gastoExpr = $hasUsuarioOrden ? "(SELECT COALESCE(SUM(o.total), 0) FROM ordenes o WHERE o.usuario_id = u.id)" : "0";
            responder([
                'ok' => true,
                'data' => $db->select(
                    "SELECT u.id, u.email, u.nombre, u.rol, {$saldoExpr} AS saldo,
                            {$comprasExpr} AS compras,
                            {$gastoExpr} AS gasto,
                            COALESCE((
                                SELECT ks.estado
                                FROM kyc_solicitudes ks
                                WHERE ks.usuario_id = u.id
                                ORDER BY CASE WHEN ks.estado = 'ocr_coincide' THEN 0 ELSE 1 END,
                                         ks.creado_en DESC, ks.id DESC
                                LIMIT 1
                            ), 'sin_solicitud') AS kyc,
                            {$telefonoExpr} AS telefono,
                            {$departamentoExpr} AS departamento,
                            {$ciudadExpr} AS ciudad,
                            {$direccionExpr} AS direccion\n" .
                    "FROM usuarios u\n" .
                    $saldoJoin .
                    "WHERE u.rol = 'cliente'\n" .
                    "ORDER BY u.id ASC"
                ),
            ]);

        case 'clientes/saldo':
            $usuarioId = (int)($_GET['usuario_id'] ?? 0);
            if ($usuarioId <= 0) {
                responder(['ok' => false, 'error' => 'usuario_id es requerido'], 400);
            }

            $hasClientesSaldo = tablaExiste($db, 'clientes_saldo');
            $saldoRow = $hasClientesSaldo
                ? $db->select(
                    'SELECT saldo FROM clientes_saldo WHERE usuario_id = :usuario_id LIMIT 1',
                    [':usuario_id' => $usuarioId]
                )
                : [];

            $saldo = isset($saldoRow[0]['saldo']) ? (float)$saldoRow[0]['saldo'] : 0.0;

            if ($hasClientesSaldo && empty($saldoRow)) {
                $db->execute(
                    'INSERT IGNORE INTO clientes_saldo (usuario_id, saldo) VALUES (:usuario_id, :saldo)',
                    [':usuario_id' => $usuarioId, ':saldo' => $saldo]
                );
            }

            responder([
                'ok' => true,
                'usuario_id' => $usuarioId,
                'saldo' => $saldo,
            ]);

        case 'clientes/obtener':
            if ($metodo !== 'GET') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            
            $usuarioId = (int)($_GET['usuario_id'] ?? 0);
            if ($usuarioId <= 0) {
                responder(['ok' => false, 'error' => 'usuario_id requerido'], 400);
            }

            $usuarioColumns = array_column($db->select('SHOW COLUMNS FROM usuarios'), 'Field');
            $hasUsuarioColumn = static fn(string $column): bool => in_array($column, $usuarioColumns, true);
            $telefonoExpr = $hasUsuarioColumn('telefono') ? 'telefono' : "'' AS telefono";
            $departamentoExpr = $hasUsuarioColumn('departamento') ? 'departamento' : "'' AS departamento";
            $ciudadExpr = $hasUsuarioColumn('ciudad') ? 'ciudad' : "'' AS ciudad";
            $direccionExpr = $hasUsuarioColumn('direccion') ? 'direccion' : "'' AS direccion";
            
            $usuario = $db->select(
                "SELECT id, nombre, email, {$telefonoExpr}, {$departamentoExpr}, {$ciudadExpr}, {$direccionExpr} FROM usuarios WHERE id = :id LIMIT 1",
                [':id' => $usuarioId]
            );
            
            if (empty($usuario)) {
                responder(['ok' => false, 'error' => 'Usuario no encontrado'], 404);
            }
            
            $saldo = tablaExiste($db, 'clientes_saldo')
                ? $db->select(
                    'SELECT saldo FROM clientes_saldo WHERE usuario_id = :usuario_id LIMIT 1',
                    [':usuario_id' => $usuarioId]
                )
                : [];
            
            $usuarioData = $usuario[0];
            $usuarioData['saldo'] = isset($saldo[0]['saldo']) ? (float)$saldo[0]['saldo'] : 0.0;
            
            responder([
                'ok' => true,
                'data' => $usuarioData,
            ]);

        case 'clientes/actualizar':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $input = leerEntradaJson();
            $usuarioId = (int)($input['usuario_id'] ?? 0);
            $nombre = trim((string)($input['nombre'] ?? ''));
            $email = trim((string)($input['email'] ?? ''));
            $telefono = trim((string)($input['telefono'] ?? ''));
            $departamento = trim((string)($input['departamento'] ?? ''));
            $ciudad = trim((string)($input['ciudad'] ?? ''));
            $direccion = trim((string)($input['direccion'] ?? ''));
            $usuarioColumns = array_column($db->select('SHOW COLUMNS FROM usuarios'), 'Field');
            $hasUsuarioColumn = static fn(string $column): bool => in_array($column, $usuarioColumns, true);
            $camposPerfil = ['telefono', 'departamento', 'ciudad', 'direccion'];
            $camposPerfilSolicitados = array_values(array_intersect($camposPerfil, array_keys($input)));
            $camposPerfilFaltantes = array_values(array_diff($camposPerfilSolicitados, $usuarioColumns));
            if ($camposPerfilFaltantes) {
                responder([
                    'ok' => false,
                    'error' => 'Faltan columnas de perfil en la base de datos (' . implode(', ', $camposPerfilFaltantes) . '). El esquema completo esta en backend/luxor_collection.sql; no lo importes sobre una base existente con datos.',
                ], 500);
            }

            if ($usuarioId <= 0) {
                responder(['ok' => false, 'error' => 'usuario_id es requerido'], 400);
            }

            // Verificar que el usuario existe
            $usuario = $db->select('SELECT id FROM usuarios WHERE id = :id LIMIT 1', [':id' => $usuarioId]);
            if (empty($usuario)) {
                responder(['ok' => false, 'error' => 'Usuario no encontrado'], 404);
            }
            if ($email !== '' && !empty($db->select(
                'SELECT id FROM usuarios WHERE LOWER(email) = :email AND id <> :id LIMIT 1',
                [':email' => strtolower($email), ':id' => $usuarioId]
            ))) {
                responder(['ok' => false, 'error' => 'Este correo ya está registrado en otra cuenta.'], 409);
            }

            // Actualizar datos del usuario
            $updateFields = [];
            $updateParams = [':id' => $usuarioId];

            if (!empty($nombre)) {
                $updateFields[] = 'nombre = :nombre';
                $updateParams[':nombre'] = $nombre;
            }

            if (!empty($email)) {
                $updateFields[] = 'email = :email';
                $updateParams[':email'] = $email;
            }

            if (array_key_exists('telefono', $input) && $hasUsuarioColumn('telefono')) {
                if (!$hasUsuarioColumn('telefono_normalizado')) {
                    responder(['ok' => false, 'error' => 'La base de datos no contiene el esquema requerido. backend/luxor_collection.sql es solo para instalaciones nuevas; no lo importes sobre datos existentes.'], 500);
                }
                $telefonoNormalizado = preg_replace('/\D+/', '', $telefono);
                if (strlen($telefonoNormalizado) === 12 && substr($telefonoNormalizado, 0, 2) === '57') {
                    $telefonoNormalizado = substr($telefonoNormalizado, 2);
                }
                if ($telefonoNormalizado !== '' && (strlen($telefonoNormalizado) < 7 || strlen($telefonoNormalizado) > 15)) {
                    responder(['ok' => false, 'error' => 'Ingresa un teléfono válido de entre 7 y 15 dígitos.'], 400);
                }
                if ($telefonoNormalizado !== '' && !empty($db->select(
                    'SELECT id FROM usuarios WHERE telefono_normalizado = :telefono AND id <> :id LIMIT 1',
                    [':telefono' => $telefonoNormalizado, ':id' => $usuarioId]
                ))) {
                    responder(['ok' => false, 'error' => 'Este teléfono ya está registrado en otra cuenta.'], 409);
                }
                $updateFields[] = 'telefono = :telefono';
                $updateParams[':telefono'] = $telefono === '' ? null : $telefono;
                $updateFields[] = 'telefono_normalizado = :telefono_normalizado';
                $updateParams[':telefono_normalizado'] = $telefonoNormalizado === '' ? null : $telefonoNormalizado;
            }

            if (array_key_exists('departamento', $input) && $hasUsuarioColumn('departamento')) {
                $updateFields[] = 'departamento = :departamento';
                $updateParams[':departamento'] = $departamento;
            }

            if (array_key_exists('ciudad', $input) && $hasUsuarioColumn('ciudad')) {
                $updateFields[] = 'ciudad = :ciudad';
                $updateParams[':ciudad'] = $ciudad;
            }

            if (array_key_exists('direccion', $input) && $hasUsuarioColumn('direccion')) {
                $updateFields[] = 'direccion = :direccion';
                $updateParams[':direccion'] = $direccion;
            }

            if (!empty($updateFields)) {
                $sql = 'UPDATE usuarios SET ' . implode(', ', $updateFields) . ' WHERE id = :id';
                try {
                    $db->execute($sql, $updateParams);
                } catch (\PDOException $error) {
                    if ((string)$error->getCode() === '23000') {
                        responder(['ok' => false, 'error' => 'El correo o el teléfono ya está registrado en otra cuenta.'], 409);
                    }
                    throw $error;
                }
            }

            responder([
                'ok' => true,
                'mensaje' => 'Perfil actualizado correctamente',
            ]);

        case 'clientes/mi-perfil':
            if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $usuarioId = (int)($validacion['usuario']['usuario_id'] ?? 0);
            if ($usuarioId <= 0) {
                responder(['ok' => false, 'error' => 'Usuario no autenticado'], 401);
            }

            $usuarioColumns = array_column($db->select('SHOW COLUMNS FROM usuarios'), 'Field');
            $columnasPerfil = ['telefono', 'departamento', 'ciudad', 'direccion'];
            $columnasFaltantes = array_values(array_diff($columnasPerfil, $usuarioColumns));
            if ($columnasFaltantes) {
                responder([
                    'ok' => false,
                    'error' => 'Faltan columnas de perfil en la base de datos (' . implode(', ', $columnasFaltantes) . '). El esquema completo esta en backend/luxor_collection.sql; no lo importes sobre una base existente con datos.',
                ], 500);
            }

            if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                $perfil = $db->select(
                    'SELECT id, nombre, email, telefono, departamento, ciudad, direccion FROM usuarios WHERE id = :id LIMIT 1',
                    [':id' => $usuarioId]
                );
                if (empty($perfil)) {
                    responder(['ok' => false, 'error' => 'Usuario no encontrado'], 404);
                }
                responder(['ok' => true, 'data' => $perfil[0]]);
            }

            $input = leerEntradaJson();
            $nombre = trim((string)($input['nombre'] ?? ''));
            if ($nombre === '') {
                responder(['ok' => false, 'error' => 'El nombre es requerido'], 400);
            }

            $updateFields = ['nombre = :nombre'];
            $updateParams = [':id' => $usuarioId, ':nombre' => $nombre];
            if (array_key_exists('telefono', $input)) {
                if (!in_array('telefono_normalizado', $usuarioColumns, true)) {
                    responder(['ok' => false, 'error' => 'La base de datos no contiene el esquema requerido. backend/luxor_collection.sql es solo para instalaciones nuevas; no lo importes sobre datos existentes.'], 500);
                }
                $telefono = trim((string)$input['telefono']);
                $telefonoNormalizado = preg_replace('/\D+/', '', $telefono);
                if (strlen($telefonoNormalizado) === 12 && substr($telefonoNormalizado, 0, 2) === '57') {
                    $telefonoNormalizado = substr($telefonoNormalizado, 2);
                }
                if ($telefonoNormalizado !== '' && (strlen($telefonoNormalizado) < 7 || strlen($telefonoNormalizado) > 15)) {
                    responder(['ok' => false, 'error' => 'Ingresa un teléfono válido de entre 7 y 15 dígitos.'], 400);
                }
                if ($telefonoNormalizado !== '' && !empty($db->select(
                    'SELECT id FROM usuarios WHERE telefono_normalizado = :telefono AND id <> :id LIMIT 1',
                    [':telefono' => $telefonoNormalizado, ':id' => $usuarioId]
                ))) {
                    responder(['ok' => false, 'error' => 'Este teléfono ya está registrado en otra cuenta.'], 409);
                }
                $updateFields[] = 'telefono = :telefono';
                $updateParams[':telefono'] = $telefono === '' ? null : $telefono;
                $updateFields[] = 'telefono_normalizado = :telefono_normalizado';
                $updateParams[':telefono_normalizado'] = $telefonoNormalizado === '' ? null : $telefonoNormalizado;
            }
            foreach ($columnasPerfil as $columna) {
                if ($columna === 'telefono' || !array_key_exists($columna, $input)) {
                    continue;
                }
                $updateFields[] = "{$columna} = :{$columna}";
                $updateParams[":{$columna}"] = trim((string)$input[$columna]);
            }

            $sql = 'UPDATE usuarios SET ' . implode(', ', $updateFields) . ' WHERE id = :id';
            try {
                $db->execute($sql, $updateParams);
            } catch (\PDOException $error) {
                if ((string)$error->getCode() === '23000') {
                    responder(['ok' => false, 'error' => 'El teléfono ya está registrado en otra cuenta.'], 409);
                }
                throw $error;
            }

            responder([
                'ok' => true,
                'mensaje' => 'Perfil actualizado correctamente',
            ]);

        case 'clientes/crear':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'MÃ©todo no permitido'], 405);
            }

            $input = leerEntradaJson();
            $nombre = trim((string)($input['nombre'] ?? ''));
            $email = trim((string)($input['email'] ?? ''));
            $password = (string)($input['password'] ?? bin2hex(random_bytes(6)));

            if ($nombre === '' || $email === '') {
                responder(['ok' => false, 'error' => 'nombre y email son requeridos'], 400);
            }

            $existente = $db->select('SELECT id FROM usuarios WHERE email = :email LIMIT 1', [':email' => $email]);
            if (!empty($existente)) {
                responder(['ok' => false, 'error' => 'El email ya estÃ¡ registrado'], 400);
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $db->execute(
                'INSERT INTO usuarios (email, nombre, contrasena, password_hash, rol, activo) VALUES (:email, :nombre, :contrasena, :password_hash, :rol, 1)',
                [
                    ':email' => $email,
                    ':nombre' => $nombre,
                    ':contrasena' => $hash,
                    ':password_hash' => $hash,
                    ':rol' => 'cliente',
                ]
            );

            $usuarioId = (int)$db->lastInsertId();
            if (tablaExiste($db, 'clientes_saldo')) {
                $db->execute(
                    'INSERT IGNORE INTO clientes_saldo (usuario_id, saldo) VALUES (:usuario_id, 0)',
                    [':usuario_id' => $usuarioId]
                );
            }

            responder([
                'ok' => true,
                'id' => $usuarioId,
                'mensaje' => 'Cliente creado correctamente',
            ]);

        case 'dashboard/resumen':
            SimuladorEnvios::actualizar($db);
            $hoy = date('Y-m-d');
            $ordenColumns = array_column($db->select('SHOW COLUMNS FROM ordenes'), 'Field');
            $hasUsuarioOrden = in_array('usuario_id', $ordenColumns, true);
            $hasEstadoPago = in_array('estado_pago', $ordenColumns, true);
            $ventasPagadasFilter = $hasEstadoPago ? "estado_pago = 'pagado'" : "metodo_pago <> 'cod'";
            $ventasEntregadasFilter = $hasEstadoPago ? "o.estado_pago = 'pagado'" : "o.metodo_pago <> 'cod'";
            // Usar creado_en (columna que siempre existe con DEFAULT CURRENT_TIMESTAMP)
            $fechaExprO = 'o.creado_en';
            $estadosActivos = "'pendiente','pendiente_cod','confirmado','pagado','en_preparacion','en_transito'";

            $ventasHoy = $db->select(
                "SELECT COUNT(*) AS pedidos,
                        COALESCE(SUM(CASE WHEN {$ventasPagadasFilter} THEN total ELSE 0 END), 0) AS ventas
                 FROM ordenes WHERE DATE(creado_en) = :hoy",
                [':hoy' => $hoy]
            )[0];
            $entregadosHoy = $db->select(
                "SELECT COUNT(*) AS total, COALESCE(SUM(o.total), 0) AS ventas
                 FROM ordenes o
                 WHERE o.estado = 'entregado'
                   AND {$ventasEntregadasFilter}
                   AND DATE(COALESCE(o.fecha_entrega_confirmada, o.creado_en)) = :hoy",
                [':hoy' => $hoy]
            )[0];
            $pedidosPendientes = $db->select("SELECT COUNT(*) AS total FROM ordenes WHERE estado IN ({$estadosActivos})")[0]['total'] ?? 0;
            $stockCritico = $db->select('SELECT id, sku, nombre, stock FROM productos WHERE activo = 1 AND stock <= 5 ORDER BY stock ASC, nombre ASC');
            $alertas = $db->select('SELECT id, tipo, nivel, titulo, descripcion, datos_extra, creado_en FROM alertas_admin WHERE leida = 0 ORDER BY creado_en DESC LIMIT 10');
            $clientesTotal = $db->select("SELECT COUNT(*) AS total FROM usuarios WHERE rol = 'cliente'")[0]['total'] ?? 0;
            $kycPendientes = $db->select("SELECT COUNT(*) AS total FROM kyc_solicitudes WHERE estado IN ('pendiente','pendiente_documento','documento_subido','en_revision')")[0]['total'] ?? 0;
            $trm = (float)obtenerConfiguracion($db, 'trm', 4000);
            $precioOroGramo = (float)obtenerConfiguracion($db, 'precio_oro_gramo', 250000);
            $ultimasOrdenesSql = "SELECT o.id, o.estado, o.total, {$fechaExprO} AS fecha_creacion";
            $ultimasOrdenesSql .= $hasUsuarioOrden ? ", u.nombre AS cliente, u.email" : ", '' AS cliente, '' AS email";
            $ultimasOrdenesSql .= " FROM ordenes o";
            $ultimasOrdenesSql .= $hasUsuarioOrden ? " LEFT JOIN usuarios u ON u.id = o.usuario_id" : "";
            $ultimasOrdenesSql .= " ORDER BY {$fechaExprO} DESC LIMIT 8";

            $reporte = new Reporte();
            $rentabilidadRaw = $reporte->rentabilidadPorCategoria(true);
            $rentabilidad = [];
            foreach ($rentabilidadRaw as $row) {
                $rentab = (float)($row['ganancia_bruta'] ?? 0);
                $margenDecimal = isset($row['margen_porcentual']) ? ((float)$row['margen_porcentual'] / 100) : 0;
                $rentabilidad[] = [
                    'categoria' => $row['categoria'] ?? 'General',
                    'ventas' => (float)($row['ingresos_totales'] ?? 0),
                    'costo' => (float)($row['costo_ventas'] ?? 0),
                    'rentabilidad' => $rentab,
                    'monto' => '', // populated below for frontend display
                    'margen' => $margenDecimal,
                ];
                $idx = count($rentabilidad) - 1;
                $rentabilidad[$idx]['monto'] = '$ ' . number_format($rentab, 0, ',', '.');
                $rentabilidad[$idx]['ventas'] = '$ ' . number_format((float)($row['ingresos_totales'] ?? 0), 0, ',', '.');
                $rentabilidad[$idx]['margen'] = number_format($margenDecimal * 100, 1) . '%';
            }

            responder([
                'ok' => true,
                'data' => [
                'kpis' => [
                        'ventas_hoy' => (float)$ventasHoy['ventas'],
                        'pedidos_hoy' => (int)$ventasHoy['pedidos'],
                        'entregados_hoy' => (int)$entregadosHoy['total'],
                        'ventas_entregadas_hoy' => (float)$entregadosHoy['ventas'],
                        'pedidos_pendientes' => (int)$pedidosPendientes,
                        'stock_critico' => count($stockCritico),
                        'alertas_pendientes' => count($alertas),
                        'clientes' => (int)$clientesTotal,
                        'kyc_pendientes' => (int)$kycPendientes,
                        'trm' => $trm,
                        'precio_oro_gramo' => $precioOroGramo,
                    ],
                    'stock_critico' => $stockCritico,
                    'alertas' => $alertas,
                    'rentabilidad' => $rentabilidad,
                    'ultimas_ordenes' => $db->select($ultimasOrdenesSql),
                ],
            ]);
            // no break — responder() calls exit

        case 'alertas':
            $alerta = new Alerta();
            responder([
                'ok' => true,
                'data' => $alerta->obtenerAlertas(!isset($_GET['todas']) || $_GET['todas'] !== 'true'),
                'estadisticas' => $alerta->obtenerEstadisticas(),
            ]);

        case 'alertas/marcar-leida':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $input = leerEntradaJson();
            if (empty($input['alerta_id'])) {
                responder(['ok' => false, 'error' => 'alerta_id es requerido'], 400);
            }

            $alerta = new Alerta();
            responder([
                'ok' => $alerta->marcarLeida((int)$input['alerta_id']),
            ]);

        case 'kyc/listar':
            $kycColumns = columnasTabla($db, 'kyc_solicitudes');
            $hasTipoDoc = in_array('tipo_documento', $kycColumns, true);
            $hasNumDoc = in_array('numero_documento', $kycColumns, true);
            $usuarioAuth = $validacion['usuario'] ?? null;
            $esAdminKyc = $usuarioAuth && ($usuarioAuth['rol'] ?? '') === 'admin';
            $filtroUsuario = $esAdminKyc
                ? " WHERE k.estado = 'ocr_coincide'"
                : ' WHERE k.usuario_id = :usuario_id';
            $sql = "SELECT k.id, k.usuario_id, k.orden_id, k.monto_declarado, k.estado,
                           k.documento_ruta" .
                           ($hasTipoDoc ? ", k.tipo_documento" : ", '' AS tipo_documento") .
                           ($hasNumDoc ? ", k.numero_documento" : ", '' AS numero_documento") . ",
                           k.razon_rechazo, k.creado_en,
                           COALESCE(u.nombre, CONCAT('Usuario #', k.usuario_id)) AS usuario_nombre,
                           u.email AS usuario_email
                    FROM kyc_solicitudes k
                    LEFT JOIN usuarios u ON u.id = k.usuario_id
                    {$filtroUsuario}
                    ORDER BY k.creado_en DESC";
            $solicitudes = $db->select(
                $sql,
                $esAdminKyc ? [] : [':usuario_id' => (int)($usuarioAuth['usuario_id'] ?? 0)]
            );
            responder([
                'ok' => true,
                'data' => $solicitudes,
            ]);

        case 'kyc/estado':
            $usuarioId = (int)($_GET['usuario_id'] ?? 0);
            if ($usuarioId <= 0) {
                responder(['ok' => false, 'error' => 'usuario_id es requerido'], 400);
            }
            $usuarioAuth = $validacion['usuario'] ?? null;
            if (($usuarioAuth['rol'] ?? '') !== 'admin' && (int)($usuarioAuth['usuario_id'] ?? 0) !== $usuarioId) {
                responder(['ok' => false, 'error' => 'No autorizado para consultar este estado KYC.'], 403);
            }

            $estado = $db->select(
                "SELECT id, estado, documento_ruta, creado_en, actualizado_en
                 FROM kyc_solicitudes WHERE usuario_id = :usuario_id
                 ORDER BY CASE WHEN estado = 'ocr_coincide' THEN 0 ELSE 1 END,
                          creado_en DESC, id DESC
                 LIMIT 1",
                [':usuario_id' => $usuarioId]
            );

            responder([
                'ok' => true,
                'data' => $estado[0] ?? null,
            ]);

        case 'kyc/upload':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $usuarioAuth = $validacion['usuario'] ?? null;
            $usuarioId = (int)($usuarioAuth['usuario_id'] ?? 0);
            $tipoDocumento = strtoupper(trim((string)($_POST['tipo_documento'] ?? 'CC')));
            $numeroDocumento = trim((string)($_POST['numero_documento'] ?? ''));
            $monto = max(0, (float)($_POST['monto'] ?? 0));

            if ($usuarioId <= 0 || $numeroDocumento === '' || !in_array($tipoDocumento, ['CC', 'CE', 'PA', 'NIT'], true)) {
                responder(['ok' => false, 'error' => 'tipo_documento y numero_documento son requeridos'], 400);
            }

            $ocr = new DocumentoOCRService();
            try {
                $validacionDocumento = $ocr->validarDocumento($_FILES['documento'] ?? [], $numeroDocumento, $tipoDocumento);
            } catch (\InvalidArgumentException $error) {
                responder(['ok' => false, 'error' => $error->getMessage()], 422);
            } catch (DocumentoOCRUnavailableException $error) {
                responder(['ok' => false, 'error' => $error->getMessage()], 503);
            }
            $nombreArchivo = $ocr->guardarDocumento($_FILES['documento'], $usuarioId, $validacionDocumento['extension']);
            try {
                $db->execute(
                    "INSERT INTO kyc_solicitudes
                     (usuario_id, orden_id, monto_declarado, tipo_documento, numero_documento, documento_ruta, documento_hash, estado)
                     VALUES (:usuario_id, NULL, :monto, :tipo, :numero, :ruta, :hash, 'ocr_coincide')",
                    [
                        ':usuario_id' => $usuarioId,
                        ':monto' => $monto,
                        ':tipo' => $tipoDocumento,
                        ':numero' => $numeroDocumento,
                        ':ruta' => $nombreArchivo,
                        ':hash' => $validacionDocumento['hash'],
                    ]
                );
            } catch (\Throwable $error) {
                $rutaGuardada = dirname(__DIR__, 2) . '/storage/app/kyc/' . basename($nombreArchivo);
                if (is_file($rutaGuardada)) {
                    unlink($rutaGuardada);
                }
                throw $error;
            }

            $kycId = (int)$db->lastInsertId();

            // Crear alerta para admin
            $db->execute(
                'INSERT INTO alertas_admin (tipo, nivel, titulo, descripcion, datos_extra) VALUES (:tipo, :nivel, :titulo, :descripcion, :datos_extra)',
                [
                    ':tipo' => 'discrepancia_recaudo',
                    ':nivel' => 'info',
                    ':titulo' => 'Documento validado por OCR',
                    ':descripcion' => "Usuario {$usuarioId} cargó un documento cuyo número coincide con los datos ingresados.",
                    ':datos_extra' => json_encode([
                        'kyc_id' => $kycId,
                        'usuario_id' => $usuarioId,
                        'monto' => $monto,
                        'estado' => 'ocr_coincide',
                    ], JSON_UNESCAPED_UNICODE),
                ]
            );

            responder([
                'ok' => true,
                'kyc_id' => $kycId,
                'archivo' => $nombreArchivo,
                'estado' => 'ocr_coincide',
                'verificacion' => 'ocr_numero_coincide',
            ]);

        case 'kyc/solicitar':
            responder([
                'ok' => false,
                'error' => 'La solicitud manual fue deshabilitada. Carga el documento para verificarlo automáticamente.',
            ], 410);

        case 'kyc/evaluar':
            responder([
                'ok' => false,
                'error' => 'La verificación por umbral de compra fue deshabilitada. Todo cliente debe validar su documento por OCR.',
            ], 410);

        case 'kyc/actualizar-estado':
            responder([
                'ok' => false,
                'error' => 'La aprobación manual de KYC fue deshabilitada. Los documentos se validan automáticamente por OCR.',
            ], 410);

        case 'kyc/documento':
            $solicitudId = (int)($_GET['solicitud_id'] ?? 0);
            if ($solicitudId <= 0) {
                responder(['ok' => false, 'error' => 'solicitud_id es requerido'], 400);
            }
            $usuarioAuth = $validacion['usuario'] ?? null;
            $esAdmin = $usuarioAuth && ($usuarioAuth['rol'] ?? '') === 'admin';
            if (!$esAdmin) {
                $rowOwnership = $db->select(
                    'SELECT id FROM kyc_solicitudes WHERE id = :id AND usuario_id = :uid LIMIT 1',
                    [':id' => $solicitudId, ':uid' => $usuarioAuth['usuario_id'] ?? 0]
                );
                if (empty($rowOwnership)) {
                    responder(['ok' => false, 'error' => 'Documento no encontrado'], 404);
                }
            }
            $row = $db->select('SELECT documento_ruta FROM kyc_solicitudes WHERE id = :id LIMIT 1', [':id' => $solicitudId]);
            if (empty($row) || empty($row[0]['documento_ruta'])) {
                responder(['ok' => false, 'error' => 'Documento no encontrado'], 404);
            }
            $archivo = basename($row[0]['documento_ruta']);
            $directorioKyc = __DIR__ . '/../../storage/app/kyc/';
            $rutaArchivo = $directorioKyc . $archivo;
            if (!file_exists($rutaArchivo)) {
                responder(['ok' => false, 'error' => 'Archivo fisico no encontrado en el servidor'], 404);
            }
            $ext = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
            $mimeTypes = [
                'pdf' => 'application/pdf',
                'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png', 'gif' => 'image/gif',
                'webp' => 'image/webp',
            ];
            $mime = $mimeTypes[$ext] ?? mime_content_type($rutaArchivo) ?: 'application/octet-stream';
            header('Content-Type: ' . $mime);
            header('Content-Disposition: inline; filename="' . $archivo . '"');
            header('Content-Length: ' . filesize($rutaArchivo));
            header('Cache-Control: private, max-age=3600');
            header('X-Content-Type-Options: nosniff');
            readfile($rutaArchivo);
            exit;

        case 'kyc/eliminar':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            $input = leerEntradaJson();
            $solicitudId = (int)($input['solicitud_id'] ?? 0);
            if ($solicitudId <= 0) {
                responder(['ok' => false, 'error' => 'solicitud_id es requerido'], 400);
            }
            $usuarioAuth = $validacion['usuario'] ?? null;
            $esAdmin = $usuarioAuth && ($usuarioAuth['rol'] ?? '') === 'admin';
            if (!$esAdmin) {
                $rowOwnership = $db->select(
                    'SELECT id FROM kyc_solicitudes WHERE id = :id AND usuario_id = :uid LIMIT 1',
                    [':id' => $solicitudId, ':uid' => $usuarioAuth['usuario_id'] ?? 0]
                );
                if (empty($rowOwnership)) {
                    responder(['ok' => false, 'error' => 'Solicitud no encontrada'], 404);
                }
            }
            $row = $db->select('SELECT documento_ruta FROM kyc_solicitudes WHERE id = :id LIMIT 1', [':id' => $solicitudId]);
            if (!empty($row) && !empty($row[0]['documento_ruta'])) {
                $referencias = $db->select(
                    'SELECT id FROM kyc_solicitudes WHERE documento_ruta = :ruta AND id <> :id LIMIT 1',
                    [':ruta' => $row[0]['documento_ruta'], ':id' => $solicitudId]
                );
                $directorioKyc = dirname(__DIR__, 2) . '/storage/app/kyc/';
                $rutaArchivo = $directorioKyc . basename($row[0]['documento_ruta']);
                if (empty($referencias) && is_file($rutaArchivo)) {
                    unlink($rutaArchivo);
                }
            }
            $db->execute(
                "UPDATE kyc_solicitudes SET documento_ruta = NULL, documento_hash = NULL, estado = 'pendiente_documento', intentos_upload = COALESCE(intentos_upload, 0) + 1 WHERE id = :id",
                [':id' => $solicitudId]
            );
            responder(['ok' => true, 'message' => 'Documento eliminado correctamente']);

        case 'kyc/reemplazar':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            $solicitudId = (int)($_POST['solicitud_id'] ?? 0);
            if ($solicitudId <= 0) {
                responder(['ok' => false, 'error' => 'solicitud_id es requerido'], 400);
            }
            $usuarioAuth = $validacion['usuario'] ?? null;
            $esAdmin = $usuarioAuth && ($usuarioAuth['rol'] ?? '') === 'admin';
            if (!$esAdmin) {
                $rowOwnership = $db->select(
                    'SELECT id FROM kyc_solicitudes WHERE id = :id AND usuario_id = :uid LIMIT 1',
                    [':id' => $solicitudId, ':uid' => $usuarioAuth['usuario_id'] ?? 0]
                );
                if (empty($rowOwnership)) {
                    responder(['ok' => false, 'error' => 'Solicitud no encontrada'], 404);
                }
            }
            $row = $db->select(
                'SELECT usuario_id, tipo_documento, numero_documento, documento_ruta FROM kyc_solicitudes WHERE id = :id LIMIT 1',
                [':id' => $solicitudId]
            );
            if (empty($row)) {
                responder(['ok' => false, 'error' => 'Solicitud no encontrada'], 404);
            }
            $archivo = $_FILES['documento'] ?? [];
            $ocr = new DocumentoOCRService();
            try {
                $validacionDocumento = $ocr->validarDocumento(
                    $archivo,
                    (string)$row[0]['numero_documento'],
                    (string)$row[0]['tipo_documento']
                );
            } catch (\InvalidArgumentException $error) {
                responder(['ok' => false, 'error' => $error->getMessage()], 422);
            } catch (DocumentoOCRUnavailableException $error) {
                responder(['ok' => false, 'error' => $error->getMessage()], 503);
            }
            $nombreArchivo = $ocr->guardarDocumento(
                $archivo,
                (int)$row[0]['usuario_id'],
                $validacionDocumento['extension']
            );
            try {
                $db->execute(
                    "UPDATE kyc_solicitudes
                     SET documento_ruta = :ruta, documento_hash = :hash, estado = 'ocr_coincide',
                         intentos_upload = COALESCE(intentos_upload, 0) + 1
                     WHERE id = :id",
                    [
                        ':ruta' => $nombreArchivo,
                        ':hash' => $validacionDocumento['hash'],
                        ':id' => $solicitudId,
                    ]
                );
            } catch (\Throwable $error) {
                $rutaNueva = dirname(__DIR__, 2) . '/storage/app/kyc/' . basename($nombreArchivo);
                if (is_file($rutaNueva)) {
                    unlink($rutaNueva);
                }
                throw $error;
            }
            if (!empty($row[0]['documento_ruta'])) {
                $referencias = $db->select(
                    'SELECT id FROM kyc_solicitudes WHERE documento_ruta = :ruta AND id <> :id LIMIT 1',
                    [':ruta' => $row[0]['documento_ruta'], ':id' => $solicitudId]
                );
                $rutaVieja = dirname(__DIR__, 2) . '/storage/app/kyc/' . basename($row[0]['documento_ruta']);
                if (empty($referencias) && is_file($rutaVieja)) {
                    unlink($rutaVieja);
                }
            }
            responder([
                'ok' => true,
                'message' => 'El número del documento coincide con los datos ingresados.',
                'archivo' => $nombreArchivo,
                'estado' => 'ocr_coincide',
            ]);

        case 'kyc/reutilizar':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            $input = leerEntradaJson();
            $usuarioId = (int)($input['usuario_id'] ?? 0);
            $solicitudExistenteId = (int)($input['solicitud_id'] ?? 0);
            $monto = (float)($input['monto'] ?? 0);
            if ($usuarioId <= 0 || $solicitudExistenteId <= 0 || $monto <= 0) {
                responder(['ok' => false, 'error' => 'Campos requeridos: usuario_id, solicitud_id, monto'], 400);
            }
            $usuarioAuth = $validacion['usuario'] ?? null;
            $esAdmin = $usuarioAuth && ($usuarioAuth['rol'] ?? '') === 'admin';
            if (!$esAdmin && ($usuarioAuth['usuario_id'] ?? 0) !== $usuarioId) {
                responder(['ok' => false, 'error' => 'No autorizado'], 403);
            }
            $ultimaSolicitud = $db->select(
                'SELECT id FROM kyc_solicitudes WHERE usuario_id = :usuario_id ORDER BY creado_en DESC LIMIT 1',
                [':usuario_id' => $usuarioId]
            );
            if (empty($ultimaSolicitud) || (int)$ultimaSolicitud[0]['id'] !== $solicitudExistenteId) {
                responder(['ok' => false, 'error' => 'Solo puedes reutilizar tu documento validado más reciente.'], 400);
            }
            $existente = $db->select(
                "SELECT tipo_documento, numero_documento, documento_ruta, documento_hash, estado
                 FROM kyc_solicitudes
                 WHERE id = :id AND usuario_id = :uid AND documento_ruta IS NOT NULL
                   AND estado = 'ocr_coincide'
                 LIMIT 1",
                [':id' => $solicitudExistenteId, ':uid' => $usuarioId]
            );
            if (empty($existente)) {
                responder(['ok' => false, 'error' => 'Solo puedes reutilizar un documento ya validado por OCR.'], 400);
            }
            $db->execute(
                'INSERT INTO kyc_solicitudes (usuario_id, orden_id, monto_declarado, tipo_documento, numero_documento, documento_ruta, documento_hash, estado) VALUES (:usuario_id, NULL, :monto, :tipo, :numero, :ruta, :hash, :estado)',
                [
                    ':usuario_id' => $usuarioId,
                    ':monto' => $monto,
                    ':tipo' => $existente[0]['tipo_documento'],
                    ':numero' => $existente[0]['numero_documento'],
                    ':ruta' => $existente[0]['documento_ruta'],
                    ':hash' => $existente[0]['documento_hash'],
                    ':estado' => $existente[0]['estado'],
                ]
            );
            $nuevoId = (int)$db->lastInsertId();
            $db->execute(
                'INSERT INTO alertas_admin (tipo, nivel, titulo, descripcion, datos_extra) VALUES (:tipo, :nivel, :titulo, :descripcion, :datos_extra)',
                [
                    ':tipo' => 'discrepancia_recaudo',
                    ':nivel' => 'info',
                    ':titulo' => 'Nueva solicitud KYC con documento reutilizado',
                    ':descripcion' => "Usuario {$usuarioId} reutilizó documento de solicitud #{$solicitudExistenteId}.",
                    ':datos_extra' => json_encode([
                        'kyc_id' => $nuevoId,
                        'usuario_id' => $usuarioId,
                        'solicitud_origen' => $solicitudExistenteId,
                        'monto' => $monto,
                        'estado' => $existente[0]['estado'],
                    ], JSON_UNESCAPED_UNICODE),
                ]
            );
            responder([
                'ok' => true,
                'kyc_id' => $nuevoId,
                'estado' => $existente[0]['estado'],
                'message' => 'Documento reutilizado correctamente',
            ]);

        case 'conciliacion/reporte':
            $conciliacion = new Conciliacion();
            $fecha = $_GET['fecha'] ?? date('Y-m-d');
            $mes = $_GET['mes'] ?? null;

            if ($mes) {
                $inicio = $mes . '-01';
                $fin = date('Y-m-t', strtotime($inicio));
                $resumen = $db->select(
                    'SELECT fecha, total_registros, total_correctos, total_con_discrepancia FROM conciliaciones_diarias WHERE fecha BETWEEN :inicio AND :fin ORDER BY fecha DESC',
                    [':inicio' => $inicio, ':fin' => $fin]
                );

                responder([
                    'ok' => true,
                    'mes' => $mes,
                    'data' => $resumen,
                ]);
            }

            responder([
                'ok' => true,
                'fecha' => $fecha,
                'data' => $conciliacion->conciliarDia($fecha),
            ]);

        case 'conciliacion/importar':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'MÃ©todo no permitido'], 405);
            }

            if (!isset($_FILES['csv']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) {
                responder(['ok' => false, 'error' => 'Archivo CSV requerido'], 400);
            }

            $uploadDir = __DIR__ . '/../../storage/app/temp/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $filename = $uploadDir . uniqid('recaudos_', true) . '.csv';
            if (!move_uploaded_file($_FILES['csv']['tmp_name'], $filename)) {
                responder(['ok' => false, 'error' => 'No se pudo guardar el archivo temporal'], 500);
            }

            try {
                $conciliacion = new Conciliacion();
                $resultado = $conciliacion->importarCSV($filename);
            } finally {
                if (file_exists($filename)) {
                    unlink($filename);
                }
            }

            responder([
                'ok' => true,
                'importados' => $resultado['importados'],
                'errores' => $resultado['errores'],
            ]);

        case 'reportes/rentabilidad':
            $reporte = new Reporte();
            $raw = $reporte->rentabilidadPorCategoria(true);
            $data = [];

            foreach ($raw as $row) {
                $data[] = [
                    'categoria' => $row['categoria'] ?? 'General',
                    'rentabilidad' => (float)($row['ganancia_bruta'] ?? 0),
                    'margen' => isset($row['margen_porcentual']) ? ((float)$row['margen_porcentual'] / 100) : 0,
                ];
            }

            responder([
                'ok' => true,
                'data' => $data,
            ]);

        case 'reportes/exportar':
            $reporte = new Reporte();
            $filename = $reporte->exportarCSV();

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="rentabilidad_productos.csv"');
            header('Cache-Control: no-cache, must-revalidate');
            readfile($filename);
            exit;

        case 'validaciones/cod':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $input = leerEntradaJson();
            if (empty($input['ciudad'])) {
                responder(['ok' => false, 'error' => 'ciudad es requerido'], 400);
            }

            $coordinadora = new CoordinadoraAPI();
            $resultado = $coordinadora->validarCOD((string)$input['ciudad']);
            responder(['ok' => true] + $resultado);

        case 'validaciones/ciudades':
            $coordinadora = new CoordinadoraAPI();
            $ciudades = $coordinadora->obtenerCiudadesDisponibles();
            responder([
                'ok' => true,
                'data' => $ciudades,
            ]);

        case 'carrito/cotizar':
            if ($metodo !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            $input = leerEntradaJson();
            if (!is_array($input['items'] ?? null)) {
                responder(['ok' => false, 'error' => 'items debe ser una lista de productos.'], 400);
            }
            try {
                $cotizacion = (new CheckoutQuoteService($db))->cotizar($input['items']);
            } catch (\InvalidArgumentException $error) {
                responder(['ok' => false, 'error' => $error->getMessage()], 400);
            }
            responder(['ok' => true, 'data' => $cotizacion]);

        case 'conserje/consultar':
            if ($metodo !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            $input = leerEntradaJson();
            $mensaje = trim((string)($input['mensaje'] ?? ''));
            if ($mensaje === '' || strlen($mensaje) > 1000) {
                responder(['ok' => false, 'error' => 'Escribe una pregunta de hasta 1.000 caracteres.'], 400);
            }
            $anterior = is_array($input['solicitud'] ?? null) ? $input['solicitud'] : null;
            try {
                $respuesta = (new ConciergeService($db))->consultar($mensaje, $anterior);
            } catch (\InvalidArgumentException $error) {
                responder(['ok' => false, 'error' => $error->getMessage()], 400);
            }
            responder(['ok' => true, 'data' => $respuesta]);

        case 'pagos/simular':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $notificador = new Notificador();
            $input = leerEntradaJson();
            $usuarioId = (int)($input['usuario_id'] ?? 0);
            $metodo = strtolower((string)($input['metodo'] ?? 'tarjeta'));
            $items = $input['items'] ?? [];

            if ($usuarioId <= 0 || !is_array($items) || count($items) === 0) {
                responder(['ok' => false, 'error' => 'usuario_id e items son requeridos'], 400);
            }
            $usuarioAuth = $validacion['usuario'] ?? null;
            if (($usuarioAuth['rol'] ?? '') !== 'admin' && (int)($usuarioAuth['usuario_id'] ?? 0) !== $usuarioId) {
                responder(['ok' => false, 'error' => 'No autorizado para crear una compra para otro usuario.'], 403);
            }

            if (!in_array($metodo, ['tarjeta', 'pse', 'cod'], true)) {
                responder(['ok' => false, 'error' => 'metodo inválido'], 400);
            }
            $prioridadEnvio = strtolower(trim((string)($input['prioridad_envio'] ?? 'estandar')));
            $diasPorPrioridad = ['estandar' => 7, 'prioritario' => 5, 'express' => 3];
            if (!isset($diasPorPrioridad[$prioridadEnvio])) {
                responder(['ok' => false, 'error' => 'La opción de envío no es válida.'], 400);
            }
            $columnasEnvio = columnasTabla($db, 'ordenes');
            foreach ([
                'prioridad_envio', 'dias_entrega', 'fecha_entrega_estimada', 'estado_pago',
                'repartidor_id', 'telefono_envio', 'departamento_envio', 'ciudad_envio', 'direccion_envio',
            ] as $columnaEnvio) {
                if (!in_array($columnaEnvio, $columnasEnvio, true)) {
                    responder(['ok' => false, 'error' => 'La base de datos no contiene el esquema requerido. backend/luxor_collection.sql es solo para instalaciones nuevas; no lo importes sobre datos existentes.'], 500);
                }
            }
            $checkoutInput = is_array($input['checkout'] ?? null) ? $input['checkout'] : [];
            $telefonoCheckout = trim((string)($checkoutInput['telefono'] ?? ''));
            $departamentoEnvio = trim((string)($checkoutInput['departamento'] ?? ''));
            if (trim((string)($checkoutInput['direccion'] ?? '')) === '' || trim((string)($checkoutInput['ciudad'] ?? '')) === '' || $departamentoEnvio === '') {
                responder(['ok' => false, 'error' => 'El departamento, la ciudad y la dirección de entrega son obligatorios.'], 400);
            }
            $telefonoNormalizado = preg_replace('/\D+/', '', $telefonoCheckout);
            if (strlen($telefonoNormalizado) === 12 && substr($telefonoNormalizado, 0, 2) === '57') {
                $telefonoNormalizado = substr($telefonoNormalizado, 2);
            }
            if (strlen($telefonoNormalizado) < 7 || strlen($telefonoNormalizado) > 15) {
                responder(['ok' => false, 'error' => 'Ingresa un teléfono válido de entre 7 y 15 dígitos.'], 400);
            }
            $usuarioColumnsCheckout = columnasTabla($db, 'usuarios');
            if (!in_array('telefono_normalizado', $usuarioColumnsCheckout, true)) {
                responder(['ok' => false, 'error' => 'La base de datos no contiene el esquema requerido. backend/luxor_collection.sql es solo para instalaciones nuevas; no lo importes sobre datos existentes.'], 500);
            }
            if (!empty($db->select(
                'SELECT id FROM usuarios WHERE telefono_normalizado = :telefono AND id <> :id LIMIT 1',
                [':telefono' => $telefonoNormalizado, ':id' => $usuarioId]
            ))) {
                responder(['ok' => false, 'error' => 'Este teléfono ya está registrado en otra cuenta.'], 409);
            }
            try {
                $db->execute(
                    'UPDATE usuarios SET telefono = :telefono, telefono_normalizado = :telefono_normalizado,
                        departamento = :departamento, ciudad = :ciudad, direccion = :direccion
                     WHERE id = :id',
                    [
                        ':telefono' => $telefonoCheckout,
                        ':telefono_normalizado' => $telefonoNormalizado,
                        ':departamento' => trim((string)($checkoutInput['departamento'] ?? '')),
                        ':ciudad' => trim((string)($checkoutInput['ciudad'] ?? '')),
                        ':direccion' => trim((string)($checkoutInput['direccion'] ?? '')),
                        ':id' => $usuarioId,
                    ]
                );
            } catch (\PDOException $error) {
                if ((string)$error->getCode() === '23000') {
                    responder(['ok' => false, 'error' => 'Este teléfono ya está registrado en otra cuenta.'], 409);
                }
                throw $error;
            }
            $diasEntrega = $diasPorPrioridad[$prioridadEnvio];
            $databaseNow = $db->select('SELECT NOW() AS ahora');
            $fechaEntregaEstimada = (new \DateTimeImmutable((string)$databaseNow[0]['ahora']))
                ->modify('+' . $diasEntrega . ' days')
                ->format('Y-m-d H:i:s');

            try {
                $cotizacion = (new CheckoutQuoteService($db))->cotizar($items);
            } catch (\InvalidArgumentException $error) {
                responder(['ok' => false, 'error' => $error->getMessage()], 400);
            }
            $detalle = $cotizacion['detalle'];
            $subtotalProductos = $cotizacion['subtotal'];
            $seguro = $cotizacion['seguro'];
            $flete = $cotizacion['envio'];
            $cuponInput = $input['cupon_codigo'] ?? '';
            if (!is_string($cuponInput)) {
                responder(['ok' => false, 'error' => 'El código de cupón no es válido.'], 400);
            }
            try {
                $promocion = CheckoutQuoteService::calcularDescuentoMovil(
                    $cuponInput,
                    (float)$subtotalProductos
                );
            } catch (\InvalidArgumentException $error) {
                responder(['ok' => false, 'error' => $error->getMessage()], 400);
            }
            $cuponCodigo = $promocion['codigo'];
            $descuento = $promocion['descuento'];
            $total = max(0.0, (float)$cotizacion['total'] - $descuento);

            $saldoRow = $db->select(
                'SELECT saldo FROM clientes_saldo WHERE usuario_id = :usuario_id LIMIT 1',
                [':usuario_id' => $usuarioId]
            );

            $saldoActual = isset($saldoRow[0]['saldo']) ? (float)$saldoRow[0]['saldo'] : 0.0;

            if (empty($saldoRow)) {
                $db->execute(
                    'INSERT IGNORE INTO clientes_saldo (usuario_id, saldo) VALUES (:usuario_id, :saldo)',
                    [':usuario_id' => $usuarioId, ':saldo' => $saldoActual]
                );
            }

            $estadoPago = $metodo === 'cod' ? 'pendiente_cod' : 'pagado';
            $estadoOrden = 'confirmado';

            // Solo verificar/descontar saldo interno para método 'saldo' (crédito interno)
            // Tarjeta y PSE son métodos externos, no requieren saldo interno
            if ($metodo === 'saldo' && $saldoActual < $total) {
                responder([
                    'ok' => false,
                    'error' => 'Saldo insuficiente',
                    'saldo_actual' => $saldoActual,
                    'total' => $total,
                ], 400);
            }

            if ($metodo === 'saldo') {
                $saldoActual = $saldoActual - $total;
                $db->execute(
                    'UPDATE clientes_saldo SET saldo = :saldo WHERE usuario_id = :usuario_id',
                    [':saldo' => $saldoActual, ':usuario_id' => $usuarioId]
                );
            }

            $db->execute(
                'INSERT INTO pagos_simulados (usuario_id, metodo, total, estado, detalle_json) VALUES (:usuario_id, :metodo, :total, :estado, :detalle)',
                [
                    ':usuario_id' => $usuarioId,
                    ':metodo' => $metodo,
                    ':total' => $total,
                    ':estado' => $estadoPago,
                    ':detalle' => json_encode($detalle, JSON_UNESCAPED_UNICODE),
                ]
            );

            $pagoId = (int)$db->lastInsertId();

            // 🔹 Crear orden real en tabla ordenes (con detección de columnas)
            $numeroOrden = 'ORD-' . date('YmdHis') . '-' . $usuarioId;
            $ordenColumns = array_column($db->select('SHOW COLUMNS FROM ordenes'), 'Field');
            $ordenCol = static fn(string $col): bool => in_array($col, $ordenColumns, true);
            $ordenInsertCols = ['producto_id', 'cantidad', 'precio_unitario', 'subtotal', 'total', 'estado'];
            $ordenInsertVals = [
                ':producto_id' => !empty($detalle) ? $detalle[0]['producto_id'] : 0,
                ':cantidad' => !empty($detalle) ? array_sum(array_column($detalle, 'cantidad')) : 0,
                ':precio_unitario' => !empty($detalle) ? $detalle[0]['precio_unitario'] : 0,
                ':subtotal' => $subtotalProductos,
                ':total' => $total,
                ':estado' => $estadoOrden,
            ];
            if ($ordenCol('usuario_id')) {
                $ordenInsertCols[] = 'usuario_id';
                $ordenInsertVals[':usuario_id'] = $usuarioId;
            }
            if ($ordenCol('metodo_pago')) {
                $ordenInsertCols[] = 'metodo_pago';
                $ordenInsertVals[':metodo_pago'] = $metodo;
            }
            if ($ordenCol('numero_orden')) {
                $ordenInsertCols[] = 'numero_orden';
                $ordenInsertVals[':numero_orden'] = $numeroOrden;
            }
            $ordenInsertCols = array_merge($ordenInsertCols, [
                'prioridad_envio', 'dias_entrega', 'fecha_entrega_estimada', 'estado_pago',
                'telefono_envio', 'departamento_envio', 'ciudad_envio', 'direccion_envio', 'repartidor_id',
            ]);
            $ordenInsertVals[':prioridad_envio'] = $prioridadEnvio;
            $ordenInsertVals[':dias_entrega'] = $diasEntrega;
            $ordenInsertVals[':fecha_entrega_estimada'] = $fechaEntregaEstimada;
            $ordenInsertVals[':estado_pago'] = $estadoPago;
            $ordenInsertVals[':telefono_envio'] = $telefonoCheckout;
            $ordenInsertVals[':departamento_envio'] = $departamentoEnvio;
            $ordenInsertVals[':ciudad_envio'] = trim((string)$checkoutInput['ciudad']);
            $ordenInsertVals[':direccion_envio'] = trim((string)$checkoutInput['direccion']);
            $ordenInsertVals[':repartidor_id'] = null;
            if ($ordenCol('seguro_transporte')) {
                $ordenInsertCols[] = 'seguro_transporte';
                $ordenInsertVals[':seguro_transporte'] = $seguro;
            }
            if ($ordenCol('flete')) {
                $ordenInsertCols[] = 'flete';
                $ordenInsertVals[':flete'] = $flete;
            }
            $db->execute(
                'INSERT INTO ordenes (' . implode(', ', $ordenInsertCols) . ') VALUES (' . implode(', ', array_keys($ordenInsertVals)) . ')',
                $ordenInsertVals
            );
            
            $ordenId = (int)$db->lastInsertId();
            if (columnaExiste($db, 'pagos_simulados', 'orden_id')) {
                $db->execute(
                    'UPDATE pagos_simulados SET orden_id = :orden_id WHERE id = :pago_id',
                    [':orden_id' => $ordenId, ':pago_id' => $pagoId]
                );
            }
            
            // 🔹 Crear registro inicial de rastreo
            $estadoInicial = 'confirmado';
            $db->execute(
                'INSERT INTO rastreo_ordenes (orden_id, estado, descripcion) VALUES (:orden_id, :estado, :descripcion)',
                [
                    ':orden_id' => $ordenId,
                    ':estado' => $estadoInicial,
                    ':descripcion' => $metodo === 'cod'
                        ? 'Pedido confirmado. El pago se realizará al recibirlo.'
                        : 'Pedido confirmado y pago registrado. Inicia el plazo de entrega.',
                ]
            );
            SimuladorEnvios::actualizar($db, $ordenId);
            if (tablaExiste($db, 'correos_envio')) {
                $emailInicial = $db->select('SELECT email, nombre FROM usuarios WHERE id = :id LIMIT 1', [':id' => $usuarioId]);
                if (!empty($emailInicial)) {
                    $db->execute(
                        "INSERT IGNORE INTO correos_envio
                         (orden_id, usuario_id, destinatario, evento, asunto, contenido, estado)
                         VALUES (:orden_id, :usuario_id, :destinatario, 'confirmado', :asunto, :contenido, 'simulado')",
                        [
                            ':orden_id' => $ordenId,
                            ':usuario_id' => $usuarioId,
                            ':destinatario' => $emailInicial[0]['email'],
                            ':asunto' => 'Pedido confirmado #' . $ordenId,
                            ':contenido' => '<p>Hola ' . htmlspecialchars($emailInicial[0]['nombre'], ENT_QUOTES, 'UTF-8') . '.</p><p>Tu pedido fue confirmado. Entrega estimada: ' . $diasEntrega . ' días calendario.</p><p>Notificación simulada localmente; requiere SMTP para envío real.</p>',
                        ]
                    );
                }
            }

            // Notificar al admin
            $db->execute(
                'INSERT INTO alertas_admin (tipo, nivel, titulo, descripcion, datos_extra) VALUES (:tipo, :nivel, :titulo, :descripcion, :datos_extra)',
                [
                    ':tipo' => 'discrepancia_recaudo',
                    ':nivel' => 'info',
                    ':titulo' => 'Nuevo pedido recibido',
                    ':descripcion' => "Pedido {$numeroOrden}: Total {$total} COP, Método {$metodo}, Pago " . ($estadoPago === 'pagado' ? 'registrado' : 'pendiente contraentrega') . '.',
                    ':datos_extra' => json_encode([
                        'pago_id' => $pagoId,
                        'usuario_id' => $usuarioId,
                        'metodo' => $metodo,
                        'total' => $total,
                        'estado' => $estadoPago,
                        'cupon_codigo' => $cuponCodigo,
                        'descuento' => $descuento,
                    ], JSON_UNESCAPED_UNICODE),
                ]
            );

            // Obtener email del usuario
            $usuarioRow = $db->select('SELECT email, nombre FROM usuarios WHERE id = :id LIMIT 1', [':id' => $usuarioId]);
            $estadoCorreoCliente = 'no_disponible';
            if (!empty($usuarioRow)) {
                $emailCliente = $usuarioRow[0]['email'];
                $nombreCliente = trim((string)($input['checkout']['nombre'] ?? $usuarioRow[0]['nombre']));
                $notificacionClienteId = $notificador->notificarPedido(
                    $emailCliente,
                    $nombreCliente,
                    $numeroOrden,
                    $ordenId,
                    $total,
                    $metodo,
                    $estadoPago,
                    $diasEntrega
                );

                $estadoPagoTexto = $estadoPago === 'pagado' ? 'Pagado' : 'Pendiente de pago contraentrega';
                $metodoTexto = htmlspecialchars($metodo === 'cod' ? 'Contraentrega' : strtoupper($metodo), ENT_QUOTES, 'UTF-8');
                $adminLink = htmlspecialchars(frontendUrl() . '/admin/ordenes', ENT_QUOTES, 'UTF-8');
                $notificacionAdminId = $notificador->encolar(
                    $_ENV['ADMIN_EMAIL'] ?? 'admin@example.com',
                    'Nuevo pedido ' . $numeroOrden,
                    '<h2>Nuevo pedido recibido</h2>'
                    . '<p><strong>Pedido:</strong> ' . htmlspecialchars($numeroOrden, ENT_QUOTES, 'UTF-8') . '</p>'
                    . '<p><strong>Cliente:</strong> ' . htmlspecialchars($nombreCliente, ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars($emailCliente, ENT_QUOTES, 'UTF-8') . ')</p>'
                    . '<p><strong>Total:</strong> $' . number_format($total, 0, ',', '.') . ' COP</p>'
                    . '<p><strong>Método de pago:</strong> ' . $metodoTexto . '</p>'
                    . '<p><strong>Estado del pago:</strong> ' . $estadoPagoTexto . '</p>'
                    . '<p><a href="' . $adminLink . '">Abrir el panel de pedidos</a></p>'
                );
                $notificador->procesarCola($notificacionClienteId);
                $notificador->procesarCola($notificacionAdminId);
                $estadoCorreoRow = $db->select(
                    'SELECT estado FROM cola_notificaciones WHERE id = :id LIMIT 1',
                    [':id' => $notificacionClienteId]
                );
                $estadoCorreoCliente = $estadoCorreoRow[0]['estado'] ?? 'pendiente';
            }

            responder([
                'ok' => true,
                'pago_id' => $pagoId,
                'orden_id' => $ordenId,
                'numero_orden' => $numeroOrden,
                'estado' => $estadoOrden,
                'estado_pago' => $estadoPago,
                'correo_cliente_estado' => $estadoCorreoCliente,
                'prioridad_envio' => $prioridadEnvio,
                'dias_entrega' => $diasEntrega,
                'fecha_entrega_estimada' => $fechaEntregaEstimada,
                'subtotal' => $subtotalProductos,
                'seguro' => $seguro,
                'envio' => $flete,
                'cupon_codigo' => $cuponCodigo,
                'descuento' => $descuento,
                'total' => $total,
                'saldo_actual' => $saldoActual,
                'detalle' => $detalle,
            ]);

        case 'precios/historial-proveedores':
            $service = new PrecioMercadoService();
            responder([
                'ok' => true,
                'data' => $service->obtenerHistorialProveedores(),
            ]);

        // ENDPOINTS DE RASTREO
        case 'correos/cliente':
            if ($metodo !== 'GET') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            $usuarioId = (int)($validacion['usuario']['usuario_id'] ?? 0);
            if (($validacion['usuario']['rol'] ?? '') === 'admin' && isset($_GET['usuario_id'])) {
                $usuarioId = (int)$_GET['usuario_id'];
            }
            if ($usuarioId <= 0 || !tablaExiste($db, 'correos_envio')) {
                responder(['ok' => true, 'data' => []]);
            }
            $correos = $db->select(
                'SELECT id, orden_id, destinatario, evento, asunto, contenido, estado, creado_en
                 FROM correos_envio WHERE usuario_id = :usuario_id ORDER BY creado_en DESC LIMIT 100',
                [':usuario_id' => $usuarioId]
            );
            responder(['ok' => true, 'data' => $correos]);

        case 'repartidor/pedidos':
            if ($metodo !== 'GET') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            foreach ([
                'repartidor_id', 'estado_pago', 'fecha_entrega_estimada', 'departamento_envio',
                'ciudad_envio', 'direccion_envio', 'telefono_envio',
            ] as $requiredColumn) {
                if (!columnaExiste($db, 'ordenes', $requiredColumn)) {
                    responder(['ok' => false, 'error' => 'La base de datos no contiene el esquema requerido. backend/luxor_collection.sql es solo para instalaciones nuevas; no lo importes sobre datos existentes.'], 500);
                }
            }
            SimuladorEnvios::actualizar($db);
            $usuario = $validacion['usuario'] ?? [];
            $esAdmin = ($usuario['rol'] ?? '') === 'admin';
            $params = [];
            $where = "o.estado <> 'cancelado'";
            if (!$esAdmin) {
                $where .= ' AND o.repartidor_id = :repartidor_id';
                $params[':repartidor_id'] = (int)($usuario['usuario_id'] ?? 0);
            } elseif (!empty($_GET['repartidor_id'])) {
                $where .= ' AND o.repartidor_id = :repartidor_id';
                $params[':repartidor_id'] = (int)$_GET['repartidor_id'];
            }
            $pedidos = $db->select(
                "SELECT o.id, o.numero_orden, o.estado, o.estado_pago, o.total, o.metodo_pago,
                        o.fecha_creacion, o.fecha_entrega_estimada, o.guia_transporte,
                        o.evidencia_entrega, o.repartidor_id, o.departamento_envio,
                        u.nombre AS cliente,
                        COALESCE(o.telefono_envio, u.telefono) AS telefono,
                        COALESCE(o.ciudad_envio, u.ciudad) AS ciudad,
                        COALESCE(o.direccion_envio, u.direccion) AS direccion,
                        p.nombre AS producto_nombre,
                        o.cantidad
                 FROM ordenes o
                 LEFT JOIN usuarios u ON u.id = o.usuario_id
                 LEFT JOIN productos p ON p.id = o.producto_id
                 WHERE {$where}
                 ORDER BY o.fecha_entrega_estimada ASC, o.id ASC
                 LIMIT 200",
                $params
            );
            responder(['ok' => true, 'data' => $pedidos]);

        case 'repartidor/entregar':
            if ($metodo !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            $ordenId = (int)($_POST['orden_id'] ?? 0);
            $usuario = $validacion['usuario'] ?? [];
            $recibioPago = filter_var($_POST['pago_recibido'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $itemsRevision = json_decode((string)($_POST['items_revision'] ?? ''), true);
            $comentariosRevision = trim((string)($_POST['comentarios_revision'] ?? ''));
            if ($ordenId <= 0) {
                responder(['ok' => false, 'error' => 'Orden requerida.'], 400);
            }
            if (!is_array($itemsRevision)) {
                responder(['ok' => false, 'error' => 'Completa la revisión de calidad antes de confirmar la entrega.'], 400);
            }
            foreach (ChecklistCalidad::ITEMS_REQUERIDOS as $itemRevision) {
                if (!array_key_exists($itemRevision, $itemsRevision) || !is_bool($itemsRevision[$itemRevision])) {
                    responder(['ok' => false, 'error' => 'La revisión debe indicar Sí o No para cada punto de calidad.'], 400);
                }
            }
            if (strlen($comentariosRevision) > 2000) {
                responder(['ok' => false, 'error' => 'Las observaciones de calidad no pueden superar 2000 caracteres.'], 400);
            }
            if (!tablaExiste($db, 'checklist_calidad') || !tablaExiste($db, 'checklist_fotos')) {
                responder(['ok' => false, 'error' => 'La base de datos no tiene las tablas del checklist de calidad. Importa el esquema actualizado.'], 500);
            }
            if (!tablaExiste($db, 'alertas_admin')) {
                responder(['ok' => false, 'error' => 'Falta la tabla de alertas administrativas necesaria para escalar incidencias.'], 500);
            }
            $tipoAlerta = $db->select("SHOW COLUMNS FROM alertas_admin LIKE 'tipo'");
            if (empty($tipoAlerta) || strpos((string)$tipoAlerta[0]['Type'], 'incidencia_calidad') === false) {
                responder(['ok' => false, 'error' => 'La base de datos no contiene el esquema requerido. backend/luxor_collection.sql es solo para instalaciones nuevas; no lo importes sobre datos existentes.'], 500);
            }
            foreach (['repartidor_id', 'estado_pago', 'evidencia_entrega', 'pago_recibido_en', 'pago_recibido_por'] as $requiredColumn) {
                if (!columnaExiste($db, 'ordenes', $requiredColumn)) {
                    responder(['ok' => false, 'error' => 'La base de datos no contiene el esquema requerido. backend/luxor_collection.sql es solo para instalaciones nuevas; no lo importes sobre datos existentes.'], 500);
                }
            }
            $orden = $db->select(
                'SELECT id, usuario_id, metodo_pago, estado, estado_pago, total, repartidor_id
                 FROM ordenes WHERE id = :id LIMIT 1',
                [':id' => $ordenId]
            );
            if (empty($orden)) {
                responder(['ok' => false, 'error' => 'Orden no encontrada.'], 404);
            }
            $orden = $orden[0];
            if (($usuario['rol'] ?? '') !== 'admin' && (int)$orden['repartidor_id'] !== (int)($usuario['usuario_id'] ?? 0)) {
                responder(['ok' => false, 'error' => 'Esta orden no está asignada a tu cuenta.'], 403);
            }
            if ($orden['estado'] !== 'en_transito') {
                responder(['ok' => false, 'error' => 'Solo puedes confirmar pedidos que estén en tránsito.'], 409);
            }
            $esContraentrega = strtolower((string)$orden['metodo_pago']) === 'cod';
            $calidadAprobada = ChecklistCalidad::todosAprobados($itemsRevision);
            if (!$calidadAprobada && $comentariosRevision === '') {
                responder(['ok' => false, 'error' => 'Describe el daño o problema observado para escalarlo al administrador.'], 400);
            }
            if (!isset($_FILES['evidencia']) || $_FILES['evidencia']['error'] !== UPLOAD_ERR_OK) {
                responder(['ok' => false, 'error' => 'Adjunta una foto clara del producto como evidencia de la revisión.'], 400);
            }
            if ((int)$_FILES['evidencia']['size'] > 5 * 1024 * 1024) {
                responder(['ok' => false, 'error' => 'La foto no puede superar 5 MB.'], 400);
            }
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['evidencia']['tmp_name']);
            $extensionPorMime = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($extensionPorMime[$mime])) {
                responder(['ok' => false, 'error' => 'La evidencia debe ser una imagen JPG, PNG o WebP.'], 400);
            }
            $directorio = dirname(__DIR__, 2) . '/storage/app/entregas';
            if (!is_dir($directorio) && !mkdir($directorio, 0700, true) && !is_dir($directorio)) {
                responder(['ok' => false, 'error' => 'No se pudo preparar el almacenamiento seguro de evidencias.'], 500);
            }
            $nombreArchivo = 'entrega_' . $ordenId . '_' . bin2hex(random_bytes(8)) . '.' . $extensionPorMime[$mime];
            $rutaArchivo = $directorio . '/' . $nombreArchivo;
            if (!move_uploaded_file($_FILES['evidencia']['tmp_name'], $rutaArchivo)) {
                responder(['ok' => false, 'error' => 'No se pudo guardar la foto de entrega.'], 500);
            }

            try {
                $db->beginTransaction();
                $checklistId = (new ChecklistCalidad())->crear(
                    $ordenId,
                    (int)($usuario['usuario_id'] ?? 0),
                    $itemsRevision,
                    $comentariosRevision
                );
                $db->execute(
                    'INSERT INTO checklist_fotos (checklist_id, ruta_foto) VALUES (:checklist_id, :ruta)',
                    [
                        ':checklist_id' => $checklistId,
                        ':ruta' => 'entregas/' . $nombreArchivo,
                    ]
                );
                if ($calidadAprobada) {
                    $estadoPago = $esContraentrega
                        ? ($recibioPago ? 'pagado' : 'no_pagado')
                        : (string)$orden['estado_pago'];
                    $fechaPago = $esContraentrega && $recibioPago
                        ? $db->select('SELECT NOW() AS ahora')[0]['ahora']
                        : null;
                    $actualizadas = $db->execute(
                        'UPDATE ordenes
                         SET estado = :estado, estado_pago = :estado_pago, evidencia_entrega = :evidencia,
                             pago_recibido_en = :pago_recibido_en, pago_recibido_por = :pago_recibido_por,
                             fecha_entrega_confirmada = NOW()
                         WHERE id = :id AND estado = :estado_anterior',
                        [
                            ':estado' => 'entregado',
                            ':estado_pago' => $estadoPago,
                            ':evidencia' => $nombreArchivo,
                            ':pago_recibido_en' => $fechaPago,
                            ':pago_recibido_por' => $esContraentrega && $recibioPago ? (int)$usuario['usuario_id'] : null,
                            ':id' => $ordenId,
                            ':estado_anterior' => 'en_transito',
                        ]
                    );
                    $descripcion = $esContraentrega
                        ? ($recibioPago
                            ? 'Inspección de calidad aprobada. Entrega confirmada con evidencia y pago contraentrega registrado.'
                            : 'Inspección de calidad aprobada. Entrega confirmada con evidencia; pago contraentrega pendiente.')
                        : 'Inspección de calidad aprobada. Entrega confirmada con evidencia; el pago en línea se mantuvo registrado.';
                    $estadoFinal = 'entregado';
                } else {
                    $estadoPago = (string)$orden['estado_pago'];
                    $actualizadas = $db->execute(
                        'UPDATE ordenes
                         SET estado = :estado, evidencia_entrega = :evidencia, fecha_entrega_confirmada = NULL
                         WHERE id = :id AND estado = :estado_anterior',
                        [
                            ':estado' => 'incidencia_calidad',
                            ':evidencia' => $nombreArchivo,
                            ':id' => $ordenId,
                            ':estado_anterior' => 'en_transito',
                        ]
                    );
                    $descripcion = 'Inspección no aprobada. Pedido retenido para revisión administrativa: ' . $comentariosRevision;
                    $estadoFinal = 'incidencia_calidad';
                    $db->execute(
                        "INSERT INTO alertas_admin (tipo, nivel, titulo, descripcion, datos_extra)
                         VALUES ('incidencia_calidad', 'critical', :titulo, :descripcion, :datos_extra)",
                        [
                            ':titulo' => 'Pedido retenido por problema de calidad',
                            ':descripcion' => 'El pedido #' . $ordenId . ' no superó la revisión física del repartidor. Revísalo antes de reanudar la entrega.',
                            ':datos_extra' => json_encode([
                                'orden_id' => $ordenId,
                                'checklist_id' => $checklistId,
                                'items' => $itemsRevision,
                                'comentarios' => $comentariosRevision,
                                'repartidor_id' => (int)($usuario['usuario_id'] ?? 0),
                            ], JSON_UNESCAPED_UNICODE),
                        ]
                    );
                }
                if ($actualizadas !== 1) {
                    $db->rollback();
                    if (is_file($rutaArchivo)) {
                        unlink($rutaArchivo);
                    }
                    responder(['ok' => false, 'error' => 'La orden ya fue procesada por otro usuario. Recarga la lista.'], 409);
                }
                if ($calidadAprobada && $esContraentrega && $recibioPago && columnaExiste($db, 'pagos_simulados', 'orden_id')) {
                    $db->execute(
                        "UPDATE pagos_simulados SET estado = 'pagado' WHERE orden_id = :orden_id",
                        [':orden_id' => $ordenId]
                    );
                } elseif ($calidadAprobada && $esContraentrega && !$recibioPago && columnaExiste($db, 'pagos_simulados', 'orden_id')) {
                    $db->execute(
                        "UPDATE pagos_simulados SET estado = 'no_pagado' WHERE orden_id = :orden_id",
                        [':orden_id' => $ordenId]
                    );
                }
                $db->execute(
                    'INSERT INTO rastreo_ordenes (orden_id, estado, descripcion) VALUES (:orden_id, :estado, :descripcion)',
                    [':orden_id' => $ordenId, ':estado' => $estadoFinal, ':descripcion' => $descripcion]
                );
                $emailRow = $calidadAprobada ? $db->select(
                    'SELECT email, nombre FROM usuarios WHERE id = :id LIMIT 1',
                    [':id' => (int)$orden['usuario_id']]
                ) : [];
                if (!empty($emailRow) && tablaExiste($db, 'correos_envio')) {
                    $db->execute(
                        "INSERT IGNORE INTO correos_envio
                         (orden_id, usuario_id, destinatario, evento, asunto, contenido, estado)
                         VALUES (:orden_id, :usuario_id, :destinatario, 'entregado', :asunto, :contenido, 'simulado')",
                        [
                            ':orden_id' => $ordenId,
                            ':usuario_id' => (int)$orden['usuario_id'],
                            ':destinatario' => $emailRow[0]['email'],
                            ':asunto' => 'Entrega del pedido #' . $ordenId,
                            ':contenido' => '<p>Hola ' . htmlspecialchars($emailRow[0]['nombre'], ENT_QUOTES, 'UTF-8') . '.</p><p>' . htmlspecialchars($descripcion, ENT_QUOTES, 'UTF-8') . '</p><p>Aviso de correo simulado localmente; requiere SMTP para envío real.</p>',
                        ]
                    );
                }
                $db->commit();
            } catch (\Throwable $error) {
                if ($db->getConnection()->inTransaction()) {
                    $db->rollback();
                }
                if (is_file($rutaArchivo)) {
                    unlink($rutaArchivo);
                }
                throw $error;
            }
            responder([
                'ok' => true,
                'incidencia_calidad' => !$calidadAprobada,
                'estado' => $estadoFinal,
                'mensaje' => !$calidadAprobada
                    ? 'La revisión detectó un problema. El pedido no se entregó ni se cobró; se notificó al administrador.'
                    : ($esContraentrega
                        ? 'Inspección aprobada, entrega y recaudo registrados.'
                        : 'Inspección aprobada y entrega confirmada; el pago en línea se mantuvo sin cambios.'),
                'estado_pago' => $estadoPago,
            ]);

        case 'repartidor/evidencia':
            if ($metodo !== 'GET') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            $ordenId = (int)($_GET['orden_id'] ?? 0);
            $orden = $db->select(
                'SELECT evidencia_entrega, repartidor_id FROM ordenes WHERE id = :id LIMIT 1',
                [':id' => $ordenId]
            );
            if (empty($orden) || empty($orden[0]['evidencia_entrega'])) {
                responder(['ok' => false, 'error' => 'No hay evidencia registrada.'], 404);
            }
            $usuario = $validacion['usuario'] ?? [];
            if (($usuario['rol'] ?? '') !== 'admin' && (int)$orden[0]['repartidor_id'] !== (int)($usuario['usuario_id'] ?? 0)) {
                responder(['ok' => false, 'error' => 'No autorizado para consultar esta evidencia.'], 403);
            }
            $ruta = dirname(__DIR__, 2) . '/storage/app/entregas/' . basename($orden[0]['evidencia_entrega']);
            if (!is_file($ruta)) {
                responder(['ok' => false, 'error' => 'El archivo de evidencia no está disponible.'], 404);
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($ruta);
            header('Content-Type: ' . $mime);
            header('Content-Length: ' . filesize($ruta));
            header('Cache-Control: private, no-store');
            readfile($ruta);
            exit;

        case 'ordenes/factura':
            if ($metodo !== 'GET') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            $ordenId = (int)($_GET['id'] ?? 0);
            if ($ordenId <= 0) {
                responder(['ok' => false, 'error' => 'Se requiere un número de pedido válido.'], 400);
            }
            $usuario = $validacion['usuario'] ?? [];
            $params = [':id' => $ordenId];
            $seguroFacturaExpr = columnaExiste($db, 'ordenes', 'seguro_transporte')
                ? 'COALESCE(o.seguro_transporte, 0)' : '0';
            $fleteFacturaExpr = columnaExiste($db, 'ordenes', 'flete')
                ? 'COALESCE(o.flete, 0)' : '0';
            $sqlFactura = 'SELECT o.id, o.numero_orden, o.estado, o.estado_pago, o.metodo_pago,
                                  o.total, o.subtotal, ' . $seguroFacturaExpr . ' AS seguro_transporte,
                                  ' . $fleteFacturaExpr . ' AS flete, o.creado_en, o.producto_id, o.cantidad,
                                  o.precio_unitario, u.nombre AS cliente, u.email, p.nombre AS producto_nombre
                           FROM ordenes o
                           LEFT JOIN usuarios u ON u.id = o.usuario_id
                           LEFT JOIN productos p ON p.id = o.producto_id
                           WHERE o.id = :id';
            if (($usuario['rol'] ?? '') !== 'admin') {
                $sqlFactura .= ' AND o.usuario_id = :usuario_id';
                $params[':usuario_id'] = (int)($usuario['usuario_id'] ?? 0);
            }
            $sqlFactura .= ' LIMIT 1';
            $facturas = $db->select($sqlFactura, $params);
            if (empty($facturas)) {
                responder(['ok' => false, 'error' => 'No se encontró el pedido o no tienes permiso para consultarlo.'], 404);
            }
            $factura = $facturas[0];
            $itemsFactura = [];
            if (columnaExiste($db, 'pagos_simulados', 'orden_id')) {
                $pagoFactura = $db->select(
                    'SELECT detalle_json FROM pagos_simulados WHERE orden_id = :orden_id ORDER BY id DESC LIMIT 1',
                    [':orden_id' => $ordenId]
                );
                if (!empty($pagoFactura)) {
                    $detalleFactura = json_decode((string)$pagoFactura[0]['detalle_json'], true);
                    if (is_array($detalleFactura)) {
                        $itemsFactura = $detalleFactura;
                    }
                }
            }
            if (empty($itemsFactura)) {
                $itemsFactura[] = [
                    'nombre' => $factura['producto_nombre'] ?? 'Producto',
                    'cantidad' => (int)$factura['cantidad'],
                    'precio_unitario' => (float)$factura['precio_unitario'],
                ];
            }
            $textoPdf = static function (string $texto): string {
                $convertido = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $texto);
                return $convertido === false ? $texto : $convertido;
            };
            $numeroFactura = (string)($factura['numero_orden'] ?: 'ORD-' . $ordenId);
            $metodoFactura = strtolower((string)$factura['metodo_pago']) === 'cod'
                ? 'Contraentrega'
                : strtoupper((string)$factura['metodo_pago']);
            $pdf = new \FPDF();
            $pdf->AddPage();
            $pdf->SetMargins(18, 18, 18);
            $pdf->SetFont('Arial', 'B', 18);
            $pdf->SetTextColor(142, 108, 38);
            $pdf->Cell(0, 12, $textoPdf('LUXOR COLLECTION'), 0, 1, 'C');
            $pdf->SetTextColor(35, 35, 35);
            $pdf->SetFont('Arial', 'B', 14);
            $pdf->Cell(0, 9, $textoPdf('COMPROBANTE DE PEDIDO'), 0, 1, 'C');
            $pdf->Ln(7);
            $pdf->SetFont('Arial', '', 10);
            $pdf->Cell(95, 7, $textoPdf('Pedido: ' . $numeroFactura), 0, 0);
            $pdf->Cell(0, 7, $textoPdf('Fecha: ' . date('d/m/Y', strtotime((string)$factura['creado_en']))), 0, 1);
            $pdf->Cell(95, 7, $textoPdf('Cliente: ' . (string)($factura['cliente'] ?? '')), 0, 0);
            $pdf->Cell(0, 7, $textoPdf('Correo: ' . (string)($factura['email'] ?? '')), 0, 1);
            $pdf->Cell(95, 7, $textoPdf('Estado: ' . strtoupper((string)$factura['estado'])), 0, 0);
            $pdf->Cell(0, 7, $textoPdf('Pago: ' . ((string)$factura['estado_pago'] === 'pagado' ? 'Pagado' : 'Pendiente contraentrega')), 0, 1);
            $pdf->Cell(0, 7, $textoPdf('Método de pago: ' . $metodoFactura), 0, 1);
            $pdf->Ln(5);
            $pdf->SetFillColor(36, 70, 67);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(90, 8, $textoPdf('Producto'), 1, 0, 'L', true);
            $pdf->Cell(20, 8, $textoPdf('Cantidad'), 1, 0, 'C', true);
            $pdf->Cell(32, 8, $textoPdf('Precio'), 1, 0, 'R', true);
            $pdf->Cell(32, 8, $textoPdf('Subtotal'), 1, 1, 'R', true);
            $pdf->SetTextColor(35, 35, 35);
            $pdf->SetFont('Arial', '', 9);
            foreach ($itemsFactura as $itemFactura) {
                $cantidadFactura = max(1, (int)($itemFactura['cantidad'] ?? 1));
                $precioFactura = (float)($itemFactura['precio_unitario'] ?? $itemFactura['precio'] ?? 0);
                $nombreProducto = (string)($itemFactura['nombre'] ?? 'Producto');
                $pdf->Cell(90, 8, substr($textoPdf($nombreProducto), 0, 48), 1);
                $pdf->Cell(20, 8, (string)$cantidadFactura, 1, 0, 'C');
                $pdf->Cell(32, 8, $textoPdf('$' . number_format($precioFactura, 0, ',', '.')), 1, 0, 'R');
                $pdf->Cell(32, 8, $textoPdf('$' . number_format($precioFactura * $cantidadFactura, 0, ',', '.')), 1, 1, 'R');
            }
            $pdf->Ln(5);
            $subtotalFactura = (float)($factura['subtotal'] ?? 0);
            $seguroFactura = (float)($factura['seguro_transporte'] ?? 0);
            $envioFactura = (float)($factura['flete'] ?? 0);
            $totalFactura = (float)$factura['total'];
            $descuentoFactura = max(0, $subtotalFactura + $seguroFactura + $envioFactura - $totalFactura);
            $pdf->SetFont('Arial', '', 10);
            $pdf->Cell(142, 7, $textoPdf('Subtotal'), 0, 0, 'R');
            $pdf->Cell(32, 7, $textoPdf('$' . number_format($subtotalFactura, 0, ',', '.')), 0, 1, 'R');
            if ($descuentoFactura > 0) {
                $pdf->Cell(142, 7, $textoPdf('Descuento'), 0, 0, 'R');
                $pdf->Cell(32, 7, $textoPdf('-$' . number_format($descuentoFactura, 0, ',', '.')), 0, 1, 'R');
            }
            if ($seguroFactura > 0) {
                $pdf->Cell(142, 7, $textoPdf('Seguro'), 0, 0, 'R');
                $pdf->Cell(32, 7, $textoPdf('$' . number_format($seguroFactura, 0, ',', '.')), 0, 1, 'R');
            }
            if ($envioFactura > 0) {
                $pdf->Cell(142, 7, $textoPdf('Envío'), 0, 0, 'R');
                $pdf->Cell(32, 7, $textoPdf('$' . number_format($envioFactura, 0, ',', '.')), 0, 1, 'R');
            }
            $pdf->SetFont('Arial', 'B', 12);
            $pdf->Cell(142, 9, $textoPdf('TOTAL'), 0, 0, 'R');
            $pdf->Cell(32, 9, $textoPdf('$' . number_format($totalFactura, 0, ',', '.')), 0, 1, 'R');
            $pdf->Ln(10);
            $pdf->SetFont('Arial', '', 9);
            $pdf->MultiCell(0, 6, $textoPdf('Este documento es un comprobante de pedido de Luxor Collection. Gracias por tu compra.'));
            $pdfBytes = $pdf->Output('S');
            $nombreArchivo = preg_replace('/[^A-Za-z0-9_-]/', '-', $numeroFactura) . '.pdf';
            header_remove('Content-Type');
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
            header('Content-Length: ' . strlen($pdfBytes));
            echo $pdfBytes;
            exit;

        case 'ordenes':
            if ($metodo !== 'GET') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            SimuladorEnvios::actualizar($db);
            $usuarioId = (int)($_GET['usuario_id'] ?? 0);
            $usuarioAutenticado = $validacion['usuario'] ?? [];
            if (($usuarioAutenticado['rol'] ?? '') !== 'admin') {
                $usuarioId = (int)($usuarioAutenticado['usuario_id'] ?? 0);
            }
            $ordenId = (int)($_GET['id'] ?? 0);
            $estadoFiltro = trim((string)($_GET['estado'] ?? ''));
            $ordenColumns = array_column($db->select('SHOW COLUMNS FROM ordenes'), 'Field');
            $hasOrdenColumn = static fn(string $column): bool => in_array($column, $ordenColumns, true);
            $numeroOrdenExpr = $hasOrdenColumn('numero_orden') ? "COALESCE(o.numero_orden, CONCAT('ORD-', o.id))" : "CONCAT('ORD-', o.id)";
            $metodoPagoExpr = $hasOrdenColumn('metodo_pago') ? "COALESCE(o.metodo_pago, '')" : "''";
            $estadoPagoExpr = $hasOrdenColumn('estado_pago') ? "COALESCE(o.estado_pago, '')" : "''";
            $prioridadExpr = $hasOrdenColumn('prioridad_envio') ? "COALESCE(o.prioridad_envio, 'estandar')" : "'estandar'";
            $diasExpr = $hasOrdenColumn('dias_entrega') ? 'o.dias_entrega' : '7';
            $entregaEstimadaExpr = $hasOrdenColumn('fecha_entrega_estimada') ? 'o.fecha_entrega_estimada' : 'NULL';
            $repartidorExpr = $hasOrdenColumn('repartidor_id') ? 'o.repartidor_id' : 'NULL';
            $evidenciaExpr = $hasOrdenColumn('evidencia_entrega') ? 'o.evidencia_entrega' : 'NULL';
            $fechaEntregaConfirmadaExpr = $hasOrdenColumn('fecha_entrega_confirmada') ? 'o.fecha_entrega_confirmada' : 'NULL';
            $pagoRecibidoEnExpr = $hasOrdenColumn('pago_recibido_en') ? 'o.pago_recibido_en' : 'NULL';
            $pagoRecibidoPorExpr = $hasOrdenColumn('pago_recibido_por') ? 'o.pago_recibido_por' : 'NULL';
            $subtotalExpr = $hasOrdenColumn('subtotal') ? 'COALESCE(o.subtotal, 0)' : 'o.total';
            $seguroExpr = $hasOrdenColumn('seguro_transporte') ? 'COALESCE(o.seguro_transporte, 0)' : '0';
            $fleteExpr = $hasOrdenColumn('flete') ? 'COALESCE(o.flete, 0)' : '0';
            $guiaExpr = $hasOrdenColumn('guia_transporte') ? "COALESCE(o.guia_transporte, CONCAT('GUA-', o.id))" : "CONCAT('GUA-', o.id)";
            $fechaExpr = $hasOrdenColumn('fecha_creacion') ? 'COALESCE(o.fecha_creacion, o.creado_en)' : 'o.creado_en';
            $usuarioSelect = $hasOrdenColumn('usuario_id')
                ? 'u.nombre AS cliente, u.email'
                : "'' AS cliente, '' AS email";
            $usuarioJoin = $hasOrdenColumn('usuario_id') ? 'LEFT JOIN usuarios u ON u.id = o.usuario_id' : '';
            $calidadSelect = 'NULL AS calidad_items, NULL AS calidad_comentarios, NULL AS calidad_aprobado, NULL AS calidad_fecha';
            $calidadJoin = '';
            if (($usuarioAutenticado['rol'] ?? '') === 'admin' && tablaExiste($db, 'checklist_calidad')) {
                $calidadSelect = 'cc_admin.items_verificacion AS calidad_items,
                                  cc_admin.comentarios AS calidad_comentarios,
                                  cc_admin.aprobado AS calidad_aprobado,
                                  cc_admin.creado_en AS calidad_fecha';
                $calidadJoin = 'LEFT JOIN checklist_calidad cc_admin
                                ON cc_admin.id = (
                                    SELECT MAX(cc_latest.id) FROM checklist_calidad cc_latest
                                    WHERE cc_latest.orden_id = o.id
                                )';
            }
            if ($hasOrdenColumn('departamento_envio') && $hasOrdenColumn('ciudad_envio')) {
                $envioSelect = $hasOrdenColumn('usuario_id')
                    ? 'o.departamento_envio, COALESCE(o.telefono_envio, u.telefono) AS telefono,
                       COALESCE(o.ciudad_envio, u.ciudad) AS ciudad,
                       COALESCE(o.direccion_envio, u.direccion) AS direccion'
                    : "o.departamento_envio, o.telefono_envio AS telefono, o.ciudad_envio AS ciudad, o.direccion_envio AS direccion";
            } elseif ($hasOrdenColumn('usuario_id')) {
                $envioSelect = "'' AS departamento_envio, u.telefono, u.ciudad, u.direccion";
            } else {
                $envioSelect = "'' AS departamento_envio, '' AS telefono, '' AS ciudad, '' AS direccion";
            }

            if ($ordenId > 0) {
                $sql = "SELECT o.id,
                               {$numeroOrdenExpr} AS numero_orden,
                               o.estado,
                               {$estadoPagoExpr} AS estado_pago,
                               {$prioridadExpr} AS prioridad_envio,
                               {$diasExpr} AS dias_entrega,
                               {$entregaEstimadaExpr} AS fecha_entrega_estimada,
                               {$repartidorExpr} AS repartidor_id,
                               {$evidenciaExpr} AS evidencia_entrega,
                               o.total,
                               {$subtotalExpr} AS subtotal,
                               {$seguroExpr} AS seguro_transporte,
                               {$fleteExpr} AS flete,
                               {$fechaEntregaConfirmadaExpr} AS fecha_entrega_confirmada,
                               {$pagoRecibidoEnExpr} AS pago_recibido_en,
                               {$pagoRecibidoPorExpr} AS pago_recibido_por,
                               {$metodoPagoExpr} AS metodo_pago,
                               {$guiaExpr} AS guia_transporte,
                               {$fechaExpr} AS fecha_creacion,
                               o.creado_en,
                               o.producto_id,
                               o.cantidad,
                               o.precio_unitario,
                               p.nombre AS producto_nombre,
                               {$usuarioSelect},
                               {$envioSelect},
                               {$calidadSelect}
                        FROM ordenes o
                        LEFT JOIN productos p ON p.id = o.producto_id
                        {$usuarioJoin}
                        {$calidadJoin}
                        WHERE o.id = :id";
                $params = [':id' => $ordenId];
                if ($usuarioId > 0 && $hasOrdenColumn('usuario_id')) {
                    $sql .= ' AND o.usuario_id = :usuario_id';
                    $params[':usuario_id'] = $usuarioId;
                }
                $sql .= ' LIMIT 1';
                $ordenes = $db->select($sql, $params);
            } else {
                $params = [];
                $where = [];

                if ($usuarioId > 0 && $hasOrdenColumn('usuario_id')) {
                    $where[] = 'o.usuario_id = :usuario_id';
                    $params[':usuario_id'] = $usuarioId;
                }

                if ($estadoFiltro !== '' && $estadoFiltro !== 'todos' && $estadoFiltro !== 'undefined') {
                    $where[] = 'o.estado = :estado';
                    $params[':estado'] = $estadoFiltro;
                }

                $sql = "SELECT o.id,
                               {$numeroOrdenExpr} AS numero_orden,
                               o.estado,
                               {$estadoPagoExpr} AS estado_pago,
                               {$prioridadExpr} AS prioridad_envio,
                               {$diasExpr} AS dias_entrega,
                               {$entregaEstimadaExpr} AS fecha_entrega_estimada,
                               {$repartidorExpr} AS repartidor_id,
                               {$evidenciaExpr} AS evidencia_entrega,
                               o.total,
                               {$subtotalExpr} AS subtotal,
                               {$seguroExpr} AS seguro_transporte,
                               {$fleteExpr} AS flete,
                               {$fechaEntregaConfirmadaExpr} AS fecha_entrega_confirmada,
                               {$pagoRecibidoEnExpr} AS pago_recibido_en,
                               {$pagoRecibidoPorExpr} AS pago_recibido_por,
                               {$metodoPagoExpr} AS metodo_pago,
                               {$guiaExpr} AS guia_transporte,
                               {$fechaExpr} AS fecha_creacion,
                               o.creado_en,
                               o.producto_id,
                               o.cantidad,
                               o.precio_unitario,
                               p.nombre AS producto_nombre,
                               {$usuarioSelect},
                               {$envioSelect},
                               {$calidadSelect}
                        FROM ordenes o
                        LEFT JOIN productos p ON p.id = o.producto_id
                        {$usuarioJoin}
                        {$calidadJoin}";

                if (!empty($where)) {
                    $sql .= ' WHERE ' . implode(' AND ', $where);
                }

                $sql .= " ORDER BY {$fechaExpr} DESC LIMIT 100";
                $ordenes = $db->select($sql, $params);
            }

            $itemsPorOrden = [];
            if (!empty($ordenes) && tablaExiste($db, 'pagos_simulados')
                && columnaExiste($db, 'pagos_simulados', 'orden_id')
                && columnaExiste($db, 'pagos_simulados', 'detalle_json')) {
                $idsOrdenes = array_values(array_filter(array_map(
                    static fn(array $orden): int => (int)($orden['id'] ?? 0),
                    $ordenes
                )));
                if (!empty($idsOrdenes)) {
                    $marcadores = [];
                    $paramsItems = [];
                    foreach ($idsOrdenes as $indice => $idItem) {
                        $marcador = ':orden_' . $indice;
                        $marcadores[] = $marcador;
                        $paramsItems[$marcador] = $idItem;
                    }
                    $pagosOrdenes = $db->select(
                        'SELECT pago.orden_id, pago.detalle_json
                         FROM pagos_simulados pago
                         INNER JOIN (
                             SELECT orden_id, MAX(id) AS ultimo_id
                             FROM pagos_simulados
                             WHERE orden_id IN (' . implode(', ', $marcadores) . ')
                             GROUP BY orden_id
                         ) ultimo ON ultimo.ultimo_id = pago.id',
                        $paramsItems
                    );
                    foreach ($pagosOrdenes as $pagoOrden) {
                        $detalleOrden = json_decode((string)($pagoOrden['detalle_json'] ?? ''), true);
                        if (is_array($detalleOrden)) {
                            $itemsPorOrden[(int)$pagoOrden['orden_id']] = $detalleOrden;
                        }
                    }
                }
            }
            foreach ($ordenes as &$ordenCompleta) {
                $idCompleto = (int)($ordenCompleta['id'] ?? 0);
                $itemsCompleta = $itemsPorOrden[$idCompleto] ?? [];
                if (empty($itemsCompleta)) {
                    $cantidadCompleta = max(0, (int)($ordenCompleta['cantidad'] ?? 0));
                    $precioCompleto = (float)($ordenCompleta['precio_unitario'] ?? 0);
                    $itemsCompleta[] = [
                        'producto_id' => (int)($ordenCompleta['producto_id'] ?? 0),
                        'nombre' => (string)($ordenCompleta['producto_nombre'] ?? 'Producto'),
                        'cantidad' => $cantidadCompleta,
                        'precio_unitario' => $precioCompleto,
                        'subtotal' => $precioCompleto * $cantidadCompleta,
                    ];
                }
                $ordenCompleta['items'] = array_values(array_filter($itemsCompleta, 'is_array'));
                $ordenCompleta['descuento'] = max(
                    0,
                    (float)($ordenCompleta['subtotal'] ?? 0)
                    + (float)($ordenCompleta['seguro_transporte'] ?? 0)
                    + (float)($ordenCompleta['flete'] ?? 0)
                    - (float)($ordenCompleta['total'] ?? 0)
                );
            }
            unset($ordenCompleta);

            responder([
                'ok' => true,
                'data' => $ordenes,
            ]);

        case 'rastreo/orden':
            if ($metodo !== 'GET') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            
            $ordenId = (int)($_GET['orden_id'] ?? 0);
            if ($ordenId <= 0) {
                responder(['ok' => false, 'error' => 'orden_id requerido'], 400);
            }
            $usuarioRastreo = $validacion['usuario'] ?? [];
            if (($usuarioRastreo['rol'] ?? '') !== 'admin') {
                $usuarioIdRastreo = (int)($usuarioRastreo['usuario_id'] ?? $usuarioRastreo['id'] ?? 0);
                $ordenPropia = $db->select(
                    'SELECT id FROM ordenes WHERE id = :id AND usuario_id = :usuario_id LIMIT 1',
                    [':id' => $ordenId, ':usuario_id' => $usuarioIdRastreo]
                );
                if (empty($ordenPropia)) {
                    responder(['ok' => false, 'error' => 'No se encontró el pedido o no tienes permiso para consultar su seguimiento.'], 404);
                }
            }
            SimuladorEnvios::actualizar($db, $ordenId);
            
            $rastreo = $db->select(
                'SELECT id, orden_id, estado, descripcion, fecha FROM rastreo_ordenes WHERE orden_id = :orden_id ORDER BY fecha ASC',
                [':orden_id' => $ordenId]
            );
            
            responder([
                'ok' => true,
                'data' => $rastreo,
            ]);

        case 'rastreo/actualizar':
            if ($metodo !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $notificador = new Notificador();
            $input = leerEntradaJson();
            $ordenId = (int)($input['orden_id'] ?? 0);
            $estado = trim((string)($input['estado'] ?? ''));
            $descripcion = trim((string)($input['descripcion'] ?? ''));
            $numeroGuia = trim((string)($input['guia_transporte'] ?? ''));
            
            $descripcionesEstado = [
                'pendiente_cod' => 'Pedido registrado, pendiente de pago contraentrega.',
                'confirmado' => 'Tu pedido ha sido confirmado y está siendo preparado.',
                'en_preparacion' => 'Tu pedido está siendo preparado para envío.',
                'en_transito' => 'Tu pedido ha sido entregado a la transportadora.',
                'incidencia_calidad' => 'El pedido está retenido para revisión por una incidencia de calidad.',
                'entregado' => 'Tu pedido ha sido entregado exitosamente. ¡Gracias por tu compra!',
            ];
            
            if ($ordenId <= 0 || empty($estado)) {
                responder(['ok' => false, 'error' => 'orden_id y estado requeridos'], 400);
            }
            if (!in_array($estado, ['confirmado', 'en_preparacion', 'en_transito', 'entregado'], true)) {
                responder(['ok' => false, 'error' => 'Estado de pedido no válido.'], 400);
            }
            
            // Verificar que la orden existe
            $ordenColumns = array_column($db->select('SHOW COLUMNS FROM ordenes'), 'Field');
            $hasOrdenColumn = static fn(string $column): bool => in_array($column, $ordenColumns, true);
            $numeroOrdenExpr = $hasOrdenColumn('numero_orden') ? "COALESCE(numero_orden, CONCAT('ORD-', id)) AS numero_orden" : "CONCAT('ORD-', id) AS numero_orden";
            $usuarioIdExpr = $hasOrdenColumn('usuario_id') ? 'usuario_id' : 'NULL AS usuario_id';
            $guiaExpr = $hasOrdenColumn('guia_transporte') ? 'guia_transporte' : "'' AS guia_transporte";
            $metodoOrdenExpr = $hasOrdenColumn('metodo_pago') ? 'metodo_pago' : "'' AS metodo_pago";
            $ordenEstadoExpr = $hasOrdenColumn('estado') ? 'estado' : "'' AS estado";
            $orden = $db->select("SELECT id, {$numeroOrdenExpr}, {$usuarioIdExpr}, {$guiaExpr}, {$metodoOrdenExpr}, {$ordenEstadoExpr}, total FROM ordenes WHERE id = :id LIMIT 1", [':id' => $ordenId]);
            if (empty($orden)) {
                responder(['ok' => false, 'error' => 'Orden no encontrada'], 404);
            }
            if (strtolower((string)$orden[0]['metodo_pago']) === 'cod' && strtolower($estado) === 'entregado') {
                responder(['ok' => false, 'error' => 'Los pedidos contraentrega solo se entregan desde el panel del repartidor con evidencia y confirmación de pago.'], 409);
            }
            if ($orden[0]['estado'] === 'incidencia_calidad' && $estado !== 'en_transito') {
                responder(['ok' => false, 'error' => 'Una incidencia de calidad solo puede liberarse de nuevo a tránsito después de la revisión administrativa.'], 409);
            }
            if ($orden[0]['estado'] === 'incidencia_calidad' && $descripcion === '') {
                responder(['ok' => false, 'error' => 'Describe la revisión o corrección realizada antes de reanudar el envío.'], 400);
            }

            $db->beginTransaction();
            try {
                $actualizadas = $db->execute(
                    'UPDATE ordenes SET estado = :estado WHERE id = :id AND estado = :estado_anterior',
                    [':estado' => $estado, ':id' => $ordenId, ':estado_anterior' => $orden[0]['estado']]
                );
                if ($actualizadas !== 1) {
                    $db->rollback();
                    responder(['ok' => false, 'error' => 'El estado del pedido cambió durante la operación. Recarga e inténtalo de nuevo.'], 409);
                }

                if ($numeroGuia !== '' && $hasOrdenColumn('guia_transporte')) {
                    $db->execute(
                        'UPDATE ordenes SET guia_transporte = :guia WHERE id = :id',
                        [':guia' => $numeroGuia, ':id' => $ordenId]
                    );
                }

                $db->execute(
                    'INSERT INTO rastreo_ordenes (orden_id, estado, descripcion) VALUES (:orden_id, :estado, :descripcion)',
                    [
                        ':orden_id' => $ordenId,
                        ':estado' => $estado,
                        ':descripcion' => $descripcion ?: ($descripcionesEstado[strtolower($estado)] ?? 'Cambio de estado: ' . $estado),
                    ]
                );
                $db->commit();
            } catch (\Throwable $error) {
                if ($db->getConnection()->inTransaction()) {
                    $db->rollback();
                }
                throw $error;
            }
            
            // Notificar al cliente según el estado
            if (!empty($orden[0]['usuario_id'])) {
                $usuarioRow = $db->select('SELECT email, nombre FROM usuarios WHERE id = :id LIMIT 1', [':id' => $orden[0]['usuario_id']]);
                if (!empty($usuarioRow)) {
                    try {
                        $emailService = new \LuxorCollection\Services\EmailService();
                        $guiaActual = $numeroGuia ?: ($orden[0]['guia_transporte'] ?? 'GUA-' . $ordenId);
                        
                        if (strtolower($estado) === 'en_transito') {
                            $emailService->enviarRastreoEnvio(
                                $usuarioRow[0]['email'],
                                $usuarioRow[0]['nombre'],
                                $orden[0]['numero_orden'],
                                $guiaActual,
                                'Coordinadora'
                            );
                        } elseif (strtolower($estado) === 'entregado') {
                            $emailService->enviarConfirmacionEntrega(
                                $usuarioRow[0]['email'],
                                $usuarioRow[0]['nombre'],
                                $orden[0]['numero_orden']
                            );
                        } elseif (in_array(strtolower($estado), ['confirmado', 'en_preparacion'])) {
                            $notificador->encolar(
                                $usuarioRow[0]['email'],
                                "Actualización de Pedido #{$orden[0]['numero_orden']}",
                                "<h2>Actualización de tu Pedido</h2>
                                <p>Hola {$usuarioRow[0]['nombre']},</p>
                                <p>{$descripcionesEstado[strtolower($estado)]}</p>
                                <p><strong>Pedido:</strong> #{$orden[0]['numero_orden']}</p>
                                <p>Gracias por confiar en Luxor Collection.</p>"
                            );
                            $notificador->procesarCola();
                        }
                    } catch (Throwable $e) {
                        error_log("[Email] Error notificando cambio de estado: " . $e->getMessage());
                    }
                }
            }
            
            responder([
                'ok' => true,
                'mensaje' => 'Rastreo actualizado',
            ]);

        // ENDPOINTS DE NOTIFICACIONES
        case 'notificaciones/enviar-confirmacion':
            if ($metodo !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            
            $input = leerEntradaJson();
            $ordenId = (int)($input['orden_id'] ?? 0);
            
            if ($ordenId <= 0) {
                responder(['ok' => false, 'error' => 'orden_id requerido'], 400);
            }
            
            $orden = $db->select(
                'SELECT o.id, o.numero_orden, o.total, u.email, u.nombre FROM ordenes o JOIN usuarios u ON o.usuario_id = u.id WHERE o.id = :id LIMIT 1',
                [':id' => $ordenId]
            );
            
            if (empty($orden)) {
                responder(['ok' => false, 'error' => 'Orden no encontrada'], 404);
            }
            
            try {
                $items = $db->select(
                    'SELECT oi.producto_id, p.nombre, oi.cantidad, oi.precio_unitario FROM orden_items oi JOIN productos p ON oi.producto_id = p.id WHERE oi.orden_id = :orden_id',
                    [':orden_id' => $ordenId]
                );
            } catch (Throwable $e) {
                $items = $db->select(
                    'SELECT id AS producto_id, p.nombre, cantidad, precio_unitario FROM ordenes WHERE id = :orden_id',
                    [':orden_id' => $ordenId]
                );
            }
            
            try {
                $emailService = new \LuxorCollection\Services\EmailService();
                $emailService->enviarConfirmacionPedido(
                    $orden[0]['email'],
                    $orden[0]['nombre'],
                    $orden[0]['numero_orden'],
                    $orden[0]['total'],
                    $items,
                    $ordenId
                );
                
                responder([
                    'ok' => true,
                    'mensaje' => 'Email de confirmación enviado',
                ]);
            } catch (Exception $e) {
                responder([
                    'ok' => false,
                    'error' => 'No se pudo enviar el email: ' . $e->getMessage(),
                ], 500);
            }

        case 'notificaciones/enviar-rastreo':
            if ($metodo !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }
            
            $input = leerEntradaJson();
            $ordenId = (int)($input['orden_id'] ?? 0);
            $numeroGuia = trim((string)($input['numero_guia'] ?? ''));
            $transportista = trim((string)($input['transportista'] ?? 'Coordinadora'));
            
            if ($ordenId <= 0 || empty($numeroGuia)) {
                responder(['ok' => false, 'error' => 'orden_id y numero_guia requeridos'], 400);
            }
            
            $ordenColsRastreo = array_column($db->select('SHOW COLUMNS FROM ordenes'), 'Field');
            $hasUsuarioCol = in_array('usuario_id', $ordenColsRastreo, true);
            $hasNumeroOrdenCol = in_array('numero_orden', $ordenColsRastreo, true);
            $userJoinRastreo = $hasUsuarioCol ? 'JOIN usuarios u ON o.usuario_id = u.id' : 'CROSS JOIN (SELECT 1) u';
            $userSelectRastreo = $hasUsuarioCol ? 'u.email, u.nombre' : "'' AS email, '' AS nombre";
            $numeroOrdenSelect = $hasNumeroOrdenCol ? "COALESCE(o.numero_orden, CONCAT('ORD-', o.id)) AS numero_orden" : "CONCAT('ORD-', o.id) AS numero_orden";
            $orden = $db->select(
                "SELECT o.id, {$numeroOrdenSelect}, {$userSelectRastreo} FROM ordenes o {$userJoinRastreo} WHERE o.id = :id LIMIT 1",
                [':id' => $ordenId]
            );
            
            if (empty($orden)) {
                responder(['ok' => false, 'error' => 'Orden no encontrada'], 404);
            }
            
            try {
                $emailService = new \LuxorCollection\Services\EmailService();
                $emailService->enviarRastreoEnvio(
                    $orden[0]['email'],
                    $orden[0]['nombre'],
                    $orden[0]['numero_orden'],
                    $numeroGuia,
                    $transportista
                );
                
                responder([
                    'ok' => true,
                    'mensaje' => 'Email de rastreo enviado',
                ]);
            } catch (Exception $e) {
                responder([
                    'ok' => false,
                    'error' => 'No se pudo enviar el email: ' . $e->getMessage(),
                ], 500);
            }

        case 'productos/subir-imagen':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $productoId = (int)($_POST['id'] ?? 0);
            if ($productoId <= 0 || empty($_FILES['imagen'])) {
                responder(['ok' => false, 'error' => 'id de producto e imagen requeridos'], 400);
            }

            $archivo = $_FILES['imagen'];

            if ($archivo['error'] !== UPLOAD_ERR_OK) {
                responder(['ok' => false, 'error' => 'Error al subir el archivo'], 400);
            }

            $ext = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
            $ext = $ext !== '' ? $ext : 'jpg';
            $nombreArchivo = 'producto_' . $productoId . '_' . time() . '.' . $ext;
            $directorio = __DIR__ . '/../../storage/productos/';
            if (!is_dir($directorio)) {
                mkdir($directorio, 0777, true);
            }
            $ruta = $directorio . $nombreArchivo;

            if (!move_uploaded_file($archivo['tmp_name'], $ruta)) {
                responder(['ok' => false, 'error' => 'No se pudo guardar la imagen'], 500);
            }

            $url = '/storage/productos/' . $nombreArchivo;

            try {
                $db->execute(
                    'UPDATE productos SET imagen_url = :url WHERE id = :id',
                    [':url' => $url, ':id' => $productoId]
                );
            } catch (\Throwable $e) {
                responder(['ok' => false, 'error' => 'Error al guardar la URL de la imagen en la base de datos. Ejecutá: ALTER TABLE productos ADD COLUMN imagen_url VARCHAR(500) DEFAULT NULL;'], 500);
            }

            $db->invalidateProductosCache();

            responder([
                'ok' => true,
                'imagen_url' => $url,
                'mensaje' => 'Imagen subida correctamente',
            ]);

        case 'productos/actualizar':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $input = leerEntradaJson();
            $id = (int)($input['id'] ?? 0);
            $sku = trim((string)($input['sku'] ?? ''));
            $nombre = trim((string)($input['nombre'] ?? ''));
            $material = trim((string)($input['material'] ?? ''));
            $precio = (float)($input['precio'] ?? 0);
            $stock = (int)($input['stock'] ?? 0);
            $descripcion = trim((string)($input['descripcion'] ?? ''));
            $pesoNeto = (float)($input['peso_neto'] ?? 0);
            $categoria = trim((string)($input['categoria'] ?? ''));
            $pureza = trim((string)($input['pureza'] ?? ''));
            $numeroSerie = trim((string)($input['numero_serie'] ?? ''));

            if ($id <= 0 || empty($sku) || empty($nombre) || empty($material) || $precio <= 0) {
                responder(['ok' => false, 'error' => 'Todos los campos son requeridos'], 400);
            }

            // Verificar que el producto existe
            $existente = $db->select('SELECT id FROM productos WHERE id = :id LIMIT 1', [':id' => $id]);
            if (empty($existente)) {
                responder(['ok' => false, 'error' => 'Producto no encontrado'], 404);
            }

            // Verificar que el SKU no esté duplicado (excepto el mismo producto)
            $duplicado = $db->select('SELECT id FROM productos WHERE sku = :sku AND id != :id LIMIT 1', [':sku' => $sku, ':id' => $id]);
            if (!empty($duplicado)) {
                responder(['ok' => false, 'error' => 'SKU ya está siendo usado por otro producto'], 400);
            }

            $db->execute(
                "UPDATE productos SET sku = :sku, nombre = :nombre, material = :material, precio = :precio, stock = :stock, descripcion = :descripcion, peso_neto = :peso_neto, categoria = :categoria, pureza = :pureza, numero_serie = :numero_serie WHERE id = :id",
                [
                    ':sku' => $sku,
                    ':nombre' => $nombre,
                    ':material' => $material,
                    ':precio' => $precio,
                    ':stock' => $stock,
                    ':descripcion' => $descripcion,
                    ':peso_neto' => $pesoNeto,
                    ':categoria' => $categoria !== '' ? $categoria : 'General',
                    ':pureza' => $pureza !== '' ? $pureza : null,
                    ':numero_serie' => $numeroSerie !== '' ? $numeroSerie : 'AUTO-' . time(),
                    ':id' => $id,
                ]
            );

            // Invalidar caché de productos
            $db->invalidateProductosCache();

            responder([
                'ok' => true,
                'mensaje' => 'Producto actualizado correctamente',
            ]);

        case 'productos/eliminar':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $input = leerEntradaJson();
            $id = (int)($input['id'] ?? 0);

            if ($id <= 0) {
                responder(['ok' => false, 'error' => 'ID de producto requerido'], 400);
            }

            // Verificar que el producto existe
            $existente = $db->select('SELECT id FROM productos WHERE id = :id LIMIT 1', [':id' => $id]);
            if (empty($existente)) {
                responder(['ok' => false, 'error' => 'Producto no encontrado'], 404);
            }

            $db->execute('UPDATE productos SET activo = 0 WHERE id = :id', [':id' => $id]);

            // Invalidar caché de productos
            $db->invalidateProductosCache();

            responder([
                'ok' => true,
                'accion' => 'archivado',
                'mensaje' => 'Producto archivado; se ocultó del catálogo y se conservaron sus pedidos.',
            ]);

        case 'productos/archivados':
            if ($metodo !== 'GET') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $page = max(1, (int)($_GET['page'] ?? 1));
            $perPage = max(1, min(100, (int)($_GET['per_page'] ?? 100)));
            $total = (int)($db->select('SELECT COUNT(*) AS total FROM productos')[0]['total'] ?? 0);
            $offset = ($page - 1) * $perPage;
            $items = $db->select(
                'SELECT * FROM productos ORDER BY nombre LIMIT ' . $perPage . ' OFFSET ' . $offset
            );

            responder([
                'ok' => true,
                'data' => $items,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
            ]);

        case 'productos/restaurar':
            if ($metodo !== 'POST') {
                responder(['ok' => false, 'error' => 'Método no permitido'], 405);
            }

            $input = leerEntradaJson();
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                responder(['ok' => false, 'error' => 'ID de producto requerido'], 400);
            }

            $existente = $db->select('SELECT id FROM productos WHERE id = :id LIMIT 1', [':id' => $id]);
            if (empty($existente)) {
                responder(['ok' => false, 'error' => 'Producto no encontrado'], 404);
            }

            $db->execute('UPDATE productos SET activo = 1 WHERE id = :id', [':id' => $id]);
            $db->invalidateProductosCache();

            responder([
                'ok' => true,
                'accion' => 'restaurado',
                'mensaje' => 'Producto restaurado y visible nuevamente en el catálogo.',
            ]);

        case 'imagen':
            $file = basename($_GET['file'] ?? '');
            $subdir = basename($_GET['dir'] ?? 'productos');

            if ($file === '') {
                responder(['ok' => false, 'error' => 'Archivo no especificado'], 400);
            }

            $nuevaUbicacion = __DIR__ . '/../storage/' . $subdir . '/' . $file;
            $viejaUbicacion = __DIR__ . '/../../storage/' . $subdir . '/' . $file;

            if (file_exists($nuevaUbicacion)) {
                $path = $nuevaUbicacion;
            } elseif (file_exists($viejaUbicacion)) {
                $path = $viejaUbicacion;
            } else {
                responder(['ok' => false, 'error' => 'Imagen no encontrada'], 404);
            }

            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $mimeTypes = [
                'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
                'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif',
                'svg' => 'image/svg+xml', 'bmp' => 'image/bmp', 'ico' => 'image/x-icon',
                'tiff' => 'image/tiff', 'tif' => 'image/tiff', 'heic' => 'image/heic', 'heif' => 'image/heif',
            ];
            $mime = $mimeTypes[$ext] ?? mime_content_type($path) ?: 'application/octet-stream';

            header('Content-Type: ' . $mime);
            header('Content-Length: ' . filesize($path));
            header('Cache-Control: public, max-age=86400');
            header('X-Content-Type-Options: nosniff');
            readfile($path);
            exit;

        default:
            responder([
                'ok' => true,
                'mensaje' => 'API central de LuxorCollection',
                'endpoints' => [
                    'GET /public/api/index.php?action=health',
                    'POST /public/api/index.php?action=precios/actualizar',
                    'GET /public/api/index.php?action=productos',
                    'GET /public/api/index.php?action=alertas',
                    'GET /public/api/index.php?action=kyc/listar',
                    'GET /public/api/index.php?action=backend/eventos (admin)',
                    'GET /public/api/index.php?action=conciliacion/reporte&fecha=YYYY-MM-DD',
                ],
            ]);
    }
} catch (Throwable $e) {
    responder([
        'ok' => false,
        'error' => 'Error interno del servidor',
        'detalle' => $e->getMessage(),
    ], 500);
}
