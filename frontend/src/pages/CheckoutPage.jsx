/**
 * Recopila datos de env?o y pago y env?a la creaci?n de la orden al backend.
 */

import { useState, useEffect } from "react"
import { Link, useNavigate } from "react-router-dom"
import { useCart } from "../contexts/CartContext.jsx"
import { useAuth } from "../contexts/AuthContext.jsx"
import { formatPrice } from "../data/products.js"
import { ordersApi, citiesApi } from "../services/api.js"
import ChatButton from "../components/common/ChatButton.jsx"

export default function CheckoutPage() {
  const navigate = useNavigate()
  const { user, isAuthenticated, login, register } = useAuth()
  const {
    items, subtotal, seguro, envio, total, itemCount, clearCart,
    quote, quoteLoading, quoteError, refreshQuote,
  } = useCart()

  const [step, setStep] = useState(1)
  const [processing, setProcessing] = useState(false)
  const [showAuthModal, setShowAuthModal] = useState(false)
  const [authMode, setAuthMode] = useState("login")
  const [authForm, setAuthForm] = useState({
    email: "",
    password: "",
    name: "",
    tipoDocumento: "CC",
    numeroDocumento: "",
    documento: null,
  })
  const [authError, setAuthError] = useState("")
  const [authLoading, setAuthLoading] = useState(false)
  const [availableCities, setAvailableCities] = useState([])
  const [loadingCities, setLoadingCities] = useState(true)
  const [citiesError, setCitiesError] = useState("")
  const [formData, setFormData] = useState({
    departamento: "Antioquia",
    ciudad: "Medellin",
    direccion: "",
    telefono: "",
    metodoPago: "contraentrega",
    prioridadEnvio: "estandar",
  })
  useEffect(() => {
    const fetchCities = async () => {
      try {
        const cities = await citiesApi.listar()
        setAvailableCities(cities)
        if (cities.length > 0) {
          setFormData(prev => ({
            ...prev,
            ciudad: cities[0].ciudad,
            departamento: cities[0].departamento,
          }))
        }
      } catch (err) {
        console.error("Error cargando ciudades:", err)
        setCitiesError("No se pudieron cargar las ciudades. Verifica que el servidor backend esté corriendo.")
      } finally {
        setLoadingCities(false)
      }
    }
    fetchCities()
  }, [])

  // Manejo de autenticación en modal
  const handleAuthSubmit = async (e) => {
    e.preventDefault()
    setAuthError("")
    setAuthLoading(true)
    
    try {
      let authUser
      if (authMode === "login") {
        const response = await login({ 
          email: authForm.email, 
          password: authForm.password 
        })
        authUser = response.user
      } else {
        const response = await register({ 
          name: authForm.name,
          email: authForm.email, 
          password: authForm.password,
          tipoDocumento: authForm.tipoDocumento,
          numeroDocumento: authForm.numeroDocumento.trim(),
          documento: authForm.documento,
        })
        authUser = response.user
      }
      setShowAuthModal(false)
      const registroCompletado = authMode === "registro"
      setAuthForm({
        email: "",
        password: "",
        name: "",
        tipoDocumento: "CC",
        numeroDocumento: "",
        documento: null,
      })

      if (registroCompletado) {
        await processOrder(authUser)
        return
      }

      await processOrder(authUser)
    } catch (err) {
      setAuthError(err.message || "Error en autenticación")
    } finally {
      setAuthLoading(false)
    }
  }

  const handleContinue = async () => {
    if (!quote || quoteLoading || quoteError) return
    if (!user) {
      setShowAuthModal(true)
      setAuthMode("login")
      return
    }
    await processOrder()
  }

  const processOrder = async (overrideUser = null) => {
    if (!quote || quoteLoading || quoteError) return false
    const currentUser = overrideUser || user
    if (!currentUser || (!isAuthenticated && !overrideUser)) {
      setShowAuthModal(true)
      setAuthMode("login")
      return false
    }

    setProcessing(true)
    try {
      const result = await ordersApi.create({
        usuarioId: currentUser.id,
        items: items.map(item => ({
          product: item.product,
          cantidad: item.quantity || 1,
        })),
        metodoPago: formData.metodoPago,
        prioridadEnvio: formData.prioridadEnvio,
        checkout: {
          nombre: currentUser.name || currentUser.nombre,
          email: currentUser.email,
          telefono: formData.telefono,
          direccion: formData.direccion,
          ciudad: formData.ciudad,
          departamento: formData.departamento,
        },
      })

      if (result.ok || result.orden_id) {
        clearCart()
        navigate(`/pedido-confirmado/${result.orden_id}`, {
          state: {
            orden: result,
            numeroOrden: result.numero_orden,
            correoClienteEstado: result.correo_cliente_estado,
          },
        })
        return true
      } else {
        alert(result.error || "Error al procesar la orden")
        return false
      }
    } catch (error) {
      console.error("Error al crear orden:", error)
      alert(error.message || "Error al procesar la orden. Intenta de nuevo.")
      return false
    } finally {
      setProcessing(false)
    }
  }

  if (items.length === 0) {
    navigate("/carrito")
    return null
  }

  return (
    <div className="min-h-screen bg-background">
      {/* Header */}
      <header className="bg-white border-b border-gray-200 px-4 py-4">
        <div className="max-w-4xl mx-auto flex items-center justify-between">
          <div className="flex items-center gap-3">
            <Link to="/">
              <div className="w-12 h-12 flex items-center justify-center">
                <span className="font-serif text-3xl text-gold font-bold">L</span>
                <span className="font-serif text-3xl text-gold-dark font-light -ml-1">C</span>
              </div>
            </Link>
            <h1 className="font-serif text-xl text-gray-800">CHECKOUT - Paso {step} de 3</h1>
          </div>
          <Link to="/cuenta" className="text-gray-600 hover:text-gray-800">
            <svg className="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
            </svg>
          </Link>
        </div>
      </header>

      <main className="max-w-4xl mx-auto px-4 py-6">
        <div className="grid md:grid-cols-3 gap-6">
          {/* Resumen lateral */}
          <div className="md:col-span-1">
            <div className="bg-white rounded-xl p-4 shadow-sm border border-gray-100">
              <h3 className="font-serif text-gray-800 uppercase mb-3">Resumen de compra</h3>
              <p className="text-gray-600">{itemCount} Productos</p>
              <div className="mt-3 space-y-1 text-sm text-gray-600">
                <p className="flex justify-between"><span>Productos</span><span>{quote ? formatPrice(subtotal) : "—"}</span></p>
                <p className="flex justify-between"><span>Seguro</span><span>{quote ? formatPrice(seguro) : "—"}</span></p>
                <p className="flex justify-between"><span>Envío</span><span>{quote ? (envio === 0 ? "Gratis" : formatPrice(envio)) : "—"}</span></p>
              </div>
              <p className="text-xl font-bold text-gray-900 mt-3">
                TOTAL A PAGAR: {quote ? formatPrice(total) : quoteLoading ? "Calculando..." : "No disponible"}
              </p>
              {quoteError && (
                <div className="mt-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                  <p>{quoteError}</p>
                  <button type="button" onClick={refreshQuote} className="mt-2 font-semibold underline">
                    Reintentar cotización
                  </button>
                </div>
              )}
            </div>
          </div>

          {/* Formulario */}
          <div className="md:col-span-2 space-y-6">
            {/* Datos de envio */}
            <div className="bg-white rounded-xl p-6 shadow-sm border border-gray-100">
              <h3 className="font-serif text-lg text-gray-800 uppercase mb-4">Datos de envio</h3>

              <div className="grid grid-cols-2 gap-4 mb-4">
                <div>
                  <label className="block text-sm text-gray-600 mb-1">Ciudad de entrega:</label>
                  {citiesError && (
                    <div className="bg-red-50 border border-red-300 rounded-lg p-2 mb-2">
                      <p className="text-red-700 text-xs">{citiesError}</p>
                    </div>
                  )}
                  <select
                    value={formData.ciudad}
                    onChange={(e) => {
                      const ciudad = availableCities.find(c => c.ciudad === e.target.value)
                      setFormData({ ...formData, ciudad: e.target.value, departamento: ciudad?.departamento || "" })
                    }}
                    disabled={loadingCities}
                    className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold bg-white"
                  >
                    {loadingCities ? (
                      <option>Cargando ciudades...</option>
                    ) : availableCities.length === 0 ? (
                      <option value="">No hay ciudades disponibles</option>
                    ) : (
                      availableCities.map((c) => (
                        <option key={c.ciudad} value={c.ciudad}>
                          {c.ciudad} - {c.departamento}
                        </option>
                      ))
                    )}
                  </select>
                </div>
                <div>
                  <label className="block text-sm text-gray-600 mb-1">Departamento:</label>
                  <p className="font-medium text-gray-800 mt-2">{formData.departamento || "—"}</p>
                </div>
              </div>

              <p className="text-gray-500 text-sm mb-4">
                El método de pago se coordinará según la cobertura disponible para tu ciudad.
              </p>

              <div className="space-y-4">
                <div>
                  <label className="block text-sm text-gray-600 mb-1">Direccion de entrega:</label>
                  <input
                    type="text"
                    value={formData.direccion}
                    onChange={(e) => setFormData({ ...formData, direccion: e.target.value })}
                    className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold"
                    placeholder="Calle, numero, apto..."
                    required
                  />
                </div>
                <div>
                  <label className="block text-sm text-gray-600 mb-1">Telefono de contacto:</label>
                  <input
                    type="tel"
                    value={formData.telefono}
                    onChange={(e) => setFormData({ ...formData, telefono: e.target.value })}
                    className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold"
                    placeholder="300 123 4567"
                    required
                  />
                </div>
              </div>
            </div>

            <div className="bg-white rounded-xl p-6 shadow-sm border border-gray-100">
              <h3 className="font-serif text-lg text-gray-800 uppercase mb-2">Velocidad de entrega</h3>
              <p className="text-sm text-gray-600 mb-4">
                Elige el plazo estimado. Son días calendario; en esta simulación no cambia el precio del pedido.
              </p>
              <div className="space-y-3">
                {[
                  ["estandar", "Estándar · hasta 7 días"],
                  ["prioritario", "Prioritario · hasta 5 días"],
                  ["express", "Express · hasta 3 días"],
                ].map(([value, label]) => (
                  <label key={value} className="flex items-center gap-3 cursor-pointer">
                    <input
                      type="radio"
                      name="prioridadEnvio"
                      value={value}
                      checked={formData.prioridadEnvio === value}
                      onChange={(e) => setFormData({ ...formData, prioridadEnvio: e.target.value })}
                      className="w-4 h-4 text-gray-800"
                    />
                    <span>{label}</span>
                  </label>
                ))}
              </div>
            </div>

            {/* Metodo de pago */}
            <div className="bg-gray-100 rounded-xl p-6">
              <h3 className="font-serif text-lg text-gray-800 uppercase mb-4 text-center">Metodo de pago</h3>

              <div className="space-y-3">
                <label className="flex items-center gap-3 cursor-pointer">
                  <input
                    type="radio"
                    name="metodoPago"
                    value="contraentrega"
                    checked={formData.metodoPago === "contraentrega"}
                    onChange={(e) => setFormData({ ...formData, metodoPago: e.target.value })}
                    className="w-4 h-4 text-gray-800"
                  />
                  <span className="font-medium">Pago contra entrega - Sin costo adicional</span>
                </label>
                <label className="flex items-center gap-3 cursor-pointer">
                  <input
                    type="radio"
                    name="metodoPago"
                    value="tarjeta"
                    checked={formData.metodoPago === "tarjeta"}
                    onChange={(e) => setFormData({ ...formData, metodoPago: e.target.value })}
                    className="w-4 h-4 text-gray-800"
                  />
                  <span>Tarjeta de credito</span>
                </label>
                <label className="flex items-center gap-3 cursor-pointer">
                  <input
                    type="radio"
                    name="metodoPago"
                    value="transferencia"
                    checked={formData.metodoPago === "transferencia"}
                    onChange={(e) => setFormData({ ...formData, metodoPago: e.target.value })}
                    className="w-4 h-4 text-gray-800"
                  />
                  <span>Transferencia bancaria</span>
                </label>
              </div>
            </div>

            {/* Boton continuar */}
            <button
              onClick={handleContinue}
              disabled={!formData.direccion || !formData.telefono || processing || !quote || quoteLoading || Boolean(quoteError)}
              className={`w-full py-3 rounded-full font-semibold flex items-center justify-center gap-2 transition-colors ${
                formData.direccion && formData.telefono && !processing && quote && !quoteLoading && !quoteError
                  ? "bg-teal-500 text-white hover:bg-teal-600"
                  : "bg-gray-300 text-gray-500 cursor-not-allowed"
              }`}
            >
              {processing ? "Procesando..." : "Continuar"}
              {!processing && (
                <span className="flex items-center">
                  <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 8l4 4m0 0l-4 4m4-4H3" />
                  </svg>
                </span>
              )}
            </button>
            
            {/* Mensajes de validación */}
            {(!formData.direccion || !formData.telefono) && (
              <div className="mt-3 text-sm bg-amber-50 border border-amber-200 p-4 rounded-xl">
                <p className="font-bold text-amber-800 mb-2">Campos pendientes para continuar:</p>
                <ul className="space-y-1.5 text-amber-700">
                  {!formData.direccion && <li className="flex items-center gap-2">📍 <span>Completar dirección de entrega</span></li>}
                  {!formData.telefono && <li className="flex items-center gap-2">📞 <span>Completar teléfono de contacto</span></li>}
                </ul>
              </div>
            )}
          </div>
        </div>
      </main>

      {/* Modal de Autenticación */}
      {showAuthModal && (
        <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
            <h2 className="font-serif text-xl text-gray-800 mb-4">
              {authMode === "login" ? "Iniciar sesión" : "Crear cuenta"}
            </h2>
            
            {authError && (
              <div className="bg-red-100 text-red-600 p-3 rounded-lg mb-4 text-sm">
                {authError}
              </div>
            )}
            
<form onSubmit={handleAuthSubmit} className="space-y-4">
              {authMode === "registro" && (
                <div>
                  <label className="block text-sm text-gray-600 mb-1">Nombre completo *</label>
                  <input
                    type="text"
                    value={authForm.name}
                    onChange={(e) => setAuthForm({ ...authForm, name: e.target.value })}
                    className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold"
                    placeholder="Ej: Juan Pérez"
                    required
                    minLength={3}
                  />
                </div>
              )}
              {authMode === "registro" && (
                <>
                  <div>
                    <label className="block text-sm text-gray-600 mb-1">Tipo de documento *</label>
                    <select
                      value={authForm.tipoDocumento}
                      onChange={(e) => setAuthForm({ ...authForm, tipoDocumento: e.target.value })}
                      className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold bg-white"
                      required
                    >
                      <option value="CC">Cédula de ciudadanía</option>
                      <option value="CE">Cédula de extranjería</option>
                      <option value="PA">Pasaporte</option>
                      <option value="NIT">NIT</option>
                    </select>
                  </div>
                  <div>
                    <label className="block text-sm text-gray-600 mb-1">Número de documento *</label>
                    <input
                      type="text"
                      value={authForm.numeroDocumento}
                      onChange={(e) => setAuthForm({ ...authForm, numeroDocumento: e.target.value })}
                      className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold"
                      required
                    />
                  </div>
                  <div>
                    <label className="block text-sm text-gray-600 mb-1">Foto o PDF del documento *</label>
                    <input
                      type="file"
                      accept="image/jpeg,image/png,application/pdf"
                      onChange={(e) => setAuthForm({ ...authForm, documento: e.target.files?.[0] || null })}
                      className="w-full text-sm text-gray-500"
                      required
                    />
                    <p className="text-xs text-gray-500 mt-1">
                      OCR compara el número; no verifica autenticidad ni identidad biométrica.
                    </p>
                  </div>
                </>
              )}
              
              <div>
                <label className="block text-sm text-gray-600 mb-1">Correo electrónico *</label>
                <input
                  type="email"
                  value={authForm.email}
                  onChange={(e) => setAuthForm({ ...authForm, email: e.target.value })}
                  className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold"
                  placeholder="tu@email.com"
                  required
                />
              </div>
              
              <div>
                <label className="block text-sm text-gray-600 mb-1">Contraseña *</label>
                <input
                  type="password"
                  value={authForm.password}
                  onChange={(e) => setAuthForm({ ...authForm, password: e.target.value })}
                  className="w-full border border-gray-300 rounded-lg px-4 py-2 focus:outline-none focus:border-gold"
                  placeholder="Mín 8 caracteres, mayúscula, minúscula, número y símbolo"
                  required
                  minLength={8}
                />
                <p className="text-xs text-gray-500 mt-1">Debe tener mayúscula, minúscula, número y símbolo</p>
              </div>

              <button
                type="submit"
                disabled={authLoading}
                className="w-full bg-gold text-white py-3 rounded-full font-semibold hover:bg-gold-dark disabled:opacity-60"
              >
                {authLoading ? "Procesando..." : authMode === "login" ? "Iniciar sesión" : "Registrarse"}
              </button>
            </form>

            <div className="mt-4 text-center">
              {authMode === "login" ? (
                <p className="text-sm text-gray-600">
                  ¿No tienes cuenta?{" "}
                  <button 
                    onClick={() => { setAuthMode("registro"); setAuthError("") }}
                    className="text-gold hover:underline font-medium"
                  >
                    Regístrate aquí
                  </button>
                </p>
              ) : (
                <p className="text-sm text-gray-600">
                  ¿Ya tienes cuenta?{" "}
                  <button 
                    onClick={() => { setAuthMode("login"); setAuthError("") }}
                    className="text-gold hover:underline font-medium"
                  >
                    Inicia sesión
                  </button>
                </p>
              )}
            </div>

            <button
              onClick={() => setShowAuthModal(false)}
              className="mt-4 w-full border border-gray-300 text-gray-700 py-2 rounded-full hover:bg-gray-50"
            >
              Cancelar
            </button>
          </div>
        </div>
      )}

      <ChatButton />
    </div>
  )
}
