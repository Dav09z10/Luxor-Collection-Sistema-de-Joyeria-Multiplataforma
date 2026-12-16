/**
 * Presenta la confirmaci?n y los datos de la orden reci?n procesada.
 */

import { Link, useParams, useLocation } from "react-router-dom"
import { useEffect, useState } from "react"
import { formatPrice } from "../data/products.js"
import { ordersApi } from "../services/api.js"
import ChatButton from "../components/common/ChatButton.jsx"

export default function OrderConfirmationPage() {
  const { orderId } = useParams()
  const location = useLocation()
  const ordenData = location.state?.orden
  const numeroOrden = location.state?.numeroOrden
  const correoClienteEstado = location.state?.correoClienteEstado
  
  const [orderDetails, setOrderDetails] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [invoiceLoading, setInvoiceLoading] = useState(false)
  const [invoiceError, setInvoiceError] = useState("")

  useEffect(() => {
    const fetchOrderDetails = async () => {
      try {
        setLoading(true)
        const data = await ordersApi.get(orderId || ordenData?.orden_id)
        if (data) {
          setOrderDetails(data)
        } else {
          setError("No se pudo cargar los detalles de la orden")
        }
      } catch (err) {
        console.error("Error cargando orden:", err)
        setError(err.message)
      } finally {
        setLoading(false)
      }
    }

    if (orderId || ordenData?.orden_id) {
      fetchOrderDetails()
    }
  }, [orderId, ordenData?.orden_id])

  const order = {
    id: orderId || ordenData?.orden_id || orderDetails?.id || "12345",
    numeroOrden: numeroOrden || orderDetails?.numero_orden || `ORD-${orderId}`,
    guia: orderDetails?.numero_guia || `GUA-${orderId}`,
    total: orderDetails?.total || ordenData?.total || 0,
    estado: orderDetails?.estado || ordenData?.estado || "confirmado",
    entrega: orderDetails?.fecha_entrega_estimada
      ? new Date(orderDetails.fecha_entrega_estimada).toLocaleDateString("es-CO")
      : `Dentro de ${orderDetails?.dias_entrega || 7} días calendario`,
    prioridadEnvio: orderDetails?.prioridad_envio || "estandar",
    estadoPago: orderDetails?.estado_pago || ordenData?.estado_pago || "pagado",
    ciudad: orderDetails?.ciudad || "Según dirección de entrega",
    items: orderDetails?.items || [],
    subtotal: orderDetails?.subtotal || 0,
    seguro: orderDetails?.seguro || 0,
    envio: orderDetails?.envio || 0,
  }

  const downloadInvoice = async () => {
    setInvoiceLoading(true)
    setInvoiceError("")
    try {
      const blob = await ordersApi.downloadInvoice(order.id)
      const url = URL.createObjectURL(blob)
      const link = document.createElement("a")
      link.href = url
      link.download = `luxor-factura-${order.numeroOrden}.pdf`
      link.click()
      window.setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (downloadError) {
      setInvoiceError(downloadError.message || "No se pudo descargar la factura PDF.")
    } finally {
      setInvoiceLoading(false)
    }
  }

  return (
    <div className="min-h-screen bg-background">
      {/* Header simple */}
      <header className="bg-white border-b border-gray-200 px-4 py-4">
        <div className="max-w-4xl mx-auto flex items-center justify-between">
          <div className="flex items-center gap-3">
            <Link to="/">
              <div className="w-12 h-12 flex items-center justify-center">
                <span className="font-serif text-3xl text-gold font-bold">L</span>
                <span className="font-serif text-3xl text-gold-dark font-light -ml-1">C</span>
              </div>
            </Link>
            <h1 className="font-serif text-xl text-gray-800">PEDIDO CONFIRMADO! 🎉</h1>
          </div>
          <Link to="/cuenta" className="text-gray-600 hover:text-gray-800">
            <svg className="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
            </svg>
          </Link>
        </div>
      </header>

      <main className="max-w-lg mx-auto px-4 py-12">
        {loading ? (
          <div className="text-center py-12">
            <div className="animate-spin rounded-full h-12 w-12 border-b-2 border-gold mx-auto mb-4"></div>
            <p className="text-gray-600">Cargando detalles de tu pedido...</p>
          </div>
        ) : error ? (
          <div className="bg-red-50 border border-red-200 rounded-2xl p-8 text-center">
            <p className="text-red-600 mb-4">{error}</p>
            <Link to="/" className="text-gold hover:underline font-medium">
              Volver al catálogo
            </Link>
          </div>
        ) : (
          <div className="bg-white rounded-2xl p-8 shadow-sm border border-gray-100 text-center">
            {/* Check icon */}
            <div className="w-20 h-20 mx-auto mb-6 bg-gradient-to-br from-amber-200 to-amber-300 rounded-2xl flex items-center justify-center">
              <svg className="w-10 h-10 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
              </svg>
            </div>

            <h2 className="font-serif text-xl text-gray-900 mb-2">
              Tu pedido #{order.id} ha sido procesado exitosamente
            </h2>

            <div className="mt-6 text-left">
              <h3 className="font-semibold text-gray-800 uppercase">Información de envío</h3>
              <p className="text-gray-600">Número de orden: <strong>{order.numeroOrden}</strong></p>
              <p className="text-gray-600">Número de guía: <strong>{order.guia}</strong></p>
            </div>

            {/* Detalles de items si existen */}
            {order.items && order.items.length > 0 && (
              <div className="mt-6 text-left">
                <h3 className="font-semibold text-gray-800 uppercase mb-3">Productos ordenados</h3>
                <div className="space-y-2">
                  {order.items.map((item, idx) => (
                    <div key={idx} className="flex justify-between text-sm text-gray-700 pb-2 border-b border-gray-200">
                      <span>{item.nombre} x {item.cantidad || 1}</span>
                      <span className="font-medium">{formatPrice(item.precio * (item.cantidad || 1))}</span>
                    </div>
                  ))}
                </div>
              </div>
            )}

            <div className="mt-6 bg-cream rounded-xl p-4 text-left">
              <h3 className="font-serif text-gray-800 uppercase mb-3">Resumen de compra</h3>
              
              <div className="space-y-2 text-sm">
                <div className="flex justify-between">
                  <span>Estado del pedido</span>
                  <span className="text-emerald-600 font-semibold uppercase">{order.estado}</span>
                </div>
                <div className="flex justify-between">
                  <span>Estado del pago</span>
                  <span className="font-semibold">
                    {order.estadoPago === "pagado" ? "Registrado" : "Pendiente al recibir"}
                  </span>
                </div>
                <div className="flex justify-between">
                  <span>Entrega estimada</span>
                  <span>{order.entrega} · {order.prioridadEnvio}</span>
                </div>
                {order.subtotal > 0 && (
                  <div className="flex justify-between">
                    <span>Subtotal</span>
                    <span>{formatPrice(order.subtotal)}</span>
                  </div>
                )}
                {order.seguro > 0 && (
                  <div className="flex justify-between">
                    <span>Seguro (1% del valor)</span>
                    <span>{formatPrice(order.seguro)}</span>
                  </div>
                )}
                {order.envio > 0 && (
                  <div className="flex justify-between">
                    <span>Envío</span>
                    <span>{formatPrice(order.envio)}</span>
                  </div>
                )}
              </div>

              <div className="border-t border-gray-200 mt-3 pt-3">
                <div className="flex justify-between font-semibold">
                  <span>TOTAL A PAGAR</span>
                  <span className="text-teal-700">{formatPrice(order.total)}</span>
                </div>
              </div>

              <div className="mt-4 space-y-2 text-sm">
                <p className="flex items-center gap-2 text-red-500">
                  <span>📍</span>
                  <span>
                    Entrega estimada: <strong>{order.entrega}</strong> {order.ciudad}
                  </span>
                </p>
                <p className="flex items-center gap-2 text-gray-600">
                  <span>📧</span>
                  <span>
                    {correoClienteEstado === "enviado"
                      ? "El servidor de correo aceptó la confirmación del pedido; la entrega final depende del proveedor de correo."
                      : ["pendiente", "fallido", "no_disponible"].includes(correoClienteEstado)
                        ? "El pedido quedó registrado, pero la confirmación por correo está pendiente o falló. Revisa la configuración y la cola SMTP."
                        : "La confirmación por correo requiere una configuración SMTP válida."}
                  </span>
                </p>
              </div>
            </div>

            <div className="flex gap-3 mt-6">
              <button
                onClick={downloadInvoice}
                disabled={invoiceLoading}
                className="flex-1 bg-teal-500 text-white py-2 rounded-full text-sm font-semibold hover:bg-teal-600 transition-colors disabled:opacity-50"
              >
                {invoiceLoading ? "GENERANDO PDF..." : "DESCARGAR FACTURA PDF"}
              </button>
              <Link
                to={`/rastrear/${order.guia}`}
                className="flex-1 bg-teal-500 text-white py-2 rounded-full text-sm font-semibold hover:bg-teal-600 transition-colors text-center"
              >
                SEGUIR MI PEDIDO
              </Link>
            </div>
            {invoiceError && <p role="alert" className="mt-3 text-left text-sm text-red-600">{invoiceError}</p>}
          </div>
        )}
      </main>

      <ChatButton />
    </div>
  )
}
