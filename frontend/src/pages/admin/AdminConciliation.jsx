/**
 * Presenta reportes y operaciones administrativas de conciliaci?n de pagos.
 */

import { useRef, useState, useEffect } from "react"
import { formatPrice } from "../../data/products.js"
import { adminConciliationApi, adminOrdersApi } from "../../services/api.js"

function StatusBadge({ estado }) {
  const styles = {
    pagado: "bg-emerald-600 text-white",
    pendiente: "bg-amber-500 text-white",
    cancelado: "bg-red-600 text-white",
  }
  return (
    <span className={`inline-block px-2.5 py-0.5 rounded-full text-[11px] font-medium ${styles[estado] || "bg-gray-500 text-white"}`}>
      {estado?.toUpperCase()}
    </span>
  )
}

export default function AdminConciliation() {
  const [loading, setLoading] = useState(true)
  const [fecha, setFecha] = useState("")
  const [conciliacion, setConciliacion] = useState(null)
  const [recaudos, setRecaudos] = useState([])
  const [ordenes, setOrdenes] = useState([])
  const [mensaje, setMensaje] = useState("")
  const [fechasDisponibles, setFechasDisponibles] = useState([])
  const fileInputRef = useRef(null)

  useEffect(() => {
    const buscarFechas = async () => {
      try {
        const mesActual = new Date().toISOString().slice(0, 7)
        const data = await adminConciliationApi.getReporte(mesActual, true)
        const fechas = Array.isArray(data) ? data.map((d) => d.fecha).filter(Boolean) : []
        fechas.sort().reverse()
        setFechasDisponibles(fechas)
        setFecha(fechas.length > 0 ? fechas[0] : new Date().toISOString().split("T")[0])
      } catch {
        setFecha(new Date().toISOString().split("T")[0])
      }
    }
    buscarFechas()
  }, [])

  useEffect(() => {
    if (!fecha) return
    const fetchConciliacion = async () => {
      try {
        setLoading(true)
        setMensaje("")
        const data = await adminConciliationApi.getReporte(fecha)
        setConciliacion(data)
        const recs = data?.recaudos || []
        setRecaudos(recs)
        const ordenesData = await adminOrdersApi.list({ perPage: 1000 })
        const items = ordenesData.items || []
        const ordenesDelDia = recs.length > 0
          ? items.filter((o) => recs.some((r) => String(r.orden_id) === String(o.id)))
          : items.filter((o) => (o.fecha_creacion || o.creado_en || "").slice(0, 10) === fecha)
        setOrdenes(ordenesDelDia)
      } catch (err) {
        console.error("Error cargando conciliación:", err)
        setMensaje("Error al cargar datos: " + (err.message || ""))
      } finally {
        setLoading(false)
      }
    }
    fetchConciliacion()
  }, [fecha])

  const handleImportar = async (event) => {
    const file = event.target.files?.[0]
    if (!file) return
    try {
      setLoading(true)
      const resultado = await adminConciliationApi.importarCsv(file)
      setMensaje(`CSV importado: ${resultado.importados || 0} registros, ${(resultado.errores || []).length} errores`)
      const data = await adminConciliationApi.getReporte(fecha)
      setConciliacion(data)
      setRecaudos(data?.recaudos || [])
    } catch (err) {
      setMensaje("Error importando CSV: " + (err.message || "verifica el archivo"))
    } finally {
      event.target.value = ""
      setLoading(false)
    }
  }

  const descargarReporte = () => {
    const rows = [
      ["orden_id", "guia", "monto_sistema", "monto_recaudado", "diferencia", "estado"],
      ...recaudos.map((r) => [
        r.orden_id,
        r.numero_guia,
        r.monto_sistema || r.monto_recaudado,
        r.monto_recaudado,
        Math.abs((parseFloat(r.monto_sistema) || 0) - (parseFloat(r.monto_recaudado) || 0)).toFixed(2),
        Math.abs((parseFloat(r.monto_sistema) || 0) - (parseFloat(r.monto_recaudado) || 0)) <= 0.01 ? "OK" : "DISCREPANCIA",
      ]),
    ]
    const csv = rows.map((row) => row.map((v) => `"${String(v).replaceAll('"', '""')}"`).join(",")).join("\n")
    const url = URL.createObjectURL(new Blob([csv], { type: "text/csv;charset=utf-8" }))
    const link = document.createElement("a")
    link.href = url
    link.download = `conciliacion-${fecha}.csv`
    link.click()
    URL.revokeObjectURL(url)
  }

  const totalRegistros = conciliacion?.total ?? recaudos.length
  const totalCorrectos = conciliacion?.correctos ?? 0
  const totalErrores = conciliacion?.errores ?? 0
  const sinDatos = totalRegistros === 0 && !loading

  if (loading && !fecha) {
    return (
      <div className="flex items-center justify-center p-12">
        <div className="text-center">
          <div className="animate-spin rounded-full h-12 w-12 border-2 border-gold/30 border-t-gold mx-auto mb-4" />
          <p className="text-ink-soft">Cargando conciliación...</p>
        </div>
      </div>
    )
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-ink">Conciliación</h1>
          <p className="text-sm text-ink-soft mt-0.5">Compare recaudos de Coordinadora con el sistema</p>
        </div>
      </div>

      <div className="bg-white rounded-2xl border border-gray-200 p-5">
        <div className="flex flex-col sm:flex-row items-start sm:items-center gap-4">
          <div className="flex items-center gap-3">
            <label className="text-sm font-medium text-ink-soft">Fecha:</label>
            <input
              type="date"
              value={fecha}
              onChange={(e) => setFecha(e.target.value)}
              className="border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30"
            />
          </div>
          {fechasDisponibles.length > 0 && (
            <div className="flex items-center gap-2 flex-wrap">
              <span className="text-xs text-ink-muted">Con datos:</span>
              {fechasDisponibles.slice(0, 5).map((f) => (
                <button
                  key={f}
                  onClick={() => setFecha(f)}
                  className={`px-2.5 py-1 rounded-lg text-xs font-medium transition-colors ${
                    f === fecha ? "bg-gold text-white" : "bg-cream text-ink-soft hover:bg-cream-dark"
                  }`}
                >
                  {new Date(f + "T12:00:00").toLocaleDateString("es-CO", { day: "2-digit", month: "short" })}
                </button>
              ))}
            </div>
          )}
        </div>
      </div>

      <div className="flex flex-wrap gap-3">
        <input ref={fileInputRef} type="file" accept=".csv,text/csv" onChange={handleImportar} className="hidden" />
        <button
          onClick={() => fileInputRef.current?.click()}
          className="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 rounded-xl text-sm font-medium text-ink-soft hover:bg-cream transition-colors"
        >
          <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
          </svg>
          Importar CSV
        </button>
        <button
          onClick={descargarReporte}
          className="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 rounded-xl text-sm font-medium text-ink-soft hover:bg-cream transition-colors"
        >
          <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
          </svg>
          Descargar reporte CSV
        </button>
      </div>

      {mensaje && (
        <div className="rounded-xl border border-blue-200 bg-blue-50 px-5 py-3 text-sm text-blue-800 flex items-center gap-2">
          <svg className="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          {mensaje}
        </div>
      )}

      {loading ? (
        <div className="flex items-center justify-center py-12">
          <div className="animate-spin rounded-full h-10 w-10 border-2 border-gold/30 border-t-gold" />
        </div>
      ) : sinDatos ? (
        <div className="bg-white rounded-2xl border border-gray-200 p-12 text-center">
          <svg className="w-12 h-12 mx-auto text-gray-300 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
          </svg>
          <p className="text-ink-soft text-sm mb-1">No hay recaudos para {new Date(fecha + "T12:00:00").toLocaleDateString("es-CO")}</p>
          <p className="text-ink-muted text-xs">Importe un CSV de Coordinadora o seleccione otra fecha</p>
        </div>
      ) : (
        <>
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div className="bg-white rounded-2xl border border-blue-200 p-5">
              <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Total registros</p>
              <p className="text-2xl font-bold text-blue-800 mt-1">{totalRegistros}</p>
              <p className="text-xs text-blue-700 mt-1">Recaudos del día</p>
            </div>
            <div className="bg-white rounded-2xl border border-emerald-200 p-5">
              <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Correctos</p>
              <p className="text-2xl font-bold text-emerald-800 mt-1">{totalCorrectos}</p>
              <p className="text-xs text-emerald-700 mt-1">Coinciden con el sistema</p>
            </div>
            <div className="bg-white rounded-2xl border border-red-200 p-5">
              <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Discrepancias</p>
              <p className="text-2xl font-bold text-red-800 mt-1">{totalErrores}</p>
              <p className="text-xs text-red-700 mt-1">No coinciden</p>
            </div>
            <div className="bg-white rounded-2xl border border-amber-200 p-5">
              <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Órdenes vinculadas</p>
              <p className="text-2xl font-bold text-amber-800 mt-1">{ordenes.length}</p>
              <p className="text-xs text-amber-700 mt-1">En la misma fecha</p>
            </div>
          </div>

          <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
            <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
              <div className="flex items-center gap-2.5">
                <div className="p-1.5 rounded-lg bg-gold/10 text-gold-dark">
                  <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                  </svg>
                </div>
                <h3 className="font-semibold text-ink text-sm">Recaudos de Coordinadora</h3>
                <span className="text-[11px] text-ink-muted">{recaudos.length} registros</span>
              </div>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="bg-gray-100">
                    <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Guía</th>
                    <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Orden</th>
                    <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Monto sistema</th>
                    <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Monto recaudado</th>
                    <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Diferencia</th>
                    <th className="px-5 py-3 text-center font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Estado</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {recaudos.map((r) => {
                    const montoSistema = parseFloat(r.monto_sistema) || 0
                    const montoRecaudado = parseFloat(r.monto_recaudado) || 0
                    const diff = Math.abs(montoSistema - montoRecaudado)
                    const esCorrecto = diff <= 0.01
                    return (
                      <tr key={r.id} className="hover:bg-gray-50 transition-colors">
                        <td className="px-5 py-3 font-medium text-ink">{r.numero_guia}</td>
                        <td className="px-5 py-3 text-ink-soft">#{r.orden_id}</td>
                        <td className="px-5 py-3 text-right text-ink">{formatPrice(montoSistema)}</td>
                        <td className="px-5 py-3 text-right text-ink">{formatPrice(montoRecaudado)}</td>
                        <td className={`px-5 py-3 text-right font-medium ${esCorrecto ? "text-emerald-600" : "text-red-600"}`}>
                          {esCorrecto ? "$0" : formatPrice(diff)}
                        </td>
                        <td className="px-5 py-3 text-center">
                          {esCorrecto ? (
                            <span className="inline-flex items-center gap-1 text-emerald-700 text-xs font-medium">
                              <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                              </svg>
                              OK
                            </span>
                          ) : (
                            <span className="inline-flex items-center gap-1 text-red-700 text-xs font-medium">
                              <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z" />
                              </svg>
                              DISCREPANCIA
                            </span>
                          )}
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          </div>

          <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
            <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
              <div className="flex items-center gap-2.5">
                <div className="p-1.5 rounded-lg bg-gold/10 text-gold-dark">
                  <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                  </svg>
                </div>
                <h3 className="font-semibold text-ink text-sm">Órdenes relacionadas</h3>
                <span className="text-[11px] text-ink-muted">{ordenes.length} órdenes</span>
              </div>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="bg-gray-100">
                    <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">#</th>
                    <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Cliente</th>
                    <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Estado</th>
                    <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Total</th>
                    <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Guía</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {ordenes.map((o) => (
                    <tr key={o.id} className="hover:bg-gray-50 transition-colors">
                      <td className="px-5 py-3 font-medium text-ink">#{o.id}</td>
                      <td className="px-5 py-3 text-ink-soft">{o.cliente || "—"}</td>
                      <td className="px-5 py-3"><StatusBadge estado={o.estado} /></td>
                      <td className="px-5 py-3 text-right font-medium text-ink">{formatPrice(o.total)}</td>
                      <td className="px-5 py-3 text-ink-soft font-mono text-xs">{o.guia_transporte || "—"}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </>
      )}
    </div>
  )
}
