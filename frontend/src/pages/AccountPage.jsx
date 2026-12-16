/**
 * Presenta los datos de cuenta del cliente y permite consultar o actualizar su perfil.
 */

import { useState, useEffect } from "react"
import { Link, useNavigate } from "react-router-dom"
import { useAuth } from "../contexts/AuthContext.jsx"
import { formatPrice } from "../data/products.js"
import { ordersApi, kycApi, setUser, clientesApi, notificationsApi } from "../services/api.js"
import ChatButton from "../components/common/ChatButton.jsx"
import Logo from "../components/brand/Logo.jsx"

// Tabs
const TABS = [
  { id: "pedidos", label: "Mis Pedidos" },
  { id: "documentos", label: "Mis Documentos" },
  { id: "datos", label: "Mis Datos" },
]

// Tab: Mis Pedidos
function TabPedidos({ pedidos = [], correos = [], loading = false }) {
  if (loading) {
    return (
      <div className="text-center py-8">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-gold mx-auto mb-2"></div>
        <p className="text-gray-600">Cargando pedidos...</p>
      </div>
    )
  }

  return (
    <div className="space-y-4">
      {pedidos.length === 0 ? (
        <div className="text-center py-8 text-gray-600">
          No tienes pedidos aún
        </div>
      ) : (
        pedidos.map((pedido) => (
          <div key={pedido.id} className="bg-cream rounded-xl p-4">
            <div className="flex justify-between items-start mb-2">
              <div>
                <p className="font-semibold text-gray-800">
                  Pedido #{pedido.numero_orden || pedido.id} - {pedido.fecha ? new Date(pedido.fecha).toLocaleDateString("es-CO") : "Sin fecha"}
                </p>
                <p className="text-gray-600 text-sm">{pedido.productos || "Productos"}</p>
                <p className="font-bold text-gray-900">Total: {formatPrice(pedido.total)}</p>
                <p className="text-sm text-gray-600">
                  Estado: {pedido.estado?.replaceAll("_", " ")} · Pago: {pedido.estado_pago === "pagado" ? "registrado" : "pendiente contraentrega"}
                </p>
                {pedido.fecha_entrega_estimada && (
                  <p className="text-xs text-gray-500">Entrega estimada: {pedido.fecha_entrega_estimada}</p>
                )}
              </div>
              <Link
                to={`/rastrear/${pedido.guia || pedido.guia_transporte || `GUA-${pedido.id}`}`}
                className="text-teal-600 text-sm hover:underline"
              >
                Rastrear
              </Link>
            </div>
          </div>
        ))
      )}
      <section className="bg-white rounded-xl border border-gray-200 p-4">
        <h3 className="font-semibold text-gray-800">Avisos de envío por correo (simulación)</h3>
        <p className="text-xs text-gray-500 mt-1">
          Estos avisos quedan registrados aquí. No llegan a una bandeja real hasta configurar un proveedor de correo.
        </p>
        {correos.length === 0 ? (
          <p className="text-sm text-gray-500 mt-3">Aún no hay avisos de envío.</p>
        ) : (
          <ul className="mt-3 divide-y divide-gray-100">
            {correos.map((correo) => (
              <li key={correo.id} className="py-2">
                <p className="text-sm font-medium text-gray-800">{correo.asunto}</p>
                <p className="text-xs text-gray-500">
                  Pedido #{correo.orden_id} · {correo.evento?.replaceAll("_", " ")} · {correo.creado_en}
                </p>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  )
}

// Tab: Mis Documentos (gestión de documentos personales: KYC, cédula, pasaporte)
function TabDocumentos() {
  const { user } = useAuth()
  const [documentos, setDocumentos] = useState([])
  const [loading, setLoading] = useState(true)

  const TIPOS_DOCUMENTO = [
    { value: "CC", label: "Cédula de Ciudadanía" },
    { value: "CE", label: "Cédula de Extranjería" },
    { value: "PA", label: "Pasaporte" },
    { value: "NIT", label: "NIT" },
  ]

  const fetchDocumentos = async () => {
    if (!user?.id) return
    try {
      setLoading(true)
      const data = await kycApi.misDocumentos(user.id)
      setDocumentos(Array.isArray(data) ? data : [])
    } catch (err) {
      console.error("Error cargando documentos:", err)
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    fetchDocumentos()
  }, [user?.id])

  const handleDocumentClick = async (doc) => {
    try {
      const blob = await kycApi.getDocumentoBlob(doc.id)
      const url = URL.createObjectURL(blob)
      window.open(url, "_blank")
      setTimeout(() => URL.revokeObjectURL(url), 60000)
    } catch (err) {
      console.error("Error al abrir el documento:", err)
      window.alert("No se pudo abrir el documento: " + err.message)
    }
  }

  const getEstadoBadge = (estado) => {
    const styles = {
      aprobado: "bg-green-100 text-green-700",
      rechazado: "bg-red-100 text-red-700",
      en_revision: "bg-yellow-100 text-yellow-700",
      documento_subido: "bg-blue-100 text-blue-700",
      pendiente_documento: "bg-gray-100 text-gray-700",
      ocr_coincide: "bg-emerald-100 text-emerald-700",
    }
    const labels = {
      aprobado: "Registro anterior",
      rechazado: "Rechazado",
      en_revision: "En Revisión",
      documento_subido: "Documento Subido",
      pendiente_documento: "Pendiente",
      ocr_coincide: "Número coincide por OCR",
    }
    return (
      <span className={`inline-block px-3 py-1 rounded-full text-xs font-medium ${styles[estado] || "bg-gray-100 text-gray-700"}`}>
        {labels[estado] || estado}
      </span>
    )
  }

  const kycAprobado = documentos.some((documento) => documento.estado === "ocr_coincide")

  return (
    <div className="space-y-6">
      {kycAprobado && (
        <div className="bg-emerald-50 border-2 border-emerald-400 rounded-xl p-4">
          <div className="flex items-start gap-3">
            <svg className="w-6 h-6 text-emerald-500 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <div>
              <p className="font-bold text-emerald-800">NÚMERO DOCUMENTAL VALIDADO</p>
              <p className="text-emerald-700 text-sm mt-1">
                El número coincide con el documento mediante OCR. Esto no comprueba autenticidad ni identidad biométrica.
              </p>
            </div>
          </div>
        </div>
      )}

      <div className="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800">
        El documento se verifica durante el registro. No necesitas volver a cargarlo desde tu cuenta.
      </div>

      {/* Lista de documentos subidos */}
      <div className="bg-white rounded-xl border border-gray-200">
        <div className="px-4 py-3 border-b border-gray-200 bg-gray-50">
          <h3 className="font-semibold text-gray-800">Mis documentos ({documentos.length})</h3>
        </div>
        {loading ? (
          <div className="p-6 text-center text-gray-500">Cargando documentos...</div>
        ) : documentos.length === 0 ? (
          <div className="p-6 text-center text-gray-500 text-sm">No has subido documentos aún</div>
        ) : (
          <ul className="divide-y divide-gray-100">
            {documentos.map((doc) => (
              <li
                key={doc.id}
                className="px-4 py-3 flex items-center justify-between hover:bg-gold/5 transition-colors"
              >
                <div
                  onClick={() => handleDocumentClick(doc)}
                  className="flex items-center gap-3 min-w-0 cursor-pointer flex-1"
                >
                  <svg className="w-5 h-5 text-gold shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                  </svg>
                  <div className="min-w-0">
                    <p className="text-sm font-medium text-gray-800 truncate">
                      {TIPOS_DOCUMENTO.find(t => t.value === doc.tipo_documento)?.label || doc.tipo_documento || "Documento"}
                    </p>
                    <p className="text-xs text-gray-500 truncate">
                      N°: {doc.numero_documento || "N/A"} — {doc.creado_en ? new Date(doc.creado_en).toLocaleDateString("es-CO") : ""}
                    </p>
                  </div>
                </div>
                <div className="flex items-center gap-1 shrink-0">
                  {getEstadoBadge(doc.estado)}
                </div>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  )
}

// Tab: Mis Datos
function TabDatos({ userInfo, onUserUpdated }) {
  const [formData, setFormData] = useState({
    nombre: userInfo?.name || userInfo?.nombre || "Usuario",
    email: userInfo?.email || "",
    telefono: userInfo?.telefono || "",
    departamento: userInfo?.departamento || "",
    ciudad: userInfo?.ciudad || "",
    direccion: userInfo?.direccion || "",
  })
  const [saving, setSaving] = useState(false)
  const [message, setMessage] = useState("")

  useEffect(() => {
    let active = true
    clientesApi.miPerfil()
      .then((perfil) => {
        if (!active) return
        setFormData((current) => ({
          ...current,
          nombre: perfil.nombre || current.nombre,
          email: perfil.email || current.email,
          telefono: perfil.telefono || "",
          departamento: perfil.departamento || "",
          ciudad: perfil.ciudad || "",
          direccion: perfil.direccion || "",
        }))
      })
      .catch((error) => {
        console.error("Error cargando datos del perfil:", error)
        if (active) setMessage(error.message || "No se pudieron cargar tus datos.")
      })
    return () => {
      active = false
    }
  }, [userInfo?.id])

  const handleSave = async () => {
    setSaving(true)
    setMessage("")
    try {
      await clientesApi.miPerfil(formData)
      const updatedUser = { ...userInfo, ...formData, name: formData.nombre }
      setUser(updatedUser)
      onUserUpdated?.(updatedUser)
      setMessage("Datos guardados correctamente.")
    } catch (error) {
      setMessage(error.message || "No se pudieron guardar los datos.")
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="space-y-4">
      <div>
        <label className="block text-sm text-gray-600 mb-1">Nombre completo</label>
        <input
          type="text"
          value={formData.nombre}
          onChange={(e) => setFormData({ ...formData, nombre: e.target.value })}
          className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold"
        />
      </div>
      <div>
        <label className="block text-sm text-gray-600 mb-1">Email</label>
        <input
          type="email"
          value={formData.email}
          disabled
          className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold bg-gray-50"
        />
        <p className="text-xs text-gray-500 mt-1">El email no se puede cambiar</p>
      </div>
      <div>
        <label className="block text-sm text-gray-600 mb-1">Teléfono</label>
        <input
          type="tel"
          value={formData.telefono}
          onChange={(e) => setFormData({ ...formData, telefono: e.target.value })}
          className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold"
        />
      </div>
      <div className="grid grid-cols-2 gap-4">
        <div>
          <label className="block text-sm text-gray-600 mb-1">Departamento</label>
          <input
            type="text"
            value={formData.departamento}
            onChange={(e) => setFormData({ ...formData, departamento: e.target.value })}
            className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold"
          />
        </div>
        <div>
          <label className="block text-sm text-gray-600 mb-1">Ciudad</label>
          <input
            type="text"
            value={formData.ciudad}
            onChange={(e) => setFormData({ ...formData, ciudad: e.target.value })}
            className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold"
          />
        </div>
      </div>
      <div>
        <label className="block text-sm text-gray-600 mb-1">Dirección</label>
        <input
          type="text"
          value={formData.direccion}
          onChange={(e) => setFormData({ ...formData, direccion: e.target.value })}
          className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold"
        />
      </div>
      <button
        onClick={handleSave}
        disabled={saving}
        className="w-full bg-gold text-white py-3 rounded-full font-semibold hover:bg-gold-dark transition-colors mt-4 disabled:opacity-60"
      >
        {saving ? "Guardando..." : "Guardar cambios"}
      </button>
      {message && <p className="text-sm text-gray-600 text-center">{message}</p>}
    </div>
  )
}

export default function AccountPage() {
  const navigate = useNavigate()
  const { user, logout } = useAuth()
  const [localUser, setLocalUser] = useState(user)
  const [activeTab, setActiveTab] = useState("pedidos")
  const [pedidos, setPedidos] = useState([])
  const [correos, setCorreos] = useState([])
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    if (!user) {
      navigate("/login", { state: { from: location } })
      return
    }

    const fetchPedidos = async (mostrarCarga = false) => {
      try {
        if (mostrarCarga) setLoading(true)
        const data = await ordersApi.list(user.id)
        if (data) {
          setPedidos(Array.isArray(data) ? data : [])
        }
        setCorreos(await notificationsApi.list())
      } catch (err) {
        console.error("Error cargando pedidos:", err)
      } finally {
        setLoading(false)
      }
    }

    setLocalUser(user)
    fetchPedidos(true)
    const actualizarSiVisible = () => {
      if (document.visibilityState === "visible") fetchPedidos(false)
    }
    const interval = window.setInterval(actualizarSiVisible, 15000)
    window.addEventListener("focus", actualizarSiVisible)
    document.addEventListener("visibilitychange", actualizarSiVisible)
    return () => {
      window.clearInterval(interval)
      window.removeEventListener("focus", actualizarSiVisible)
      document.removeEventListener("visibilitychange", actualizarSiVisible)
    }
  }, [user, navigate])

  const handleLogout = async () => {
    await logout()
    navigate("/")
  }

  if (!user) {
    return null
  }

  return (
    <div className="min-h-screen bg-background">
      {/* Header */}
      <header className="bg-white border-b border-gray-200 px-4 py-4">
        <div className="max-w-4xl mx-auto flex items-center justify-between">
          <div className="flex items-center gap-3">
            <Link to="/">
              <Logo size={48} />
            </Link>
            <div>
              <h1 className="font-serif text-xl text-gray-800 underline decoration-gold">Mi cuenta</h1>
              <p className="text-sm text-gray-600">{localUser?.email}</p>
            </div>
          </div>
          <div className="flex items-center gap-3">
            <button
              onClick={handleLogout}
              className="bg-orange-400 text-white px-4 py-1.5 rounded-full text-sm font-semibold hover:bg-orange-500 transition-colors"
            >
              Cerrar sesión
            </button>
            <svg className="w-7 h-7 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
            </svg>
          </div>
        </div>
      </header>

      <main className="max-w-4xl mx-auto px-4 py-6">
        {/* Tabs */}
        <div className="flex gap-2 mb-6">
          {TABS.map((tab) => (
            <button
              key={tab.id}
              onClick={() => setActiveTab(tab.id)}
              className={`px-4 py-2 rounded-full text-sm font-medium transition-colors ${
                activeTab === tab.id
                  ? "bg-gray-200 text-gray-800 border-2 border-gray-800"
                  : "bg-white text-gray-600 border border-gray-200 hover:bg-gray-50"
              }`}
            >
              {tab.label}
            </button>
          ))}
        </div>

        {/* Content */}
        {activeTab === "pedidos" && <TabPedidos pedidos={pedidos} correos={correos} loading={loading} />}
        {activeTab === "documentos" && <TabDocumentos />}
        {activeTab === "datos" && <TabDatos userInfo={localUser || user} onUserUpdated={setLocalUser} />}
      </main>

      <ChatButton />
    </div>
  )
}
