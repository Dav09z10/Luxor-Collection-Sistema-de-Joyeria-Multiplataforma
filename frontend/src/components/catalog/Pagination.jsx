/**
 * Construye los controles para cambiar de p?gina en listas de productos.
 */

import { ArrowRight } from "lucide-react"
import clsx from "clsx"

/**
 * Construye la lista de paginas a mostrar:
 *   1, 2, 3, ..., total-1, total
 */
function buildPages(current, total) {
  if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1)

  const pages = [1, 2, 3]
  if (current > 4) pages.push("...")
  if (current > 3 && current < total - 2) pages.push(current)
  if (current < total - 3) pages.push("...")
  pages.push(total - 1, total)
  return pages
}

export default function Pagination({ page, totalPages, onChange }) {
  if (totalPages <= 1) return null
  const items = buildPages(page, totalPages)

  return (
    <nav aria-label="Paginacion" className="flex items-center justify-center gap-3 py-6">
      {items.map((item, idx) =>
        item === "..." ? (
          <span key={`dots-${idx}`} className="px-2 text-ink-muted">
            ...
          </span>
        ) : (
          <button
            key={item}
            type="button"
            onClick={() => onChange(item)}
            aria-current={item === page ? "page" : undefined}
            className={clsx(
              "h-9 min-w-9 rounded-md px-3 text-sm transition",
              item === page
                ? "bg-ink text-white"
                : "text-ink-soft hover:text-gold",
            )}
          >
            {item}
          </button>
        ),
      )}

      <button
        type="button"
        onClick={() => onChange(Math.min(totalPages, page + 1))}
        disabled={page >= totalPages}
        className="ml-3 inline-flex items-center gap-2 text-sm text-ink-soft transition hover:text-gold disabled:opacity-40"
      >
        Siguiente <ArrowRight className="h-4 w-4" />
      </button>
    </nav>
  )
}
