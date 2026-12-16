/**
 * Presenta verificaciones documentales OCR y sus evidencias para consulta administrativa.
 */

import { useState, useEffect, useRef } from "react"
import { formatPrice } from "../../data/products.js"
import { adminKYCApi } from "../../services/api.js"

const ESTADOS = {
  ocr_coincide: { label: "OCR coincide", bg: "bg-emerald-500", text: "text-white" },
}

function StatusBadge({ estado }) {
  const s = ESTADOS[estado] || { label: estado, bg: "bg-gray-500", text: "text-white" }
  return (
    <span className={`inline-block px-2.5 py-0.5 rounded-full text-[11px] font-medium ${s.bg} ${s.text}`}>
      {s.label}
    </span>
  )
}

export default function AdminKYC() {
  const [loading, setLoading] = useState(true)
  const [solicitudes, setSolicitudes] = useState([])
  const [selectedId, setSelectedId] = useState(null)
  const [docUrl, setDocUrl] = useState(null)
  const [docMime, setDocMime] = useState(null)
  const [docError, setDocError] = useState(null)

  useEffect(() => {
    let active = true
    const fetchSolicitudes = async (mostrarCarga = true) => {
      try {
        if (mostrarCarga) setLoading(true)
        const data = await adminKYCApi.listar()
        if (!active) return
        setSolicitudes(data)
        setSelectedId((current) => data.some((solicitud) => solicitud.id === current)
          ? current
          : data[0]?.id ?? null)
      } catch (err) {
        if (active) console.error("Error cargando solicitudes KYC:", err)
      } finally {
        if (active && mostrarCarga) setLoading(false)
      }
    }
    fetchSolicitudes()
    const actualizarSiVisible = () => {
      if (document.visibilityState === "visible") fetchSolicitudes(false)
    }
    const intervalo = window.setInterval(actualizarSiVisible, 15000)
    window.addEventListener("focus", actualizarSiVisible)
    document.addEventListener("visibilitychange", actualizarSiVisible)
    return () => {
      active = false
      window.clearInterval(intervalo)
      window.removeEventListener("focus", actualizarSiVisible)
      document.removeEventListener("visibilitychange", actualizarSiVisible)
    }
  }, [])

  const selected = solicitudes.find((s) => s.id === selectedId) || null

  const docUrlRef = useRef(null)

  // Fetch document blob with auth headers
  useEffect(() => {
    if (!selected || !selected.documento_ruta) {
      setDocUrl(null)
      setDocMime(null)
      setDocError(null)
      return
    }

    if (docUrlRef.current) {
      URL.revokeObjectURL(docUrlRef.current)
      docUrlRef.current = null
    }

    setDocError(null)
    setDocUrl(null)
    setDocMime(null)

    adminKYCApi.getDocumentoBlob(selected.id)
      .then((blob) => {
        const url = URL.createObjectURL(blob)
        docUrlRef.current = url
        setDocMime(blob.type)
        setDocUrl(url)
      })
      .catch((err) => {
        setDocError(err.message)
      })

    return () => {
      if (docUrlRef.current) {
        URL.revokeObjectURL(docUrlRef.current)
        docUrlRef.current = null
      }
    }
  }, [selected?.id])

  const loadingContent = (
    <div className="flex items-center justify-center p-12">
      <div className="text-center">
        <div className="animate-spin rounded-full h-12 w-12 border-2 border-gold/30 border-t-gold mx-auto mb-4" />
        <p className="text-ink-soft">Cargando solicitudes KYC...</p>
      </div>
    </div>
  )

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-ink">Verificaciones KYC</h1>
          <p className="text-sm text-ink-soft mt-0.5">
            Aquí aparecen únicamente registros nuevos cuyo OCR encontró el número de documento indicado. Esta coincidencia automática no confirma autenticidad ni identidad biométrica.
          </p>
        </div>
      </div>

      {loading ? loadingContent : solicitudes.length === 0 ? (
        <div className="bg-white rounded-2xl border border-gray-200 p-12 text-center">
          <svg className="w-12 h-12 mx-auto text-gray-300 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
          </svg>
          <p className="text-ink-soft">Aún no hay verificaciones OCR coincidentes</p>
        </div>
      ) : (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          {/* Solicitudes list */}
          <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden max-h-[calc(100vh-280px)] overflow-y-auto">
            <div className="px-4 py-3 border-b border-gray-200 bg-gray-50">
              <p className="text-xs font-semibold uppercase tracking-wider text-ink-soft">
                {solicitudes.length} solicitud{solicitudes.length !== 1 ? "es" : ""}
              </p>
            </div>
            <div className="divide-y divide-gray-100">
              {solicitudes.map((sol) => (
                <button
                  key={sol.id}
                  onClick={() => setSelectedId(sol.id)}
                  className={`w-full text-left px-4 py-3 transition-colors hover:bg-cream ${
                    selectedId === sol.id ? "bg-gold/5 border-l-2 border-gold" : "border-l-2 border-transparent"
                  }`}
                >
                  <div className="flex items-center justify-between mb-1">
                    <span className={`text-sm font-medium ${selectedId === sol.id ? "text-gold-dark" : "text-ink"}`}>
                      #{sol.id}
                    </span>
                    <StatusBadge estado={sol.estado} />
                  </div>
                  <p className="text-xs text-ink-soft truncate">{sol.usuario_nombre || "Usuario #" + sol.usuario_id}</p>
                </button>
              ))}
            </div>
          </div>

          {/* Detail panel */}
          {selected ? (
            <div className="lg:col-span-2 space-y-6">
              {/* Info card */}
              <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
                <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
                  <div className="flex items-center gap-2.5">
                    <div className="p-1.5 rounded-lg bg-gold/10 text-gold-dark">
                      <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2" />
                      </svg>
                    </div>
                    <h3 className="font-semibold text-ink">Solicitud #{selected.id}</h3>
                    <StatusBadge estado={selected.estado} />
                  </div>
                </div>

                <div className="p-5 grid md:grid-cols-2 gap-6">
                  <div className="space-y-3 text-sm">
                    <div>
                      <p className="text-[11px] uppercase tracking-wider text-ink-muted mb-0.5">Cliente</p>
                      <p className="font-medium text-ink">{selected.usuario_nombre || "—"}</p>
                      <p className="text-ink-soft text-xs">{selected.usuario_email || ""}</p>
                    </div>
                    <div>
                      <p className="text-[11px] uppercase tracking-wider text-ink-muted mb-0.5">Tipo documento</p>
                      <p className="font-medium text-ink">{selected.tipo_documento || "No especificado"}</p>
                    </div>
                    <div>
                      <p className="text-[11px] uppercase tracking-wider text-ink-muted mb-0.5">Número documento</p>
                      <p className="font-medium text-ink">{selected.numero_documento || "—"}</p>
                    </div>
                  </div>
                  <div className="space-y-3 text-sm">
                    <div>
                      <p className="text-[11px] uppercase tracking-wider text-ink-muted mb-0.5">Monto declarado</p>
                      <p className="font-medium text-ink">{formatPrice(selected.monto_declarado)}</p>
                    </div>
                    <div>
                      <p className="text-[11px] uppercase tracking-wider text-ink-muted mb-0.5">Fecha de solicitud</p>
                      <p className="font-medium text-ink">
                        {new Date(selected.creado_en).toLocaleDateString("es-CO", {
                          day: "2-digit",
                          month: "long",
                          year: "numeric",
                          hour: "2-digit",
                          minute: "2-digit",
                        })}
                      </p>
                    </div>
                    {selected.razon_rechazo && (
                      <div>
                        <p className="text-[11px] uppercase tracking-wider text-red-600 mb-0.5">Motivo rechazo</p>
                        <p className="font-medium text-red-700 bg-red-50 px-3 py-2 rounded-lg">{selected.razon_rechazo}</p>
                      </div>
                    )}
                  </div>
                </div>
              </div>

              {/* Document viewer */}
              <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
                <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
                  <div className="flex items-center gap-2.5">
                    <div className="p-1.5 rounded-lg bg-ink/5 text-ink-soft">
                      <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                      </svg>
                    </div>
                    <h3 className="font-semibold text-ink">Documento adjunto</h3>
                    {selected.documento_ruta && (
                      <span className="text-[11px] text-ink-muted">{selected.documento_ruta}</span>
                    )}
                  </div>
                  {docUrl && (
                    <a
                      href={docUrl}
                      download={"kyc_" + selected.id}
                      className="inline-flex items-center gap-1.5 text-xs text-gold hover:text-gold-dark font-medium"
                    >
                      <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                      </svg>
                      Descargar
                    </a>
                  )}
                  {!docUrl && selected.documento_ruta && !docError && (
                    <span className="text-xs text-ink-muted animate-pulse">Cargando...</span>
                  )}
                  {docError && (
                    <span className="text-xs text-red-500" title={docError}>Error al cargar</span>
                  )}
                </div>
                <div className="p-5">
                  {selected.documento_ruta && docUrl ? (
                    <div className="bg-gray-50 rounded-xl overflow-hidden border border-gray-200">
                      {docMime && docMime.startsWith("image/") ? (
                        <img
                          src={docUrl}
                          alt="Documento KYC"
                          className="max-h-96 w-full object-contain"
                        />
                      ) : (
                        <iframe
                          src={docUrl}
                          className="w-full h-96 border-0"
                          title="Documento KYC"
                        />
                      )}
                    </div>
                  ) : selected.documento_ruta && docError ? (
                    <div className="flex flex-col items-center justify-center h-48 text-red-500">
                      <svg className="w-10 h-10 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z" />
                      </svg>
                      <p className="text-sm mt-2">No se pudo cargar el documento</p>
                      <p className="text-xs mt-1 opacity-75">{docError}</p>
                    </div>
                  ) : selected.documento_ruta && !docUrl ? (
                    <div className="flex flex-col items-center justify-center h-48 text-ink-muted">
                      <div className="animate-spin rounded-full h-10 w-10 border-2 border-gold/30 border-t-gold mb-3" />
                      <p className="text-sm">Cargando documento...</p>
                    </div>
                  ) : (
                    <div className="flex flex-col items-center justify-center h-32 text-ink-muted">
                      <svg className="w-10 h-10 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                      </svg>
                      <p className="text-sm">Sin documento adjunto</p>
                      <p className="text-xs mt-1">El cliente no ha subido un documento aún</p>
                    </div>
                  )}
                </div>
              </div>

              {selected.estado === "ocr_coincide" && (
                <div className="bg-emerald-50 border border-emerald-200 rounded-2xl p-5">
                  <p className="text-sm font-semibold text-emerald-800">Número documental coincidente por OCR</p>
                  <p className="text-sm text-emerald-700 mt-1">Este resultado no valida autenticidad, titularidad ni biometría.</p>
                </div>
              )}
            </div>
          ) : null}
        </div>
      )}
    </div>
  )
}
