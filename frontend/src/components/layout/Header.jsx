/**
 * Renderiza la cabecera de navegaci?n, b?squeda y accesos de cuenta/carrito.
 */

import { Link, useNavigate } from "react-router-dom"
import { Search, ShoppingCart, User } from "lucide-react"
import { useState } from "react"
import Logo from "../brand/Logo.jsx"
import { useAuth, ROLES } from "../../contexts/AuthContext.jsx"

export default function Header() {
  const [query, setQuery] = useState("")
  const navigate = useNavigate()
  const { isAuthenticated, role, logout } = useAuth()

  const handleSearch = (e) => {
    e.preventDefault()
    if (query.trim()) navigate(`/catalogo?q=${encodeURIComponent(query.trim())}`)
  }

  // Determinar ruta de cuenta según el rol
  const getAccountRoute = () => {
    if (!isAuthenticated) return "/login"
    if (role === ROLES.ADMIN) return "/admin"
    return "/cuenta"
  }
  
  const accountHref = getAccountRoute()

  return (
    <header className="sticky top-0 z-40 border-b border-gray-200 bg-white">
      <div className="mx-auto flex max-w-7xl flex-col items-center gap-6 px-4 py-4 md:flex-row md:items-center md:justify-between md:gap-10">
        {/* Brand */}
        <Link to="/" className="flex shrink-0 items-center" aria-label="Ir al inicio">
          <Logo size={100} />
        </Link>

        {/* Right cluster */}
        <div className="flex items-center gap-4">
          <form onSubmit={handleSearch} className="relative" role="search">
            <label htmlFor="site-search" className="sr-only">
              Buscar productos
            </label>
            <input
              id="site-search"
              type="search"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="Buscar..."
              className="w-56 rounded-md border border-cream-dark bg-white/60 px-4 py-2 pr-10 text-sm text-ink placeholder:text-ink-muted focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold md:w-64"
            />
            <button
              type="submit"
              aria-label="Buscar"
              className="absolute right-1 top-1/2 -translate-y-1/2 rounded-md p-1.5 text-ink-soft hover:text-gold"
            >
              <Search className="h-4 w-4" />
            </button>
          </form>

          <Link
            to={accountHref}
            aria-label={isAuthenticated ? `Cuenta (${role})` : "Iniciar sesion"}
            className="flex h-10 w-10 items-center justify-center rounded-full border border-cream-dark bg-white/60 text-ink-soft transition hover:border-gold hover:text-gold"
          >
            <User className="h-5 w-5" />
          </Link>

          <Link
            to="/carrito"
            aria-label="Ver carrito"
            className="relative flex h-10 w-10 items-center justify-center rounded-md text-ink-soft transition hover:text-gold"
          >
            <ShoppingCart className="h-6 w-6" strokeWidth={1.5} />
          </Link>

          {isAuthenticated && (
            <>
              <span className="hidden text-xs uppercase tracking-wider text-ink-muted md:inline">
                {role === ROLES.ADMIN ? 'Admin' : 'Cliente'}
              </span>
              <button
                type="button"
                onClick={logout}
                className="hidden text-xs uppercase tracking-wider text-ink-muted hover:text-gold md:inline"
              >
                Salir
              </button>
            </>
          )}
        </div>
      </div>
    </header>
  )
}
