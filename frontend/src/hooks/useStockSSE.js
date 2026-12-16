/**
 * Escucha actualizaciones de inventario en tiempo real y gestiona el ciclo de vida de la conexi?n SSE.
 */

import { useState, useEffect, useRef, useCallback } from "react"

const API_BASE = import.meta.env.VITE_API_BASE_URL || "http://localhost:8000/api/index.php"
const POLL_INTERVAL = 5000

export default function useStockSSE(productId = null) {
  const [liveStock, setLiveStock] = useState({})
  const lastTsRef = useRef(0)
  const mountedRef = useRef(true)

  const fetchStock = useCallback(async () => {
    try {
      const url = `${API_BASE}?action=stock/estado${productId ? `&producto_id=${productId}` : ""}`
      const res = await fetch(url)
      if (!res.ok) return
      const data = await res.json()
      if (!data.ok || !Array.isArray(data.stock)) return

      if (data.ts && data.ts <= lastTsRef.current && lastTsRef.current > 0) return

      lastTsRef.current = data.ts || Date.now()

      const map = {}
      data.stock.forEach((p) => {
        map[String(p.id)] = p.stock
        if (productId && p.id === productId) {
          map["current"] = p.stock
        }
      })
      if (mountedRef.current) setLiveStock(map)
    } catch {
      // silencio
    }
  }, [productId])

  useEffect(() => {
    mountedRef.current = true
    fetchStock()
    const interval = setInterval(fetchStock, POLL_INTERVAL)
    return () => {
      mountedRef.current = false
      clearInterval(interval)
    }
  }, [fetchStock])

  const getStock = useCallback(
    (pid) => {
      const key = String(pid)
      return key in liveStock ? liveStock[key] : null
    },
    [liveStock]
  )

  return { liveStock, getStock }
}
