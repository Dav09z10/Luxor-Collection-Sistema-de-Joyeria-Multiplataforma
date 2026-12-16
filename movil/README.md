# 💎 Luxor Collection

**Tienda móvil conectada de joyería y perfumería**
Programación para Dispositivos Móviles II · UNIAJC · S841A

Aplicación para Android, iOS y navegador web construida con **React Native, Expo y TypeScript**. Consulta el catálogo y el conserje del backend PHP cuando está disponible; si se pierde la conexión, conserva una copia local aislada para seguir explorando.

---

## 👥 Autoría y propósito

- **Integrantes:** Matheo López Caicedo y Brayan David Hernández Ruiz.
- **Objetivo:** ofrecer una experiencia sencilla para consultar y administrar un catálogo de joyería y perfumería desde móvil o web.
- **Recorrido principal:** entrar al catálogo, explorar o filtrar productos y registrar una pieza con foto desde **Añadir**.
- **Repositorio previsto:** Luxor Collection — Sistema de Joyería Multiplataforma.

## ✨ Funcionalidades

| Área | Qué permite hacer |
|---|---|
| 🛍️ Catálogo | Explorar el catálogo inicial de 23 productos en las categorías anillo, cadena, pulsera, aretes, reloj y perfume. |
| 🔎 Búsqueda y filtros | Buscar por texto y filtrar por categoría, precio y género. |
| 📱 Diseño adaptable | Presentar una columna en móvil, dos en pantallas medianas y hasta tres en pantallas amplias. |
| 📸 Productos con foto | Crear y editar productos en el espacio local aislado cuando no responde el backend. |
| 💛 Favoritos | Guardar varios favoritos y conservarlos en el almacenamiento local. |
| 🧾 Detalle | Consultar la información del producto, opciones de talla o presentación, pirámide olfativa y visualizador 3D simulado cuando hay foto. |
| 🛒 Carrito | Añadir artículos con las opciones elegidas, quitarlos y consultar el subtotal. |
| 👤 Cuenta | Iniciar sesión o registrarse como cliente con validación documental KYC; consultar pedidos remotos y locales por separado. |
| 🧑‍💼 Panel administrador | Consultar indicadores, gestionar estados de pedidos y crear, editar, archivar o restaurar productos en el backend. |
| 🚚 Panel repartidor | Consultar entregas asignadas, completar el checklist de calidad, adjuntar evidencia y registrar recaudo contraentrega. |
| 💳 Checkout | Mantener las etapas de compra web, cotizar y crear pedidos autenticados en PHP, aplicar cupones móviles en el servidor y guardar compras demostrativas aisladas sin conexión. |
| 🧾 Recibo | Ver y descargar o compartir un recibo de texto `.txt`. |
| 🧠 Asistente local | Consultar nombre, precio o descripción; ver el ranking explicativo o seleccionar el dato manualmente si la pregunta es ambigua. |
| 📳 Sensores | Leer el acelerómetro en dispositivos compatibles o usar la simulación por arrastre en web. Completar el reto visual desbloquea `BRILLO10`. |
| 🔄 Conexión | Consulta el catálogo del backend PHP y comprueba su disponibilidad automáticamente. |
| 💬 Asistentes | Conserva el asistente didáctico local y añade el conserje conectado a PHP. |

---

## 🚀 Inicio rápido

### Requisitos

- Node.js 20 o superior y npm.
- Expo Go para probar en un teléfono Android o iOS.
- Android Studio o Xcode si se utilizará un emulador.
- Navegador moderno para ejecutar la versión web.

### Instalar y ejecutar

Desde la carpeta `movil`:

```bash
npm install
npm start
```

Expo mostrará un QR y opciones para abrir la aplicación. Atajos:

```bash
npm run android
npm run ios
npm run web
```

### Plataformas probadas para esta entrega

- **Android:** dispositivos físicos Vivo Y39 5G y OPPO A5 Pro mediante Expo Go.
- **Web:** navegador de escritorio en Windows (Chrome o Edge), con ancho superior a 900 px.
- **iOS:** el proyecto incluye soporte y comandos de Expo, pero no se reporta como probado en esta entrega.

Explorar el catálogo no requiere iniciar sesión. Para crear una cuenta o registrar un pedido conectado se necesita el backend PHP. La foto del documento de identidad se envía al backend para validación OCR y se conserva vinculada a la solicitud KYC. La cuenta crea la sesión necesaria para consultar el historial y crear pedidos.

Tarjeta y PSE continúan siendo métodos demostrativos: el backend registra el método, pero no existe una pasarela bancaria ni se procesa un cobro. La app no solicita ni transmite números de tarjeta, vencimientos o CVV. Contraentrega se registra como pago pendiente.

### Conectar con el backend PHP

En desarrollo con Expo, la app detecta la dirección del equipo que sirve Metro y prueba el API PHP en el puerto `8000`; en navegador usa `localhost`. Para que esto funcione en un teléfono, el servidor PHP debe escuchar en la red local y el teléfono debe estar en la misma red Wi-Fi.

```powershell
# Desde la carpeta backend; deja esta terminal abierta.
php -S 0.0.0.0:8000 -t public

# En otra terminal, desde la carpeta movil:
npm start
```

La web usa por defecto `http://localhost:8000/api/index.php`. Si el backend está en otro equipo, usa un puerto distinto o se publica la app, configura `EXPO_PUBLIC_API_BASE_URL` con la URL exacta de `backend/public/api/index.php` (HTTPS en producción):

```powershell
$env:EXPO_PUBLIC_API_BASE_URL = "http://192.168.1.20:8000/api/index.php"
npm start
```

La URL debe apuntar al servidor PHP que tiene acceso a la base de datos. El punto de entrada ya permite solicitudes CORS y `OPTIONS`; no hace falta duplicar la configuración CORS en el cliente móvil. Si la consola indica que el backend no responde después de iniciar PHP, comprueba la IP del equipo, el permiso de red del Firewall de Windows y que el `.env` del backend tenga una conexión válida a MySQL. El cliente consulta `health` y el catálogo, y vuelve a comprobar la conexión al reabrir la app y periódicamente.

En Windows PowerShell, el archivo de variables de ejemplo se puede copiar así:

```powershell
Copy-Item .env.example .env
```

En macOS o Linux:

```bash
cp .env.example .env
```

Las notificaciones de pedidos conectados las gestiona el backend. Las compras locales no se envían por correo ni se transmiten al backend.

## 🧭 Recorrido de demostración

1. Abrir la app y pulsar **Explorar catálogo**.
2. Recorrer el catálogo y probar búsqueda, categorías y filtros.
3. Abrir un producto para consultar sus detalles, elegir opciones y añadirlo al carrito.
4. En **Mi cuenta**, registrar un cliente (se requiere una imagen de documento legible) o iniciar sesión.
5. Con el backend conectado y una cuenta de cliente, cotizar y registrar un pedido desde el carrito.
6. Desconectar el backend, explorar la copia local y guardar una compra demostrativa; queda en el dispositivo y no se sincroniza al reconectar.
7. Restaurar el backend: el catálogo del servidor reemplaza la vista activa, mientras los pedidos locales siguen separados del historial remoto.
8. Marcar productos como favoritos y abrir el asistente para consultar su nombre, precio o descripción.
9. En **Sensores**, probar el movimiento real en un dispositivo compatible o la simulación web; completar el reto para desbloquear `BRILLO10`.
Usa información ficticia durante las demostraciones. Los pagos con tarjeta y PSE son simulaciones sin cobro.

---

## 📦 Conexión y almacenamiento local

- **Backend disponible:** el catálogo visible se obtiene del API PHP y su copia de lectura se guarda en SQLite en Android/iOS.
- **Backend no disponible:** la app usa los productos guardados en la base local. Los cambios hechos en este modo no se suben al servidor al reconectar.
- **Pedidos locales:** la compra demostrativa se conserva en una clave local independiente. No se envía al backend ni por correo y nunca se mezcla con los pedidos remotos.
- **Reconexión:** cuando el backend vuelve a responder, la app cambia al catálogo del servidor; la copia local aislada se conserva para el siguiente periodo sin conexión.
- **Sesión:** el token se guarda en SecureStore en Android/iOS y AsyncStorage en web. Cerrar sesión intenta revocarlo en el backend y lo elimina del dispositivo incluso si el servidor no responde.
- **Web de Expo:** usa AsyncStorage para conservar la copia local; SQLite se usa en Android/iOS.
- **Favoritos:** se guardan en el dispositivo y no se sincronizan con el backend.
- **Carrito:** permanece en memoria durante la sesión actual.
- **Cupones móviles:** `BIENVENIDA` descuenta 5 % y `BRILLO10` descuenta 10 % cuando se completa el reto; el backend valida el código y calcula el importe sobre el subtotal autoritativo.
- **Paneles por rol:** las cuentas con rol `admin` o `repartidor` ven sus operaciones conectadas al backend; no se habilitan cambios administrativos en modo local.

---

## 🧠 Asistente y sensores

### Asistente de joyería

El asistente es un clasificador local didáctico, no un modelo generativo ni un servicio externo. Normaliza la pregunta y compara sus palabras con ejemplos para identificar si se consulta el **nombre**, **precio** o **descripción**. Si la intención es ambigua, permite escoger el campo manualmente. Las puntuaciones muestran similitud, no una probabilidad de certeza.

### Reto de brillo

En Android o iOS, la pantalla de sensores puede utilizar el acelerómetro si el dispositivo concede el permiso y dispone del sensor. En navegador se utiliza el arrastre para simular la inclinación. El reto visual cuenta los destellos y desbloquea el cupón `BRILLO10`.

---

## ✉️ Notificaciones

Las notificaciones de pedidos conectados se generan en el backend PHP. Las compras locales no salen del dispositivo, incluidos los correos. No se configura EmailJS para el checkout móvil.

---

## 🧰 Tecnologías

- React 19, React Native 0.88 y TypeScript.
- Expo SDK 58 y React Native Web.
- Expo SQLite para la copia local móvil; AsyncStorage e IndexedDB para persistencia web.
- Expo Camera e Image Picker para cámara y galería.
- Expo Sensors para el acelerómetro.
- Expo File System y Sharing para guardar y compartir recibos.
- Expo SecureStore para el token de sesión en Android/iOS; AsyncStorage en web.
- React Native Safe Area Context para respetar el área de navegación del sistema.

## 🗂️ Estructura del proyecto

```text
movil/
├── App.tsx                    # Estado global, navegación, catálogo, compra y persistencia
├── ExploracionCamara.tsx      # Permisos, cámara/galería y formulario de producto
├── AsistenteIA.tsx            # Interfaz del asistente local
├── ConserjePHP.tsx            # Chat conectado al conserje PHP
├── servicioBackend.ts         # Salud del backend y catálogo
├── almacenLocal.ts            # Copia de datos local en SQLite
├── modeloIA.js                # Normalización, similitud y clasificación
├── modeloIA.d.ts              # Tipos TypeScript del clasificador
├── validacionesCompra.ts      # Validaciones puras del checkout
├── tokenStorage.native.ts     # Token de sesión en SecureStore
├── tokenStorage.ts            # Adaptador web del token
├── CuentaCliente.tsx          # Registro KYC, login e historial de pedidos
├── PanelAdministrador.tsx     # Resumen, pedidos y catálogo administrativo
├── PanelRepartidor.tsx        # Entregas, checklist de calidad y evidencia
├── index.ts                   # Entrada y registro de la aplicación Expo
├── app.json                   # Configuración de Expo y permisos
├── package.json               # Dependencias y comandos npm
├── .env.example               # Plantilla de configuración sin credenciales
├── assets/                    # Iconos y recursos de la app
└── public/                    # Plantilla, manifest e iconos para web
```

## 🧪 Comprobaciones

Desde la carpeta `movil`:

```powershell
npx tsc --noEmit
npx expo export --platform web
npx expo export --platform android
```

La primera orden comprueba los tipos TypeScript; las otras dos comprueban los bundles web y Android de Expo.

## 🎨 Diseño y permisos

La interfaz móvil comparte con la web la paleta crema, tinta y oro. Los formularios y paneles operativos se desplazan al abrir el teclado; Android usa el modo `resize`, el conserje mantiene el campo de mensaje sobre el teclado y la navegación inferior respeta el área segura de los botones del sistema. El botón Atrás de Android vuelve desde las vistas abiertas y no cierra la app desde el catálogo.

- **Cámara/galería:** el sistema solicita permiso al registrar productos o seleccionar fotos.
- **Acelerómetro:** disponible en dispositivos compatibles; la versión web usa simulación.
- **Persistencia local:** SQLite guarda la copia del catálogo en Android/iOS; los registros creados sin backend permanecen aislados y no se sincronizan después.

## ✅ Alcance de la entrega

- Aplicación de catálogo lista para ejecutar en móvil y web.
- Registro, edición y eliminación de productos únicamente en el catálogo local aislado.
- Copia local del catálogo y detección de disponibilidad del backend.
- Registro/login de clientes y pedidos conectados a PHP, incluidos descuentos validados por el servidor.
- Paneles móviles conectados para administración y repartidores.
- Pedidos locales demostrativos persistidos por separado, sin sincronización ni envío de correo.
- Favoritos, carrito, cotización del servidor y recibo.
- Asistente de clasificación local y experiencia de sensores con simulación web.

## ⚠️ Limitaciones conocidas

- Tarjeta y PSE son demostrativos y el backend no cuenta con una pasarela bancaria; no se procesan transacciones reales. La contraentrega se registra como pendiente.
- El checkout conectado requiere productos con IDs numéricos del catálogo PHP, una sesión de cliente y un departamento válido. El backend define los precios, seguro y envío definitivos.
- La compra offline es una demostración local guardada en la base aislada; no crea una orden en el backend y no se sincroniza al reconectar.
- El diseño móvil todavía no tiene paridad visual completa con todas las pantallas de la web.
- El acelerómetro físico se utiliza en dispositivos compatibles; en web, la inclinación se simula con el cursor.
- La vista 3D es una rotación simulada de una imagen 2D y el recibo se genera como archivo de texto `.txt`, no como PDF.

El repositorio contiene el código fuente, configuración y documentación de la entrega. No se incluyen dependencias instaladas, compilaciones generadas ni archivos `.env` locales.

El informe PDF de entrega se conserva localmente, pero está excluido por el `.gitignore` de la raíz. No incluyas documentos de identidad, datos de prueba privados, claves ni tokens en el repositorio.
