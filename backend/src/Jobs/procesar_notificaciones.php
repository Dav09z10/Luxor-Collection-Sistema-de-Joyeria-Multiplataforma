<?php
/**
 * HT-220: Documentación CRON
 * -----------------------------------------------------
 * Para que el servidor procese la cola automáticamente,
 * debes configurar este Cron Job en el servidor Linux (cPanel/VPS):
 * * * * * * * php /ruta/absoluta/backend/src/Jobs/procesar_notificaciones.php >> /ruta/absoluta/backend/storage/logs/cron.log 2>&1
 * * Esto ejecutará el script cada minuto, enviando lotes de 10 correos.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use LuxorCollection\Utils\Notificador;

echo "Iniciando procesamiento de la cola de notificaciones...\n";

try {
    $notificador = new Notificador();
    $notificador->procesarCola();
    echo "Procesamiento finalizado con éxito.\n";
} catch (Exception $e) {
    echo "Error fatal durante el procesamiento: " . $e->getMessage() . "\n";
}