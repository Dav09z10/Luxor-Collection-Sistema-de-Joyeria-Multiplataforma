# Backend — Luxor Collection

API HTTP y servicios de negocio del sistema. Está implementado en PHP y utiliza MySQL/MariaDB para datos persistentes. El punto de entrada central es `public/api/index.php`; la tienda web y la aplicación Expo se conectan a través de HTTP.

## Requisitos

- PHP CLI con PDO MySQL y las extensiones que requieran las dependencias.
- Composer.
- MySQL o MariaDB con un esquema compatible preparado para la aplicación.
- Tesseract con datos de idioma español e inglés y Poppler si se habilita OCR de documentos PDF.
- Redis y SMTP son opcionales según las funciones que se configuren.

## Instalación local

Desde esta carpeta:

```powershell
Copy-Item .env.example .env
composer install
```

Edita `.env` con las credenciales de una base de datos local y genera un `APP_KEY` privado. Configura las variables de correo y proveedor de precios solo si vas a probar esas integraciones.

El único SQL versionado es [`luxor_collection_schema.sql`](luxor_collection_schema.sql). Contiene solo tablas, relaciones y triggers; no incluye filas ni datos semilla. Los volcados locales originales se excluyen. Crea una base vacía llamada `luxor_collection` y luego, desde esta carpeta, importa el esquema:

```powershell
cmd /c 'mysql -u root -p luxor_collection < luxor_collection_schema.sql'
```

No lo importes encima de una base existente. Para producción, revisa y valida un procedimiento de migración y copias de seguridad apropiados.
La base queda vacía después de importarla: crea las cuentas y el catálogo por un procedimiento local seguro, sin incorporar credenciales o información personal al archivo SQL.

Inicia el servidor local:

```powershell
php -S 0.0.0.0:8000 -t public
```

Este servidor es únicamente para desarrollo. En producción, utiliza un servidor web y una configuración PHP apropiados, HTTPS y gestión segura de secretos.

## Variables de entorno

`.env.example` contiene los nombres y valores de referencia. Entre las variables principales:

| Variable | Propósito |
|---|---|
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` | Conexión a MySQL/MariaDB. |
| `APP_KEY` | Clave privada usada por el backend. Genera un valor único para cada entorno. |
| `GOLDAPI_API_KEY` | Clave opcional del proveedor de precios. |
| `SMTP_*` o `MAIL_DSN` | Configuración opcional de correo. |
| `ADMIN_EMAIL` | Dirección de recepción de notificaciones administrativas. |
| `TESSERACT_*`, `PDFTOPPM_BIN`, `PDFIMAGES_BIN` | Herramientas locales opcionales para OCR y documentos. |
| `REDIS_HOST`, `REDIS_PORT` | Configuración de caché Redis cuando se habilita. |

No agregues secretos a archivos versionados ni a variables `VITE_*` o `EXPO_PUBLIC_*` de los clientes.

## API y estructura

- `public/api/index.php`: entrada central del API y enrutamiento por el parámetro `action`.
- `src/Auth/`, `src/Middleware/`: autenticación, tokens y autorización.
- `src/Models/`: persistencia y entidades.
- `src/Services/`: cotizaciones, correo, OCR y servicios de dominio.
- `src/Utils/`, `src/Cache/`, `src/Audit/`: utilidades, caché y auditoría.
- `storage/` y `public/storage/`: archivos locales generados o subidos; pueden contener datos privados y se excluyen del repositorio.
- `tests/`: pruebas del backend.

La aplicación web usa normalmente `http://localhost:8000/api/index.php`; la app móvil puede requerir una URL accesible desde la red del dispositivo. Revisa [`../DOCUMENTACION_TECNICA.md`](../DOCUMENTACION_TECNICA.md) para arquitectura y flujos.

## Pruebas

Algunas pruebas requieren una base de datos y servicios configurados. Ejecuta las pruebas desde `backend` con PHP y utiliza únicamente datos de desarrollo:

```powershell
php tests\calidad_logic_test.php
php tests\checkout_quote_logic_test.php
php tests\conserje_logic_test.php
```

Las credenciales, documentos KYC, evidencias y volcados de base de datos nunca deben incluirse en commits.
