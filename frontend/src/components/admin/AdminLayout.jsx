/**
 * Proporciona navegaci?n, estructura y controles compartidos para las pantallas administrativas.
 */

import { useState, useEffect, useRef, useCallback } from "react"
import { Link, NavLink, Outlet, useNavigate } from "react-router-dom"
import { useAuth } from "../../contexts/AuthContext.jsx"
import { alertsApi } from "../../services/api.js"
import Logo from "../brand/Logo.jsx"

const NAV_ITEMS = [
  { path: "/admin", label: "Dashboard", end: true },
  { path: "/admin/productos", label: "Productos" },
  { path: "/admin/ordenes", label: "Ordenes" },
  { path: "/admin/repartidores", label: "Repartidores" },
  { path: "/admin/clientes", label: "Clientes" },
  { path: "/admin/reportes", label: "Reportes" },
  { path: "/admin/conciliacion", label: "Conciliacion" },
  { path: "/admin/precios", label: "Actualizar precios" },
  { path: "/admin/kyc", label: "Verificaciones KYC" },
]

function AlertBadge({ nivel }) {
  const colors = {
    critico: "bg-red-500 text-white",
    alto: "bg-orange-500 text-white",
    medio: "bg-amber-500 text-white",
    bajo: "bg-blue-500 text-white",
  }
  return (
    <span className={`inline-block px-1.5 py-0.5 rounded-full text-[10px] font-semibold uppercase leading-none ${colors[nivel] || colors.medio}`}>
      {nivel}
    </span>
  )
}

function timeAgo(dateStr) {
  if (!dateStr) return ""
  const diff = Date.now() - new Date(dateStr).getTime()
  const mins = Math.floor(diff / 60000)
  if (mins < 1) return "ahora"
  if (mins < 60) return `hace ${mins} min`
  const hrs = Math.floor(mins / 60)
  if (hrs < 24) return `hace ${hrs}h`
  const days = Math.floor(hrs / 24)
  return `hace ${days}d`
}

export default function AdminLayout() {
  const navigate = useNavigate()
  const { logout } = useAuth()
  const [alertas, setAlertas] = useState([])
  const [noLeidas, setNoLeidas] = useState(0)
  const [dropdownOpen, setDropdownOpen] = useState(false)
  const dropdownRef = useRef(null)
  const bellRef = useRef(null)

  const cargarAlertas = useCallback(async () => {
    try {
      const data = await alertsApi.listar()
      setAlertas(data)
      setNoLeidas(data.length)
    } catch {
      // silently fail
    }
  }, [])

  useEffect(() => {
    cargarAlertas()
    const interval = setInterval(cargarAlertas, 30000)
    return () => clearInterval(interval)
  }, [cargarAlertas])

  useEffect(() => {
    if (!dropdownOpen) return
    const handleClick = (e) => {
      if (
        dropdownRef.current &&
        !dropdownRef.current.contains(e.target) &&
        bellRef.current &&
        !bellRef.current.contains(e.target)
      ) {
        setDropdownOpen(false)
      }
    }
    document.addEventListener("mousedown", handleClick)
    return () => document.removeEventListener("mousedown", handleClick)
  }, [dropdownOpen])

  const handleMarcarLeida = async (id) => {
    try {
      await alertsApi.marcarLeida(id)
      setAlertas((prev) => prev.filter((a) => a.id !== id))
      setNoLeidas((prev) => Math.max(0, prev - 1))
    } catch {
      // silently fail
    }
  }

  const handleLogout = () => {
    logout()
    navigate("/")
  }

  return (
    <div className="min-h-screen bg-gray-50">
      {/* Header */}
      <header className="bg-white border-b border-gray-200 px-4 py-3">
        <div className="max-w-7xl mx-auto flex items-center justify-between">
          <div className="flex items-center gap-3">
            <Link to="/admin" className="flex items-center gap-4">
              <Logo size={48} />
              <span className="font-serif text-lg text-gray-800 tracking-wide pt-1">PANEL ADMIN</span>
            </Link>
          </div>
          <div className="flex items-center gap-4">
            {/* Bell */}
            <div className="relative">
              <button
                ref={bellRef}
                onClick={() => setDropdownOpen((prev) => !prev)}
                className="text-gray-600 hover:text-gray-800 relative transition-colors"
                title="Alertas del sistema"
              >
                <svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                </svg>
                {noLeidas > 0 && (
                  <span className="absolute -top-1.5 -right-1.5 min-w-[18px] h-[18px] bg-red-500 text-white text-[10px] font-bold rounded-full flex items-center justify-center px-1 shadow-sm">
                    {noLeidas > 99 ? "99+" : noLeidas}
                  </span>
                )}
              </button>

              {/* Dropdown */}
              {dropdownOpen && (
                <div
                  ref={dropdownRef}
                  className="absolute right-0 top-full mt-2 w-80 sm:w-96 bg-white rounded-2xl shadow-xl border border-gray-200 z-50 overflow-hidden"
                >
                  <div className="flex items-center justify-between px-4 py-3 border-b border-gray-200 bg-cream">
                    <div className="flex items-center gap-2">
                      <h3 className="text-sm font-bold text-ink">Alertas</h3>
                      {noLeidas > 0 && (
                        <span className="bg-amber-600 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full">
                          {noLeidas} sin leer
                        </span>
                      )}
                    </div>
                    <Link
                      to="/admin"
                      onClick={() => setDropdownOpen(false)}
                      className="text-[11px] font-medium text-gold hover:text-gold-dark transition-colors"
                    >
                      Ver todas
                    </Link>
                  </div>
                  <div className="max-h-72 overflow-y-auto divide-y divide-gray-100">
                    {alertas.length === 0 ? (
                      <div className="flex flex-col items-center justify-center py-10 text-ink-muted">
                        <svg className="w-8 h-8 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <p className="text-sm">No hay alertas pendientes</p>
                      </div>
                    ) : (
                      alertas.map((alerta) => (
                        <div key={alerta.id} className="px-4 py-3 hover:bg-cream/50 transition-colors">
                          <div className="flex items-start justify-between gap-2">
                            <div className="min-w-0 flex-1">
                              <div className="flex items-center gap-1.5 mb-0.5">
                                <AlertBadge nivel={alerta.nivel || "medio"} />
                                <span className="text-[11px] text-ink-muted">{timeAgo(alerta.creado_en)}</span>
                              </div>
                              <p className="text-sm font-medium text-ink truncate">{alerta.titulo}</p>
                              {alerta.descripcion && (
                                <p className="text-xs text-ink-soft line-clamp-2 mt-0.5">{alerta.descripcion}</p>
                              )}
                            </div>
                            <button
                              onClick={() => handleMarcarLeida(alerta.id)}
                              className="shrink-0 px-2 py-1 text-[10px] font-medium text-ink-soft border border-gray-300 rounded-lg hover:bg-gray-100 hover:text-ink transition-colors mt-1"
                            >
                              OK
                            </button>
                          </div>
                        </div>
                      ))
                    )}
                  </div>
                </div>
              )}
            </div>

            <button
              onClick={handleLogout}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium text-gray-600 hover:text-red-600 border border-gray-300 rounded-xl hover:border-red-300 hover:bg-red-50 transition-all"
              title="Cerrar sesión"
            >
              <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
              </svg>
              Cerrar sesión
            </button>
          </div>
        </div>
      </header>

      {/* Nav */}
      <nav className="bg-white border-b border-gray-200 px-4">
        <div className="max-w-7xl mx-auto flex gap-1 overflow-x-auto">
          {NAV_ITEMS.map((item) => (
            <NavLink
              key={item.path}
              to={item.path}
              end={item.end}
              className={({ isActive }) =>
                `px-4 py-3 text-sm font-medium whitespace-nowrap border-b-2 transition-colors ${
                  isActive
                    ? "border-gold text-gold"
                    : "border-transparent text-gray-600 hover:text-gray-800"
                }`
              }
            >
              {item.label}
            </NavLink>
          ))}
        </div>
      </nav>

      {/* Content */}
      <main className="max-w-7xl mx-auto px-4 py-6">
        <Outlet />
      </main>
    </div>
  )
}
