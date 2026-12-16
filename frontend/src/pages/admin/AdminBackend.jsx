/**
 * Muestra la telemetr?a de solicitudes del backend y permite filtrar eventos por categor?a y estado.
 */

import { useEffect, useMemo, useState } from "react"
import { backendApi } from "../../services/api.js"

const POLL_INTERVAL_MS = 3000

function StatusBadge({ status }) {
  const color = status >= 500
    ? "bg-red-100 text-red-700"
    : status >= 400
      ? "bg-amber-100 text-amber-700"
      : "bg-emerald-100 text-emerald-700"

  return <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${color}`}>{status}</span>
}

export default function AdminBackend() {
  const [events, setEvents] = useState([])
  const [category, setCategory] = useState("todas")
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState("")
  const [updatedAt, setUpdatedAt] = useState(null)

  useEffect(() => {
    let active = true
    const loadEvents = async () => {
      try {
        const data = await backendApi.eventos(300)
        if (active) {
          setEvents(data)
          setError("")
          setUpdatedAt(new Date())
        }
      } catch (loadError) {
        if (active) setError(loadError.message || "No fue posible consultar los eventos.")
      } finally {
        if (active) setLoading(false)
      }
    }

    loadEvents()
    const intervalId = window.setInterval(loadEvents, POLL_INTERVAL_MS)
    return () => {
      active = false
      window.clearInterval(intervalId)
    }
  }, [])

  const categories = useMemo(
    () => [...new Set(events.map((event) => event.category).filter(Boolean))].sort(),
    [events],
  )
  const visibleEvents = category === "todas"
    ? events
    : events.filter((event) => event.category === category)
  const counts = useMemo(() => ({
    total: events.length,
    ok: events.filter((event) => event.status < 400).length,
    clientError: events.filter((event) => event.status >= 400 && event.status < 500).length,
    serverError: events.filter((event) => event.status >= 500).length,
  }), [events])

  return (
    <div className="space-y-6">
      <header className="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold text-ink">Actividad del backend</h1>
          <p className="mt-1 text-sm text-ink-soft">
            Respuestas del API central con categoría, código HTTP y duración. Se actualiza cada 3 segundos.
          </p>
        </div>
        <p className="text-xs text-ink-muted">
          Última consulta: {updatedAt ? updatedAt.toLocaleTimeString() : "—"}
        </p>
      </header>

      <div className="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
        Se registran metadatos de solicitudes, no datos personales ni el contenido enviado. Este panel muestra el API central; no captura rutas PHP independientes ni errores fatales anteriores a la respuesta.
      </div>

      {error && (
        <div role="alert" className="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          No se pudo actualizar la actividad: {error}
        </div>
      )}

      <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Resumen de respuestas">
        {[
          ["Eventos recientes", counts.total, "text-ink"],
          ["2xx–3xx", counts.ok, "text-emerald-700"],
          ["Errores 4xx", counts.clientError, "text-amber-700"],
          ["Errores 5xx", counts.serverError, "text-red-700"],
        ].map(([label, count, color]) => (
          <div key={label} className="rounded-2xl border border-gray-200 bg-white p-5">
            <p className="text-xs font-semibold uppercase tracking-wide text-ink-muted">{label}</p>
            <p className={`mt-2 text-3xl font-bold ${color}`}>{count}</p>
          </div>
        ))}
      </section>

      <section className="overflow-hidden rounded-2xl border border-gray-200 bg-white">
        <div className="flex flex-col gap-3 border-b border-gray-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2 className="font-semibold text-ink">Solicitudes recientes</h2>
            <p className="text-xs text-ink-muted">Se conservan hasta 5 MB de eventos en el servidor.</p>
          </div>
          <label className="flex items-center gap-2 text-sm text-ink-soft">
            Categoría
            <select
              value={category}
              onChange={(event) => setCategory(event.target.value)}
              className="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-ink"
            >
              <option value="todas">Todas</option>
              {categories.map((item) => <option key={item} value={item}>{item}</option>)}
            </select>
          </label>
        </div>

        {loading ? (
          <div className="p-10 text-center text-sm text-ink-soft">Cargando actividad del servidor…</div>
        ) : visibleEvents.length === 0 ? (
          <div className="p-10 text-center text-sm text-ink-soft">
            No hay eventos registrados todavía. Los eventos aparecen cuando el API responde a solicitudes.
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[760px] text-left text-sm">
              <thead className="bg-gray-50 text-xs uppercase tracking-wide text-ink-muted">
                <tr>
                  <th className="px-5 py-3">Hora</th>
                  <th className="px-5 py-3">Categoría / acción</th>
                  <th className="px-5 py-3">Método</th>
                  <th className="px-5 py-3">HTTP</th>
                  <th className="px-5 py-3">Duración</th>
                  <th className="px-5 py-3">ID solicitud</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-100">
                {visibleEvents.map((event) => (
                  <tr key={event.request_id} className="hover:bg-gray-50">
                    <td className="whitespace-nowrap px-5 py-3 text-ink-soft">
                      {new Date(event.timestamp).toLocaleTimeString()}
                    </td>
                    <td className="px-5 py-3">
                      <span className="font-medium text-ink">{event.category}</span>
                      <span className="ml-2 text-xs text-ink-muted">{event.action}</span>
                    </td>
                    <td className="px-5 py-3 font-mono text-xs text-ink-soft">{event.method}</td>
                    <td className="px-5 py-3"><StatusBadge status={event.status} /></td>
                    <td className="whitespace-nowrap px-5 py-3 text-ink-soft">{event.duration_ms} ms</td>
                    <td className="px-5 py-3 font-mono text-xs text-ink-muted">{event.request_id}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </div>
  )
}
