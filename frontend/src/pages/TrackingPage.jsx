/**
 * Consulta y representa el historial y estado de seguimiento de una orden.
 */

import { useState, useEffect } from "react"
import { Link, useParams } from "react-router-dom"
import ChatButton from "../components/common/ChatButton.jsx"
import Logo from "../components/brand/Logo.jsx"
import { trackingApi } from "../services/api.js"

const STORAGE_KEY = "luxor.guias_recientes"

export default function TrackingPage() {
  const { guia: guiaParam } = useParams()
  const [guiaInput, setGuiaInput] = useState(guiaParam || "")
  const [guiasRecientes, setGuiasRecientes] = useState([])
  const [tracking, setTracking] = useState(null)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState(null)

  useEffect(() => {
    try {
      const stored = localStorage.getItem(STORAGE_KEY)
      if (stored) setGuiasRecientes(JSON.parse(stored))
    } catch {}
  }, [])

  useEffect(() => {
    if (guiaParam) handleSearch(guiaParam)
  }, [])

  useEffect(() => {
    if (!tracking?.guia) return
    const interval = window.setInterval(() => handleSearch(tracking.guia), 15000)
    return () => window.clearInterval(interval)
  }, [tracking?.guia])

  const saveGuiaReciente = (guia) => {
    setGuiasRecientes((prev) => {
      const updated = [guia, ...prev.filter((g) => g !== guia)].slice(0, 5)
      localStorage.setItem(STORAGE_KEY, JSON.stringify(updated))
      return updated
    })
  }

  const handleSearch = async (guia) => {
    const searchGuia = (guia || guiaInput).trim()
    if (!searchGuia) {
      setError("Por favor ingresa un número de guía")
      return
    }

    setLoading(true)
    setError(null)
    try {
      const ordenId = searchGuia.replace("GUA-", "").replace("ORD-", "")
      const trackingData = await trackingApi.getTracking(parseInt(ordenId))
      if (trackingData && trackingData.length > 0) {
        const labels = {
          confirmado: "PEDIDO CONFIRMADO",
          procesado: "PEDIDO PROCESADO",
          empacado: "PEDIDO EMPACADO",
          en_preparacion: "EN PREPARACIÓN",
          en_transito: "EN TRÁNSITO",
          incidencia_calidad: "REVISIÓN DE CALIDAD",
          entrega_programada: "ENTREGA PROGRAMADA",
          entregado: "ENTREGADO",
        }
        const pasos = trackingData.map((t) => ({
          estado: labels[t.estado] || t.estado?.replaceAll("_", " ").toUpperCase() || "EN PROCESO",
          fecha: new Date(t.fecha).toLocaleString("es-CO"),
          ubicacion: t.descripcion || "",
          completado: true,
        }))
        setTracking({
          guia: searchGuia,
          transportadora: "Coordinadora",
          pasos,
          historial: trackingData.map((t) => ({
            fecha: new Date(t.fecha).toLocaleString("es-CO"),
            evento: t.descripcion,
          })),
        })
        saveGuiaReciente(searchGuia)
      } else {
        setError("No se encontró información para esa guía")
        setTracking(null)
      }
    } catch (err) {
      console.error("Error al rastrear:", err)
      setError("Error al consultar el rastreo. Por favor intenta de nuevo.")
      setTracking(null)
    } finally {
      setLoading(false)
    }
  }

  const handleGuiaClick = (guia) => {
    setGuiaInput(guia)
    setError(null)
    handleSearch(guia)
  }

  return (
    <div className="min-h-screen bg-background">
      <header className="bg-white border-b border-gray-200 px-4 py-4">
        <div className="max-w-4xl mx-auto flex items-center justify-between">
          <div className="flex items-center gap-3">
            <Link to="/">
              <Logo size={48} />
            </Link>
            <h1 className="font-serif text-xl text-gray-800 uppercase">Rastrear envio</h1>
          </div>
          <Link to="/cuenta" className="text-gray-600 hover:text-gray-800">
            <svg className="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
            </svg>
          </Link>
        </div>
      </header>

      <main className="max-w-4xl mx-auto px-4 py-6">
        <div className="mb-4">
          {error && (
            <div className="bg-red-50 border border-red-200 rounded-lg p-3 mb-4 text-sm text-red-600">
              {error}
            </div>
          )}
          <div className="flex gap-2">
            <div className="flex-1 relative">
              <span className="absolute left-4 top-1/2 -translate-y-1/2 text-gold font-medium">
                Numero de guia:
              </span>
              <input
                type="text"
                value={guiaInput}
                onChange={(e) => {
                  setGuiaInput(e.target.value)
                  setError(null)
                }}
                onKeyDown={(e) => e.key === "Enter" && handleSearch()}
                className="w-full border border-gray-300 rounded-lg pl-36 pr-4 py-2 focus:outline-none focus:border-gold"
                placeholder="777XXXXXX"
              />
            </div>
            <button
              onClick={() => handleSearch()}
              disabled={loading}
              className="bg-emerald-500 text-white px-6 py-2 rounded-full font-semibold hover:bg-emerald-600 transition-colors disabled:opacity-60"
            >
              {loading ? "BUSCANDO..." : "RASTREAR"}
            </button>
          </div>
        </div>

        {guiasRecientes.length > 0 && (
          <div className="text-sm text-gray-600 mb-6">
            Ultimas consultadas:{" "}
            {guiasRecientes.map((guia, i) => (
              <span key={guia}>
                <button
                  onClick={() => handleGuiaClick(guia)}
                  className="text-gray-800 hover:underline"
                >
                  {guia}
                </button>
                {i < guiasRecientes.length - 1 && " | "}
              </span>
            ))}
          </div>
        )}

        {tracking ? (
          <div className="bg-cream rounded-xl p-6">
            <div className="mb-6">
              <p className="font-semibold">PEDIDO #{tracking.pedido}</p>
              <p className="text-gray-600">
                <span className="font-semibold">GUIA:</span> {tracking.guia}
              </p>
              <p className="text-gray-600">
                <span className="font-semibold">Transportadora:</span> {tracking.transportadora}
              </p>
            </div>

            <div className="flex justify-between items-start mb-8">
              {tracking.pasos.map((paso, i) => (
                <div key={i} className="flex-1 flex flex-col items-center relative">
                  {i < tracking.pasos.length - 1 && (
                    <div
                      className={`absolute top-2 left-1/2 w-full h-0.5 ${
                        paso.completado ? "bg-emerald-500" : "bg-gray-300"
                      }`}
                      style={{ transform: "translateX(0)" }}
                    />
                  )}
                  <div
                    className={`w-4 h-4 rounded-full z-10 ${
                      paso.completado ? "bg-emerald-500" : "bg-white border-2 border-gray-300"
                    }`}
                  />
                  <div
                    className={`w-0.5 h-8 ${
                      paso.completado ? "border-l-2 border-dashed border-emerald-500" : "border-l-2 border-dashed border-gray-300"
                    }`}
                  />
                  <div className={`text-sm ${paso.completado ? "text-emerald-500" : "text-gray-300"}`}>
                    {paso.completado ? (
                      <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                      </svg>
                    ) : (
                      <div className="w-3 h-3 rounded-full border border-gray-300" />
                    )}
                  </div>
                  <p className={`font-bold text-sm mt-2 ${paso.completado ? "text-emerald-600" : "text-gray-400"}`}>
                    {paso.estado}
                  </p>
                  <p className={`text-xs ${paso.completado ? "text-emerald-600" : "text-gray-400"}`}>
                    {paso.fecha}
                  </p>
                  {paso.ubicacion && (
                    <p className={`text-xs ${paso.completado ? "text-emerald-600" : "text-gray-400"}`}>
                      {paso.ubicacion}
                    </p>
                  )}
                </div>
              ))}
            </div>

            <div className="border-t border-gray-200 pt-4">
              <h4 className="font-semibold mb-2">Historial detallado:</h4>
              <ul className="space-y-1 text-sm text-gray-700">
                {tracking.historial.map((item, i) => (
                  <li key={i} className="flex items-center gap-2">
                    <svg className="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                    </svg>
                    {item.fecha} - {item.evento}
                  </li>
                ))}
              </ul>
            </div>
          </div>
        ) : guiaInput && !tracking && !loading ? (
          <div className="text-center py-10 text-gray-500">
            No se encontro informacion para la guia {guiaInput}
          </div>
        ) : null}
      </main>

      <ChatButton />
    </div>
  )
}
