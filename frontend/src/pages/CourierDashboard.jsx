/**
 * Muestra al repartidor sus entregas asignadas y permite registrar inspecci?n y evidencia.
 */

import { useCallback, useEffect, useState } from "react"
import { useNavigate } from "react-router-dom"
import { useAuth } from "../contexts/AuthContext.jsx"
import { courierApi } from "../services/api.js"
import { formatPrice } from "../data/products.js"

export default function CourierDashboard() {
  const navigate = useNavigate()
  const { user, logout } = useAuth()
  const [orders, setOrders] = useState([])
  const [files, setFiles] = useState({})
  const [payments, setPayments] = useState({})
  const [qualityChecks, setQualityChecks] = useState({})
  const [qualityComments, setQualityComments] = useState({})
  const [loading, setLoading] = useState(true)
  const [busyOrder, setBusyOrder] = useState(null)
  const [error, setError] = useState("")
  const [notice, setNotice] = useState(null)

  const loadOrders = useCallback(async () => {
    try {
      setError("")
      setOrders(await courierApi.listOrders())
    } catch (loadError) {
      setError(loadError.message || "No se pudieron cargar las entregas.")
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadOrders()
    const interval = window.setInterval(loadOrders, 15000)
    window.addEventListener("focus", loadOrders)
    return () => {
      window.clearInterval(interval)
      window.removeEventListener("focus", loadOrders)
    }
  }, [loadOrders])

  const submitDelivery = async (order) => {
    const evidence = files[order.id]
    if (!evidence) {
      setError("Adjunta una foto clara del producto para respaldar la revisión.")
      return
    }
    const checks = qualityChecks[order.id] || {}
    if (["broches", "limpieza", "engaste", "sellado"].some((item) => typeof checks[item] !== "boolean")) {
      setError("Responde los cuatro puntos de la revisión de calidad.")
      return
    }
    if (Object.values(checks).some((value) => value === false) && !qualityComments[order.id]?.trim()) {
      setError("Describe el problema detectado para que el administrador pueda revisarlo.")
      return
    }
    setBusyOrder(order.id)
    setError("")
    try {
      const result = await courierApi.confirmDelivery({
        orderId: order.id,
        evidence,
        paymentReceived: Boolean(payments[order.id]),
        qualityChecks: checks,
        qualityComments: qualityComments[order.id] || "",
      })
      setNotice({
        message: result.mensaje || "Se registró la inspección del pedido.",
        incident: Boolean(result.incidencia_calidad),
      })
      setFiles((current) => ({ ...current, [order.id]: null }))
      await loadOrders()
    } catch (submitError) {
      setNotice(null)
      setError(submitError.message || "No se pudo registrar la entrega.")
    } finally {
      setBusyOrder(null)
    }
  }

  const handleLogout = async () => {
    await logout()
    navigate("/")
  }

  return (
    <main className="min-h-screen bg-gray-50">
      <header className="bg-white border-b px-4 py-4">
        <div className="max-w-4xl mx-auto flex items-center justify-between">
          <div>
            <h1 className="text-xl font-semibold text-gray-900">Panel de repartidor</h1>
            <p className="text-sm text-gray-500">{user?.name || user?.nombre}</p>
          </div>
          <button onClick={handleLogout} className="rounded-lg border px-3 py-2 text-sm">Cerrar sesión</button>
        </div>
      </header>
      <div className="max-w-4xl mx-auto p-4 space-y-4">
        {error && <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{error}</p>}
        {notice && (
          <p role="status" className={`rounded-lg p-3 text-sm ${notice.incident ? "bg-amber-50 text-amber-800" : "bg-emerald-50 text-emerald-800"}`}>
            {notice.message}
          </p>
        )}
        {loading ? (
          <p className="py-8 text-center text-gray-500">Cargando entregas...</p>
        ) : orders.length === 0 ? (
          <p className="rounded-xl bg-white p-8 text-center text-gray-600">No tienes pedidos asignados.</p>
        ) : orders.map((order) => {
          const isCod = order.metodo_pago === "cod"
          const isPaid = order.estado_pago === "pagado"
          const checks = qualityChecks[order.id] || {}
          const qualityItems = [
            ["broches", "Broches y cierres"],
            ["limpieza", "Limpieza y acabado"],
            ["engaste", "Engaste y piedras"],
            ["sellado", "Sellado y estado general"],
          ]
          return (
          <article key={order.id} className="rounded-xl border bg-white p-5 space-y-3">
            <div className="flex flex-wrap justify-between gap-2">
              <div>
                <h2 className="font-semibold text-gray-900">Pedido #{order.numero_orden || order.id}</h2>
                <p className="text-sm text-gray-600">{order.cliente} · {order.telefono || "Sin teléfono"}</p>
              </div>
              <span className={`text-sm font-medium ${isPaid ? "text-emerald-700" : "text-amber-700"}`}>
                {isPaid ? (isCod ? "Contraentrega pagada" : "Pago en línea registrado") : "Pago contraentrega pendiente"}
              </span>
            </div>
            <p className="text-sm text-gray-700">
              {order.producto_nombre} × {order.cantidad} · {formatPrice(order.total)}
            </p>
            <p className="text-sm text-gray-600">
              {order.direccion || "Dirección no registrada"}{order.ciudad ? `, ${order.ciudad}` : ""}
              {order.departamento_envio ? `, ${order.departamento_envio}` : ""}
            </p>
            <p className="text-xs text-gray-500">
              Entrega estimada: {order.fecha_entrega_estimada || "En preparación"}
            </p>
            {order.estado === "incidencia_calidad" ? (
              <p className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                Pedido retenido por una revisión de calidad. No lo entregues ni recibas dinero; el administrador debe revisar la evidencia.
              </p>
            ) : order.estado === "entregado" ? (
              <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">
                Entregado. {isPaid ? (isCod ? "Recaudo confirmado." : "Pago en línea ya registrado.") : "Pago pendiente de recaudo."}
              </p>
            ) : order.estado !== "en_transito" ? (
              <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
                El pedido sigue en preparación. La confirmación de entrega se habilita cuando esté en tránsito.
              </p>
            ) : (
              <div className="border-t pt-4 space-y-3">
                <section className="rounded-lg border border-amber-200 bg-amber-50 p-3">
                  <h3 className="font-semibold text-sm text-gray-800">Revisión obligatoria del producto</h3>
                  <p className="mt-1 text-xs text-gray-600">
                    Revisa estos puntos antes de entregar. Si alguno falla, el pedido quedará retenido y el administrador recibirá una incidencia.
                  </p>
                  <div className="mt-3 space-y-2">
                    {qualityItems.map(([key, label]) => (
                      <div key={key} className="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span className="text-gray-700">{label}</span>
                        <div className="flex gap-3">
                          {[true, false].map((value) => (
                            <label key={String(value)} className="flex items-center gap-1">
                              <input
                                type="radio"
                                name={`quality-${order.id}-${key}`}
                                checked={checks[key] === value}
                                onChange={() => setQualityChecks((current) => ({
                                  ...current,
                                  [order.id]: { ...(current[order.id] || {}), [key]: value },
                                }))}
                              />
                              {value ? "Conforme" : "Falla"}
                            </label>
                          ))}
                        </div>
                      </div>
                    ))}
                  </div>
                  {Object.values(checks).some((value) => value === false) && (
                    <label className="mt-3 block text-sm font-medium text-gray-700">
                      Describe el problema (obligatorio)
                      <textarea
                        rows={3}
                        maxLength={2000}
                        value={qualityComments[order.id] || ""}
                        onChange={(event) => setQualityComments((current) => ({
                          ...current,
                          [order.id]: event.target.value,
                        }))}
                        className="mt-1 block w-full rounded-lg border p-2 text-sm"
                        placeholder="Indica qué está dañado o no cumple la revisión"
                      />
                    </label>
                  )}
                </section>
                <label className="block text-sm font-medium text-gray-700">
                  Foto clara del producto revisado como evidencia (JPG, PNG o WebP; máximo 5 MB)
                  <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    onChange={(event) => setFiles((current) => ({ ...current, [order.id]: event.target.files?.[0] || null }))}
                    className="mt-1 block w-full text-sm"
                  />
                </label>
                {isCod ? (
                  <label className="flex items-center gap-2 text-sm text-gray-700">
                    <input
                      type="checkbox"
                      checked={Boolean(payments[order.id])}
                      onChange={(event) => setPayments((current) => ({ ...current, [order.id]: event.target.checked }))}
                    />
                    El cliente pagó el total contraentrega
                  </label>
                ) : (
                  <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">
                    El pago ya está registrado en línea; no debes cobrar nuevamente.
                  </p>
                )}
                <button
                  type="button"
                  disabled={busyOrder === order.id}
                  onClick={() => submitDelivery(order)}
                  className="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                >
                  {busyOrder === order.id ? "Guardando..." : "Registrar revisión y entrega"}
                </button>
              </div>
            )}
          </article>
          )
        })}
      </div>
    </main>
  )
}
