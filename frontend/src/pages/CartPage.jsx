/**
 * Presenta las l?neas del carrito y su cotizaci?n antes de continuar al pago.
 */

import { useState, useEffect } from "react"
import { Link, useNavigate } from "react-router-dom"
import { useCart } from "../contexts/CartContext.jsx"
import useStockSSE from "../hooks/useStockSSE.js"
import { formatPrice } from "../data/products.js"
import ChatButton from "../components/common/ChatButton.jsx"

// Timer de reserva
function ReservationTimer({ endTime, onExtend }) {
  const [time, setTime] = useState({ minutes: 0, seconds: 0 })

  useEffect(() => {
    const interval = setInterval(() => {
      const diff = endTime - Date.now()
      if (diff <= 0) {
        setTime({ minutes: 0, seconds: 0 })
      } else {
        setTime({
          minutes: Math.floor(diff / 60000),
          seconds: Math.floor((diff % 60000) / 1000),
        })
      }
    }, 1000)
    return () => clearInterval(interval)
  }, [endTime])

  return (
    <div className="flex items-center gap-2">
      <div className="bg-emerald-500 text-white rounded-full px-3 py-1.5 flex items-center gap-2 text-sm font-medium">
        <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        RESERVADO POR {String(time.minutes).padStart(2, "0")}:{String(time.seconds).padStart(2, "0")}
      </div>
      <button
        onClick={onExtend}
        className="text-teal-600 text-sm hover:underline flex items-center gap-1"
      >
        Extender reserva +5 minutos
      </button>
    </div>
  )
}

// Item del carrito
function CartItem({ item, onRemove, onUpdateQuantity, onExtend, reservationEnd, liveStock, quoteLine, quoteLoading }) {
  const { product, selectedOption, quantity } = item
  const qty = quantity || 1
  const stock = liveStock !== null ? liveStock : product.stock

  return (
    <div className="bg-cream rounded-2xl p-4 flex gap-4">
      <div className="w-24 h-24 bg-white rounded-xl flex items-center justify-center flex-shrink-0">
        <img src={product.imagen} alt={product.nombre} className="max-h-20 object-contain" />
      </div>
      <div className="flex-1">
        <h3 className="font-serif text-lg text-gray-900 uppercase">{product.nombreCorto}</h3>
        <p className="text-sm text-gray-600">
          {selectedOption?.includes("ml") ? "Volumen:" : "Talla:"} <span className="font-medium">{selectedOption}</span>
          <span className="mx-2">|</span>
          Peso: <span className="font-medium">{product.peso}g</span>
        </p>
        <div className="flex items-center gap-4 mt-2">
          <div className="flex items-center border border-gray-300 rounded-full">
            <button
              onClick={() => onUpdateQuantity(item.id, qty - 1)}
              className="w-8 h-8 flex items-center justify-center text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded-l-full transition-colors text-sm"
            >
              <svg className="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M20 12H4" />
              </svg>
            </button>
            <span className="w-8 text-center font-semibold text-gray-900 text-sm">{qty}</span>
            <button
              onClick={() => onUpdateQuantity(item.id, qty + 1)}
              className="w-8 h-8 flex items-center justify-center text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded-r-full transition-colors text-sm"
            >
              <svg className="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
              </svg>
            </button>
          </div>
          <p className="text-lg font-semibold text-gray-900">
            {quoteLine ? formatPrice(quoteLine.subtotal) : quoteLoading ? "Actualizando precio..." : "Cotización no disponible"}
          </p>
        </div>
        {stock === 0 && (
          <p className="text-red-500 text-xs font-semibold mt-1 flex items-center gap-1">
            <svg className="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            Producto agotado — elimínalo del carrito
          </p>
        )}
        <div className="mt-2">
          <ReservationTimer endTime={reservationEnd} onExtend={onExtend} />
        </div>
      </div>
      <button
        onClick={() => onRemove(item.id)}
        className="text-red-400 hover:text-red-600 self-start p-2"
        aria-label="Eliminar"
      >
        <svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
        </svg>
      </button>
    </div>
  )
}

export default function CartPage() {
  const navigate = useNavigate()
  const {
    items, removeItem, updateQuantity, extendReservation, subtotal, seguro, envio, total,
    reservationEnd, itemCount, quote, quoteLoading, quoteError, refreshQuote,
  } = useCart()
  const { getStock } = useStockSSE()

  if (items.length === 0) {
    return (
      <div className="min-h-screen bg-background">
        {/* Header simple */}
        <header className="bg-white border-b border-gray-200 px-4 py-4">
          <div className="max-w-4xl mx-auto flex items-center gap-4">
            <Link to="/" className="flex items-center gap-3">
              <div className="w-11 h-11 rounded-xl bg-gradient-to-br from-gold to-gold-dark flex items-center justify-center shadow-sm">
                <svg className="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" strokeWidth={1.5}>
                  <path d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z" />
                </svg>
              </div>
              <div>
                <h1 className="font-serif text-xl text-gray-800">Tu carrito</h1>
                <p className="text-[11px] text-gray-400 -mt-0.5">Luxor Collection</p>
              </div>
            </Link>
          </div>
        </header>

        <div className="max-w-4xl mx-auto py-20 text-center">
          <svg className="w-20 h-20 mx-auto text-gray-300 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
          </svg>
          <h2 className="text-xl text-gray-600 mb-4">Tu carrito esta vacio</h2>
          <Link
            to="/"
            className="inline-block bg-gold text-white px-6 py-3 rounded-full font-semibold hover:bg-gold-dark transition-colors"
          >
            Explorar catalogo
          </Link>
        </div>
      </div>
    )
  }

  return (
    <div className="min-h-screen bg-background">
      {/* Header simple */}
      <header className="bg-white border-b border-gray-200 px-4 py-4">
        <div className="max-w-4xl mx-auto flex items-center justify-between">
          <div className="flex items-center gap-3">
            <Link to="/" className="flex items-center gap-3">
              <div className="w-11 h-11 rounded-xl bg-gradient-to-br from-gold to-gold-dark flex items-center justify-center shadow-sm">
                <svg className="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" strokeWidth={1.5}>
                  <path d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z" />
                </svg>
              </div>
              <div>
                <h1 className="font-serif text-xl text-gray-800">Tu carrito</h1>
                <p className="text-[11px] text-gray-400 -mt-0.5">Luxor Collection</p>
              </div>
            </Link>
          </div>
          <Link to="/cuenta" className="text-gray-600 hover:text-gray-800">
            <svg className="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
            </svg>
          </Link>
        </div>
      </header>

      <main className="max-w-4xl mx-auto px-4 py-6">
        <p className="text-gray-600 mb-6">({itemCount} productos)</p>

        {/* Lista de items */}
        <div className="space-y-4 mb-8">
          {items.map((item, index) => (
            <CartItem
              key={item.id}
              item={item}
              onRemove={removeItem}
              onUpdateQuantity={updateQuantity}
              onExtend={extendReservation}
              reservationEnd={reservationEnd}
              liveStock={getStock(item.product.id)}
              quoteLine={quote?.detalle?.[index]}
              quoteLoading={quoteLoading}
            />
          ))}
        </div>

        {/* Resumen */}
        <div className="bg-white rounded-2xl p-6 shadow-sm border border-gray-100">
          <h3 className="font-serif text-lg text-gray-900 mb-4 uppercase">Resumen de compra</h3>
          
          <div className="space-y-2 text-gray-700">
            <div className="flex justify-between">
              <span>Subtotal:</span>
              <span className="font-medium">{quote ? formatPrice(subtotal) : "—"}</span>
            </div>
            <div className="flex justify-between">
              <span>Seguro (1% del valor):</span>
              <span className="font-medium">{quote ? formatPrice(seguro) : "—"}</span>
            </div>
            <div className="flex justify-between">
              <span>Envio:</span>
              <span className="font-medium">{quote ? (envio === 0 ? "Gratis" : formatPrice(envio)) : "—"}</span>
            </div>
          </div>

          <div className="border-t border-gray-200 mt-4 pt-4">
            <div className="flex justify-between items-center">
              <span className="font-semibold text-gray-900">TOTAL A PAGAR:</span>
              <span className="text-xl font-bold text-teal-700">
                {quote ? formatPrice(total) : quoteLoading ? "Calculando..." : "—"}
              </span>
            </div>
          </div>

          {quoteError && (
            <div className="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
              <p>{quoteError}</p>
              <button type="button" onClick={refreshQuote} className="mt-2 font-semibold underline">
                Reintentar cotización
              </button>
            </div>
          )}

          <button
            onClick={() => navigate("/checkout")}
            disabled={!quote || quoteLoading || Boolean(quoteError)}
            className="w-full mt-6 bg-teal-500 text-white py-3 rounded-full font-semibold hover:bg-teal-600 transition-colors flex items-center justify-center gap-2 disabled:cursor-not-allowed disabled:opacity-50"
          >
            Proceder pago
            <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 8l4 4m0 0l-4 4m4-4H3" />
            </svg>
          </button>
        </div>
      </main>

      <ChatButton />
    </div>
  )
}
