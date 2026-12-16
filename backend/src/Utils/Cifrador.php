<?php

/**
 * US-024.13
 * Clase Cifrador - Manejo de cifrado AES-256-GCM
 * 
 * Esta clase proporciona métodos seguros para cifrar y descifrar datos
 * utilizando el algoritmo AES-256-GCM (Galois/Counter Mode).
 * 
 * ¿Por qué AES-256-GCM?
 * - AES-256: Estándar mundial, clave de 256 bits (máxima seguridad)
 * - GCM: Modo autenticado que proporciona confidencialidad + integridad
 * - Protege contra ataques de manipulación (cambios en datos cifrados)
 * - Rendimiento excelente en hardware moderno
 * 
 * ⚠️ ADVERTENCIAS DE SEGURIDAD IMPORTANTES:
 * 1. El IV (vector de inicialización) DEBE ser único para cada cifrado
 * 2. Nunca reutilizar un IV con la misma clave (destruye la seguridad)
 * 3. La clave AES DEBE estar en .env, NUNCA en el código fuente
 * 4. Verificar siempre el tag de autenticación (openssl_decrypt lo hace)
 * 5. Usar IV de exactamente 12 bytes (recomendado por NIST para GCM)
 * 
 * @author matheo - LuxorCollection
 * @version 1.0
 * @since 2026-04-09
 */

namespace LuxorCollection\Utils;

class Cifrador {

    /** Obtiene la clave AES configurada en el entorno del backend. */
    private static function getKey(): string {
        return $_ENV['APP_KEY'];
    }

    /**
     * Cifra texto con AES-256-GCM y empaqueta IV, etiqueta de autenticación y datos.
     *
     * @return string Paquete binario codificado en Base64 para almacenamiento/transporte.
     */
    public static function encriptar(string $data): string {

        $key = self::getKey();

        // ✅ US-024.5 → IV único (12 bytes)
        $iv = openssl_random_pseudo_bytes(12);

        $tag = '';

        $encrypted = openssl_encrypt(
            $data,
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        // Se guarda IV + TAG + DATA
        return base64_encode($iv . $tag . $encrypted);
    }

    /**
     * Decodifica el paquete generado por encriptar() y verifica su etiqueta GCM.
     *
     * @return string Texto original; OpenSSL devuelve false si la etiqueta no valida.
     */
    public static function desencriptar(string $data): string {

        $key = self::getKey();

        $decoded = base64_decode($data);

        $iv = substr($decoded, 0, 12);
        $tag = substr($decoded, 12, 16);
        $ciphertext = substr($decoded, 28);

        // ✅ US-024.7 → Validación con TAG (integridad)
        return openssl_decrypt(
            $ciphertext,
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );
    }

    /** Cifra el contenido de un archivo y escribe el paquete en la ruta de salida. */
    public static function cifrarArchivo(string $input, string $output): void {

        $data = file_get_contents($input);

        if ($data === false) {
            throw new \Exception("No se pudo leer el archivo");
        }

        $encrypted = self::encriptar($data);

        file_put_contents($output, $encrypted);
    }

    /** Descifra un archivo creado por cifrarArchivo() y restaura sus bytes originales. */
    public static function descifrarArchivo(string $input, string $output): void {

        $data = file_get_contents($input);

        if ($data === false) {
            throw new \Exception("No se pudo leer el archivo cifrado");
        }

        $decrypted = self::desencriptar($data);

        file_put_contents($output, $decrypted);
    }


    
}
