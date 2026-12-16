/**
 * Administra la consulta, creaci?n y actualizaci?n de perfiles de clientes.
 */

import { useEffect, useState } from "react"
import { formatPrice } from "../../data/products.js"
import { adminClientsApi } from "../../services/api.js"

export default function AdminClients() {
  const [clientes, setClientes] = useState([])
  const [loading, setLoading] = useState(true)
  const [searchTerm, setSearchTerm] = useState("")
  const [selected, setSelected] = useState(null)
  const [saving, setSaving] = useState(false)
  const [showAdminForm, setShowAdminForm] = useState(false)
  const [adminForm, setAdminForm] = useState({ nombre: "", email: "", password: "" })
  const [creatingAdmin, setCreatingAdmin] = useState(false)

  const cargarClientes = async (mostrarCarga = true) => {
    try {
      if (mostrarCarga) setLoading(true)
      setClientes(await adminClientsApi.listar())
    } catch (err) {
      console.error("Error cargando clientes:", err)
      if (mostrarCarga) setClientes([])
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    cargarClientes()
    const actualizarSiVisible = () => {
      if (document.visibilityState === "visible") cargarClientes(false)
    }
    const intervalo = window.setInterval(actualizarSiVisible, 15000)
    window.addEventListener("focus", actualizarSiVisible)
    document.addEventListener("visibilitychange", actualizarSiVisible)
    return () => {
      window.clearInterval(intervalo)
      window.removeEventListener("focus", actualizarSiVisible)
      document.removeEventListener("visibilitychange", actualizarSiVisible)
    }
  }, [])

  const kpis = (() => {
    const total = clientes.length
    const estadosValidados = ["ocr_coincide"]
    const kycAprobado = clientes.filter((c) => estadosValidados.includes(c.kyc)).length
    const kycSinCoincidencia = clientes.filter((c) => !estadosValidados.includes(c.kyc)).length
    const gastoTotal = clientes.reduce((s, c) => s + (c.gasto || 0), 0)
    return { total, kycAprobado, kycSinCoincidencia, gastoTotal }
  })()

  const filtrados = clientes.filter((cliente) =>
    (cliente.nombre || "").toLowerCase().includes(searchTerm.toLowerCase()) ||
    (cliente.email || "").toLowerCase().includes(searchTerm.toLowerCase()) ||
    (cliente.telefono || "").includes(searchTerm) ||
    (cliente.ciudad || "").toLowerCase().includes(searchTerm.toLowerCase())
  )

  const verDetalle = async (cliente) => {
    try {
      const detalle = await adminClientsApi.obtener(cliente.id)
      setSelected({ ...cliente, ...detalle })
    } catch (err) {
      alert("Error al cargar detalle: " + (err.message || "intente de nuevo"))
    }
  }

  const guardarCliente = async (e) => {
    e.preventDefault()
    if (!selected) return
    try {
      setSaving(true)
      await adminClientsApi.actualizar(selected.id, selected)
      await cargarClientes()
      setSelected(null)
    } catch (err) {
      alert("Error actualizando cliente: " + (err.message || "verifica los datos"))
    } finally {
      setSaving(false)
    }
  }

  const crearAdministrador = async (e) => {
    e.preventDefault()
    try {
      setCreatingAdmin(true)
      const result = await adminClientsApi.crearAdministrador(adminForm)
      setShowAdminForm(false)
      setAdminForm({ nombre: "", email: "", password: "" })
      alert(result.mensaje || "Administrador creado correctamente")
    } catch (err) {
      alert("Error creando administrador: " + (err.message || "verifica los datos"))
    } finally {
      setCreatingAdmin(false)
    }
  }

  const kycBadge = (estado) => {
    const s = estado === "ocr_coincide"
      ? { bg: "bg-emerald-100", text: "text-emerald-700", label: "OCR coincide" }
      : { bg: "bg-gray-100", text: "text-gray-600", label: "Sin coincidencia OCR" }
    return <span className={`inline-block px-2.5 py-1 rounded-lg text-xs font-medium ${s.bg} ${s.text}`}>{s.label}</span>
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-ink">Clientes</h1>
          <p className="text-sm text-ink-soft mt-0.5">
            Cada fila representa una cuenta cliente. Las compras y el gasto se calculan desde sus pedidos; el estado KYC indica si el OCR encontró coincidencia.
          </p>
        </div>
        <div className="flex items-center gap-3">
          <button
            type="button"
            onClick={() => setShowAdminForm(true)}
            className="px-4 py-2.5 rounded-xl bg-gold text-white text-sm font-semibold hover:bg-gold-dark transition-colors"
          >
            Crear administrador
          </button>
          <div className="flex items-center gap-2 text-sm text-ink-muted bg-cream rounded-xl px-4 py-2 border border-gray-200">
            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            <span className="font-medium">{kpis.total} registrados</span>
          </div>
        </div>
      </div>

      {showAdminForm && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <form onSubmit={crearAdministrador} className="w-full max-w-md space-y-4 rounded-2xl bg-white p-6 shadow-xl">
            <div className="flex items-start justify-between gap-4">
              <div>
                <h2 className="text-lg font-bold text-ink">Crear administrador</h2>
                <p className="mt-1 text-xs text-ink-muted">Solo un administrador autenticado puede crear otra cuenta administrativa.</p>
              </div>
              <button type="button" onClick={() => setShowAdminForm(false)} className="text-ink-muted hover:text-ink" aria-label="Cerrar">
                ×
              </button>
            </div>
            <label className="block text-sm text-ink-soft">
              Nombre completo
              <input
                required
                minLength={3}
                value={adminForm.nombre}
                onChange={(e) => setAdminForm({ ...adminForm, nombre: e.target.value })}
                className="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2.5"
              />
            </label>
            <label className="block text-sm text-ink-soft">
              Correo electrónico
              <input
                required
                type="email"
                value={adminForm.email}
                onChange={(e) => setAdminForm({ ...adminForm, email: e.target.value })}
                className="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2.5"
              />
            </label>
            <label className="block text-sm text-ink-soft">
              Contraseña inicial
              <input
                required
                type="password"
                minLength={8}
                value={adminForm.password}
                onChange={(e) => setAdminForm({ ...adminForm, password: e.target.value })}
                className="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2.5"
              />
              <span className="mt-1 block text-xs text-ink-muted">Mínimo 8 caracteres; incluye mayúscula, minúscula, número y símbolo.</span>
            </label>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setShowAdminForm(false)} className="rounded-xl border px-4 py-2 text-sm">
                Cancelar
              </button>
              <button disabled={creatingAdmin} className="rounded-xl bg-gold px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">
                {creatingAdmin ? "Creando..." : "Crear cuenta"}
              </button>
            </div>
          </form>
        </div>
      )}

      {/* KPIs */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-white rounded-2xl border border-gray-200 p-4">
          <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Total clientes</p>
          <p className="text-xl font-bold text-ink mt-1">{kpis.total}</p>
          <p className="text-[11px] text-ink-muted mt-0.5">registrados</p>
        </div>
        <div className="bg-white rounded-2xl border border-emerald-200 p-4">
          <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">OCR validado</p>
          <p className="text-xl font-bold text-emerald-700 mt-1">{kpis.kycAprobado}</p>
          <p className="text-[11px] text-ink-muted mt-0.5">{kpis.total > 0 ? Math.round((kpis.kycAprobado / kpis.total) * 100) : 0}% del total</p>
        </div>
        <div className="bg-white rounded-2xl border border-amber-200 p-4">
          <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Sin coincidencia OCR</p>
          <p className="text-xl font-bold text-amber-700 mt-1">{kpis.kycSinCoincidencia}</p>
          <p className="text-[11px] text-ink-muted mt-0.5">cuentas sin resultado coincidente</p>
        </div>
        <div className="bg-white rounded-2xl border border-ink/10 p-4">
          <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Gasto total</p>
          <p className="text-lg font-bold text-ink mt-1">{formatPrice(kpis.gastoTotal)}</p>
          <p className="text-[11px] text-ink-muted mt-0.5">en {clientes.filter((c) => (c.compras || 0) > 0).length} compradores</p>
        </div>
      </div>

      {/* Search */}
      <div className="bg-white rounded-2xl border border-gray-200 p-4">
        <div className="relative">
          <svg className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-ink-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
          <input
            type="text"
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
            placeholder="Buscar por nombre, email o teléfono..."
            className="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30"
          />
        </div>
      </div>

      {/* Detail Modal */}
      {selected && (
        <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-2xl max-w-xl w-full shadow-xl max-h-[90vh] overflow-y-auto">
            <div className="flex items-center justify-between px-6 py-4 border-b border-gray-200">
              <div className="flex items-center gap-3">
                <div className="p-2 rounded-xl bg-gold/10 text-gold-dark">
                  <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                  </svg>
                </div>
                <div>
                  <h3 className="text-lg font-bold text-ink">{selected.nombre || "Cliente"}</h3>
                  <p className="text-xs text-ink-muted">ID #{selected.id} · {selected.email}</p>
                </div>
              </div>
              <button onClick={() => setSelected(null)} className="p-1.5 rounded-lg hover:bg-gray-100 text-ink-soft transition-colors">
                <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>
            <form onSubmit={guardarCliente} className="p-6 space-y-5">
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Nombre</label>
                  <input value={selected.nombre || ""} onChange={(e) => setSelected({ ...selected, nombre: e.target.value })}
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30" />
                </div>
                <div>
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Email</label>
                  <input type="email" value={selected.email || ""} onChange={(e) => setSelected({ ...selected, email: e.target.value })}
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30" />
                </div>
                <div>
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Teléfono</label>
                  <input value={selected.telefono || ""} onChange={(e) => setSelected({ ...selected, telefono: e.target.value })}
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30" />
                </div>
                <div>
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Ciudad</label>
                  <input value={selected.ciudad || ""} onChange={(e) => setSelected({ ...selected, ciudad: e.target.value })}
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30" />
                </div>
                <div>
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Departamento</label>
                  <input value={selected.departamento || ""} onChange={(e) => setSelected({ ...selected, departamento: e.target.value })}
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30" />
                </div>
                <div className="col-span-2">
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Dirección</label>
                  <input value={selected.direccion || ""} onChange={(e) => setSelected({ ...selected, direccion: e.target.value })}
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30" />
                </div>
              </div>

              <div className="grid grid-cols-3 gap-4 rounded-xl bg-cream p-4">
                <div className="text-center">
                  <p className="text-xs text-ink-soft uppercase tracking-wider">Compras</p>
                  <p className="text-xl font-bold text-ink mt-1">{selected.compras || 0}</p>
                </div>
                <div className="text-center">
                  <p className="text-xs text-ink-soft uppercase tracking-wider">Gasto total</p>
                  <p className="text-lg font-bold text-emerald-700 mt-1">{formatPrice(selected.gasto || selected.saldo || 0)}</p>
                </div>
                <div className="text-center">
                  <p className="text-xs text-ink-soft uppercase tracking-wider">KYC</p>
                  <div className="mt-1.5 flex justify-center">{kycBadge(selected.kyc)}</div>
                </div>
              </div>

              <div className="flex justify-end gap-3 pt-2 border-t border-gray-100">
                <button type="button" onClick={() => setSelected(null)}
                  className="px-5 py-2.5 border border-gray-300 rounded-xl text-sm font-medium text-ink-soft hover:bg-cream transition-colors">
                  Cancelar
                </button>
                <button type="submit" disabled={saving}
                  className="px-5 py-2.5 bg-gold text-white rounded-xl text-sm font-semibold hover:bg-gold-dark transition-colors disabled:opacity-50">
                  {saving ? "Guardando..." : "Guardar Cambios"}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Table */}
      <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
        {loading ? (
          <div className="flex flex-col items-center justify-center py-16">
            <div className="animate-spin rounded-full h-10 w-10 border-2 border-gold/30 border-t-gold mb-3" />
            <p className="text-sm text-ink-muted">Cargando clientes...</p>
          </div>
        ) : filtrados.length === 0 ? (
          <div className="flex flex-col items-center justify-center py-16 text-ink-muted">
            <svg className="w-12 h-12 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            <p className="text-sm">No hay clientes {searchTerm ? "que coincidan con la búsqueda" : "registrados"}</p>
          </div>
        ) : (
          <>
            <div className="flex items-center justify-between px-5 py-3 border-b border-gray-200 bg-cream">
              <p className="text-xs font-semibold uppercase tracking-wider text-ink-soft">
                {filtrados.length} {filtrados.length === 1 ? "cliente" : "clientes"}
              </p>
              <p className="text-xs text-ink-muted">KYC · Compras · Gasto</p>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="bg-ink/5">
                    <th className="px-5 py-3.5 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Cliente</th>
                    <th className="px-5 py-3.5 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Email</th>
                    <th className="px-5 py-3.5 text-center font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Compras</th>
                    <th className="px-5 py-3.5 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Gasto Total</th>
                    <th className="px-5 py-3.5 text-center font-semibold text-ink-soft text-[11px] uppercase tracking-wider">KYC</th>
                    <th className="px-5 py-3.5 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Acción</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {filtrados.map((cliente) => (
                    <tr key={cliente.id} className="hover:bg-cream/50 transition-colors">
                      <td className="px-5 py-4">
                        <div className="flex items-center gap-3">
                          <div className="h-9 w-9 rounded-full bg-gold/10 flex items-center justify-center text-gold-dark font-bold text-sm flex-shrink-0">
                            {(cliente.nombre || "?").charAt(0).toUpperCase()}
                          </div>
                          <div>
                            <p className="font-medium text-ink">{cliente.nombre}</p>
                            {(cliente.telefono || cliente.ciudad) && (
                              <p className="text-xs text-ink-muted mt-0.5">
                                {[cliente.telefono, cliente.ciudad].filter(Boolean).join(" · ")}
                              </p>
                            )}
                          </div>
                        </div>
                      </td>
                      <td className="px-5 py-4 text-ink-soft">{cliente.email}</td>
                      <td className="px-5 py-4 text-center">
                        <span className="font-semibold text-ink">{cliente.compras || 0}</span>
                      </td>
                      <td className="px-5 py-4 text-right font-semibold text-ink">{formatPrice(cliente.gasto || cliente.saldo || 0)}</td>
                      <td className="px-5 py-4 text-center">{kycBadge(cliente.kyc)}</td>
                      <td className="px-5 py-4 text-right">
                        <button
                          onClick={() => verDetalle(cliente)}
                          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium text-gold-dark bg-gold/10 hover:bg-gold/20 transition-colors"
                        >
                          <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                          </svg>
                          Ver detalle
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </>
        )}
      </div>
    </div>
  )
}
