# Luxor Collection: arquitectura y operación

## 1. Propósito y alcance

Este documento describe cómo se conectan la tienda React, la API PHP y la base de datos. También registra el flujo de inspección de producto previo a la entrega, los contratos del carrito y del conserje, el uso de migraciones y las verificaciones ejecutadas.

La regla para documentar el código es comentar contratos, decisiones y lógica de negocio que no sean obvios. No se agregan comentarios redundantes a cada instrucción o palabra reservada; eso hace el código más difícil de mantener sin explicar su comportamiento.

## 2. Arquitectura y recorrido de una solicitud

```text
Navegador React
  ├─ rutas y pantallas: frontend/src/App.jsx y frontend/src/pages/
  ├─ sesión web y carrito: frontend/src/contexts/
  └─ cliente HTTP: frontend/src/services/api.js
            │ JSON o multipart/form-data + Authorization: Bearer
            ▼
PHP: backend/public/api/index.php
  ├─ AuthMiddleware: token y permisos por rol
  ├─ Models: persistencia y reglas de dominio
  ├─ Services / Utils: correo, OCR, precios, envío y utilidades
  └─ Database: PDO y configuración
            │
            ▼
MySQL/MariaDB: luxor_collection
```

### Responsabilidades

| Capa | Responsabilidad |
|---|---|
| React (`frontend/src/`) | Presentación, rutas, interacción, estado temporal de pantalla, validación temprana y envío de solicitudes. No debe conectarse directamente a MySQL. |
| API PHP (`backend/public/api/index.php`) | Contratos HTTP, autorización, validación definitiva, transacciones, coordinación de servicios y respuestas JSON. |
| Modelos (`backend/src/Models/`) | Acceso a datos y reglas de entidades, por ejemplo productos, pedidos, pagos y checklist. |
| Servicios/utilidades PHP | Reglas de negocio y operaciones reutilizables: cotización oficial, búsqueda/interpretación del conserje, OCR, correo, envío e integraciones. |
| Base de datos | Fuente persistente de clientes, productos, pedidos, inspecciones, alertas y pagos. |

El API central usa `AuthMiddleware` y acepta tokens `Bearer`; también conserva autenticación por sesión como compatibilidad web. El almacenamiento `sessionStorage` de `frontend/src/services/api.js` pertenece al navegador y no se comparte con React Native.

`frontend/src/services/api.js` permanece deliberadamente en React como cliente HTTP y adaptador de respuestas; no es una segunda implementación del backend. El contexto del carrito conserva estado visual, mientras PHP vuelve a consultar precios y stock, calcula seguro/envío/total y repite el cálculo al crear la orden. El conserje web conserva la conversación y envía el contexto de búsqueda; PHP interpreta la intención, responde preguntas y filtra el catálogo.

## 3. Mapa del proyecto

### Backend (`backend/`)

| Ruta | Uso |
|---|---|
| `config/` | Configuración de infraestructura del backend, incluida la conexión de base de datos. |
| `jobs/` | Tareas ejecutables fuera de una solicitud HTTP, como actualización de precios. |
| `mocks/` | Implementaciones/datos simulados para desarrollo e integración. |
| `simulador/` | Notas de configuración/scheduling del simulador de operaciones. |
| `public/` | Raíz servida por PHP/Apache: páginas HTML históricas y controladores HTTP. |
| `public/api/index.php` | API central; enrutamiento por `?action=...`, autenticación, permisos y coordinación. |
| `public/api/auth/`, `alertas/`, `kyc/`, `logistica/`, `reportes/`, `conciliacion/`, `devoluciones/`, `garantia/`, `validaciones/`, `webhook/` | Rutas PHP independientes o heredadas. Cada una debe evaluarse por separado antes de retirarla: algunas siguen siendo invocables directamente. |
| `public/api/storage/` | Archivos históricos relacionados con checklists. No es el almacenamiento privado nuevo de evidencia de entrega. |
| `src/APIs/` | Integración con proveedor de transporte. |
| `src/Audit/`, `src/Auth/`, `src/Middleware/` | Auditoría, autenticación, limitación de intentos y control de roles. |
| `src/Cache/` | Acceso a Redis y caché. |
| `src/Controllers/` | Controladores de dominio que pueden ser usados por rutas/servicios. |
| `src/Exceptions/` | Excepciones tipadas del dominio. |
| `src/Jobs/` | Trabajo de fondo invocable por el servidor o scheduler. |
| `src/Models/` | Persistencia y reglas de entidades del negocio. |
| `src/Services/` | Servicios de aplicación: OCR, correo, cotización del checkout, conserje, envío y telemetría del API. |
| `src/Templates/` | Plantillas HTML para notificaciones y vistas operativas. |
| `src/Utils/` | Utilidades compartidas, por ejemplo cálculo de envío y notificaciones. |
| `storage/` | Archivos generados/subidos. Las evidencias nuevas de entrega se guardan bajo `storage/app/entregas/` y se sirven mediante una ruta autorizada. |
| `tests/` | Pruebas existentes. Algunos scripts históricos requieren una base de datos y no son pruebas unitarias aisladas. |
| `vendor/` | Dependencias instaladas por Composer; no editar manualmente ni publicar como código fuente. |
| `src/Database.php` | Singleton PDO, consultas preparadas, transacciones y acceso a la configuración. |
| `composer.json` | Dependencias PHP y autoload PSR-4. |
| `luxor_collection.sql` | Único esquema SQL consolidado para inicializar una base nueva. |

### Frontend (`frontend/`)

| Ruta | Uso |
|---|---|
| `src/main.jsx`, `src/App.jsx` | Arranque de React, proveedor de contexto y enrutamiento de pantallas. |
| `src/components/brand/`, `catalog/`, `layout/`, `common/` | Marca, elementos del catálogo, navegación y controles compartidos. |
| `src/components/admin/` | Estructura común del panel administrativo. |
| `src/components/auth/` | Protección de rutas según sesión/rol. |
| `src/contexts/` | Estado compartido de autenticación y carrito en la aplicación web. |
| `src/data/` | Datos y adaptadores locales del catálogo. |
| `src/hooks/` | Hooks para comportamientos de interfaz como eventos de stock. |
| `src/pages/` | Pantallas de catálogo, cuenta, carrito, checkout, confirmación, seguimiento e inspección de repartidor. |
| `src/pages/admin/` | Pantallas de clientes, pedidos, repartidores, precios, productos, KYC, conciliación, reportes, dashboard y telemetría. |
| `src/services/api.js` | Cliente central de HTTP, token, transformación de respuestas y métodos de API por dominio. |
| `src/utils/` | Utilidades propias de presentación. La interpretación del conserje y el filtrado de productos ahora viven en PHP. |
| `public/images/` | Recursos estáticos del sitio (por ejemplo, imágenes del catálogo). |
| `package.json` | Scripts de Vite y dependencias de React. |

### Proyectos y archivos relacionados en la raíz

- `backend/`, `frontend/` y `movil/` son los tres componentes de este proyecto multiplataforma. Cada aplicación cliente consume el API PHP; la aplicación web no se conecta directamente a MySQL.
- `docker-compose.yml` define Mailpit para pruebas locales de correo. No es una configuración de despliegue.
- `DOCUMENTACION_TECNICA.md` y los README de raíz y componentes son la documentación vigente.
- Los volcados locales antiguos `luxor_collection.sql` contienen filas de usuarios, KYC, pedidos y auditoría; se excluyen. El único SQL versionado es `backend/luxor_collection_schema.sql`, solo con DDL y sin filas ni datos semilla.
- `movil/` conserva metadatos de un repositorio Git propio y tiene cambios locales pendientes. Antes de incorporarlo a un repositorio raíz, decide cómo integrar su historial; no elimines esos metadatos ni descartes cambios sin respaldo.
- `backend/public/admin_checklist.html` y `backend/public/api/logistica/` forman una interfaz heredada enlazada entre sí. No se retiraron porque todavía pueden ser invocables directamente.
- `backend/storage/` y `backend/public/storage/` contienen archivos generados o subidos; deben mantenerse fuera del control de versiones.

## 4. Checkout y conserje

- `POST /api/index.php?action=carrito/cotizar` recibe `items: [{producto_id, cantidad}]`. PHP consulta precios y stock actuales de productos activos; rechaza identificadores/cantidades inválidos, productos no disponibles y cantidades superiores al stock. El seguro es 1%; el envío cuesta $15.000 cuando el subtotal es de $500.000 o menos y es gratis por encima de ese valor.
- `POST /api/index.php?action=pagos/simular` vuelve a calcular el importe desde la base de datos antes de crear la orden. La cotización enviada a la interfaz es informativa y nunca se acepta como monto de pago.
- `POST /api/index.php?action=conserje/consultar` recibe `mensaje` y `solicitud` opcional. PHP interpreta categoría/material/presupuesto y seguimientos, responde temas frecuentes y consulta productos disponibles. La respuesta incluye `tipo`, `respuesta`, `productos`, `solicitud` y `tema`; React solo representa esos datos y guarda el historial en la sesión del navegador.
- Las dos rutas POST previas al login son públicas para poder consultar el catálogo y cotizar antes de autenticarse. La creación de la orden sigue autenticada.
- Estos cambios no requieren modificar ni migrar la base de datos.

## 5. Inspección de calidad y entrega

### Comportamiento

1. El pedido debe estar asignado al repartidor y en estado `en_transito`.
2. Antes de registrar la entrega, el repartidor responde los cuatro controles: broches/cierres, limpieza/acabado, engaste/piedras y sellado/estado general.
3. La evidencia fotográfica es obligatoria para cualquier método de pago. Se valida tipo MIME real y tamaño máximo de 5 MB.
4. Si todos los controles son verdaderos, el backend persiste checklist y evidencia y confirma la entrega. Solo para contraentrega se registra el recaudo indicado por el repartidor; los pagos en línea se conservan sin volver a cobrarse.
5. Si algún control falla, se exigen observaciones. El backend guarda checklist y foto, cambia el pedido a `incidencia_calidad`, crea una alerta crítica para administración y agrega un evento al historial. No marca la entrega ni cambia/crea el pago.
6. El repartidor ve la retención y no puede volver a confirmar/cobrar ese pedido mientras permanezca en incidencia.
7. El administrador puede abrir la evidencia desde el panel de pedidos, consultar el resultado y las observaciones, registrar qué revisó/corrigió y devolver el pedido únicamente a `en_transito`. Debe mantener una guía válida para continuar el envío.
8. El cliente verá el evento “Revisión de calidad” en el seguimiento. La decisión final de entrega vuelve a quedar en manos del repartidor.

### Contrato HTTP

`POST /api/index.php?action=repartidor/entregar` (multipart/form-data, token Bearer):

| Campo | Tipo | Obligatorio | Uso |
|---|---|---:|---|
| `orden_id` | texto numérico | Sí | Pedido asignado. |
| `items_revision` | JSON | Sí | Objeto con booleanos `broches`, `limpieza`, `engaste`, `sellado`. |
| `comentarios_revision` | texto | Cuando hay fallas | Motivo de retención, máximo 2000 caracteres. |
| `evidencia` | imagen | Sí | JPG, PNG o WebP; máximo 5 MB. |
| `pago_recibido` | `true`/`false` | Sí para COD | Se aplica únicamente si la inspección aprobó y el método es contraentrega. |

La respuesta exitosa incluye `estado`, `estado_pago`, `incidencia_calidad` y un mensaje. Un pedido con incidencia responde como operación registrada correctamente, pero no como entrega completada. Los errores de estado, autorización, formato o configuración de esquema usan códigos HTTP de error.

Administración consulta los campos de checklist en `GET /api/index.php?action=ordenes`; para reanudar, usa `POST /api/index.php?action=rastreo/actualizar` con `estado=en_transito`, `guia_transporte` y una descripción de la revisión. El backend rechaza liberar una incidencia sin descripción y rechaza cualquier transición de una incidencia que no sea a tránsito.

### Persistencia

- `checklist_calidad`: inspector, valores JSON, observaciones, aprobación y fecha.
- `checklist_fotos`: relación entre inspección y ruta de evidencia.
- `ordenes`: estado, comprobante de entrega y datos de pago/repartidor ya definidos por el esquema operativo.
- `alertas_admin`: tipo `incidencia_calidad`, nivel crítico y datos de inspección para revisión.
- `rastreo_ordenes`: evento mostrado en el historial del cliente.

La persistencia del checklist, evidencia referenciada, incidencia/entrega, alerta, tracking y cola de correo se ejecuta en una transacción. Si falla la transacción, se revierte y se elimina el archivo recién subido.

## 6. Consumo desde React Native / Expo

La aplicación de `movil/` consume el API PHP central mediante su propio adaptador HTTP; no comparte componentes ni estado de autenticación con la tienda web:

1. Configura la URL base del servidor desplegado; no uses `localhost` desde un teléfono físico.
2. Inicia sesión con `POST /api/index.php?action=auth/login` y conserva el token devuelto en almacenamiento seguro del dispositivo.
3. Envía `Authorization: Bearer <token>` en las solicitudes autenticadas. El middleware comprueba token, expiración y rol.
4. Envía JSON para operaciones normales y `multipart/form-data` para archivos. En multipart, deja que el cliente móvil genere el boundary; no fijes manualmente el encabezado `Content-Type`.
5. Respeta las respuestas HTTP y el JSON de error; no presentes como exitosa una inspección rechazada o una falla de red.
6. La app móvil implementa cuenta de cliente, consulta de pedidos, paneles de administración y reparto, y flujos de checkout conectados. Rutas relevantes para repartidor: `GET repartidor/pedidos`, `POST repartidor/entregar` y `GET repartidor/evidencia`; para pedidos de cliente: `GET ordenes` y `GET rastreo/orden`.

El soporte de tokens del backend habilita el consumo móvil. La capa web `frontend/src/services/api.js` usa `window.sessionStorage` y no se importa en React Native; la app móvil usa su propio adaptador y almacenamiento de credenciales. El uso de un API desplegado mediante HTTPS requiere configurar `EXPO_PUBLIC_API_BASE_URL` y validar el entorno de despliegue.

## 7. Base de datos: instalación local

- `backend/luxor_collection_schema.sql` es el único archivo SQL versionado. Define las tablas, relaciones, índices y triggers del backend; no contiene filas ni datos semilla.
- Para una instalación nueva, crea una base vacía llamada `luxor_collection` e importa ese archivo. En Windows PowerShell, desde la raíz, puede ejecutarse con `cmd /c 'mysql -u root -p luxor_collection < backend\luxor_collection_schema.sql'`.
- Los volcados de desarrollo que incluyen registros permanecen excluidos. No importes este esquema encima de una base existente; para actualizar datos, prepara una migración específica y un respaldo previo.
- Tras importarlo, la base queda vacía; inicializa usuarios y catálogo mediante un procedimiento local protegido, nunca guardando credenciales o datos personales en SQL versionado.

## 8. Desarrollo y verificaciones

Desde la raíz del proyecto:

```powershell
php -S localhost:8000 -t backend/public
```

En otra terminal:

```powershell
Set-Location frontend
npm run dev
```

Configura `VITE_API_BASE_URL` según el host accesible para el navegador, por ejemplo `http://localhost:8000/api/index.php`. La conexión PHP/MySQL y credenciales se configuran en backend; no se deben incluir credenciales reales en el frontend ni en este documento.

Verificaciones ejecutadas en esta integración:

```powershell
php -l backend\public\api\index.php
php -l backend\src\Models\ChecklistCalidad.php
php -l backend\src\Services\CheckoutQuoteService.php
php -l backend\src\Services\ConciergeService.php
php backend\tests\calidad_logic_test.php
php backend\tests\checkout_quote_logic_test.php
php backend\tests\conserje_logic_test.php
Set-Location frontend; npm run build
```

El build de React y las pruebas puras de checklist, cotización e interpretación del conserje pasan. También se probaron por HTTP la cotización, el rechazo de stock agregado insuficiente, las respuestas FAQ y la búsqueda contextual del conserje contra el API local. No se creó una orden ni se ejecutó un pago real.

## 9. Auditoría de uso y limpieza segura

Se separaron los dominios activos (React y API central) de los componentes que aún son invocables directamente. Una ruta sin referencia desde el cliente web no es necesariamente código muerto: puede ser una página pública, un cliente móvil/externo, un job o un webhook. Por eso esta revisión no borró datos, imágenes, SQL históricos, las dependencias, el proyecto Expo ni endpoints públicos.

El siguiente paso seguro para retirar una ruta heredada es confirmar que no la usan despliegues o clientes externos, migrar cualquier consumidor y luego eliminar su página, endpoint y pruebas en el mismo cambio. En especial, el checklist HTML antiguo llama a sus endpoints de logística; no debe confundirse con el nuevo flujo del panel de repartidor.

