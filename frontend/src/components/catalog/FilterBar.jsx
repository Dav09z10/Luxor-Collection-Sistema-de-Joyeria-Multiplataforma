/**
 * Presenta filtros de cat?logo por categor?a, material, precio y orden.
 */

import { ChevronDown } from "lucide-react"
import { CATEGORIAS, MATERIALES, RANGOS_PRECIO, ORDENAR } from "../../data/products.js"

function FilterSelect({ id, label, options, value, onChange }) {
  return (
    <div className="relative w-full">
      <label htmlFor={id} className="sr-only">
        {label}
      </label>
      <select
        id={id}
        value={value}
        onChange={(e) => onChange(e.target.value)}
        className="w-full appearance-none rounded-full border border-cream-dark bg-white/60 px-5 py-3 pr-10 text-sm text-ink-soft focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
      >
        <option value="">{label}</option>
        {options.map((opt) =>
          typeof opt === "string" ? (
            <option key={opt} value={opt}>
              {opt}
            </option>
          ) : (
            <option key={opt.id} value={opt.id}>
              {opt.label}
            </option>
          ),
        )}
      </select>
      <ChevronDown
        className="pointer-events-none absolute right-4 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft"
        aria-hidden="true"
      />
    </div>
  )
}

export default function FilterBar({ filters, onChange }) {
  const update = (key) => (val) => onChange({ ...filters, [key]: val })

  return (
    <div className="border-b border-cream-dark bg-cream">
      <div className="mx-auto flex max-w-7xl items-center gap-3 px-4 py-5">
        <div className="grid w-full grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <FilterSelect
            id="filter-categoria"
            label="Filtros: Categoria"
            options={CATEGORIAS}
            value={filters.categoria}
            onChange={update("categoria")}
          />
          <FilterSelect
            id="filter-material"
            label="Material"
            options={MATERIALES}
            value={filters.material}
            onChange={update("material")}
          />
          <FilterSelect
            id="filter-precio"
            label="Precio"
            options={RANGOS_PRECIO.filter((r) => r.id !== "todos")}
            value={filters.precio}
            onChange={update("precio")}
          />
          <FilterSelect
            id="filter-orden"
            label="Ordenar"
            options={ORDENAR}
            value={filters.orden}
            onChange={update("orden")}
          />
        </div>
      </div>
    </div>
  )
}
