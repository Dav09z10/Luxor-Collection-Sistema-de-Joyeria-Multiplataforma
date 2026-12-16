/**
 * Gestiona el acceso al chat conserje y presenta la conversaci?n de ayuda del cliente.
 */

import { useEffect, useRef, useState } from "react"
import { Send, X } from "lucide-react"
import { useNavigate } from "react-router-dom"
import { formatPrice } from "../../data/products.js"
import { conciergeApi } from "../../services/api.js"

const STORAGE_KEY = "luxor-conserje-conversacion-v1"
const MENSAJE_INICIAL = {
  mensajes: [{
    tipo: "sistema",
    texto: "¡Hola! Soy el asistente de Luxor Collection. ¿En qué puedo ayudarte hoy?",
    hora: "Ahora",
  }],
  ultimoTema: null,
  solicitudActiva: null,
}

function cargarConversacion() {
  try {
    const guardado = sessionStorage.getItem(STORAGE_KEY)
    if (!guardado) return MENSAJE_INICIAL
    const conversacion = JSON.parse(guardado)
    if (!Array.isArray(conversacion.mensajes) || conversacion.mensajes.length === 0) {
      return MENSAJE_INICIAL
    }
    return {
      mensajes: conversacion.mensajes.slice(-40),
      ultimoTema: conversacion.ultimoTema || null,
      solicitudActiva: conversacion.solicitudActiva || null,
    }
  } catch (error) {
    console.error("No se pudo restaurar la conversación del conserje:", error)
    return MENSAJE_INICIAL
  }
}

export default function ChatButton() {
  const navigate = useNavigate()
  const [conversacionInicial] = useState(cargarConversacion)
  const [isOpen, setIsOpen] = useState(false)
  const [mensaje, setMensaje] = useState("")
  const [buscando, setBuscando] = useState(false)
  const [mensajes, setMensajes] = useState(conversacionInicial.mensajes)
  const [ultimoTema, setUltimoTema] = useState(conversacionInicial.ultimoTema)
  const [solicitudActiva, setSolicitudActiva] = useState(conversacionInicial.solicitudActiva)
  const messagesEndRef = useRef(null)

  useEffect(() => {
    if (isOpen) messagesEndRef.current?.scrollIntoView({ behavior: "smooth" })
  }, [mensajes, isOpen])

  useEffect(() => {
    try {
      sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
        mensajes: mensajes.slice(-40),
        ultimoTema,
        solicitudActiva,
      }))
    } catch (error) {
      console.error("No se pudo guardar la conversación del conserje:", error)
    }
  }, [mensajes, ultimoTema, solicitudActiva])

  const agregarMensaje = (tipo, texto, productos = []) => {
    setMensajes((previos) => [
      ...previos,
      { tipo, texto, productos, hora: tipo === "usuario" ? "Ahora" : "Hace un momento" },
    ].slice(-40))
  }

  const responderConsulta = async (texto) => {
    agregarMensaje("usuario", texto)
    setMensaje("")
    setBuscando(true)
    try {
      const respuesta = await conciergeApi.consultar(texto, solicitudActiva)
      setSolicitudActiva(respuesta.solicitud || null)
      setUltimoTema(respuesta.tema || null)
      agregarMensaje("sistema", respuesta.respuesta, respuesta.productos || [])
    } catch (error) {
      agregarMensaje("sistema", `No pude atender tu consulta: ${error.message || "intenta nuevamente en unos minutos"}.`)
    } finally {
      setBuscando(false)
    }
  }

  const handleEnviar = (evento) => {
    evento.preventDefault()
    const texto = mensaje.trim()
    if (texto && !buscando) responderConsulta(texto)
  }

  const handleSugerencia = (texto) => {
    if (!buscando) responderConsulta(texto)
  }

  return (
    <>
      <button
        type="button"
        onClick={() => setIsOpen(true)}
        aria-label="Abrir conserje de Luxor Collection"
        className="fixed bottom-6 right-6 z-30 flex items-center gap-3 rounded-full bg-gradient-to-r from-[#B8860B] to-[#DAA520] px-5 py-3 text-sm font-medium text-white shadow-lg shadow-[#DAA520]/20 transition-all duration-300 hover:scale-[1.03] hover:shadow-xl hover:shadow-[#DAA520]/30 active:scale-95 animate-fade-in-up"
        style={{ animationDelay: "0.6s" }}
      >
        <div className="relative">
          <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none">
            <path d="M12 2L15.09 8.26L22 9.27L17 14.14L18.18 21.02L12 17.77L5.82 21.02L7 14.14L2 9.27L8.91 8.26L12 2Z" fill="currentColor" />
          </svg>
          <span className="absolute -top-0.5 -right-0.5 h-2 w-2 rounded-full bg-emerald-400 animate-pulse shadow-sm" />
        </div>
        <span className="leading-tight text-left">
          <span className="block text-[13px] font-semibold tracking-wide">Conserje</span>
          <span className="block text-[10px] tracking-wide opacity-80">Siempre disponible</span>
        </span>
      </button>

      {isOpen && (
        <section
          aria-label="Conserje Luxor Collection"
          className="fixed bottom-6 right-6 z-40 flex h-[min(34rem,calc(100vh-3rem))] w-80 flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-2xl"
        >
          <header className="flex items-center justify-between bg-gradient-to-r from-[#B8860B] to-[#DAA520] px-4 py-3.5">
            <div className="flex items-center gap-2.5">
              <div className="flex h-9 w-9 items-center justify-center rounded-full bg-white/20 backdrop-blur-sm">
                <svg className="h-5 w-5 text-white" viewBox="0 0 24 24" fill="none">
                  <path d="M12 2L15.09 8.26L22 9.27L17 14.14L18.18 21.02L12 17.77L5.82 21.02L7 14.14L2 9.27L8.91 8.26L12 2Z" fill="currentColor" />
                </svg>
              </div>
              <div>
                <h3 className="text-sm font-semibold tracking-wide text-white">Conserje Luxor</h3>
                <p className="flex items-center gap-1 text-[11px] text-white/80">
                  <span className="h-1.5 w-1.5 rounded-full bg-emerald-300" />
                  En línea
                </p>
              </div>
            </div>
            <button
              type="button"
              onClick={() => setIsOpen(false)}
              aria-label="Cerrar conserje"
              className="rounded-full p-1 text-white/80 transition-colors hover:bg-white/10 hover:text-white"
            >
              <X className="h-4 w-4" />
            </button>
          </header>

          <div className="min-h-0 flex-1 overflow-y-auto bg-gray-50 p-4">
            {mensajes.map((msg, index) => (
              <div key={`${index}-${msg.hora}`} className={`mb-3 ${msg.tipo === "usuario" ? "flex justify-end" : ""}`}>
                <div className={`max-w-[85%] rounded-2xl p-3 ${
                  msg.tipo === "usuario"
                    ? "rounded-tr-none bg-[#B8860B] text-white"
                    : "rounded-tl-none border border-gray-200 bg-white"
                }`}>
                  <p className="whitespace-pre-line text-sm">{msg.texto}</p>
                  {msg.productos?.length > 0 && (
                    <div className="mt-2 space-y-2">
                      {msg.productos.map((producto) => (
                        <button
                          key={producto.id}
                          type="button"
                          onClick={() => navigate(`/producto/${producto.id}`)}
                          className="block w-full rounded-xl border border-gray-200 bg-white p-2 text-left text-gray-800 transition hover:border-[#B8860B]"
                        >
                          <span className="block text-xs font-semibold">{producto.nombre}</span>
                          <span className="block text-xs text-gray-500">{producto.material} · {formatPrice(producto.precio)}</span>
                          <span className="mt-1 block text-[11px] font-medium text-[#9A7209]">Ver producto</span>
                        </button>
                      ))}
                    </div>
                  )}
                  <p className={`mt-1 text-xs ${msg.tipo === "usuario" ? "text-right" : "text-gray-400"}`}>
                    {msg.hora}
                  </p>
                </div>
              </div>
            ))}
            {buscando && <p className="mb-3 text-xs text-gray-500">Revisando el catálogo...</p>}
            <div ref={messagesEndRef} />
          </div>

          {ultimoTema?.sugerencias?.length > 0 && (
            <div className="flex flex-wrap gap-1.5 bg-gray-50 px-3 pb-2">
              {ultimoTema.sugerencias.map((sugerencia, index) => (
                <button
                  key={`${index}-${sugerencia}`}
                  type="button"
                  disabled={buscando}
                  onClick={() => handleSugerencia(sugerencia)}
                  className="rounded-full border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-700 transition hover:border-[#B8860B] hover:text-[#B8860B] disabled:opacity-50"
                >
                  {sugerencia}
                </button>
              ))}
            </div>
          )}

          <form onSubmit={handleEnviar} className="border-t bg-white p-3">
            <div className="flex gap-2">
              <input
                type="text"
                value={mensaje}
                onChange={(evento) => setMensaje(evento.target.value)}
                placeholder="Escribe tu mensaje..."
                maxLength={1000}
                className="flex-1 rounded-full border border-gray-300 px-4 py-2 text-sm focus:border-[#B8860B] focus:outline-none"
              />
              <button
                type="submit"
                disabled={!mensaje.trim() || buscando}
                aria-label="Enviar mensaje"
                className="rounded-full bg-[#B8860B] p-2 text-white hover:bg-[#9A7209] disabled:cursor-not-allowed disabled:opacity-50"
              >
                <Send className="h-5 w-5" />
              </button>
            </div>
            <p className="mt-2 text-center text-xs text-gray-400">
              {buscando ? "Buscando en el catálogo..." : "Catálogo y asesoría de Luxor Collection"}
            </p>
          </form>
        </section>
      )}
    </>
  )
}
