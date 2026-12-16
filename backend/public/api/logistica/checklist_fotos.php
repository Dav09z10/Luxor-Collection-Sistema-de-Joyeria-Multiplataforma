<?php
// Forzar reporte de errores para ver qué falla
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json');
require_once __DIR__ . '/../../../vendor/autoload.php';
use LuxorCollection\Database;

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Método no permitido. Recibido: " . $_SERVER['REQUEST_METHOD']);
    }

    $checklist_id = $_POST['checklist_id'] ?? null;
    if (!$checklist_id) throw new Exception("ID de checklist no recibido en el POST.");

    $db = Database::getInstance();
    $subidos = [];
    
    // RUTA ABSOLUTA para evitar errores de carpetas
    $upload_dir = __DIR__ . '/../storage/checklists/';
    
    if (!is_dir($upload_dir)) {
        if (!mkdir($upload_dir, 0777, true)) {
            throw new Exception("No se pudo crear la carpeta storage. Revisa permisos.");
        }
    }

    if (!isset($_FILES['fotos'])) {
        throw new Exception("No se detectaron archivos en la subida (FILES vacío).");
    }

    foreach ($_FILES['fotos']['tmp_name'] as $key => $tmp_name) {
        if ($_FILES['fotos']['error'][$key] === UPLOAD_ERR_OK) {
            $original_name = basename($_FILES['fotos']['name'][$key]);
            $file_name = "check_" . $checklist_id . "_" . time() . "_" . $original_name;
            $target_path = $upload_dir . $file_name;

            if (move_uploaded_file($tmp_name, $target_path)) {
                $sql = "INSERT INTO checklist_fotos (checklist_id, ruta_foto) VALUES (:id, :ruta)";
                $db->execute($sql, [
                    ':id' => $checklist_id,
                    ':ruta' => 'storage/checklists/' . $file_name
                ]);
                $subidos[] = $file_name;
            } else {
                throw new Exception("Fallo al mover el archivo: " . $original_name);
            }
        }
    }

    echo json_encode([
        'success' => true,
        'fotos_procesadas' => count($subidos)
    ]);

} catch (Exception $e) {
    // Si algo falla, lo devolvemos como JSON para que el alert nos lo muestre
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}