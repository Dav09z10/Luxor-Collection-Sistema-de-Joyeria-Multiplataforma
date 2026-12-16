# Luxor Collection — Sistema de Joyería Multiplataforma

Sistema de comercio de joyería y perfumería con una tienda web, una aplicación para Android/iOS/web y un backend HTTP centralizado. Las aplicaciones cliente consumen el mismo API PHP; la información persistente se administra en MySQL o MariaDB.

> Proyecto en desarrollo. Las funciones de pago son demostrativas: no hay pasarela bancaria ni se procesan cobros reales. No se debe considerar listo para producción sin completar la configuración, revisión de seguridad, pruebas y despliegue de cada entorno.

## Componentes

| Componente | Tecnología | Ubicación | Uso |
|---|---|---|---|
| API y servicios | PHP, Composer, MySQL/MariaDB | [`backend/`](backend/README.md) | Autenticación, catálogo, cuentas, pedidos, cotizaciones, operaciones administrativas y servicios de soporte. |
| Tienda web | React, Vite, JavaScript | [`frontend/`](frontend/README.md) | Catálogo, navegación, cuenta y flujos de compra en navegador. |
| Aplicación móvil y web | React Native, Expo, TypeScript | [`movil/`](movil/README.md) | Cliente multiplataforma para Android, iOS y navegador, con persistencia local y conexión al API. |

```text
Navegador ─────── frontend (React/Vite) ─────┐
Android/iOS/Web ─ movil (Expo) ──────────────┼── backend/public/api/index.php ── MySQL/MariaDB
                                             ┘
```

Consulta [`DOCUMENTACION_TECNICA.md`](DOCUMENTACION_TECNICA.md) para el mapa de arquitectura y los contratos de los flujos principales.

## Requisitos

- Node.js y npm para cada aplicación JavaScript.
- PHP CLI y Composer para el backend.
- MySQL o MariaDB con una base de datos configurada para la aplicación.
- Tesseract con datos de idioma español e inglés y Poppler, si se habilita el procesamiento OCR/PDF.
- Redis y servidor de correo solo si se habilitan esas integraciones.

## Inicio local

### 1. Configurar el backend

Desde PowerShell, en la raíz:

```powershell
Copy-Item backend\.env.example backend\.env
Set-Location backend
composer install
```

Edita `backend\.env` con una base de datos local y genera un valor privado para `APP_KEY`. Nunca copies credenciales de producción a este archivo de ejemplo ni al repositorio.

El único SQL versionado es [`backend/luxor_collection_schema.sql`](backend/luxor_collection_schema.sql): contiene solo el esquema, sin filas ni datos semilla. Los volcados locales originales se excluyen. Crea una base vacía antes de importarlo:

```powershell
mysql -u root -p -e "CREATE DATABASE luxor_collection CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
cmd /c 'mysql -u root -p luxor_collection < backend\luxor_collection_schema.sql'
```

No importes el esquema encima de una base existente ni publiques exportaciones con datos.
Al instalarlo, la base no tendrá usuarios, productos ni pedidos. Inicializa las cuentas y el catálogo mediante un procedimiento local seguro; no añadas credenciales ni datos personales al SQL.

Inicia el servidor de desarrollo desde `backend`:

```powershell
php -S 0.0.0.0:8000 -t public
```

El servidor integrado de PHP es solo para desarrollo, no para producción.

### 2. Ejecutar la tienda web

En una terminal nueva, desde la raíz:

```powershell
Copy-Item frontend\.env.example frontend\.env
Set-Location frontend
npm ci
npm run dev
```

La URL del API se configura con `VITE_API_BASE_URL`. Para desarrollo local, el valor de ejemplo apunta a `http://localhost:8000/api/index.php`.

### 3. Ejecutar la aplicación Expo

En otra terminal, desde la raíz:

```powershell
Set-Location movil
npm ci
npm start
```

Usa `npm run android`, `npm run ios` o `npm run web` según la plataforma. En un teléfono físico, `localhost` apunta al propio teléfono: configura `EXPO_PUBLIC_API_BASE_URL` con una dirección HTTPS desplegada o con la dirección LAN del equipo de desarrollo, y permite el acceso en el firewall.

Consulta los README de [`backend`](backend/README.md), [`frontend`](frontend/README.md) y [`movil`](movil/README.md) para requisitos y detalles por componente.

## Configuración y seguridad

- Los archivos `.env` contienen configuración local y no se deben subir. Los `.env.example` son plantillas sin credenciales.
- `VITE_*` y `EXPO_PUBLIC_*` se incorporan al cliente o al bundle: no pongas claves privadas, contraseñas ni tokens en esas variables.
- No subas documentos KYC, imágenes subidas/generadas de `backend/storage/` o `backend/public/storage/`, recibos, bases de datos ni volcados SQL.
- Usa datos ficticios en pruebas. Configura TLS/HTTPS, permisos mínimos, CORS, correo, copias de seguridad y gestión de secretos antes de cualquier despliegue.
- Invalida y rota cualquier credencial que ya se haya expuesto fuera de un entorno seguro.

## Verificaciones

Ejecuta cada comando desde la carpeta indicada:

```powershell
# frontend
npm run build

# movil
npx tsc --noEmit
npx expo export --platform web
npx expo export --platform android
```

Las pruebas del backend pueden requerir servicios y una base de datos local. Sigue las instrucciones de [`backend/README.md`](backend/README.md) y no uses datos de producción.

## Preparación para publicar

El directorio principal aún no está inicializado como repositorio Git. Además, `movil/` conserva su propio repositorio Git con cambios locales pendientes. Antes de agregar la aplicación móvil a un futuro repositorio monolítico, decide cómo integrar ese historial; no borres su carpeta `.git` ni descartes esos cambios sin respaldarlos.
