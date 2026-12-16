<?php

namespace LuxorCollection\Services;

final class ApiEventLogger
{
    private const MAX_LOG_BYTES = 5242880;

    /**
     * Appends one request summary to the bounded JSONL event log.
     * Called by the central API response helper for observable server activity.
     */
    public static function registrar(
        string $action,
        string $method,
        int $status,
        float $durationMs,
        string $requestId
    ): void {
        $directorio = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($directorio) && !mkdir($directorio, 0750, true) && !is_dir($directorio)) {
            error_log('No se pudo crear el directorio de eventos del API.');
            return;
        }

        $ruta = $directorio . '/api-events.jsonl';
        $archivo = fopen($ruta, 'c+');
        if ($archivo === false) {
            error_log('No se pudo abrir el archivo de eventos del API.');
            return;
        }

        if (!flock($archivo, LOCK_EX)) {
            fclose($archivo);
            error_log('No se pudo bloquear el archivo de eventos del API.');
            return;
        }

        fseek($archivo, 0, SEEK_END);
        if (ftell($archivo) >= self::MAX_LOG_BYTES) {
            if (!ftruncate($archivo, 0)) {
                flock($archivo, LOCK_UN);
                fclose($archivo);
                error_log('No se pudo rotar el archivo de eventos del API.');
                return;
            }
            rewind($archivo);
        }

        $evento = [
            'timestamp' => gmdate('c'),
            'request_id' => $requestId,
            'action' => substr($action, 0, 120),
            'category' => substr(strstr($action, '/', true) ?: $action, 0, 40),
            'method' => substr($method, 0, 10),
            'status' => $status,
            'duration_ms' => round($durationMs, 1),
        ];
        $linea = json_encode($evento, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        $escrito = fwrite($archivo, $linea);
        fflush($archivo);
        flock($archivo, LOCK_UN);
        fclose($archivo);

        if ($escrito !== strlen($linea)) {
            error_log('No se pudo escribir el evento completo del API.');
        }
    }

    /** Returns the newest valid events for the admin backend-activity view. */
    public static function ultimos(int $limite = 200): array
    {
        $ruta = dirname(__DIR__, 2) . '/storage/logs/api-events.jsonl';
        if (!is_file($ruta) || !is_readable($ruta)) {
            return [];
        }

        $limite = max(1, min($limite, 500));
        $lineas = file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lineas === false) {
            throw new \RuntimeException('No se pudo leer el registro de eventos del API.');
        }

        $eventos = [];
        foreach (array_slice($lineas, -$limite) as $linea) {
            $evento = json_decode($linea, true);
            if (is_array($evento)) {
                $eventos[] = $evento;
            }
        }

        return array_reverse($eventos);
    }
}
