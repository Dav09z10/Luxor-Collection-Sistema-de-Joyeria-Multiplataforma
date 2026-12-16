/**
 * Solicita y presenta reportes administrativos de ventas y rentabilidad.
 */

import { useState, useEffect, useCallback } from "react"
import { formatPrice } from "../../data/products.js"
import { adminReportsApi, productsApi, adminOrdersApi } from "../../services/api.js"

const PRESETS = [
  { label: "7 días", days: 7 },
  { label: "30 días", days: 30 },
  { label: "90 días", days: 90 },
  { label: "Este mes", days: null },
]

function MiniBar({ value, max, color = "bg-gold" }) {
  const pct = max > 0 ? Math.min((value / max) * 100, 100) : 0
  return (
    <div className="w-full bg-gray-100 rounded-full h-1.5 overflow-hidden">
      <div className={`h-full rounded-full transition-all duration-500 ${color}`} style={{ width: `${pct}%` }} />
    </div>
  )
}

function sumProp(arr, prop) {
  return arr.reduce((s, o) => s + (parseFloat(o[prop]) || 0), 0)
}

export default function AdminReports() {
  const [loading, setLoading] = useState(true)
  const [reporte, setReporte] = useState(null)
  const [inicio, setInicio] = useState("")
  const [fin, setFin] = useState("")

  useEffect(() => {
    const hoy = new Date()
    const hace30 = new Date(hoy.getTime() - 30 * 24 * 60 * 60 * 1000)
    setInicio(hace30.toISOString().split("T")[0])
    setFin(hoy.toISOString().split("T")[0])
  }, [])

  const cargar = useCallback(async () => {
    if (!inicio || !fin) return
    try {
      setLoading(true)
      const [dataR, prods, ords] = await Promise.all([
        adminReportsApi.getRentabilidad(inicio, fin),
        productsApi.list({ perPage: 1000 }),
        adminOrdersApi.list({ perPage: 1000 }),
      ])
      const items = prods.items || []
      const ordenes = ords.items || []
      const ini = new Date(inicio + "T00:00:00")
      const end = new Date(fin + "T23:59:59")
      const filtradas = ordenes.filter((o) => {
        const f = new Date(o.fecha_creacion || o.creado_en || o.fecha)
        return !isNaN(f.getTime()) && f >= ini && f <= end
      })
      const pagadas = filtradas.filter((o) => o.estado_pago === "pagado")
      const rentCat = Array.isArray(dataR?.categorias) ? dataR.categorias : []
      setReporte({
        productos: {
          total: items.length,
          inventario: items.reduce((s, p) => s + (p.stock || 0), 0),
          valor: items.reduce((s, p) => s + (p.precio || 0) * (p.stock || 0), 0),
          stockBajo: items.filter((p) => p.stock > 0 && p.stock <= 5).length,
          sinStock: items.filter((p) => !p.stock || p.stock === 0).length,
        },
        ventas: {
          total: filtradas.length,
          pagadas: pagadas.length,
          monto: sumProp(filtradas, "total"),
          montoPagado: sumProp(pagadas, "total"),
        },
        rentabilidad: {
          margen: dataR?.margen_global || 0,
          categorias: rentCat,
        },
        periodo: { inicio, fin },
      })
    } catch (err) {
      console.error("Error cargando reportes:", err)
    } finally {
      setLoading(false)
    }
  }, [inicio, fin])

  useEffect(() => {
    if (inicio && fin) cargar()
  }, [cargar])

  useEffect(() => {
    if (!inicio || !fin) return
    const refreshVisible = () => {
      if (document.visibilityState === "visible") cargar()
    }
    const interval = window.setInterval(refreshVisible, 30000)
    window.addEventListener("focus", refreshVisible)
    return () => {
      window.clearInterval(interval)
      window.removeEventListener("focus", refreshVisible)
    }
  }, [inicio, fin, cargar])

  const aplicarPreset = (days) => {
    const hoy = new Date()
    const desde = days ? new Date(hoy.getTime() - days * 86400000) : new Date(hoy.getFullYear(), hoy.getMonth(), 1)
    setInicio(desde.toISOString().split("T")[0])
    setFin(hoy.toISOString().split("T")[0])
  }

  const r = reporte

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-ink">Reportes</h1>
          <p className="text-sm text-ink-soft mt-0.5">Métricas de ventas, inventario y rentabilidad</p>
        </div>
      </div>

      {/* Filters */}
      <div className="bg-white rounded-2xl border border-gray-200 p-5">
        <div className="flex flex-col sm:flex-row items-start sm:items-center gap-4">
          <div className="flex items-center gap-3">
            <div>
              <label className="block text-xs font-medium text-ink-soft mb-1">Desde</label>
              <input
                type="date"
                value={inicio}
                onChange={(e) => setInicio(e.target.value)}
                className="border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30"
              />
            </div>
            <span className="text-ink-muted mt-5">→</span>
            <div>
              <label className="block text-xs font-medium text-ink-soft mb-1">Hasta</label>
              <input
                type="date"
                value={fin}
                onChange={(e) => setFin(e.target.value)}
                className="border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30"
              />
            </div>
          </div>
          <div className="flex items-center gap-2">
            {PRESETS.map((p) => (
              <button
                key={p.label}
                onClick={() => aplicarPreset(p.days)}
                className="px-3 py-1.5 rounded-lg text-xs font-medium bg-cream text-ink-soft hover:bg-cream-dark transition-colors"
              >
                {p.label}
              </button>
            ))}
          </div>
          <button
            onClick={() => adminReportsApi.descargarExport().catch((err) => alert(err.message))}
            className="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 rounded-xl text-sm font-medium text-ink-soft hover:bg-cream transition-colors ml-auto"
          >
            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
            </svg>
            Exportar CSV
          </button>
        </div>
      </div>

      {loading && !r ? (
        <div className="flex items-center justify-center py-12">
          <div className="animate-spin rounded-full h-10 w-10 border-2 border-gold/30 border-t-gold" />
        </div>
      ) : !r ? null : (
        <>
          {/* KPI row */}
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div className="bg-white rounded-2xl border border-blue-200 p-5">
              <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Ventas netas</p>
              <p className="text-2xl font-bold text-blue-800 mt-1">{formatPrice(r.ventas.montoPagado)}</p>
              <p className="text-xs text-blue-700 mt-1">{r.ventas.pagadas} órdenes pagadas</p>
            </div>
            <div className="bg-white rounded-2xl border border-emerald-200 p-5">
              <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Valor inventario</p>
              <p className="text-2xl font-bold text-emerald-800 mt-1">{formatPrice(r.productos.valor)}</p>
              <p className="text-xs text-emerald-700 mt-1">{r.productos.inventario} unidades</p>
            </div>
            <div className="bg-white rounded-2xl border border-amber-200 p-5">
              <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Órdenes totales</p>
              <p className="text-2xl font-bold text-amber-800 mt-1">{r.ventas.total}</p>
              <p className="text-xs text-amber-700 mt-1">{r.ventas.pagadas} pagadas</p>
            </div>
            <div className="bg-white rounded-2xl border border-ink/10 p-5">
              <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Productos</p>
              <p className="text-2xl font-bold text-ink mt-1">{r.productos.total}</p>
              <p className="text-xs text-ink-muted mt-1">{r.productos.sinStock} sin stock</p>
            </div>
          </div>

          {/* Charts row */}
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {/* Sales breakdown */}
            <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
              <div className="px-5 py-4 border-b border-gray-200">
                <div className="flex items-center gap-2.5">
                  <div className="p-1.5 rounded-lg bg-gold/10 text-gold-dark">
                    <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                  </div>
                  <h3 className="font-semibold text-ink text-sm">Ventas del período</h3>
                </div>
              </div>
              <div className="p-5 space-y-4">
                <div>
                  <div className="flex justify-between text-sm mb-1">
                    <span className="text-ink-soft">Monto total</span>
                    <span className="font-medium text-ink">{formatPrice(r.ventas.monto)}</span>
                  </div>
                  <MiniBar value={r.ventas.monto} max={r.ventas.monto || 1} color="bg-gold" />
                </div>
                <div>
                  <div className="flex justify-between text-sm mb-1">
                    <span className="text-ink-soft">Pagado</span>
                    <span className="font-medium text-emerald-600">{formatPrice(r.ventas.montoPagado)}</span>
                  </div>
                  <MiniBar value={r.ventas.montoPagado} max={r.ventas.monto || 1} color="bg-emerald-500" />
                </div>
                <div className="grid grid-cols-2 gap-4 pt-2">
                  <div className="bg-emerald-50 rounded-xl p-3 text-center">
                    <p className="text-2xl font-bold text-emerald-700">
                      {r.ventas.total > 0 ? Math.round((r.ventas.pagadas / r.ventas.total) * 100) : 0}%
                    </p>
                    <p className="text-xs text-emerald-600">Tasa de conversión</p>
                  </div>
                  <div className="bg-amber-50 rounded-xl p-3 text-center">
                    <p className="text-2xl font-bold text-amber-700">
                      {r.ventas.pagadas > 0 ? formatPrice(r.ventas.montoPagado / r.ventas.pagadas) : "$0"}
                    </p>
                    <p className="text-xs text-amber-600">Ticket promedio</p>
                  </div>
                </div>
              </div>
            </div>

            {/* Inventory health */}
            <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
              <div className="px-5 py-4 border-b border-gray-200">
                <div className="flex items-center gap-2.5">
                  <div className="p-1.5 rounded-lg bg-gold/10 text-gold-dark">
                    <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                    </svg>
                  </div>
                  <h3 className="font-semibold text-ink text-sm">Inventario</h3>
                </div>
              </div>
              <div className="p-5 space-y-4">
                <div className="grid grid-cols-3 gap-3">
                  <div className="bg-gray-50 rounded-xl p-3 text-center">
                    <p className="text-lg font-bold text-ink">{r.productos.inventario}</p>
                    <p className="text-[10px] text-ink-muted uppercase tracking-wider mt-0.5">Unidades</p>
                  </div>
                  <div className="bg-amber-50 rounded-xl p-3 text-center">
                    <p className="text-lg font-bold text-amber-700">{r.productos.stockBajo}</p>
                    <p className="text-[10px] text-amber-600 uppercase tracking-wider mt-0.5">Stock bajo</p>
                  </div>
                  <div className="bg-red-50 rounded-xl p-3 text-center">
                    <p className="text-lg font-bold text-red-700">{r.productos.sinStock}</p>
                    <p className="text-[10px] text-red-600 uppercase tracking-wider mt-0.5">Sin stock</p>
                  </div>
                </div>
                <div>
                  <div className="flex justify-between text-sm mb-1">
                    <span className="text-ink-soft">Stock saludable</span>
                    <span className="text-xs text-ink-muted">
                      {r.productos.total - r.productos.stockBajo - r.productos.sinStock} / {r.productos.total}
                    </span>
                  </div>
                  <MiniBar
                    value={r.productos.total - r.productos.stockBajo - r.productos.sinStock}
                    max={r.productos.total || 1}
                    color="bg-emerald-500"
                  />
                </div>
                <div className="flex justify-between text-xs text-ink-muted pt-1">
                  <span>Valor total: {formatPrice(r.productos.valor)}</span>
                </div>
              </div>
            </div>
          </div>

          {/* Profitability by category */}
          {r.rentabilidad.categorias.length > 0 && (
            <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
              <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
                <div className="flex items-center gap-2.5">
                  <div className="p-1.5 rounded-lg bg-gold/10 text-gold-dark">
                    <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                    </svg>
                  </div>
                  <h3 className="font-semibold text-ink text-sm">Rentabilidad por categoría</h3>
                </div>
                {r.rentabilidad.margen && (
                  <span className="text-xs text-ink-muted">Margen global: {(r.rentabilidad.margen * 100).toFixed(1)}%</span>
                )}
              </div>
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead>
                    <tr className="bg-gray-100">
                      <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Categoría</th>
                      <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Ventas</th>
                      <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Costo</th>
                      <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Utilidad</th>
                      <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Margen</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-gray-100">
                    {r.rentabilidad.categorias.map((cat) => {
                      const margen = parseFloat(cat.margen) || 0
                      return (
                        <tr key={cat.categoria} className="hover:bg-gray-50 transition-colors">
                          <td className="px-5 py-3 font-medium text-ink">{cat.categoria}</td>
                          <td className="px-5 py-3 text-right text-ink-soft">{formatPrice(parseFloat(cat.ventas) || 0)}</td>
                          <td className="px-5 py-3 text-right text-ink-soft">{formatPrice(parseFloat(cat.costo) || 0)}</td>
                          <td className={`px-5 py-3 text-right font-medium ${margen >= 0 ? "text-emerald-600" : "text-red-600"}`}>
                            {formatPrice(parseFloat(cat.utilidad || cat.ganancia || 0) || 0)}
                          </td>
                          <td className="px-5 py-3 text-right">
                            <span className={`inline-flex items-center gap-1.5 text-xs font-semibold ${margen >= 0 ? "text-emerald-600" : "text-red-600"}`}>
                              <span className={`w-1.5 h-1.5 rounded-full ${margen >= 0 ? "bg-emerald-500" : "bg-red-500"}`} />
                              {(margen * 100).toFixed(1)}%
                            </span>
                          </td>
                        </tr>
                      )
                    })}
                  </tbody>
                </table>
              </div>
            </div>
          )}

          {/* Period info */}
          <div className="bg-ink/5 rounded-2xl border border-gray-200 px-5 py-3 text-center">
            <p className="text-sm text-ink-muted">
              Reporte del <strong className="text-ink">{new Date(r.periodo.inicio + "T12:00:00").toLocaleDateString("es-CO")}</strong>
              {" al "}
              <strong className="text-ink">{new Date(r.periodo.fin + "T12:00:00").toLocaleDateString("es-CO")}</strong>
            </p>
          </div>
        </>
      )}
    </div>
  )
}
