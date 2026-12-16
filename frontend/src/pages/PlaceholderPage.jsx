/**
 * Muestra una vista informativa para destinos que a?n no tienen una pantalla propia.
 */

import { Link } from "react-router-dom"
import Header from "../components/layout/Header.jsx"

/**
 * Placeholder generico para pantallas que aun no estan disenadas.
 * Cuando llegen las capturas de Figma, reemplazamos cada uso por la pagina real.
 */
export default function PlaceholderPage({ title, description, role }) {
  return (
    <div className="min-h-screen bg-cream">
      <Header />
      <main className="mx-auto max-w-3xl px-4 py-16 text-center">
        {role && (
          <div className="mb-3 inline-block rounded-full border border-gold/40 bg-white/60 px-4 py-1 text-xs uppercase tracking-[0.25em] text-gold">
            Rol: {role}
          </div>
        )}
        <h1 className="font-display text-4xl text-ink md:text-5xl">{title}</h1>
        <p className="mt-4 text-pretty text-ink-soft">{description}</p>
        <Link
          to="/"
          className="mt-8 inline-block rounded-full bg-ink px-6 py-2 text-sm uppercase tracking-wider text-white hover:bg-gold"
        >
          Volver al catalogo
        </Link>
      </main>
    </div>
  )
}
