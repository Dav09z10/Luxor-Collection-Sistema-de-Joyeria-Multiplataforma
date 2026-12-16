import type { Categoria, Producto } from './App';
import Constants from 'expo-constants';
import { Platform } from 'react-native';
import { clearAccessToken, readAccessToken, writeAccessToken } from './tokenStorage';

function discoverDevelopmentApiUrl(): string {
  if (!__DEV__) return '';
  if (Platform.OS === 'web') return 'http://localhost:8000/api/index.php';

  const hostUri = Constants.expoConfig?.hostUri;
  const host = hostUri?.trim().replace(/:\d+$/, '');
  return host ? `http://${host}:8000/api/index.php` : '';
}

const API_BASE_URL = (
  process.env.EXPO_PUBLIC_API_BASE_URL?.trim() || discoverDevelopmentApiUrl()
).replace(/\?$/, '');
const API_ROOT = API_BASE_URL.replace(/\/api\/index\.php.*$/i, '').replace(/\/index\.php.*$/i, '');
const REQUEST_TIMEOUT_MS = 8000;

type BackendProduct = {
  id: number | string;
  sku?: string | null;
  nombre?: string | null;
  descripcion?: string | null;
  precio?: number | string | null;
  categoria?: string | null;
  material?: string | null;
  stock?: number | string | null;
  imagen_url?: string | null;
  tallas?: unknown;
  tallas_json?: unknown;
  mililitros?: unknown;
  mililitros_json?: unknown;
  piramide?: unknown;
  piramide_json?: unknown;
  piramide_olfativa?: unknown;
};

export type OrdenOperativaBackend = {
  id: number;
  numero_orden: string;
  estado: string;
  estado_pago: string;
  total: number | string;
  metodo_pago: string;
  fecha_creacion?: string;
  cliente?: string;
  email?: string;
  telefono?: string;
  ciudad?: string;
  departamento_envio?: string;
  direccion?: string;
  producto_nombre?: string;
  cantidad?: number;
  producto_id?: number;
  numero_guia?: string;
  guia_transporte?: string;
  prioridad_envio?: string;
  dias_entrega?: number;
  fecha_entrega_estimada?: string;
  repartidor_id?: number | null;
  evidencia_entrega?: string | null;
  fecha_entrega_confirmada?: string | null;
  pago_recibido_en?: string | null;
  pago_recibido_por?: number | null;
  subtotal?: number | string;
  descuento?: number | string;
  seguro_transporte?: number | string;
  flete?: number | string;
  precio_unitario?: number | string;
  items?: Array<{
    producto_id?: number;
    nombre?: string;
    cantidad?: number;
    precio_unitario?: number | string;
    subtotal?: number | string;
  }>;
  calidad_items?: unknown;
  calidad_comentarios?: string | null;
  calidad_aprobado?: boolean | number | null;
  calidad_fecha?: string | null;
};

export type ProductoAdminBackend = {
  id: number;
  sku: string;
  nombre: string;
  material: string;
  precio: number | string;
  stock: number | string;
  descripcion?: string;
  categoria?: string;
  activo?: number | string;
};

export type ResumenAdminBackend = {
  kpis: {
    ventas_hoy: number;
    pedidos_hoy: number;
    entregados_hoy: number;
    pedidos_pendientes: number;
    stock_critico: number;
    alertas_pendientes: number;
    clientes: number;
    kyc_pendientes: number;
  };
  ultimas_ordenes: Array<{ id: number; estado: string; total: number; cliente?: string }>;
};

function requireApiUrl(): string {
  if (!API_BASE_URL) {
    throw new Error('Configura EXPO_PUBLIC_API_BASE_URL con la URL del API PHP.');
  }
  return API_BASE_URL;
}

function buildUrl(action: string, params: Record<string, string | number> = {}): string {
  const query = new URLSearchParams({ action });
  for (const [key, value] of Object.entries(params)) query.set(key, String(value));
  return `${requireApiUrl()}?${query.toString()}`;
}

async function request<T>(
  action: string,
  options: { method?: 'GET' | 'POST'; body?: unknown; params?: Record<string, string | number>; authenticated?: boolean } = {},
): Promise<T> {
  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), REQUEST_TIMEOUT_MS);
  try {
    const token = options.authenticated ? await readAccessToken() : null;
    if (options.authenticated && !token) throw new Error('Inicia sesión para continuar.');
    const headers: Record<string, string> = {};
    if (options.body !== undefined) headers['Content-Type'] = 'application/json';
    if (token) headers.Authorization = `Bearer ${token}`;
    const response = await fetch(buildUrl(action, options.params), {
      method: options.method || 'GET',
      headers,
      body: options.body === undefined ? undefined : JSON.stringify(options.body),
      signal: controller.signal,
    });
    const text = await response.text();
    let payload: unknown;
    try {
      payload = text ? JSON.parse(text) : {};
    } catch {
      throw new Error('El backend devolvió una respuesta que no es JSON válido.');
    }
    if (!payload || typeof payload !== 'object' || Array.isArray(payload)) {
      throw new Error('El backend devolvió una respuesta JSON con formato inesperado.');
    }
    if (!response.ok) {
      const body = payload && typeof payload === 'object' && !Array.isArray(payload)
        ? payload as Record<string, unknown>
        : {};
      const message = typeof body.error === 'string'
        ? body.error
        : typeof body.message === 'string'
          ? body.message
          : `El backend respondió ${response.status}.`;
      throw new Error(message);
    }
    return payload as T;
  } catch (error) {
    if (error instanceof Error && error.name === 'AbortError') {
      throw new Error('El backend no respondió dentro del tiempo esperado.');
    }
    throw error;
  } finally {
    clearTimeout(timeout);
  }
}

async function requestForm<T>(action: string, body: FormData): Promise<T> {
  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), 30000);
  try {
    const token = await readAccessToken();
    if (!token) throw new Error('Inicia sesión para continuar.');
    const response = await fetch(buildUrl(action), {
      method: 'POST',
      headers: { Authorization: `Bearer ${token}` },
      body,
      signal: controller.signal,
    });
    const text = await response.text();
    let payload: unknown;
    try {
      payload = text ? JSON.parse(text) : {};
    } catch {
      throw new Error('El backend devolvió una respuesta que no es JSON válido.');
    }
    if (!payload || typeof payload !== 'object' || Array.isArray(payload)) {
      throw new Error('El backend devolvió una respuesta JSON con formato inesperado.');
    }
    if (!response.ok) {
      const bodyResult = payload as Record<string, unknown>;
      throw new Error(typeof bodyResult.error === 'string' ? bodyResult.error : `El backend respondió ${response.status}.`);
    }
    return payload as T;
  } catch (error) {
    if (error instanceof Error && error.name === 'AbortError') {
      throw new Error('El backend no respondió dentro del tiempo esperado.');
    }
    throw error;
  } finally {
    clearTimeout(timeout);
  }
}

function normalizeCategory(value: string | null | undefined): Categoria {
  const category = (value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  if (category.includes('cadena') || category.includes('collar')) return 'Cadena';
  if (category.includes('pulsera')) return 'Pulsera';
  if (category.includes('arete')) return 'Aretes';
  if (category.includes('reloj')) return 'Reloj';
  if (category.includes('perfume') || category.includes('fragancia')) return 'Perfume';
  return 'Anillo';
}

function formatPrice(value: number | string | null | undefined): string {
  const price = Number(value) || 0;
  return `$ ${Math.round(price).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.')}`;
}

function resolveImageUrl(path: string | null | undefined): string | undefined {
  if (!path) return undefined;
  if (/^https?:\/\//i.test(path)) return path;
  if (path.startsWith('/storage/')) {
    const filename = path.split('/').pop();
    return `${requireApiUrl()}?action=imagen&dir=productos&file=${encodeURIComponent(filename || '')}`;
  }
  return `${API_ROOT}${path.startsWith('/') ? path : `/${path}`}`;
}

function parseStringList(value: unknown): string[] | undefined {
  let parsed = value;
  if (typeof parsed === 'string') {
    const source = parsed;
    try {
      parsed = JSON.parse(source);
    } catch {
      parsed = source.split(',').map((item) => item.trim());
    }
  }
  if (!Array.isArray(parsed)) return undefined;
  const values: unknown[] = parsed;
  const items = values.filter((item: unknown): item is string => typeof item === 'string').map((item) => item.trim()).filter(Boolean);
  return items.length > 0 ? items : undefined;
}

function parsePyramid(value: unknown): { salida: string[]; corazon: string[]; fondo: string[] } | undefined {
  let parsed = value;
  if (typeof parsed === 'string') {
    try {
      parsed = JSON.parse(parsed);
    } catch {
      return undefined;
    }
  }
  if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return undefined;
  const pyramid = parsed as Record<string, unknown>;
  const salida = parseStringList(pyramid.salida);
  const corazon = parseStringList(pyramid.corazon);
  const fondo = parseStringList(pyramid.fondo);
  return salida && corazon && fondo ? { salida, corazon, fondo } : undefined;
}

const TALLAS_ANILLO = ['14', '15', '16', '17', '18', '19', '20', '21'];
const LARGOS_CADENA = ['35 cm', '40 cm', '45 cm', '50 cm', '60 cm'];
const TALLAS_PULSERA = ['16 cm', '17 cm', '18 cm', '19 cm', '20 cm'];
const PIRAMIDES_POR_SKU: Record<string, { salida: string[]; corazon: string[]; fondo: string[] }> = {
  'PERFUME-CALVIN-001': {
    salida: ['Fresia', 'Mandarina', 'Salvia'],
    corazon: ['Lirio blanco', 'Caléndula'],
    fondo: ['Sándalo', 'Pachulí', 'Ámbar'],
  },
  'PERFUME-CREED-001': {
    salida: ['Piña tropical', 'Bergamota', 'Grosella negra', 'Manzana'],
    corazon: ['Rosa búlgara', 'Jazmín', 'Abedul', 'Pachulí'],
    fondo: ['Vainilla', 'Ámbar', 'Musgo de roble', 'Almizcle'],
  },
  'PERFUME-CHANEL-001': {
    salida: ['Pomelo', 'Jengibre', 'Limón', 'Aldehídos'],
    corazon: ['Jazmín', 'Nuez moscada', 'Iris', 'Pimienta'],
    fondo: ['Sándalo', 'Cedro', 'Ámbar', 'Vainilla'],
  },
  'PERFUME-DIOR-001': {
    salida: ['Bergamota', 'Pimienta', 'Pomelo'],
    corazon: ['Lavanda', 'Pimienta rosada', 'Geranio', 'Vetiver'],
    fondo: ['Ambroxan', 'Cedro', 'Laboratorio', 'Pachulí'],
  },
  'PERFUME-JPG-001': {
    salida: ['Menta', 'Artemisa', 'Cardamomo', 'Bergamota'],
    corazon: ['Comino', 'Naranja', 'Lavanda', 'Canela'],
    fondo: ['Vainilla', 'Ámbar', 'Cedro', 'Musgo de roble'],
  },
  'PERFUME-TOM-001': {
    salida: ['Hoja de tabaco', 'Especias', 'Fruta seca'],
    corazon: ['Vainilla', 'Cacao', 'Miel', 'Hoja de laurel'],
    fondo: ['Madera de oud', 'Resinas', 'Haba tonka', 'Almizcle'],
  },
  'PERFUME-TOM-FORD-001': {
    salida: ['Jengibre', 'Especias'],
    corazon: ['Hoja de tabaco', 'Cacao', 'Fruta seca'],
    fondo: ['Vainilla', 'Haba tonka', 'Madera dulce'],
  },
  'PERFUME-MUGLER-001': {
    salida: ['Jazmín sambac'],
    corazon: ['Cashmeran'],
    fondo: ['Ámbar blanco'],
  },
  'PERFUME-VERSACE-001': {
    salida: ['Naranja amarga', 'Mandarina', 'Limón', 'Pimienta negra'],
    corazon: ['Romero', 'Madera de pimienta', 'Geranio', 'Rosa'],
    fondo: ['Cedro', 'Pachulí', 'Vetiver', 'Vainilla', 'Haba tonka'],
  },
  'PERFUME-YSL-001': {
    salida: ['Lavanda'],
    corazon: ['Flor de azahar'],
    fondo: ['Almizcle', 'Vainilla'],
  },
};

const MILILITROS_POR_SKU: Record<string, string[]> = {
  'PERFUME-CALVIN-001': ['100 ml'],
  'PERFUME-CREED-001': ['100 ml'],
  'PERFUME-CHANEL-001': ['100 ml'],
  'PERFUME-DIOR-001': ['100 ml'],
  'PERFUME-JPG-001': ['75 ml'],
  'PERFUME-TOM-001': ['50 ml'],
  'PERFUME-TOM-FORD-001': ['50 ml'],
  'PERFUME-MUGLER-001': ['60 ml'],
  'PERFUME-VERSACE-001': ['100 ml'],
  'PERFUME-YSL-001': ['50 ml'],
};

function mapProduct(row: BackendProduct): Producto {
  const categoria = normalizeCategory(row.categoria);
  const sku = row.sku || '';
  const tallas = parseStringList(row.tallas ?? row.tallas_json)
    || (categoria === 'Anillo' ? TALLAS_ANILLO
      : categoria === 'Cadena' ? LARGOS_CADENA
        : categoria === 'Pulsera' ? TALLAS_PULSERA : undefined);
  const piramide = parsePyramid(row.piramide ?? row.piramide_json ?? row.piramide_olfativa)
    || PIRAMIDES_POR_SKU[sku];
  const mililitros = parseStringList(row.mililitros ?? row.mililitros_json)
    || MILILITROS_POR_SKU[sku];
  return {
    id: String(row.id),
    nombre: row.nombre || 'Producto',
    descripcion: row.descripcion || '',
    precio: formatPrice(row.precio),
    categoria,
    tallas,
    mililitros,
    piramide,
    material: row.material || undefined,
    imagenUri: resolveImageUrl(row.imagen_url),
    sku: sku || undefined,
    stock: Number(row.stock) || 0,
  };
}

export async function checkBackendHealth(): Promise<void> {
  const result = await request<{ ok?: boolean }>('health');
  if (!result.ok) throw new Error('El backend no confirmó su estado operativo.');
}

export async function fetchProducts(): Promise<Producto[]> {
  const products: Producto[] = [];
  let page = 1;
  let total = Number.POSITIVE_INFINITY;
  while (products.length < total) {
    const result = await request<{ data?: BackendProduct[]; total?: number }>('productos', {
      params: { page, per_page: 100 },
    });
    const rows = Array.isArray(result.data) ? result.data : [];
    products.push(...rows.map(mapProduct));
    total = Number(result.total) || rows.length;
    if (rows.length === 0) break;
    page += 1;
  }
  return products;
}

export async function consultarConserje(
  mensaje: string,
  solicitud: unknown = null,
): Promise<{ respuesta: string; productos?: BackendProduct[]; solicitud?: unknown; tema?: string }> {
  const result = await request<{
    data?: { respuesta: string; productos?: BackendProduct[]; solicitud?: unknown; tema?: string };
  }>('conserje/consultar', {
    method: 'POST',
    body: { mensaje, solicitud },
  });
  if (!result.data?.respuesta) throw new Error('El conserje no devolvió una respuesta válida.');
  return result.data;
}

export type SesionCliente = {
  id: number;
  email: string;
  nombre: string;
  rol: 'cliente' | 'admin' | 'repartidor' | string;
};

export type OrdenCliente = {
  id: number;
  numero_orden?: string;
  estado?: string;
  estado_pago?: string;
  metodo_pago?: string;
  total?: number | string;
  producto_id?: number;
  cliente?: string;
  telefono?: string;
  ciudad?: string;
  departamento_envio?: string;
  direccion?: string;
  guia_transporte?: string;
  prioridad_envio?: string;
  dias_entrega?: number;
  fecha_entrega_estimada?: string;
  fecha_creacion?: string;
  creado_en?: string;
};

export type EventoRastreoBackend = {
  id: number;
  orden_id: number;
  estado: string;
  descripcion: string;
  fecha: string;
};

export type ResultadoPedidoBackend = {
  orden_id: number;
  numero_orden: string;
  estado: string;
  estado_pago: string;
  subtotal: number;
  descuento: number;
  cupon_codigo: string | null;
  seguro: number;
  envio: number;
  total: number;
  correo_cliente_estado?: string;
  detalle?: DetalleCotizacion[];
};

export type DetalleCotizacion = {
  producto_id: number;
  nombre: string;
  cantidad: number;
  precio_unitario: number;
  subtotal: number;
};

export type CotizacionBackend = {
  detalle: DetalleCotizacion[];
  subtotal: number;
  seguro: number;
  envio: number;
  total: number;
};

function mapearItemsPedido(items: Array<{ productoId: string; cantidad: number }>): Array<{ producto_id: number; cantidad: number }> {
  return items.map((item) => {
    const productoId = Number(item.productoId);
    if (!Number.isInteger(productoId) || productoId <= 0 || !Number.isInteger(item.cantidad) || item.cantidad <= 0) {
      throw new Error('El carrito contiene un producto no válido para crear un pedido en línea.');
    }
    return { producto_id: productoId, cantidad: item.cantidad };
  });
}

function normalizarDetalleCotizacion(value: unknown): DetalleCotizacion[] {
  if (!Array.isArray(value)) throw new Error('El backend devolvió un detalle de pedido no válido.');
  return value.map((item) => {
    if (!item || typeof item !== 'object' || Array.isArray(item)) {
      throw new Error('El backend devolvió una línea de pedido no válida.');
    }
    const linea = item as Record<string, unknown>;
    const productoId = Number(linea.producto_id);
    const cantidad = Number(linea.cantidad);
    const precio = Number(linea.precio_unitario);
    const subtotal = Number(linea.subtotal);
    if (!Number.isInteger(productoId) || productoId <= 0
      || !Number.isInteger(cantidad) || cantidad <= 0
      || !Number.isFinite(precio) || precio < 0
      || !Number.isFinite(subtotal) || subtotal < 0
      || typeof linea.nombre !== 'string') {
      throw new Error('El backend devolvió datos de producto no válidos.');
    }
    return {
      producto_id: productoId,
      nombre: linea.nombre,
      cantidad,
      precio_unitario: precio,
      subtotal,
    };
  });
}

export async function cotizarCarritoBackend(items: Array<{ productoId: string; cantidad: number }>): Promise<CotizacionBackend> {
  const result = await request<{ ok?: boolean; data?: CotizacionBackend; error?: string }>('carrito/cotizar', {
    method: 'POST',
    body: { items: mapearItemsPedido(items) },
  });
  const quote = result.data;
  if (!result.ok || !quote) {
    throw new Error(result.error || 'El backend no devolvió una cotización válida.');
  }
  const subtotal = Number(quote.subtotal);
  const seguro = Number(quote.seguro);
  const envio = Number(quote.envio);
  const total = Number(quote.total);
  if (![subtotal, seguro, envio, total].every((valor) => Number.isFinite(valor) && valor >= 0)) {
    throw new Error('El backend devolvió importes de cotización no válidos.');
  }
  return { detalle: normalizarDetalleCotizacion(quote.detalle), subtotal, seguro, envio, total };
}

export async function iniciarSesionBackend(email: string, password: string): Promise<SesionCliente> {
  const result = await request<{
    success?: boolean;
    usuario_id?: number | string;
    email?: string;
    nombre?: string;
    rol?: string;
    token?: string;
    error?: string;
  }>('auth/login', {
    method: 'POST',
    body: { email, password },
  });

  const id = Number(result.usuario_id);
  if (!result.success || !result.token || !Number.isInteger(id) || id <= 0 || !result.email || !result.nombre || !result.rol) {
    throw new Error(result.error || 'El servidor no entregó una sesión válida.');
  }

  await writeAccessToken(result.token);
  return { id, email: result.email, nombre: result.nombre, rol: result.rol };
}

export async function registrarClienteBackend(input: {
  nombre: string;
  email: string;
  password: string;
  tipoDocumento: 'CC' | 'CE' | 'PA' | 'NIT';
  numeroDocumento: string;
  documento: Blob | { uri: string; name: string; type: string };
  nombreArchivo: string;
}): Promise<SesionCliente> {
  const formData = new FormData();
  formData.append('nombre', input.nombre);
  formData.append('email', input.email);
  formData.append('password', input.password);
  formData.append('rol', 'cliente');
  formData.append('tipo_documento', input.tipoDocumento);
  formData.append('numero_documento', input.numeroDocumento);
  if ('uri' in input.documento) {
    const nativeFormData = formData as FormData & {
      append(name: string, value: { uri: string; name: string; type: string }): void;
    };
    nativeFormData.append('documento', input.documento);
  } else {
    formData.append('documento', input.documento, input.nombreArchivo);
  }

  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), 60000);
  try {
    const response = await fetch(buildUrl('auth/registro'), {
      method: 'POST',
      body: formData,
      signal: controller.signal,
    });
    const text = await response.text();
    let parsed: unknown;
    try {
      parsed = text ? JSON.parse(text) : {};
    } catch {
      throw new Error('El backend devolvió una respuesta que no es JSON válido.');
    }
    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
      throw new Error('El backend devolvió una respuesta JSON con formato inesperado.');
    }
    const result = parsed as {
      success?: boolean;
      usuario_id?: number | string;
      email?: string;
      nombre?: string;
      rol?: string;
      token?: string;
      error?: string;
    };
    if (!response.ok) throw new Error(result.error || `El backend respondió ${response.status}.`);

    const id = Number(result.usuario_id);
    if (!result.success || !result.token || !Number.isInteger(id) || id <= 0 || !result.email || !result.nombre || result.rol !== 'cliente') {
      throw new Error(result.error || 'El servidor no entregó una sesión válida al registrar la cuenta.');
    }
    await writeAccessToken(result.token);
    return { id, email: result.email, nombre: result.nombre, rol: 'cliente' };
  } catch (error) {
    if (error instanceof Error && error.name === 'AbortError') {
      throw new Error('El backend no respondió dentro del tiempo esperado.');
    }
    throw error;
  } finally {
    clearTimeout(timeout);
  }
}

export async function cerrarSesionBackend(): Promise<void> {
  try {
    await request<{ success?: boolean }>('auth/logout', { method: 'POST', body: {}, authenticated: true });
  } finally {
    await clearAccessToken();
  }
}

export async function listarOrdenesCliente(): Promise<OrdenCliente[]> {
  const result = await request<{ ok?: boolean; data?: OrdenCliente[] }>('ordenes', { authenticated: true });
  if (!result.ok || !Array.isArray(result.data)) {
    throw new Error('El backend devolvió una lista de pedidos no válida.');
  }
  return result.data;
}

export async function obtenerRastreoOrdenBackend(ordenId: number): Promise<EventoRastreoBackend[]> {
  const result = await request<{ ok?: boolean; data?: EventoRastreoBackend[] }>('rastreo/orden', {
    authenticated: true,
    params: { orden_id: ordenId },
  });
  if (!result.ok || !Array.isArray(result.data)) {
    throw new Error('El backend devolvió un historial de seguimiento no válido.');
  }
  return result.data;
}

export async function descargarFacturaPdfBackend(ordenId: number): Promise<Blob> {
  const token = await readAccessToken();
  if (!token) throw new Error('Inicia sesión para descargar la factura.');
  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), 30000);
  try {
    const response = await fetch(buildUrl('ordenes/factura', { id: ordenId }), {
      headers: { Authorization: `Bearer ${token}` },
      signal: controller.signal,
    });
    if (!response.ok) {
      const body = await response.text();
      let message = 'No se pudo descargar la factura PDF.';
      try {
        const payload = JSON.parse(body) as { error?: string; message?: string };
        message = payload.error || payload.message || message;
      } catch {
        if (body.trim()) message = body.trim();
      }
      throw new Error(message);
    }
    const contentType = response.headers.get('content-type') || '';
    if (!contentType.toLowerCase().includes('application/pdf')) {
      throw new Error('El backend no devolvió una factura PDF válida.');
    }
    return await response.blob();
  } catch (error) {
    if (error instanceof Error && error.name === 'AbortError') {
      throw new Error('El backend tardó demasiado en generar la factura PDF.');
    }
    throw error;
  } finally {
    clearTimeout(timeout);
  }
}

export async function obtenerResumenAdminBackend(): Promise<ResumenAdminBackend> {
  const result = await request<{ ok?: boolean; data?: ResumenAdminBackend }>('dashboard/resumen', { authenticated: true });
  if (!result.ok || !result.data?.kpis) throw new Error('El backend devolvió un resumen administrativo no válido.');
  return result.data;
}

export async function listarOrdenesAdminBackend(): Promise<OrdenOperativaBackend[]> {
  const result = await request<{ ok?: boolean; data?: OrdenOperativaBackend[] }>('ordenes', {
    authenticated: true,
    params: { per_page: 100 },
  });
  if (!result.ok || !Array.isArray(result.data)) throw new Error('El backend devolvió una lista de pedidos no válida.');
  return result.data;
}

export async function actualizarEstadoOrdenAdminBackend(input: {
  ordenId: number;
  estado: 'confirmado' | 'en_preparacion' | 'en_transito';
  descripcion: string;
}): Promise<void> {
  const result = await request<{ ok?: boolean; error?: string }>('rastreo/actualizar', {
    method: 'POST',
    authenticated: true,
    body: { orden_id: input.ordenId, estado: input.estado, descripcion: input.descripcion },
  });
  if (!result.ok) throw new Error(result.error || 'El backend no confirmó la actualización del pedido.');
}

export async function listarProductosAdminBackend(): Promise<ProductoAdminBackend[]> {
  const result = await request<{ ok?: boolean; data?: ProductoAdminBackend[] }>('productos/archivados', {
    authenticated: true,
    params: { per_page: 100 },
  });
  if (!result.ok || !Array.isArray(result.data)) throw new Error('El backend devolvió una lista de productos no válida.');
  return result.data;
}

export async function guardarProductoAdminBackend(
  input: Omit<ProductoAdminBackend, 'id' | 'activo'> & { id?: number },
): Promise<void> {
  const { id, ...producto } = input;
  const result = await request<{ ok?: boolean; id?: number; mensaje?: string; error?: string }>(
    id ? 'productos/actualizar' : 'productos',
    {
      method: 'POST',
      authenticated: true,
      body: { ...producto, peso_neto: 0, pureza: '', numero_serie: '', ...(id ? { id } : {}) },
    },
  );
  if (!result.ok) throw new Error(result.error || 'El backend no confirmó el guardado del producto.');
}

export async function cambiarArchivoProductoAdminBackend(id: number, restaurar: boolean): Promise<void> {
  const result = await request<{ ok?: boolean; error?: string }>(restaurar ? 'productos/restaurar' : 'productos/eliminar', {
    method: 'POST',
    authenticated: true,
    body: { id },
  });
  if (!result.ok) throw new Error(result.error || 'El backend no confirmó el cambio de visibilidad del producto.');
}

export async function listarPedidosRepartidorBackend(): Promise<OrdenOperativaBackend[]> {
  const result = await request<{ ok?: boolean; data?: OrdenOperativaBackend[] }>('repartidor/pedidos', { authenticated: true });
  if (!result.ok || !Array.isArray(result.data)) throw new Error('El backend devolvió una lista de entregas no válida.');
  return result.data;
}

export async function registrarEntregaRepartidorBackend(input: {
  ordenId: number;
  evidencia: Blob;
  nombreArchivo: string;
  checklist: { broches: boolean; limpieza: boolean; engaste: boolean; sellado: boolean };
  comentarios: string;
  pagoRecibido: boolean;
}): Promise<void> {
  const form = new FormData();
  form.append('orden_id', String(input.ordenId));
  form.append('items_revision', JSON.stringify(input.checklist));
  form.append('comentarios_revision', input.comentarios);
  form.append('pago_recibido', String(input.pagoRecibido));
  form.append('evidencia', input.evidencia, input.nombreArchivo);
  const result = await requestForm<{ ok?: boolean; error?: string }>('repartidor/entregar', form);
  if (!result.ok) throw new Error(result.error || 'El backend no confirmó la entrega.');
}

export async function crearPedidoBackend(input: {
  usuarioId: number;
  items: Array<{ productoId: string; cantidad: number }>;
  metodo: 'tarjeta' | 'pse' | 'cod';
  prioridadEnvio: 'estandar' | 'prioritario' | 'express';
  cuponCodigo?: string;
  checkout: {
    nombre: string;
    email: string;
    telefono: string;
    direccion: string;
    ciudad: string;
    departamento: string;
  };
}): Promise<ResultadoPedidoBackend> {
  const items = mapearItemsPedido(input.items);
  const result = await request<ResultadoPedidoBackend & { ok?: boolean; error?: string }>('pagos/simular', {
    method: 'POST',
    authenticated: true,
    body: {
      usuario_id: input.usuarioId,
      items,
      metodo: input.metodo,
      prioridad_envio: input.prioridadEnvio,
      cupon_codigo: input.cuponCodigo,
      checkout: input.checkout,
    },
  });
  if (!result.ok || !result.orden_id || !result.numero_orden) {
    throw new Error(result.error || 'El backend no confirmó la creación del pedido.');
  }
  const subtotal = Number(result.subtotal);
  const descuento = Number(result.descuento);
  const seguro = Number(result.seguro);
  const envio = Number(result.envio);
  const total = Number(result.total);
  if (![subtotal, descuento, seguro, envio, total].every((valor) => Number.isFinite(valor) && valor >= 0)
    || descuento > subtotal) {
    throw new Error('El backend confirmó el pedido con importes no válidos; revisa Mi cuenta antes de reintentar.');
  }
  return {
    ...result,
    subtotal,
    descuento,
    seguro,
    envio,
    total,
    detalle: result.detalle === undefined ? undefined : normalizarDetalleCotizacion(result.detalle),
  };
}
