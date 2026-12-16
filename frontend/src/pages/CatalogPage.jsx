/**
 * Carga y presenta el cat?logo con b?squeda, filtros y navegaci?n entre resultados.
 */

import { useEffect, useMemo, useRef, useState } from "react"
import { useSearchParams } from "react-router-dom"
import Header from "../components/layout/Header.jsx"
import FilterBar from "../components/catalog/FilterBar.jsx"
import ProductCard from "../components/catalog/ProductCard.jsx"
import Pagination from "../components/catalog/Pagination.jsx"
import ChatButton from "../components/common/ChatButton.jsx"
import useStockSSE from "../hooks/useStockSSE.js"
import { productsApi } from "../services/api.js"
import { RANGOS_PRECIO } from "../data/products.js"

const PER_PAGE = 8

export default function CatalogPage() {
  const [searchParams] = useSearchParams()
  const [filters, setFilters] = useState({
    categoria: "",
    material: "",
    precio: "",
    orden: "",
    busqueda: searchParams.get("q") || "",
  })
  const [page, setPage] = useState(1)
  const [data, setData] = useState({ items: [], total: 0 })
  const [loading, setLoading] = useState(true)
  const { getStock } = useStockSSE()

  const rangoPrecio = useMemo(() => {
    if (!filters.precio) return undefined
    return RANGOS_PRECIO.find((r) => r.id === filters.precio)
  }, [filters.precio])

  // Sincronizar búsqueda desde el Header (?q=)
  const qParam = searchParams.get("q") || ""
  useEffect(() => {
    setFilters((prev) => (prev.busqueda !== qParam ? { ...prev, busqueda: qParam } : prev))
  }, [qParam])

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    productsApi
      .list({
        categoria: filters.categoria || undefined,
        material: filters.material || undefined,
        rangoPrecio,
        orden: filters.orden || undefined,
        busqueda: filters.busqueda || undefined,
        page,
        perPage: PER_PAGE,
      })
      .then((res) => {
        if (!cancelled) setData(res)
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [filters.categoria, filters.material, filters.orden, rangoPrecio, filters.busqueda, page])

  // Reset de pagina al cambiar filtros
  useEffect(() => {
    setPage(1)
  }, [filters.categoria, filters.material, filters.orden, filters.precio, filters.busqueda])

  const gridRef = useRef(null)
  const rafRef = useRef(null)

  useEffect(() => {
    const grid = gridRef.current
    if (!grid) return

    const onScroll = () => {
      if (rafRef.current) return
      rafRef.current = requestAnimationFrame(() => {
        rafRef.current = null
        const vpCenter = window.innerHeight / 2
        Array.from(grid.children).forEach((card, i) => {
          const rect = card.getBoundingClientRect()
          const cardCenter = rect.top + rect.height / 2
          const delta = cardCenter - vpCenter
          const dir = i % 2 === 0 ? 1 : -1
          card.style.transform = `translateY(${delta * 0.04 * dir}px)`
          card.style.willChange = 'transform'
        })
      })
    }

    window.addEventListener('scroll', onScroll, { passive: true })
    onScroll()

    return () => {
      window.removeEventListener('scroll', onScroll)
      if (rafRef.current) cancelAnimationFrame(rafRef.current)
    }
  }, [data.items])

  const totalPagesReal = Math.max(1, Math.ceil(data.total / PER_PAGE))
  const totalPages = totalPagesReal

  return (
    <div className="min-h-screen bg-cream pb-24">
      <Header />
      <FilterBar filters={filters} onChange={setFilters} />

      <main className="mx-auto max-w-7xl px-4 py-8 animate-fade-in-up">
        {loading ? (
          <div className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
            {Array.from({ length: 4 }).map((_, i) => (
              <div
                key={i}
                className="h-[420px] animate-pulse rounded-3xl bg-cream-card"
                aria-hidden="true"
              />
            ))}
          </div>
        ) : data.items.length === 0 ? (
          <div className="py-24 text-center text-ink-muted">
            No encontramos productos con esos filtros.
          </div>
        ) : (
          <div ref={gridRef} className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
            {data.items.map((producto, i) => (
              <ProductCard key={producto.id} producto={producto} effectiveStock={getStock(producto.id)} index={i} />
            ))}
          </div>
        )}

        <Pagination page={page} totalPages={totalPages} onChange={setPage} />
      </main>

      <ChatButton />
    </div>
  )
}
