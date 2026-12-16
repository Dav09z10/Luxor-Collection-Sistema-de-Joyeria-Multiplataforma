/**
 * Resume indicadores operativos y accesos principales del panel administrativo.
 */

import { useEffect, useState, useCallback } from "react"
import { Link } from "react-router-dom"
import { formatPrice } from "../../data/products.js"
import { adminDashboardApi, adminReportsApi, alertsApi } from "../../services/api.js"

const KPI_ICONS = {
  ventas: (
    <svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
    </svg>
  ),
  pedidos: (
    <svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
    </svg>
  ),
  stock: (
    <svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
    </svg>
  ),
  clientes: (
    <svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z" />
    </svg>
  ),
  pendientes: (
    <svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
    </svg>
  ),
}

function KpiCard({ icon, label, value, subtext, color, loading }) {
  return (
    <div className={`relative overflow-hidden rounded-2xl border ${color.border} ${color.bg} p-5 transition-all hover:shadow-lg hover:-translate-y-0.5`}>
      <div className="flex items-start justify-between">
        <div className={`p-2.5 rounded-xl ${color.iconBg} ${color.iconText}`}>
          {icon}
        </div>
        {loading && (
          <div className="w-5 h-5 border-2 border-gold/30 border-t-gold rounded-full animate-spin" />
        )}
      </div>
      <div className="mt-4">
        <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">{label}</p>
        <p className={`text-2xl font-bold mt-1 ${color.valueText}`}>{value}</p>
        {subtext && <p className={`text-xs mt-1 ${color.subtext}`}>{subtext}</p>}
      </div>
    </div>
  )
}

function AlertBadge({ nivel }) {
  const colors = {
    critico: "bg-red-600 text-white",
    alto: "bg-orange-500 text-white",
    medio: "bg-amber-500 text-white",
    bajo: "bg-blue-500 text-white",
  }
  return (
    <span className={`inline-block px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase ${colors[nivel] || colors.medio}`}>
      {nivel}
    </span>
  )
}

function OrderStatusBadge({ estado }) {
  const styles = {
    pendiente: "bg-amber-500 text-white",
    confirmado: "bg-blue-500 text-white",
    pagado: "bg-emerald-600 text-white",
    en_preparacion: "bg-purple-500 text-white",
    en_transito: "bg-cyan-600 text-white",
    entregado: "bg-emerald-600 text-white",
    cancelado: "bg-red-600 text-white",
  }
  return (
    <span className={`inline-block px-2.5 py-0.5 rounded-full text-[11px] font-medium ${styles[estado] || "bg-gray-500 text-white"}`}>
      {estado?.replace(/_/g, ' ')}
    </span>
  )
}

export default function AdminDashboard() {
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)

  const cargarDashboard = useCallback(async () => {
    try {
      setLoading(true)
      const result = await adminDashboardApi.resumen()
      setData(result)
    } catch (err) {
      console.error("Error cargando dashboard:", err)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    cargarDashboard()
  }, [cargarDashboard])

  const kpis = data?.kpis || {}
  const stockCritico = data?.stock_critico || []
  const alertas = data?.alertas || []
  const rentabilidad = data?.rentabilidad || []
  const ultimasOrdenes = data?.ultimas_ordenes || []

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-ink">Dashboard</h1>
          <p className="text-sm text-ink-soft mt-0.5">Resumen operativo de Luxor Collection</p>
        </div>
        <div className="flex items-center gap-3">
          <button
            onClick={cargarDashboard}
            disabled={loading}
            className="inline-flex items-center gap-2 px-4 py-2 bg-gold text-white rounded-xl text-sm font-medium hover:bg-gold-dark transition-colors disabled:opacity-50"
          >
            <svg className={`w-4 h-4 ${loading ? "animate-spin" : ""}`} fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
            </svg>
            {loading ? "Cargando..." : "Actualizar"}
          </button>
        </div>
      </div>

      {/* KPI Grid */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <KpiCard
          icon={KPI_ICONS.ventas}
          label="Ventas cobradas hoy"
          value={formatPrice(kpis.ventas_hoy || 0)}
          subtext={`${kpis.pedidos_hoy || 0} órdenes · ${kpis.entregados_hoy || 0} entregadas`}
          color={{
            bg: "bg-emerald-50",
            border: "border-emerald-200",
            iconBg: "bg-emerald-600",
            iconText: "text-white",
            valueText: "text-emerald-800",
            subtext: "text-emerald-700",
          }}
          loading={loading}
        />
        <KpiCard
          icon={KPI_ICONS.pedidos}
          label="Órdenes pendientes"
          value={kpis.pedidos_pendientes || 0}
          subtext={`${kpis.pedidos_hoy || 0} nuevas hoy`}
          color={{
            bg: "bg-amber-50",
            border: "border-amber-200",
            iconBg: "bg-amber-600",
            iconText: "text-white",
            valueText: "text-amber-800",
            subtext: "text-amber-700",
          }}
          loading={loading}
        />
        <KpiCard
          icon={KPI_ICONS.stock}
          label="Stock crítico"
          value={kpis.stock_critico || 0}
          subtext={`${kpis.alertas_pendientes || 0} alertas activas`}
          color={{
            bg: "bg-red-50",
            border: "border-red-200",
            iconBg: "bg-red-600",
            iconText: "text-white",
            valueText: "text-red-800",
            subtext: "text-red-700",
          }}
          loading={loading}
        />
        <KpiCard
          icon={KPI_ICONS.clientes}
          label="Clientes"
          value={kpis.clientes || 0}
          subtext={`${kpis.kyc_pendientes || 0} KYC pendientes`}
          color={{
            bg: "bg-blue-50",
            border: "border-blue-200",
            iconBg: "bg-blue-600",
            iconText: "text-white",
            valueText: "text-blue-800",
            subtext: "text-blue-700",
          }}
          loading={loading}
        />
      </div>

      {/* Main Content Grid */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Recent Orders */}
        <div className="lg:col-span-2 bg-white rounded-2xl border border-gray-200 overflow-hidden">
          <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
            <div className="flex items-center gap-2.5">
              <div className="p-1.5 rounded-lg bg-gold/10 text-gold-dark">
                <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                </svg>
              </div>
              <h3 className="font-semibold text-ink">Últimas órdenes</h3>
            </div>
            <Link to="/admin/ordenes" className="text-sm text-gold hover:text-gold-dark font-medium transition-colors">
              Ver todas
            </Link>
          </div>
          <div className="overflow-x-auto">
            {ultimasOrdenes.length === 0 ? (
              <div className="px-5 py-10 text-center text-ink-soft text-sm">No hay órdenes recientes</div>
            ) : (
              <table className="w-full text-sm">
                <thead>
                  <tr className="bg-gray-100">
                    <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">#</th>
                    <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Cliente</th>
                    <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Estado</th>
                    <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Total</th>
                    <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Fecha</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {ultimasOrdenes.map((orden) => (
                    <tr key={orden.id} className="hover:bg-gray-50 transition-colors">
                      <td className="px-5 py-3 font-medium text-ink">#{orden.id}</td>
                      <td className="px-5 py-3 text-ink-soft">{orden.cliente || "—"}</td>
                      <td className="px-5 py-3"><OrderStatusBadge estado={orden.estado} /></td>
                      <td className="px-5 py-3 text-right font-medium text-ink">{formatPrice(orden.total)}</td>
                      <td className="px-5 py-3 text-right text-ink-soft text-xs">
                        {new Date(orden.fecha_creacion).toLocaleDateString("es-CO", { day: "2-digit", month: "short" })}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>
        </div>

        {/* Sidebar Widgets */}
        <div className="space-y-6">
          {/* Gold Price Widget */}
          <div className="bg-ink rounded-2xl p-5 text-white border border-gray-700">
            <div className="flex items-center gap-2 mb-3">
              <div className="p-1.5 rounded-lg bg-gold/20">
                <svg className="w-4 h-4 text-gold" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
              </div>
              <span className="text-sm font-medium text-gold">Cotización</span>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <p className="text-[11px] text-gray-400 uppercase tracking-wider">TRM</p>
                <p className="text-lg font-bold text-white">$ {Number(kpis.trm || 0).toLocaleString("es-CO")}</p>
              </div>
              <div>
                <p className="text-[11px] text-gray-400 uppercase tracking-wider">Oro / gr</p>
                <p className="text-lg font-bold text-white">$ {Number(kpis.precio_oro_gramo || 0).toLocaleString("es-CO")}</p>
              </div>
            </div>
          </div>

          {/* Critical Stock */}
          <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
            <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
              <div className="flex items-center gap-2.5">
                <div className="p-1.5 rounded-lg bg-red-600 text-white">
                  <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z" />
                  </svg>
                </div>
                <h3 className="font-semibold text-ink text-sm">Stock crítico</h3>
                {stockCritico.length > 0 && (
                  <span className="bg-red-600 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full">{stockCritico.length}</span>
                )}
              </div>
              <Link to="/admin/productos" className="text-xs text-gold hover:text-gold-dark font-medium">Gestionar</Link>
            </div>
            <div className="divide-y divide-gray-100 max-h-64 overflow-y-auto">
              {stockCritico.length === 0 ? (
                <div className="px-5 py-8 text-center text-ink-soft text-sm">Todo en orden — sin stock crítico</div>
              ) : (
                stockCritico.slice(0, 5).map((p) => (
                  <div key={p.id} className="px-5 py-3 flex items-center justify-between">
                    <div className="min-w-0 flex-1">
                      <p className="text-sm text-ink font-medium truncate">{p.nombre}</p>
                      <p className="text-[11px] text-ink-soft">SKU: {p.sku}</p>
                    </div>
                    <span className={`ml-3 text-xs font-bold px-2 py-1 rounded-lg ${
                      p.stock === 0 ? "bg-red-600 text-white" : "bg-amber-500 text-white"
                    }`}>
                      {p.stock} uni.
                    </span>
                  </div>
                ))
              )}
            </div>
          </div>
        </div>
      </div>

      {/* Profitability & Alerts Row */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Profitability */}
        <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
          <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
            <div className="flex items-center gap-2.5">
              <div className="p-1.5 rounded-lg bg-emerald-600 text-white">
                <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                </svg>
              </div>
              <h3 className="font-semibold text-ink text-sm">Rentabilidad por categoría</h3>
            </div>
            <Link to="/admin/reportes" className="text-xs text-gold hover:text-gold-dark font-medium">Ver detalle</Link>
          </div>
          <div className="overflow-x-auto">
            {rentabilidad.length === 0 ? (
              <div className="px-5 py-10 text-center text-ink-soft text-sm">No hay datos de rentabilidad</div>
            ) : (
              <table className="w-full text-sm">
                <thead>
                  <tr className="bg-gray-100">
                    <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Categoría</th>
                    <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Ventas</th>
                    <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Utilidad</th>
                    <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Margen</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {rentabilidad.map((row) => {
                    const montoStr = row.monto || ''
                    const isPositive = !montoStr.startsWith('-$') && montoStr !== ''
                    return (
                      <tr key={row.categoria} className="hover:bg-gray-50 transition-colors">
                        <td className="px-5 py-3 font-medium text-ink">{row.categoria}</td>
                        <td className="px-5 py-3 text-right text-ink-soft">{row.ventas}</td>
                        <td className={`px-5 py-3 text-right font-medium ${isPositive ? "text-emerald-700" : "text-red-700"}`}>
                          {row.monto}
                        </td>
                        <td className="px-5 py-3 text-right">
                          <span className={`inline-flex items-center gap-1.5 text-xs font-semibold ${
                            isPositive ? "text-emerald-700" : "text-red-700"
                          }`}>
                            <span className={`w-1.5 h-1.5 rounded-full ${isPositive ? "bg-emerald-600" : "bg-red-600"}`} />
                            {row.margen}
                          </span>
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            )}
          </div>
          <div className="px-5 py-3 border-t border-gray-200 bg-gray-50">
            <button
              onClick={() => adminReportsApi.descargarExport().catch((err) => alert(err.message))}
              className="inline-flex items-center gap-1.5 text-xs text-ink-soft hover:text-ink transition-colors"
            >
              <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
              </svg>
              Descargar CSV
            </button>
          </div>
        </div>

        {/* Alerts */}
        <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
          <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
            <div className="flex items-center gap-2.5">
              <div className="p-1.5 rounded-lg bg-amber-600 text-white">
                <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                </svg>
              </div>
              <h3 className="font-semibold text-ink text-sm">Alertas del sistema</h3>
              {alertas.length > 0 && (
                <span className="bg-amber-600 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full">{alertas.length}</span>
              )}
            </div>
          </div>
          <div className="divide-y divide-gray-100 max-h-80 overflow-y-auto">
            {alertas.length === 0 ? (
              <div className="px-5 py-10 text-center text-ink-soft text-sm">No hay alertas pendientes</div>
            ) : (
              alertas.map((alerta) => (
                <div key={alerta.id} className="px-5 py-3.5 hover:bg-gray-50 transition-colors">
                  <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center gap-2 mb-1">
                        <AlertBadge nivel={alerta.nivel || "medio"} />
                        <p className="text-sm font-medium text-ink truncate">{alerta.titulo}</p>
                      </div>
                      <p className="text-xs text-ink-soft line-clamp-2">{alerta.descripcion}</p>
                    </div>
                    <button
                      onClick={async () => {
                        await alertsApi.marcarLeida(alerta.id)
                        await cargarDashboard()
                      }}
                      className="shrink-0 px-2.5 py-1 text-[10px] font-medium text-ink-soft border border-gray-300 rounded-lg hover:bg-gray-100 hover:text-ink transition-colors"
                    >
                      OK
                    </button>
                  </div>
                </div>
              ))
            )}
          </div>
        </div>
      </div>
    </div>
  )
}
