/**
 * Representa una tarjeta de producto con precio, disponibilidad y acci?n de compra.
 */

import { useState, useCallback } from "react"
import { Link } from "react-router-dom"
import StockBadge from "./StockBadge.jsx"
import { useCart } from "../../contexts/CartContext.jsx"

function formatPrecio(valor) {
  return new Intl.NumberFormat("es-CO", {
    style: "currency",
    currency: "COP",
    maximumFractionDigits: 0,
  }).format(valor)
}

export default function ProductCard({ producto, effectiveStock, index = 0 }) {
  const stock = effectiveStock !== undefined ? effectiveStock : producto.stock
  const { addItem } = useCart()
  const [animState, setAnimState] = useState("idle")

  const handleAddToCart = useCallback((e) => {
    e.preventDefault()
    e.stopPropagation()
    if (stock === 0) return

    addItem(producto, null, 1)

    setAnimState("adding")
    setTimeout(() => setAnimState("done"), 300)
    setTimeout(() => setAnimState("idle"), 1500)
  }, [producto, stock, addItem])

  return (
    <Link
      to={`/producto/${producto.id}`}
      className="group relative flex flex-col rounded-3xl bg-cream-card p-4 shadow-card transition-all duration-300 hover:-translate-y-1.5 hover:shadow-xl hover:shadow-gold/10 stagger-enter"
      style={{ animationDelay: `${0.06 * index}s` }}
    >
      <div className="relative mb-4 aspect-square w-full overflow-hidden rounded-2xl bg-white">
        <img
          src={producto.imagen || "/placeholder.svg"}
          alt={producto.nombre}
          className="h-full w-full object-cover transition duration-500 group-hover:scale-110"
          loading="lazy"
        />

        <div className="absolute inset-0 rounded-2xl opacity-0 transition-opacity duration-300 group-hover:opacity-100 pointer-events-none" style={{
          background: "linear-gradient(135deg, rgba(212,175,55,0.08) 0%, transparent 50%)"
        }} />

        {stock > 0 && (
          <button
            onClick={handleAddToCart}
            className={`absolute bottom-2 right-2 flex h-10 w-10 items-center justify-center rounded-full shadow-lg transition-all duration-300 ${
              animState === "done"
                ? "scale-110 bg-emerald-500 shadow-emerald-500/30"
                : "bg-white/90 text-gray-700 hover:bg-gold hover:text-white hover:scale-110 hover:shadow-gold/30"
            }`}
          >
            {animState === "done" ? (
              <svg className="h-5 w-5 text-white animate-bounce-in" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2.5} d="M5 13l4 4L19 7" />
              </svg>
            ) : (
              <svg className={`h-5 w-5 transition-transform duration-200 ${animState === "adding" ? "scale-125" : ""}`} fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z" />
              </svg>
            )}
          </button>
        )}
      </div>

      <h3 className="text-pretty text-center font-display text-xl uppercase tracking-wide text-ink md:text-2xl transition-colors duration-300 group-hover:text-gold">
        {producto.nombre}
      </h3>

      <p className="mt-2 text-center text-base text-ink-soft">{formatPrecio(producto.precio)}</p>

      <div className="mt-3 flex flex-col items-center gap-1">
        <StockBadge stock={stock} />
        {stock > 0 && (
          <span className="inline-flex items-center gap-1 text-[11px] text-gray-400 opacity-0 transition-all duration-300 group-hover:opacity-100">
            <svg className="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" strokeWidth={1.5}>
              <path d="M14.5 3.5L21 3L20.5 9.5" />
              <path d="M20.5 9.5L3 20L4.5 14.5" />
              <path d="M14.5 3.5L9 12L4.5 14.5" />
              <path d="M9 12L20.5 9.5" />
            </svg>
            {stock > 5 ? "Envío hoy" : "Entrega mañana"}
          </span>
        )}
      </div>
    </Link>
  )
}
