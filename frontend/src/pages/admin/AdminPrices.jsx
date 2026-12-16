/**
 * Permite consultar datos de mercado y configurar la actualizaci?n de precios del cat?logo.
 */

import { useState, useEffect } from "react"
import { formatPrice } from "../../data/products.js"
import { adminPricesApi, productsApi } from "../../services/api.js"

function getFactorPureza(producto) {
  const texto = `${producto.pureza || ""} ${producto.material || ""}`.toLowerCase()
  const pureza = Number(String(producto.pureza || "").trim())
  if (Number.isFinite(pureza) && pureza > 0) {
    if (pureza <= 1) return pureza
    if (pureza <= 1000) return pureza / 1000
  }

  const ley = texto.match(/(?:^|\D)(\d{3})(?:\D|$)/)
  if (ley) return Number(ley[1]) / 1000

  const kilates = texto.match(/\b(10|14|18|22|24)\s*k\b/)
  return kilates ? Math.min(1, Number(kilates[1]) / 24) : null
}

function getMetal(producto) {
  const material = String(producto.material || "").toLowerCase()
  if (material.includes("oro") || material.includes("gold")) return "oro"
  if (material.includes("plata") || material.includes("silver")) return "plata"
  if (material.includes("platino") || material.includes("platinum")) return "platino"
  if (material.includes("paladio") || material.includes("palladium")) return "paladio"
  return null
}

export default function AdminPrices() {
  const [loading, setLoading] = useState(true)
  const [estado, setEstado] = useState(null)
  const [productos, setProductos] = useState([])
  const [historial, setHistorial] = useState([])
  const [trm, setTrm] = useState("")
  const [oro, setOro] = useState("")
  const [margen, setMargen] = useState("")
  const [iva, setIva] = useState("")
  const [toast, setToast] = useState(null)
  const [refreshing, setRefreshing] = useState(false)

  const showToast = (msg, tipo = "success") => {
    setToast({ msg, tipo })
    setTimeout(() => setToast(null), 4000)
  }

  useEffect(() => {
    const fetchData = async () => {
      try {
        setLoading(true)
        const [e, pd] = await Promise.all([
          adminPricesApi.getEstado(),
          productsApi.list({ perPage: 1000 }),
        ])
        setEstado(e)
        setTrm(e.trm?.toString() || "")
        setOro(e.oro?.toString() || "")
        setMargen(e.margen?.toString() || "")
        setIva(e.iva?.toString() || "0")
        setProductos(pd.items || [])
        setHistorial(e.proveedores || [])
      } catch (err) {
        console.error("Error cargando datos de precios:", err)
        showToast("Error al cargar datos: " + (err.message || ""), "error")
      } finally {
        setLoading(false)
      }
    }
    fetchData()
  }, [])

  const trmNum = Number(trm || estado?.trm || 0)
  const oroNum = Number(oro || estado?.oro || 0)
  const margenNum = margen === "" ? Number(estado?.margen ?? 20) : Number(margen)
  const ivaNum = iva === "" ? Number(estado?.iva ?? 0) : Number(iva)

  const simularPrecio = (producto) => {
    const peso = producto.peso || 0
    const metal = getMetal(producto)
    const precioMetal = metal === "oro"
      ? oroNum
      : Number(estado?.metales?.[metal]?.precio_gramo || 0)
    const factorPureza = getFactorPureza(producto)
    if (!peso || !metal || !precioMetal || !trmNum || factorPureza === null) return null
    const costoMetal = peso * factorPureza * precioMetal * trmNum
    const costoBase = costoMetal + (producto.costoProduccion || 0)
    return costoBase * (1 + margenNum / 100) * (1 + ivaNum / 100)
  }

  const handleActualizarCotizacion = async () => {
    try {
      setRefreshing(true)
      const e = await adminPricesApi.getEstado({ refresh: true })
      setEstado(e)
      setTrm(e.trm?.toString() || "")
      setOro(e.oro?.toString() || "")
      setMargen(e.margen?.toString() || "")
      setIva(e.iva?.toString() || "0")
      setHistorial(e.proveedores || [])
      showToast("Cotización consultada nuevamente")
    } catch (err) {
      showToast("No se pudo consultar la cotización: " + (err.message || ""), "error")
    } finally {
      setRefreshing(false)
    }
  }

  const handleAplicar = async () => {
    try {
      await adminPricesApi.actualizar({ margen: margenNum, iva: ivaNum })
      showToast("Precios actualizados exitosamente")
      const [e, pd] = await Promise.all([
        adminPricesApi.getEstado(),
        productsApi.list({ perPage: 1000 }),
      ])
      setEstado(e)
      setTrm(e.trm?.toString() || "")
      setOro(e.oro?.toString() || "")
      setMargen(e.margen?.toString() || "")
      setIva(e.iva?.toString() || "0")
      setProductos(pd.items || [])
      setHistorial(e.proveedores || [])
    } catch (err) {
      showToast("Error: " + (err.message || "Intente de nuevo"), "error")
    }
  }

  const handleCancelar = () => {
    setTrm(estado?.trm?.toString() || "")
    setOro(estado?.oro?.toString() || "")
    setMargen(estado?.margen?.toString() || "")
    setIva(estado?.iva?.toString() || "0")
  }

  const cambiosPendientes =
    margen !== (estado?.margen?.toString() || "") ||
    iva !== (estado?.iva?.toString() || "0")

  if (loading) {
    return (
      <div className="flex items-center justify-center p-12">
        <div className="text-center">
          <div className="animate-spin rounded-full h-12 w-12 border-2 border-gold/30 border-t-gold mx-auto mb-4" />
          <p className="text-ink-soft">Cargando datos de precios...</p>
        </div>
      </div>
    )
  }

  return (
    <div className="space-y-6">
      {toast && (
        <div className={`fixed top-4 right-4 z-50 px-6 py-3 rounded-xl shadow-lg text-sm font-medium animate-slide-in ${
          toast.tipo === "error" ? "bg-red-600 text-white" : "bg-emerald-600 text-white"
        }`}>
          {toast.msg}
        </div>
      )}

      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-ink">Actualización de Precios</h1>
          <p className="text-sm text-ink-soft mt-0.5">Cotizaciones en vivo y reglas transparentes para recalcular metales preciosos</p>
        </div>
        <div className="flex items-center gap-2">
          <button
            onClick={handleActualizarCotizacion}
            disabled={refreshing}
            className="px-4 py-2 rounded-xl border border-gray-300 text-sm font-medium text-ink-soft hover:bg-gray-50 disabled:opacity-50"
          >
            {refreshing ? "Consultando..." : "Actualizar cotización"}
          </button>
          {cambiosPendientes && (
            <span className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-amber-100 text-amber-800 rounded-xl text-xs font-medium">
              <span className="w-2 h-2 rounded-full bg-amber-500 animate-pulse" />
              Cambios sin aplicar
            </span>
          )}
        </div>
      </div>

      {/* Current values summary */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-gradient-to-br from-ink to-gray-900 rounded-2xl p-5 text-white">
          <p className="text-xs font-medium uppercase tracking-wider text-gray-400">TRM actual</p>
          <p className="text-2xl font-bold mt-1">$ {Number(estado?.trm || 0).toLocaleString("es-CO")}</p>
          <p className="text-[11px] text-gray-400 mt-1">Peso colombiano por USD</p>
        </div>
        <div className="bg-gradient-to-br from-ink to-gray-900 rounded-2xl p-5 text-white">
          <p className="text-xs font-medium uppercase tracking-wider text-gray-400">Oro 24k / gramo</p>
          <p className="text-2xl font-bold mt-1">USD {Number(estado?.oro || 0).toLocaleString("es-CO", { minimumFractionDigits: 2 })}</p>
          <p className="text-[11px] text-gray-400 mt-1">Precio internacional en vivo</p>
        </div>
        <div className="bg-gradient-to-br from-ink to-gray-900 rounded-2xl p-5 text-white">
          <p className="text-xs font-medium uppercase tracking-wider text-gray-400">Ganancia sobre costo</p>
          <p className="text-2xl font-bold mt-1">{Number(estado?.margen ?? 20).toFixed(1)}%</p>
          <p className="text-[11px] text-gray-400 mt-1">Recargo antes de IVA</p>
        </div>
        <div className="bg-gradient-to-br from-ink to-gray-900 rounded-2xl p-5 text-white">
          <p className="text-xs font-medium uppercase tracking-wider text-gray-400">IVA configurado</p>
          <p className="text-2xl font-bold mt-1">{Number(estado?.iva || 0).toFixed(1)}%</p>
          <p className="text-[11px] text-gray-400 mt-1">0% mientras no se configure</p>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        {[
          ["plata", "Plata"],
          ["platino", "Platino"],
          ["paladio", "Paladio"],
        ].map(([clave, nombre]) => (
          <div key={clave} className="rounded-2xl border border-gray-200 bg-white p-4">
            <p className="text-xs font-medium uppercase tracking-wider text-ink-muted">{nombre} USD / gramo</p>
            <p className="text-xl font-bold mt-1 text-ink">
              {estado?.metales?.[clave]?.precio_gramo
                ? `USD ${Number(estado.metales[clave].precio_gramo).toLocaleString("es-CO", { minimumFractionDigits: 2 })}`
                : "No disponible"}
            </p>
            <p className="text-[11px] text-ink-muted mt-1">Fuente: GoldAPI</p>
          </div>
        ))}
      </div>

      <div className="rounded-2xl border border-blue-200 bg-blue-50 px-5 py-4 text-sm text-blue-950">
        <h3 className="font-semibold">Guía rápida: consulta, decide y aplica</h3>
        <ol className="mt-2 list-decimal space-y-1 pl-5">
          <li><strong>Actualizar cotización:</strong> consulta de nuevo la TRM y el precio internacional de los metales.</li>
          <li><strong>Define tu ganancia:</strong> el porcentaje se suma al costo estimado del metal y la producción; no es una comisión.</li>
          <li><strong>Confirma el IVA:</strong> se aplica después de la ganancia. El sistema no determina qué impuesto corresponde a tu negocio; valida la tarifa con tu contador.</li>
          <li><strong>Revisa la simulación</strong> y selecciona “Aplicar cambios” para actualizar los precios del catálogo.</li>
        </ol>
        <p className="mt-2">
          La TRM convierte dólares a pesos y GoldAPI aporta el precio spot de cada metal. Una bolsa de valores no se usa para fijar joyas; no se consultan acciones ni se agregan impuestos distintos al porcentaje de IVA que configures.
        </p>
        <p className="mt-2 text-xs">
          Ejemplo sobre un costo estimado de $100.000: con {margenNum}% de ganancia queda en {formatPrice(100000 * (1 + margenNum / 100))} antes de IVA y en {formatPrice(100000 * (1 + margenNum / 100) * (1 + ivaNum / 100))} con el IVA configurado.
          Cotización consultada: {estado?.cotizacion?.actualizado_en || "sin fecha disponible"}.
        </p>
      </div>
      {estado?.cotizacionError && (
        <div className="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
          No hay cotización en vivo disponible: {estado.cotizacionError}
          <span className="block mt-1 text-xs">
            Configura GOLDAPI_API_KEY en el entorno del servidor. No se usan precios de respaldo para evitar publicar valores ficticios.
          </span>
        </div>
      )}

      {/* Price config form */}
      <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
        <div className="px-5 py-4 border-b border-gray-200">
          <div className="flex items-center gap-2.5">
            <div className="p-1.5 rounded-lg bg-gold/10 text-gold-dark">
              <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
            </div>
            <h3 className="font-semibold text-ink">Configurar valores</h3>
          </div>
        </div>
        <div className="p-5">
          <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-5">
            <div>
              <label className="block text-sm font-medium text-ink-soft mb-1.5">TRM en vivo (COP/USD)</label>
              <div className="relative">
                <span className="absolute left-3 top-1/2 -translate-y-1/2 text-ink-muted text-sm">$</span>
                <input
                  type="number"
                  value={trm}
                  readOnly
                  className="w-full border border-gray-300 bg-gray-50 rounded-xl pl-8 pr-3 py-2.5 text-sm text-ink"
                />
              </div>
              <p className="text-[11px] mt-1 text-ink-muted">Fuente: TRM oficial de Colombia</p>
            </div>
            <div>
              <label className="block text-sm font-medium text-ink-soft mb-1.5">Oro 24k en vivo (USD/g)</label>
              <div className="relative">
                <span className="absolute left-3 top-1/2 -translate-y-1/2 text-ink-muted text-sm">$</span>
                <input
                  type="number"
                  value={oro}
                  readOnly
                  className="w-full border border-gray-300 bg-gray-50 rounded-xl pl-8 pr-3 py-2.5 text-sm text-ink"
                />
              </div>
              <p className="text-[11px] mt-1 text-ink-muted">Fuente: GoldAPI; oro fino por gramo</p>
            </div>
            <div>
              <label className="block text-sm font-medium text-ink-soft mb-1.5">Ganancia sobre costo (%)</label>
              <input
                type="number"
                value={margen}
                onChange={(e) => setMargen(e.target.value)}
                className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30"
                step="0.5"
                min="0"
                max="1000"
              />
              {margen && (
                <p className="text-[11px] mt-1 text-ink-muted">
                  Un costo de $100.000 tendrá ${formatPrice(100000 * (1 + margenNum / 100))} antes de IVA.
                </p>
              )}
            </div>
            <div>
              <label className="block text-sm font-medium text-ink-soft mb-1.5">IVA aplicable (%)</label>
              <input
                type="number"
                value={iva}
                onChange={(e) => setIva(e.target.value)}
                className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30"
                step="0.5"
                min="0"
                max="100"
              />
              <p className="text-[11px] mt-1 text-ink-muted">
                Configúralo solo tras confirmar si aplica y cuál es la tarifa correcta.
              </p>
            </div>
          </div>

          <div className="flex items-center gap-3 mt-6 pt-5 border-t border-gray-100">
            <button
              onClick={handleAplicar}
              className="px-6 py-2.5 bg-gold text-white rounded-xl text-sm font-medium hover:bg-gold-dark transition-colors disabled:opacity-50"
              disabled={!cambiosPendientes}
            >
              Aplicar cambios
            </button>
            <button
              onClick={handleCancelar}
              className="px-6 py-2.5 border border-gray-300 text-ink-soft rounded-xl text-sm font-medium hover:bg-gray-50 transition-colors disabled:opacity-50"
              disabled={!cambiosPendientes}
            >
              Restaurar valores
            </button>
          </div>
        </div>
      </div>

      {/* Simulation table */}
      <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
        <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
          <div className="flex items-center gap-2.5">
            <div className="p-1.5 rounded-lg bg-gold/10 text-gold-dark">
              <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
              </svg>
            </div>
            <h3 className="font-semibold text-ink text-sm">Simulación de precios por metal</h3>
            <span className="text-[11px] text-ink-muted">{productos.length} productos</span>
          </div>
          {cambiosPendientes && (
            <span className="text-[11px] text-amber-600 font-medium">Mostrando precios simulados</span>
          )}
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="bg-gray-100">
                <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Producto</th>
                <th className="px-5 py-3 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">SKU</th>
                <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Peso</th>
                <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Precio actual</th>
                <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Precio simulado</th>
                <th className="px-5 py-3 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Diferencia</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {productos.length === 0 ? (
                <tr>
                  <td colSpan={6} className="px-5 py-8 text-center text-ink-soft text-sm">No hay productos disponibles</td>
                </tr>
              ) : (
                productos.slice(0, 10).map((p, i) => {
                  const simulado = simularPrecio(p)
                  const actual = p.precio || 0
                  const diff = simulado ? simulado - actual : 0
                  return (
                    <tr key={p.sku || i} className="hover:bg-gray-50 transition-colors">
                      <td className="px-5 py-3 text-ink font-medium">{p.nombre}</td>
                      <td className="px-5 py-3 text-ink-soft">{p.sku}</td>
                      <td className="px-5 py-3 text-right text-ink-soft">{p.peso ? `${p.peso}g` : "—"}</td>
                      <td className="px-5 py-3 text-right text-ink">{formatPrice(actual)}</td>
                      <td className="px-5 py-3 text-right">
                        {simulado ? (
                          <span className={cambiosPendientes ? "text-gold-dark font-semibold" : "text-ink"}>
                            {formatPrice(simulado)}
                          </span>
                        ) : (
                          <span className="text-ink-muted">—</span>
                        )}
                      </td>
                      <td className="px-5 py-3 text-right">
                        {simulado ? (
                          <span className={`inline-flex items-center gap-1 text-xs font-medium ${
                            diff > 0 ? "text-amber-600" : diff < 0 ? "text-red-600" : "text-emerald-600"
                          }`}>
                            {diff > 0 ? "↑" : diff < 0 ? "↓" : "—"}
                            {diff !== 0 ? formatPrice(Math.abs(diff)) : "$0"}
                          </span>
                        ) : (
                          <span className="text-ink-muted">—</span>
                        )}
                      </td>
                    </tr>
                  )
                })
              )}
            </tbody>
          </table>
          {productos.length > 10 && (
            <p className="text-xs text-ink-muted px-5 py-3 border-t border-gray-100">
              Mostrando 10 de {productos.length} productos
            </p>
          )}
          <p className="text-xs text-ink-muted px-5 py-3 border-t border-gray-100">
            Un guion indica que falta peso, pureza, material reconocido o cotización para calcular ese producto con seguridad.
          </p>
        </div>
      </div>

      {/* Historial */}
      <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
        <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
          <div className="flex items-center gap-2.5">
            <div className="p-1.5 rounded-lg bg-gold/10 text-gold-dark">
              <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
            </div>
            <h3 className="font-semibold text-ink text-sm">Fuentes de cotización</h3>
          </div>
        </div>
        <div className="p-5">
          {historial.length === 0 ? (
            <div className="flex flex-col items-center justify-center py-8 text-ink-muted">
              <svg className="w-8 h-8 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
              <p className="text-sm">No hay historial de cambios</p>
            </div>
          ) : (
            <div className="space-y-2">
              {historial.map((item, i) => (
                <div key={i} className="flex items-center gap-3 text-sm bg-gray-50 rounded-xl px-4 py-3">
                  <div className="p-1.5 rounded-lg bg-emerald-100 text-emerald-700">
                    <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                    </svg>
                  </div>
                  <span className="text-ink-soft text-xs font-mono">{item.metal || "TRM"}</span>
                  <span className="text-gray-300">|</span>
                  <span className="text-ink font-medium">{item.proveedor}</span>
                  <span className="text-gray-300">|</span>
                  <span className="text-ink-soft">
                    {item.metal
                      ? `USD ${Number(item.valor || 0).toFixed(4)} / g`
                      : `COP ${Number(item.valor || 0).toLocaleString("es-CO")} por USD`}
                  </span>
                  <span className={`ml-auto text-xs font-medium ${item.estado === "OK" ? "text-emerald-700" : "text-red-700"}`}>
                    {item.estado} · {item.ultima_consulta || ""}
                  </span>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
    </div>
  )
}
