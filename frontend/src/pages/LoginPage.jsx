/**
 * Gestiona el formulario de inicio de sesi?n y el registro de clientes.
 */

import { useState } from "react"
import { Link, useLocation, useNavigate } from "react-router-dom"
import { useAuth, ROLES } from "../contexts/AuthContext.jsx"
import Logo from "../components/brand/Logo.jsx"

export default function LoginPage() {
  const navigate = useNavigate()
  const location = useLocation()
  const { login, register } = useAuth()
  const from = location.state?.from?.pathname || "/"

  const [email, setEmail] = useState("")
  const [password, setPassword] = useState("")
  const [name, setName] = useState("")
  const [tipoDocumento, setTipoDocumento] = useState("CC")
  const [numeroDocumento, setNumeroDocumento] = useState("")
  const [documento, setDocumento] = useState(null)
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(false)
  const [mode, setMode] = useState("login") // login o registro

  const handleSubmit = async (e) => {
    e.preventDefault()
    setError(null)
    
    // Validación básica
    if (!email || !password) {
      setError("Por favor completa todos los campos")
      return
    }
    
    if (mode === "registro") {
      if (!name || name.trim().length < 3) {
        setError("El nombre debe tener al menos 3 caracteres")
        return
      }
      if (!numeroDocumento.trim() || !documento) {
        setError("Ingresa tu número de documento y adjunta una imagen o PDF legible.")
        return
      }
      
      if (password.length < 8) {
        setError("La contraseña debe tener al menos 8 caracteres")
        return
      }
    }

    setLoading(true)
    try {
      let result
      
      if (mode === "registro") {
        result = await register({
          name: name.trim(),
          email,
          password,
          tipoDocumento,
          numeroDocumento: numeroDocumento.trim(),
          documento,
        })
      } else {
        result = await login({ email, password })
      }
      
      if (result.user) {
        // Redireccionar según el rol del usuario
        const role = (result.user.role || result.user.rol || "").toLowerCase()
        let redirectPath = from
        
        // Redireccionar según el rol del usuario
        if (role === ROLES.ADMIN) {
          redirectPath = "/admin"
        } else if (role === ROLES.REPARTIDOR) {
          redirectPath = "/repartidor"
        } else {
          // Clientes van a su cuenta o a la página de origen
          redirectPath = from === "/login" || from === "/" ? "/cuenta" : from
        }
        
        navigate(redirectPath, { replace: true })
      }
    } catch (err) {
      console.error("Error de autenticación:", err)
      setError(err.message || "No fue posible completar la operación. Intenta de nuevo.")
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="flex min-h-screen items-center justify-center bg-cream px-4 py-12">
      <div className="stagger-enter w-full max-w-md rounded-3xl bg-white/80 p-8 shadow-card" style={{ animationDelay: "0.05s" }}>
        <div className="mb-6 flex flex-col items-center stagger-enter" style={{ animationDelay: "0.1s" }}>
          <Logo size={64} />
          <p className="mt-3 text-sm text-ink-muted">
            {mode === "login" ? "Inicia sesión en tu cuenta" : "Crea tu cuenta"}
          </p>
        </div>

        <form onSubmit={handleSubmit} className="flex flex-col gap-4">
          {mode === "registro" && (
            <div className="stagger-enter" style={{ animationDelay: "0.15s" }}>
              <label htmlFor="name" className="mb-1 block text-sm text-ink-soft">
                Nombre completo
              </label>
              <input
                id="name"
                type="text"
                required
                value={name}
                onChange={(e) => setName(e.target.value)}
                placeholder="Juan Pérez"
                className="w-full rounded-md border border-cream-dark bg-white px-4 py-2.5 text-sm focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold transition-all duration-200"
              />
              <p className="text-xs text-gray-500 mt-1">Mínimo 3 caracteres</p>
            </div>
          )}

          {mode === "registro" && (
            <>
              <div>
                <label htmlFor="tipo-documento" className="mb-1 block text-sm text-ink-soft">
                  Tipo de documento
                </label>
                <select
                  id="tipo-documento"
                  value={tipoDocumento}
                  onChange={(e) => setTipoDocumento(e.target.value)}
                  className="w-full rounded-md border border-cream-dark bg-white px-4 py-2.5 text-sm focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                >
                  <option value="CC">Cédula de ciudadanía</option>
                  <option value="CE">Cédula de extranjería</option>
                  <option value="PA">Pasaporte</option>
                  <option value="NIT">NIT</option>
                </select>
              </div>
              <div>
                <label htmlFor="numero-documento" className="mb-1 block text-sm text-ink-soft">
                  Número de documento
                </label>
                <input
                  id="numero-documento"
                  type="text"
                  required
                  value={numeroDocumento}
                  onChange={(e) => setNumeroDocumento(e.target.value)}
                  placeholder="Número como aparece en el documento"
                  className="w-full rounded-md border border-cream-dark bg-white px-4 py-2.5 text-sm focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                />
              </div>
              <div>
                <label htmlFor="documento" className="mb-1 block text-sm text-ink-soft">
                  Foto o PDF del documento
                </label>
                <input
                  id="documento"
                  type="file"
                  accept="image/jpeg,image/png,application/pdf"
                  required
                  onChange={(e) => setDocumento(e.target.files?.[0] || null)}
                  className="w-full text-sm text-ink-soft file:mr-3 file:rounded-md file:border-0 file:bg-cream px-2 py-2"
                />
                <p className="mt-1 text-xs text-gray-500">
                  El OCR comprobará que el número leído coincida. No confirma autenticidad ni identidad biométrica.
                </p>
              </div>
            </>
          )}
          
          <div className={`stagger-enter ${mode === "login" ? "" : ""}`} style={{ animationDelay: mode === "login" ? "0.15s" : "0.2s" }}>
            <label htmlFor="email" className="mb-1 block text-sm text-ink-soft">
              Correo electrónico
            </label>
            <input
              id="email"
              type="email"
              required
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              placeholder="tu@email.com"
              className="w-full rounded-md border border-cream-dark bg-white px-4 py-2.5 text-sm focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold transition-all duration-200"
            />
          </div>

          <div className="stagger-enter" style={{ animationDelay: mode === "login" ? "0.2s" : "0.25s" }}>
            <label htmlFor="password" className="mb-1 block text-sm text-ink-soft">
              Contraseña
            </label>
            <input
              id="password"
              type="password"
              required
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              placeholder="••••••••"
              className="w-full rounded-md border border-cream-dark bg-white px-4 py-2.5 text-sm focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold transition-all duration-200"
            />
            {mode === "registro" && (
              <p className="text-xs text-gray-500 mt-1">
                Mínimo 8 caracteres, con mayúscula, minúscula, número y carácter especial
              </p>
            )}
          </div>

          {error && (
            <div className="stagger-enter rounded-md bg-red-50 border border-red-200 p-3 text-sm text-red-600" style={{ animationDelay: "0.25s" }}>
              {error}
            </div>
          )}

          <button
            type="submit"
            disabled={loading}
            className={`stagger-enter mt-2 rounded-md bg-gold py-2.5 text-sm font-medium uppercase tracking-wider text-white transition-all duration-200 hover:bg-gold-dark hover:shadow-lg hover:shadow-gold/20 disabled:opacity-60 active:scale-[0.98]`}
            style={{ animationDelay: "0.3s" }}
          >
            {loading ? `${mode === "login" ? "Ingresando" : "Registrando"}...` : (mode === "login" ? "Iniciar sesión" : "Registrarse")}
          </button>

          <div className="stagger-enter text-center" style={{ animationDelay: "0.35s" }}>
            {mode === "login" ? (
              <p className="text-sm text-ink-muted">
                ¿No tienes cuenta?{" "}
                <button
                  type="button"
                  onClick={() => setMode("registro")}
                  className="text-gold hover:underline font-medium transition-colors"
                >
                  Regístrate aquí
                </button>
              </p>
            ) : (
              <p className="text-sm text-ink-muted">
                ¿Ya tienes cuenta?{" "}
                <button
                  type="button"
                  onClick={() => setMode("login")}
                  className="text-gold hover:underline font-medium transition-colors"
                >
                  Inicia sesión
                </button>
              </p>
            )}
          </div>

          <Link to="/" className="stagger-enter mt-2 text-center text-sm text-gold hover:underline transition-colors" style={{ animationDelay: "0.45s" }}>
            Volver al catálogo
          </Link>
        </form>
      </div>
    </div>
  )
}
