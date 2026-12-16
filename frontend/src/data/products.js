/**
 * Define opciones visuales del cat?logo y utilidades de presentaci?n de productos y precios.
 */

export const CATEGORIAS = ["Anillos", "Cadenas", "Relojes", "Perfumes"]
export const MATERIALES = ["Oro 18k", "Oro 24k", "Oro Blanco", "Plata 925", "Acero", "Cristal"]
export const RANGOS_PRECIO = [
  { id: "todos", label: "Todos" },
  { id: "0-1m", label: "Hasta $1.000.000", min: 0, max: 1_000_000 },
  { id: "1m-3m", label: "$1.000.000 - $3.000.000", min: 1_000_000, max: 3_000_000 },
  { id: "3m-6m", label: "$3.000.000 - $6.000.000", min: 3_000_000, max: 6_000_000 },
  { id: "6m+", label: "Mas de $6.000.000", min: 6_000_000, max: Infinity },
]
export const ORDENAR = [
  { id: "destacados", label: "Destacados" },
  { id: "precio-asc", label: "Precio: menor a mayor" },
  { id: "precio-desc", label: "Precio: mayor a menor" },
  { id: "nombre", label: "Nombre A-Z" },
]

export const TALLAS_ANILLO = [14, 15, 16, 17, 18, 19, 20, 21]

export const LARGOS_CADENA = [
  { cm: 35, label: "35 cm - Gargantilla (ajustada al cuello)" },
  { cm: 40, label: "40 cm - Base del cuello" },
  { cm: 45, label: "45 cm - Caida media del pecho (el mas popular)" },
  { cm: 50, label: "50 cm - Caida baja del pecho" },
  { cm: 60, label: "60 cm - Caida larga" },
]

export const VOLUMENES_PERFUME = [
  { ml: 30, label: "30 ml - Presentacion de viaje" },
  { ml: 50, label: "50 ml - Presentacion estandar" },
  { ml: 100, label: "100 ml - Presentacion grande (la mas popular)" },
  { ml: 200, label: "200 ml - Presentacion extra grande" },
]

export function formatPrice(price) {
  return new Intl.NumberFormat("es-CO", {
    style: "currency",
    currency: "COP",
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
  }).format(price || 0)
}
