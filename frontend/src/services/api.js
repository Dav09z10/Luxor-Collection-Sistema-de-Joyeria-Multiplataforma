/**
 * Centraliza las solicitudes HTTP al backend, autenticaci?n, env?o de formularios y respuestas por dominio.
 */

export const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || "http://localhost:8000/api/index.php"

const STORAGE_TOKEN_KEY = "luxor.token"
const STORAGE_USER_KEY = "luxor.session"

export function getToken() {
  return window.sessionStorage.getItem(STORAGE_TOKEN_KEY)
}

export function setToken(token) {
  if (token) window.sessionStorage.setItem(STORAGE_TOKEN_KEY, token)
  else window.sessionStorage.removeItem(STORAGE_TOKEN_KEY)
}

export function getUser() {
  try {
    const raw = window.sessionStorage.getItem(STORAGE_USER_KEY)
    return raw ? JSON.parse(raw) : null
  } catch {
    return null
  }
}

export function setUser(user) {
  if (user) window.sessionStorage.setItem(STORAGE_USER_KEY, JSON.stringify(user))
  else window.sessionStorage.removeItem(STORAGE_USER_KEY)
}

function buildUrl(action, params = {}) {
  const clean = {}
  for (const [k, v] of Object.entries({ action, ...params })) {
    if (v !== undefined && v !== null && v !== "") clean[k] = v
  }
  const queryParams = new URLSearchParams(clean).toString()
  return `${API_BASE_URL}?${queryParams}`
}

function buildDirectApiUrl(path) {
  const apiRoot = API_BASE_URL.replace(/\/index\.php$/, "").replace(/\?$/, "")
  return `${apiRoot.replace(/\/$/, "")}/${path.replace(/^\//, "")}`
}

async function request(action, { method = "GET", body, params = {} } = {}) {
  const url = buildUrl(action, params)
  
  const headers = { "Content-Type": "application/json" }
  const token = getToken()
  if (token) headers.Authorization = `Bearer ${token}`

  const res = await fetch(url, {
    method,
    headers,
    body: body ? JSON.stringify(body) : undefined,
  })

  const text = await res.text()
  let data = {}
  try {
    data = text ? JSON.parse(text) : {}
  } catch {
    data = { raw: text }
  }

  if (!res.ok) {
    throw new Error(data.error || data.message || `Error ${res.status}`)
  }

  return data
}

async function requestForm(action, formData, { params = {} } = {}) {
  const url = buildUrl(action, params)
  const headers = {}
  const token = getToken()
  if (token) headers.Authorization = `Bearer ${token}`

  const res = await fetch(url, {
    method: "POST",
    headers,
    body: formData,
  })

  const text = await res.text()
  let data = {}
  try {
    data = text ? JSON.parse(text) : {}
  } catch {
    data = { raw: text }
  }

  if (!res.ok) {
    throw new Error(data.error || data.message || `Error ${res.status}`)
  }

  return data
}

function asArray(value) {
  if (Array.isArray(value)) return value
  if (Array.isArray(value?.items)) return value.items
  if (Array.isArray(value?.data)) return value.data
  return []
}

function unwrapData(data, fallback = null) {
  return data?.data ?? fallback
}

const API_ROOT = import.meta.env.VITE_API_BASE_URL?.replace(/\/index\.php.*$/, "") || "http://localhost:8000"
const SERVER_ROOT = (import.meta.env.VITE_API_BASE_URL || "http://localhost:8000/api/index.php")
  .replace(/\/api\/index\.php.*$/, "")
  .replace(/\/index\.php.*$/, "")
  .replace(/\/+$/, "") || "http://localhost:8000"

function resolveImagenUrl(url) {
  if (!url) return null
  if (url.startsWith("http")) return url
  if (url.startsWith("/storage/")) {
    return API_BASE_URL + "?action=imagen&dir=productos&file=" + encodeURIComponent(url.split("/").pop())
  }
  return SERVER_ROOT + url
}

function mapProductoFromBackend(p) {
  const imagenesPorSKU = {
    "ANILLO-ORO-001": "/images/anillo-diamante-solitario.jpg",
    "CADENA-ORO-001": "/images/cadena-eslabon-cubano.jpg",
    "RELOJ-ROLEX-001": "/images/rolex-datejust.jpg",
    "RELOJ-OMEGA-001": "/images/omega-seamaster.jpg",
    "PERFUME-CREED-001": "/images/creed-aventus.jpg",
    "PERFUME-CHANEL-001": "/images/perfume-chanel-n5.jpg",
    "PERFUME-DIOR-001": "/images/perfume-dior-sauvage.jpg",
    "PERFUME-JPG-001": "/images/perfume-jpg-lemale.jpg",
    "PERFUME-TOM-001": "/images/perfume-tom-ford-tv.jpg",
  }

  const volumenPorSKU = {
    "PERFUME-CREED-001": 100,
    "PERFUME-CHANEL-001": 100,
    "PERFUME-DIOR-001": 100,
    "PERFUME-JPG-001": 75,
    "PERFUME-TOM-001": 50,
  }

  const piramidesPorSKU = {
    "PERFUME-CREED-001": {
      salida: ["Pina tropical", "Bergamota", "Grosella negra", "Manzana"],
      corazon: ["Rosa bulgara", "Jazmin", "Abedul", "Pachuli"],
      fondo: ["Vainilla", "Ambar", "Musgo de roble", "Almizcle"],
      descripcion: "Una fragancia audaz y sofisticada que abre con una explosion de frutas tropicales, evoluciona hacia un corazon floral amaderado y se asienta en una base calida y persistente. Perfecta para el hombre que busca destacar.",
      personalidad: "Seguro de si mismo, carismatico, exitoso",
      ocasion: "Ideal para ocasiones especiales, cenas formales o la oficina",
    },
    "PERFUME-CHANEL-001": {
      salida: ["Pomelo", "Jengibre", "Limon", "Aldehidos"],
      corazon: ["Jazmin", "Nutmeg", "Iris", "Pimienta"],
      fondo: ["Sandalow", "Cedro", "Ambar", "Vainilla"],
      descripcion: "Una fragancia amaderada y aromatica que combina la frescura citrica con un corazon especiado y un fondo amaderado sensual. La esencia de la sofisticacion moderna.",
      personalidad: "Elegante, moderno, versatil",
      ocasion: "Perfecto para uso diario, oficina o cenas",
    },
    "PERFUME-DIOR-001": {
      salida: ["Bergamota", "Pimienta", "Pomelo"],
      corazon: ["Lavanda", "Pimienta rosada", "Geranio", "Vetiver"],
      fondo: ["Ambroxan", "Cedro", "Laboratorio", "Pachuli"],
      descripcion: "Una fragancia radicalmente fresca y potente. La bergamota de Calabria se encuentra con la pimienta de Sichuan para crear una apertura electrizante que evoluciona hacia un corazon aromatico y un fondo mineral y amaderado.",
      personalidad: "Audaz, libre, aventurero",
      ocasion: "Ideal para el dia a dia, viajes y ocasiones informales",
    },
    "PERFUME-JPG-001": {
      salida: ["Menta", "Artemisa", "Cardamomo", "Bergamota"],
      corazon: ["Comino", "Naranja", "Lavanda", "Canela"],
      fondo: ["Vainilla", "Ambar", "Cedro", "Musgo de roble"],
      descripcion: "Un clasico moderno que rompe esquemas con su frescura de menta y un corazon especiado, asentado en una base dulce de vainilla y ambar. Inconfundible y provocador.",
      personalidad: "Carismatico, seductor, original",
      ocasion: "Perfecto para citas, fiestas y noches especiales",
    },
    "PERFUME-TOM-001": {
      salida: ["Hoja de tabaco", "Especias", "Fruta seca"],
      corazon: ["Vainilla", "Cacao", "Miel", "Hoja de laurel"],
      fondo: ["Madera de oud", "Resinas", "Hebilla tonka", "Almizcle"],
      descripcion: "Una fragancia opulenta y envolvente que captura la esencia del lujo. El tabaco oscuro y la vainilla dulce se entrelazan con especias exoticas y maderas nobles para crear una experiencia olfativa inolvidable.",
      personalidad: "Sofisticado, poderoso, exclusivo",
      ocasion: "Reservado para galas, cenas de gala y momentos especiales",
    },
  }

  const imagenesPorCategoria = {
    "Anillos": "/images/anillo-oro-18k.jpg",
    "Cadenas": "/images/cadena-oro-18k.jpg",
    "Relojes": "/images/reloj-tag-heuer.jpg",
    "Perfumes": "/images/perfume-chanel-n5.jpg",
  }

  const categoria = p.categoria || "Anillos"
  const material = p.material || "Oro 18k"
  const stock = parseInt(p.stock) || 0

  return {
    id: String(p.id),
    activo: Number(p.activo ?? 1),
    sku: p.sku || "",
    nombre: p.nombre || "",
    nombreCorto: p.nombre?.split(" - ")[0] || p.nombre || "",
    categoria,
    subcategoria: material,
    material,
    precio: parseFloat(p.precio) || 0,
    peso: parseFloat(p.peso_neto) || 0,
    stock,
    pureza: p.pureza || "",
    costoProduccion: parseFloat(p.costo_produccion) || 0,
    imagen: resolveImagenUrl(p.imagen_url) || imagenesPorSKU[p.sku] || (imagenesPorCategoria[categoria] || "/placeholder.svg"),
    envio: stock > 0 ? "hoy" : "manana",
    envioGratis: null,
    resenas: parseInt(p.resenas ?? p.total_resenas ?? 0) || 0,
    rating: parseFloat(p.rating ?? p.calificacion ?? 0) || 0,
    descripcion: p.descripcion || "",
    garantiaAutenticidad: true,
    volumen: volumenPorSKU[p.sku] || (categoria === "Perfumes" ? 100 : null),
    piramideOlfativa: piramidesPorSKU[p.sku] || null,
    recomendadoPara: piramidesPorSKU[p.sku]?.personalidad || null,
    fichaTecnica: {
      material: material,
      pureza: p.pureza || "",
      pesoAprox: `${p.peso_neto || 0} g`,
      numeroSerie: p.numero_serie || "",
      garantia: p.garantia || "",
    },
    tipoSelector: categoria === "Anillos" ? "talla" : categoria === "Cadenas" ? "largo" : "ninguno",
  }
}

export const authApi = {
  async login({ email, password }) {
    const data = await request("auth/login", {
      method: "POST",
      body: { email, password },
    })

    if ((data.success || data.usuario_id) && data.token) {
      const user = {
        id: data.usuario_id,
        email: data.email,
        name: data.nombre,
        role: data.rol,
      }
      const token = data.token
      setToken(token)
      setUser(user)
      return { token, user }
    }

    throw new Error(data.error || "El servidor no entregó una sesión válida.")
  },

  async register({ name, email, password, role = "cliente", tipoDocumento, numeroDocumento, documento }) {
    const formData = new FormData()
    formData.append("nombre", name)
    formData.append("email", email)
    formData.append("password", password)
    formData.append("rol", role)
    formData.append("tipo_documento", tipoDocumento || "")
    formData.append("numero_documento", numeroDocumento || "")
    if (documento) formData.append("documento", documento)
    const data = await requestForm("auth/registro", formData)

    if ((data.success || data.usuario_id) && data.token) {
      const user = {
        id: data.usuario_id,
        email: data.email || email,
        name: data.nombre || name,
        role: data.rol || role,
      }
      const token = data.token
      setToken(token)
      setUser(user)
      return { token, user, kycStatus: data.kyc_estado || null }
    }

    throw new Error(data.error || "El servidor no entregó una sesión válida.")
  },

  async logout() {
    try {
      await request("auth/logout", { method: "POST" })
    } catch {
    }
    setToken(null)
    setUser(null)
    return { ok: true }
  },
}

export const productsApi = {
  async list({ categoria, material, rangoPrecio, orden, busqueda, page = 1, perPage = 8, incluirArchivados = false } = {}) {
    const params = {}
    if (busqueda) params.busqueda = busqueda
    if (categoria) params.categoria = categoria
    if (material) params.material = material
    if (rangoPrecio && rangoPrecio.min !== undefined) params.precio_min = rangoPrecio.min
    if (rangoPrecio && rangoPrecio.max !== undefined) params.precio_max = rangoPrecio.max
    if (orden) params.orden = orden
    params.page = page
    params.per_page = perPage

    const data = await request(incluirArchivados ? "productos/archivados" : "productos", { method: "GET", params })

    if (!data.data) {
      return { items: [], total: 0, page, perPage }
    }

    const items = asArray(data.data).map(mapProductoFromBackend)
    const total = data.total ?? items.length
    return { items, total, page: data.page ?? page, perPage }
  },

  async get(id) {
    const data = await request("productos", { params: { id } })
    let payload = data.data ?? data
    // payload may be an array or a single object
    const row = Array.isArray(payload) ? payload[0] : payload
    if (row) return mapProductoFromBackend(row)
    return null
  },

  async create(producto) {
    const data = await request("productos", {
      method: "POST",
      body: {
        nombre: producto.nombre,
        sku: producto.sku,
        categoria: producto.categoria,
        material: producto.material,
        precio: producto.precio,
        stock: producto.stock,
        peso_neto: producto.peso_neto,
        pureza: producto.pureza,
        numero_serie: producto.numero_serie,
        descripcion: producto.descripcion,
      },
    })
    return data
  },

  async uploadImage(id, file) {
    const formData = new FormData()
    formData.append("id", id)
    formData.append("imagen", file)
    return requestForm("productos/subir-imagen", formData)
  },

  async update(id, producto) {
    const data = await request("productos/actualizar", {
      method: "POST",
      body: {
        id: id,
        nombre: producto.nombre,
        sku: producto.sku,
        categoria: producto.categoria,
        material: producto.material,
        precio: producto.precio,
        stock: producto.stock,
        peso_neto: producto.peso_neto,
        pureza: producto.pureza,
        numero_serie: producto.numero_serie,
        descripcion: producto.descripcion,
      },
    })
    return data
  },

  async delete(id) {
    const data = await request("productos/eliminar", {
      method: "POST",
      body: { id: id },
    })
    return data
  },

  async restore(id) {
    return request("productos/restaurar", {
      method: "POST",
      body: { id },
    })
  },
}

export const ordersApi = {
  async list(usuarioId) {
    const data = await request("ordenes", { params: { usuario_id: usuarioId } })
    return asArray(data.data).map(mapOrderFromBackend)
  },

  async get(id) {
    const data = await request("ordenes", { params: { id } })
    const order = Array.isArray(data.data) ? data.data[0] : data.data
    return order ? mapOrderFromBackend(order) : null
  },

  async downloadInvoice(id) {
    const headers = {}
    const token = getToken()
    if (token) headers.Authorization = `Bearer ${token}`
    const response = await fetch(buildUrl("ordenes/factura", { id }), { headers })
    if (!response.ok) {
      const body = await response.text()
      let message = "No se pudo descargar la factura."
      try { message = JSON.parse(body).error || message } catch {}
      throw new Error(message)
    }
    return response.blob()
  },

  async create({ usuarioId, items, metodoPago = "tarjeta", prioridadEnvio = "estandar", checkout = {} }) {
    const metodoMap = {
      contraentrega: "cod",
      tarjeta: "tarjeta",
      transferencia: "pse",
    }
    
    const data = await request("pagos/simular", {
      method: "POST",
      body: {
        usuario_id: usuarioId,
        items: items.map((item) => ({
          producto_id: parseInt(item.product.id),
          cantidad: item.cantidad || 1,
        })),
        metodo: metodoMap[metodoPago] || "cod",
        prioridad_envio: prioridadEnvio,
        checkout,
      },
    })
    return data
  },
}

export const checkoutApi = {
  async quote(items) {
    const data = await request("carrito/cotizar", {
      method: "POST",
      body: {
        items: items.map((item) => ({
          producto_id: Number(item.product.id),
          cantidad: Number(item.quantity || 1),
        })),
      },
    })
    return data.data
  },
}

export const conciergeApi = {
  async consultar(mensaje, solicitud = null) {
    const data = await request("conserje/consultar", {
      method: "POST",
      body: { mensaje, solicitud },
    })
    return data.data
  },
}

function mapOrderFromBackend(o) {
  const cantidad = parseInt(o.cantidad) || 1
  const precioUnitario = parseFloat(o.precio_unitario) || parseFloat(o.total) || 0

  return {
    ...o,
    id: String(o.id),
    numero_orden: o.numero_orden || `ORD-${o.id}`,
    fecha: o.fecha_creacion || o.creado_en || o.fecha || "",
    fecha_creacion: o.fecha_creacion || o.creado_en || o.fecha || "",
    total: parseFloat(o.total) || 0,
    subtotal: parseFloat(o.subtotal) || parseFloat(o.total) || 0,
    estado: o.estado || "pendiente",
    metodo_pago: o.metodo_pago || o.metodo || "",
    cliente: o.cliente || o.nombre || o.usuario_nombre || "",
    email: o.email || o.usuario_email || "",
    guia_transporte: o.guia_transporte || o.numero_guia || `GUA-${o.id}`,
    guia: o.guia_transporte || o.numero_guia || `GUA-${o.id}`,
    estado_pago: o.estado_pago || (o.metodo_pago === "cod" ? "pendiente_cod" : "pagado"),
    prioridad_envio: o.prioridad_envio || "estandar",
    dias_entrega: Number(o.dias_entrega || 7),
    fecha_entrega_estimada: o.fecha_entrega_estimada || null,
    repartidor_id: o.repartidor_id || null,
    evidencia_entrega: o.evidencia_entrega || null,
    productos: o.productos || o.producto_nombre || "Productos",
    items: Array.isArray(o.items)
      ? o.items
      : o.producto_id
      ? [{
          producto_id: o.producto_id,
          nombre: o.producto_nombre || "Producto",
          cantidad,
          precio: precioUnitario,
          precio_unitario: precioUnitario,
        }]
      : [],
  }
}

export const kycApi = {
  async getEstado(usuarioId) {
    const data = await request("kyc/estado", { params: { usuario_id: usuarioId } })
    return data.data
  },

  async misDocumentos(usuarioId) {
    const data = await request("kyc/listar")
    const items = Array.isArray(data.data) ? data.data : []
    return items.filter(d => String(d.usuario_id) === String(usuarioId))
  },

  async uploadDocumento(usuarioId, tipoDocumento, numeroDocumento, file, monto = 1) {
    const formData = new FormData()
    formData.append("usuario_id", usuarioId)
    formData.append("monto", String(monto))
    formData.append("tipo_documento", tipoDocumento)
    formData.append("numero_documento", numeroDocumento)
    formData.append("documento", file)
    return requestForm("kyc/upload", formData)
  },

  getDocumentoUrl(solicitudId) {
    return API_BASE_URL + "?action=kyc/documento&solicitud_id=" + solicitudId
  },

  async getDocumentoBlob(solicitudId) {
    const url = API_BASE_URL + "?action=kyc/documento&solicitud_id=" + solicitudId
    const headers = {}
    const token = getToken()
    if (token) headers.Authorization = `Bearer ${token}`
    const res = await fetch(url, { headers })
    if (!res.ok) {
      const text = await res.text()
      let msg = "Error al cargar el documento"
      try { const d = JSON.parse(text); msg = d.error || msg } catch {}
      throw new Error(msg)
    }
    return res.blob()
  },

  async eliminarDocumento(solicitudId) {
    return request("kyc/eliminar", {
      method: "POST",
      body: { solicitud_id: solicitudId },
    })
  },

  async reemplazarDocumento(solicitudId, file) {
    const formData = new FormData()
    formData.append("solicitud_id", solicitudId)
    formData.append("documento", file)
    return requestForm("kyc/reemplazar", formData)
  },

  async reutilizarDocumento(usuarioId, solicitudId, monto) {
    return request("kyc/reutilizar", {
      method: "POST",
      body: { usuario_id: usuarioId, solicitud_id: solicitudId, monto },
    })
  },
}

export const trackingApi = {
  async getTracking(ordenId) {
    const data = await request("rastreo/orden", { params: { orden_id: ordenId } })
    return data.data || []
  },
}

export const notificationsApi = {
  async list() {
    const data = await request("correos/cliente")
    return asArray(data.data)
  },
}

export const courierApi = {
  async listOrders() {
    const data = await request("repartidor/pedidos")
    return asArray(data.data)
  },

  async confirmDelivery({ orderId, evidence, paymentReceived, qualityChecks, qualityComments }) {
    const formData = new FormData()
    formData.append("orden_id", String(orderId))
    formData.append("pago_recibido", paymentReceived ? "true" : "false")
    formData.append("items_revision", JSON.stringify(qualityChecks))
    formData.append("comentarios_revision", qualityComments || "")
    formData.append("evidencia", evidence)
    return requestForm("repartidor/entregar", formData)
  },

  async getEvidenceBlob(orderId) {
    const url = buildUrl("repartidor/evidencia", { orden_id: orderId })
    const headers = {}
    const token = getToken()
    if (token) headers.Authorization = `Bearer ${token}`
    const response = await fetch(url, { headers })
    if (!response.ok) {
      const body = await response.text()
      let message = "No se pudo cargar la evidencia"
      try { message = JSON.parse(body).error || message } catch {}
      throw new Error(message)
    }
    return response.blob()
  },
}

export const adminCouriersApi = {
  async departments() {
    const data = await request("repartidores/departamentos")
    return asArray(data.data)
  },

  async create({ nombre, email, password, departamentos }) {
    return request("repartidores/crear", {
      method: "POST",
      body: { nombre, email, password, departamentos },
    })
  },
}

// API para gestión de órdenes (Admin)
export const adminOrdersApi = {
  async list({ estado, page = 1, perPage = 20 } = {}) {
    const data = await request("ordenes", { 
      method: "GET",
      params: { estado, page, per_page: perPage }
    })
    const items = asArray(data.data).map(mapOrderFromBackend)
    return { items, total: data.total ?? items.length, page, perPage }
  },

  async updateEstado(id, estado, guiaTransporte = null, descripcion = "") {
    const data = await request("rastreo/actualizar", {
      method: "POST",
      body: {
        orden_id: id,
        estado,
        guia_transporte: guiaTransporte,
        descripcion,
      },
    })
    return data
  },

  async get(id) {
    const data = await request("ordenes", { params: { id } })
    const order = Array.isArray(data.data) ? data.data[0] : data.data
    return order ? mapOrderFromBackend(order) : null
  },
}

// API para gestión de precios (Admin)
export const adminPricesApi = {
  async getEstado({ refresh = false } = {}) {
    const data = await request("precios/estado", { params: { refresh: refresh ? "true" : undefined } })
    const cotizacion = data.cotizacion || data.data?.cotizacion || {}
    return {
      ...data,
      trm: parseFloat(cotizacion.trm ?? data.trm ?? 0),
      oro: parseFloat(cotizacion.precio_oro_gramo ?? cotizacion.oro_usd_gramo ?? cotizacion.oro ?? data.oro ?? 0),
      metales: cotizacion.metales || {},
      margen: parseFloat(data.margen_porcentual ?? cotizacion.margen_porcentual ?? 20),
      iva: parseFloat(data.iva_porcentual ?? cotizacion.iva_porcentual ?? 0),
      cotizacionError: data.cotizacion_error || null,
      proveedores: data.proveedores || [],
      productos_oro: data.productos_oro || data.data?.productos_oro || [],
    }
  },

  async getHistorial() {
    const data = await request("precios/historial-proveedores")
    return data.data || []
  },

  async actualizar({ margen, iva }) {
    const data = await request("precios/actualizar", {
      method: "POST",
      body: { margen_porcentual: margen, iva_porcentual: iva },
    })
    return data
  },
}

// API para gestión KYC (Admin)
export const adminKYCApi = {
  async listar() {
    const data = await request("kyc/listar")
    return asArray(data.data).filter((item) => item.estado === "ocr_coincide")
  },

  getDocumentoUrl(solicitudId) {
    return API_BASE_URL + "?action=kyc/documento&solicitud_id=" + solicitudId
  },

  async getDocumentoBlob(solicitudId) {
    const url = API_BASE_URL + "?action=kyc/documento&solicitud_id=" + solicitudId
    const headers = {}
    const token = getToken()
    if (token) headers.Authorization = `Bearer ${token}`
    const res = await fetch(url, { headers })
    if (!res.ok) {
      const text = await res.text()
      let msg = "Error al cargar el documento"
      try { const d = JSON.parse(text); msg = d.error || msg } catch {}
      throw new Error(msg)
    }
    return res.blob()
  },
}

export const backendApi = {
  async eventos(limite = 200) {
    const data = await request("backend/eventos", { params: { limite } })
    return asArray(data.data)
  },
}

// API para gestión de clientes (Admin)
export const adminClientsApi = {
  async crearAdministrador({ nombre, email, password }) {
    return request("administradores/crear", {
      method: "POST",
      body: { nombre, email, password },
    })
  },

  async listar() {
    const data = await request("clientes/listar")
    return asArray(data.data).map((cliente) => ({
      ...cliente,
      compras: parseInt(cliente.compras ?? cliente.total_compras ?? 0) || 0,
      gasto: parseFloat(cliente.gasto ?? cliente.gasto_total ?? 0) || 0,
      saldo: parseFloat(cliente.saldo ?? 0) || 0,
      kyc: cliente.kyc || cliente.estado_kyc || "pendiente",
    }))
  },

  async obtener(id) {
    const data = await request("clientes/obtener", { params: { usuario_id: id } })
    return unwrapData(data, null)
  },

  async actualizar(id, datos) {
    const data = await request("clientes/actualizar", {
      method: "POST",
      body: { usuario_id: id, ...datos },
    })
    return data
  },

  async crear(datos) {
    const data = await request("clientes/crear", {
      method: "POST",
      body: datos,
    })
    return data
  },
}

export const clientesApi = {
  async miPerfil(datos) {
    if (datos === undefined) {
      const data = await request("clientes/mi-perfil")
      return unwrapData(data, {})
    }
    const data = await request("clientes/mi-perfil", {
      method: "POST",
      body: datos,
    })
    return data
  },
}

export const adminDashboardApi = {
  async resumen() {
    const data = await request("dashboard/resumen")
    // Backend may return { ok:true, data: { kpis:..., ... } } or directly { kpis:..., ... }
    let payload = data.data ?? data
    // In some cases payload may nest another data => normalize
    if (payload && payload.data) payload = payload.data
    return payload || {}
  },
}

// API para reportes (Admin)
export const adminReportsApi = {
  async getRentabilidad(fechaInicio, fechaFin) {
    const data = await request("reportes/rentabilidad", {
      params: { fecha_inicio: fechaInicio, fecha_fin: fechaFin }
    })
    return data.data || {}
  },

  async descargarExport() {
    const url = buildUrl("reportes/exportar")
    const headers = {}
    const token = getToken()
    if (token) headers.Authorization = `Bearer ${token}`

    const res = await fetch(url, { headers })
    if (!res.ok) throw new Error("Error al descargar exportación")

    const blob = await res.blob()
    const blobUrl = URL.createObjectURL(blob)
    const link = document.createElement("a")
    link.href = blobUrl
    link.download = "rentabilidad_productos.csv"
    link.click()
    URL.revokeObjectURL(blobUrl)
  },
}

// API para conciliación (Admin)
export const adminConciliationApi = {
  async getReporte(fecha, isMonth = false) {
    const params = isMonth ? { mes: fecha } : { fecha }
    const data = await request("conciliacion/reporte", { params })
    return data.data || []
  },

  async importarCsv(file) {
    const formData = new FormData()
    formData.append("csv", file)
    return requestForm("conciliacion/importar", formData)
  },
}

// API para validación de zonas/ciudades
export const citiesApi = {
  async listar() {
    const data = await request("validaciones/ciudades")
    return data.data || []
  },

  async validarCOD(ciudad) {
    const data = await request("validaciones/cod", {
      method: "POST",
      body: { ciudad },
    })
    return data
  },
}

// API para alertas (Admin)
export const alertsApi = {
  async listar() {
    const data = await request("alertas")
    return data.data || []
  },

  async marcarLeida(id) {
    const data = await request("alertas/marcar-leida", {
      method: "POST",
      body: { alerta_id: id }
    })
    return data
  },
}
