/**
 * Mantiene el carrito del navegador y solicita al backend la cotizaci?n oficial.
 */

import { createContext, useContext, useState, useEffect } from "react"
import { checkoutApi } from "../services/api.js"

const CartContext = createContext(null)

export function CartProvider({ children }) {
  const [items, setItems] = useState([])
  const [reservationEnd, setReservationEnd] = useState(null)
  const [quote, setQuote] = useState(null)
  const [quoteLoading, setQuoteLoading] = useState(false)
  const [quoteError, setQuoteError] = useState("")
  const [quoteRevision, setQuoteRevision] = useState(0)

  useEffect(() => {
    if (items.length === 0) {
      setQuote(null)
      setQuoteError("")
      setQuoteLoading(false)
      return
    }

    let active = true
    setQuote(null)
    setQuoteLoading(true)
    setQuoteError("")
    checkoutApi.quote(items)
      .then((nextQuote) => {
        if (active) setQuote(nextQuote)
      })
      .catch((error) => {
        if (active) setQuoteError(error.message || "No se pudo calcular el total.")
      })
      .finally(() => {
        if (active) setQuoteLoading(false)
      })

    return () => {
      active = false
    }
  }, [items, quoteRevision])

  // Calcular tiempo restante de reserva
  const getTimeRemaining = () => {
    if (!reservationEnd) return null
    const diff = reservationEnd - Date.now()
    if (diff <= 0) return null
    return {
      minutes: Math.floor(diff / 60000),
      seconds: Math.floor((diff % 60000) / 1000),
    }
  }

  // Agregar item al carrito
  const addItem = (product, selectedOption, quantity = 1) => {
    const existingIndex = items.findIndex(
      (item) => item.product.id === product.id && item.selectedOption === selectedOption
    )

    if (existingIndex >= 0) {
      setItems((prev) => {
        const updated = [...prev]
        updated[existingIndex] = {
          ...updated[existingIndex],
          quantity: (updated[existingIndex].quantity || 1) + quantity,
        }
        return updated
      })
    } else {
      setItems((prev) => [
        ...prev,
        {
          id: `${product.id}-${selectedOption}-${Date.now()}`,
          product,
          selectedOption,
          quantity,
          addedAt: Date.now(),
        },
      ])
    }

    setReservationEnd(Date.now() + 15 * 60 * 1000)
  }

  // Remover item
  const removeItem = (itemId) => {
    setItems((prev) => prev.filter((item) => item.id !== itemId))
  }

  // Actualizar cantidad de un item
  const updateQuantity = (itemId, newQuantity) => {
    if (newQuantity < 1) return
    setItems((prev) =>
      prev.map((item) =>
        item.id === itemId ? { ...item, quantity: newQuantity } : item
      )
    )
  }

  // Extender reserva 5 minutos
  const extendReservation = () => {
    setReservationEnd((prev) => (prev ? prev + 5 * 60 * 1000 : Date.now() + 5 * 60 * 1000))
  }

  // Limpiar carrito
  const clearCart = () => {
    setItems([])
    setReservationEnd(null)
  }

  const itemCount = items.reduce((sum, item) => sum + (item.quantity || 1), 0)

  const value = {
    items,
    addItem,
    removeItem,
    updateQuantity,
    extendReservation,
    clearCart,
    getTimeRemaining,
    reservationEnd,
    quote,
    quoteLoading,
    quoteError,
    refreshQuote: () => setQuoteRevision((revision) => revision + 1),
    subtotal: quote?.subtotal ?? null,
    seguro: quote?.seguro ?? null,
    envio: quote?.envio ?? null,
    total: quote?.total ?? null,
    itemCount,
  }

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>
}

export function useCart() {
  const context = useContext(CartContext)
  if (!context) {
    throw new Error("useCart must be used within a CartProvider")
  }
  return context
}
