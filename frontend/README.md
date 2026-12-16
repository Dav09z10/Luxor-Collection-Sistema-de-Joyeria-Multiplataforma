# Tienda web — Luxor Collection

Aplicación web de la tienda construida con React, Vite y JavaScript. Consume el API PHP del proyecto y no se conecta directamente a la base de datos.

## Requisitos

- Node.js compatible con Vite 5.
- npm.
- El backend PHP activo si se van a probar funciones conectadas.

## Configuración y ejecución

Desde la carpeta `frontend`:

```powershell
Copy-Item .env.example .env
npm ci
npm run dev
```

Por defecto, Vite inicia el sitio en `http://localhost:5173`. La dirección del API se configura mediante `VITE_API_BASE_URL`; en desarrollo debe apuntar al punto de entrada `backend/public/api/index.php`, por ejemplo:

```dotenv
VITE_API_BASE_URL=http://localhost:8000/api/index.php
```

Una variable `VITE_*` forma parte del código entregado al navegador. No la uses para almacenar claves privadas, contraseñas, tokens ni credenciales de proveedores.

## Comandos

```powershell
npm run dev
npm run build
npm run preview
```

`npm run build` genera los archivos estáticos en `dist/`. `npm run preview` sirve localmente esa compilación para revisión; no sustituye un servidor de producción.

## Organización

- `src/App.jsx` y `src/main.jsx`: arranque y composición de la aplicación.
- `src/pages/`: páginas de catálogo, cuenta, compra y áreas operativas.
- `src/components/`: componentes reutilizables de interfaz.
- `src/contexts/`: estado compartido de sesión y carrito.
- `src/services/api.js`: cliente HTTP para el backend.
- `public/`: recursos estáticos.

La arquitectura y los contratos compartidos están en [`../DOCUMENTACION_TECNICA.md`](../DOCUMENTACION_TECNICA.md). Las variables de entorno locales y las compilaciones no se deben versionar.
