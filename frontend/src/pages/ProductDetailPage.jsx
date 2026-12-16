/**
 * Presenta el detalle de un producto y las acciones para agregarlo al carrito.
 */

import { useState, useEffect } from "react"
import { useParams, useNavigate, Link } from "react-router-dom"
import Header from "../components/layout/Header.jsx"
import ChatButton from "../components/common/ChatButton.jsx"
import StockBadge from "../components/catalog/StockBadge.jsx"
import { productsApi } from "../services/api.js"
import { useCart } from "../contexts/CartContext.jsx"
import { TALLAS_ANILLO, LARGOS_CADENA, formatPrice } from "../data/products.js"

// Estrellas de rating
function StarRating({ rating, reviews }) {
  return (
    <div className="flex items-center gap-2">
      <div className="flex">
        {[1, 2, 3, 4, 5].map((star) => (
          <svg
            key={star}
            className={`w-4 h-4 ${star <= rating ? "text-gold" : "text-gray-300"}`}
            fill="currentColor"
            viewBox="0 0 20 20"
          >
            <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" />
          </svg>
        ))}
      </div>
      <span className="text-gold text-sm">({reviews} Resenas)</span>
    </div>
  )
}

// Selector de talla para anillos
function TallaSelector({ selected, onChange }) {
  return (
    <div className="bg-cream rounded-xl p-4 border border-gray-200">
      <div className="flex items-center justify-between mb-3">
        <h4 className="font-semibold text-gray-800 flex items-center gap-2">
          SELECCIONA TU TALLA <span className="text-gray-500">(mm)</span>
          <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 9l-7 7-7-7" />
          </svg>
        </h4>
        <div className="bg-cream-dark border border-gray-300 rounded-lg px-3 py-2 text-xs">
          <span className="font-semibold">Talla seleccionada:</span> {selected}mm - Diametro interior exacto {selected}.0mm
        </div>
      </div>
      <div className="flex gap-3 mb-3">
        {TALLAS_ANILLO.map((talla) => (
          <button
            key={talla}
            onClick={() => onChange(talla)}
            className={`w-10 h-10 rounded-full flex items-center justify-center text-sm font-medium transition-all
              ${selected === talla 
                ? "bg-gray-800 text-white" 
                : "bg-white border border-gray-300 text-gray-700 hover:border-gold"
              }`}
          >
            {talla}
          </button>
        ))}
      </div>
      <button className="text-teal-600 border border-teal-600 rounded-full px-4 py-1 text-sm hover:bg-teal-50 transition-colors">
        Como medir?
      </button>
    </div>
  )
}

// Selector de largo para cadenas con visualizacion grafica
function ChainLink({ x, y, size = 4, angle = 0, color = "#d4af37", opacity = 0.8 }) {
  return (
    <g transform={`translate(${x},${y}) rotate(${angle})`} opacity={opacity}>
      <ellipse cx="0" cy="0" rx={size} ry={size * 0.6} fill="none" stroke={color} strokeWidth="1.2" />
    </g>
  )
}

function ChainLine({ points, color = "#d4af37", linkSpacing = 6, linkSize = 3.5 }) {
  if (points.length < 2) return null
  let totalLen = 0
  const segments = []
  for (let i = 1; i < points.length; i++) {
    const dx = points[i][0] - points[i - 1][0]
    const dy = points[i][1] - points[i - 1][1]
    const len = Math.sqrt(dx * dx + dy * dy)
    segments.push({ dx, dy, len, start: totalLen })
    totalLen += len
  }
  const numLinks = Math.floor(totalLen / linkSpacing)
  const links = []
  for (let i = 0; i <= numLinks; i++) {
    const t = (i * linkSpacing) / totalLen
    let accum = 0
    for (let s = 0; s < segments.length; s++) {
      const seg = segments[s]
      const segT = (t * totalLen - seg.start) / seg.len
      if (segT >= 0 && segT <= 1) {
        const px = points[s][0] + seg.dx * segT
        const py = points[s][1] + seg.dy * segT
        const angle = Math.atan2(seg.dy, seg.dx) * (180 / Math.PI)
        links.push({ x: px, y: py, angle })
        break
      }
    }
  }
  return (
    <g>
      {links.map((link, i) => (
        <ChainLink key={i} x={link.x} y={link.y} size={linkSize} angle={link.angle} color={color} />
      ))}
    </g>
  )
}

function LargoSelector({ selected, onChange, peso, precio }) {
  const getChainDescription = (cm) => {
    const descriptions = {
      35: "Ajustada al cuello, estilo choker",
      40: "Base del cuello, justo sobre la clavicula",
      45: "Mitad del pecho, la mas versatil y popular",
      50: "Pecho inferior, visible sobre escotes",
      60: "Larga, llega al esternon",
    }
    return descriptions[cm] || ""
  }

  const chainCurves = {
    35: [[78, 62], [82, 60], [92, 58], [100, 57], [108, 58], [118, 60], [122, 62]],
    40: [[75, 70], [80, 66], [88, 63], [100, 61], [112, 63], [120, 66], [125, 70]],
    45: [[72, 80], [78, 74], [88, 69], [100, 67], [112, 69], [122, 74], [128, 80]],
    50: [[68, 92], [76, 84], [86, 78], [100, 75], [114, 78], [124, 84], [132, 92]],
    60: [[64, 110], [74, 100], [86, 92], [100, 88], [114, 92], [126, 100], [136, 110]],
  }

  const isSelected = (cm) => selected === cm

  return (
    <div className="space-y-4">
      <div className="bg-cream rounded-xl p-4 border border-gray-200">
        <h4 className="font-semibold text-gray-800 mb-4">SELECCIONA EL LARGO</h4>
        
        {/* Visualizacion realista de la cadena */}
        <div className="relative h-72 mb-4 bg-gradient-to-b from-gray-50 to-white rounded-lg border border-gray-200 overflow-hidden">
          <svg viewBox="0 0 200 220" className="w-full h-full">
            <defs>
              <linearGradient id="skinGrad" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stopColor="#f5e6d3" />
                <stop offset="100%" stopColor="#ede0cc" />
              </linearGradient>
              <filter id="chainGlow">
                <feGaussianBlur stdDeviation="0.5" result="blur" />
                <feMerge><feMergeNode in="blur" /><feMergeNode in="SourceGraphic" /></feMerge>
              </filter>
            </defs>
            
            {/* Cabeza */}
            <ellipse cx="100" cy="25" rx="16" ry="18" fill="url(#skinGrad)" stroke="#d4c4a8" strokeWidth="0.8" />
            {/* Cabello */}
            <ellipse cx="100" cy="16" rx="16" ry="12" fill="#3a2a1a" />
            {/* Cuello */}
            <rect x="90" y="42" width="20" height="22" fill="url(#skinGrad)" stroke="#d4c4a8" strokeWidth="0.5" />
            {/* Hombros */}
            <path d="M55 70 Q55 58 72 58 L90 58 L110 58 L128 58 Q145 58 145 70 L145 120 Q145 130 135 130 L65 130 Q55 130 55 120 Z" fill="url(#skinGrad)" stroke="#d4c4a8" strokeWidth="0.5" />
            
            {/* Escote en V del vestido */}
            <path d="M85 64 L100 90 L115 64" fill="#f8f4f0" stroke="#ddd" strokeWidth="0.5" />
            <path d="M75 66 Q85 58 100 58 Q115 58 125 66" fill="#f8f4f0" stroke="#ddd" strokeWidth="0.5" />
            
            {/* Cadenas no seleccionadas (gris suave) */}
            {Object.entries(chainCurves).filter(([cm]) => !isSelected(parseInt(cm))).map(([cm, points]) => (
              <ChainLine key={cm} points={points} color="#c0c0c0" linkSpacing={5} linkSize={2.5} />
            ))}
            
            {/* Cadena seleccionada (dorada brillante) */}
            {selected && chainCurves[selected] && (
              <>
                {/* Sombra de la cadena */}
                <ChainLine points={chainCurves[selected].map(p => [p[0] + 0.5, p[1] + 0.5])} color="#b8860b" linkSpacing={5} linkSize={3.2} opacity={0.3} />
                {/* Cadena dorada */}
                <ChainLine points={chainCurves[selected]} color="#d4af37" linkSpacing={5} linkSize={3.5} />
                {/* Destello */}
                <ChainLine points={chainCurves[selected].map(p => [p[0] - 0.3, p[1] - 0.3])} color="#ffe066" linkSpacing={5} linkSize={1.5} opacity={0.6} />
              </>
            )}
            
            {/* Candado/cierre en la parte frontal de la cadena seleccionada */}
            {selected && chainCurves[selected] && (() => {
              const pts = chainCurves[selected]
              const mid = pts[Math.floor(pts.length / 2)]
              return (
                <g transform={`translate(${mid[0]},${mid[1]})`}>
                  <rect x="-3" y="-4" width="6" height="8" rx="1.5" fill="#d4af37" stroke="#b8860b" strokeWidth="0.5" />
                  <circle cx="0" cy="0" r="1.5" fill="#ffe066" />
                </g>
              )
            })()}

            {/* Marcadores de largo */}
            {Object.entries(chainCurves).map(([cm, points]) => {
              const pts = points
              const end = pts[pts.length - 1]
              return (
                <g key={`marker-${cm}`}>
                  {isSelected(parseInt(cm)) ? (
                    <rect x={end[0] + 5} y={end[1] - 7} width="30" height="14" rx="7" fill="#d4af37" />
                  ) : (
                    <rect x={end[0] + 5} y={end[1] - 7} width="30" height="14" rx="7" fill="#e5e7eb" />
                  )}
                  <text x={end[0] + 20} y={end[1] + 1} textAnchor="middle" fontSize="7" fontWeight="bold" fill={isSelected(parseInt(cm)) ? "#fff" : "#6b7280"}>
                    {cm}
                  </text>
                </g>
              )
            })}
          </svg>
          
          {selected && (
            <div className="absolute bottom-1.5 left-0 right-0 text-center">
              <span className="inline-block bg-teal-600 text-white text-xs px-3 py-1 rounded-full font-semibold shadow-sm">
                {selected} cm — {getChainDescription(selected)}
              </span>
            </div>
          )}
        </div>
        
        {/* Tarjetas de seleccion de largo */}
        <div className="grid grid-cols-2 gap-2">
          {LARGOS_CADENA.map(({ cm, label }) => (
            <button
              key={cm}
              onClick={() => onChange(cm)}
              className={`relative flex items-center gap-2 p-3 rounded-xl border-2 text-left transition-all ${
                isSelected(cm)
                  ? "border-teal-500 bg-teal-50 shadow-md"
                  : "border-gray-200 bg-white hover:border-gray-300"
              }`}
            >
              <div className={`w-5 h-5 rounded-full border-2 flex items-center justify-center shrink-0 ${
                isSelected(cm) ? "border-teal-500 bg-teal-500" : "border-gray-300"
              }`}>
                {isSelected(cm) && (
                  <svg className="w-3 h-3 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={3} d="M5 13l4 4L19 7" />
                  </svg>
                )}
              </div>
              <div className="min-w-0">
                <p className={`text-sm font-medium ${isSelected(cm) ? "text-teal-800" : "text-gray-700"}`}>
                  {cm} cm
                </p>
                <p className={`text-xs mt-0.5 ${isSelected(cm) ? "text-teal-600" : "text-gray-500"}`}>
                  {label.split(" - ")[1] || label}
                </p>
              </div>
              {cm === 45 && (
                <span className="absolute -top-1.5 -right-1.5 bg-gold text-white text-[10px] px-2 py-0.5 rounded-full font-bold shadow">
                  POPULAR
                </span>
              )}
            </button>
          ))}
        </div>
      </div>
      
      {/* Precio y peso dinamico */}
      <div className="bg-blue-50 rounded-xl p-4 border border-blue-200">
        <h4 className="font-semibold text-teal-700 text-center mb-2">Precio y peso dinamico</h4>
        <div className="text-center text-gray-700">
          <p>Peso actual: <span className="font-semibold">{peso} g</span></p>
          <p>Precio: <span className="font-semibold">{formatPrice(precio)}</span></p>
        </div>
        <p className="text-xs text-gray-500 italic text-center mt-2">
          El precio puede variar segun el peso del metal seleccionado.
        </p>
      </div>
    </div>
  )
}

// Selector de volumen para perfumes
function VolumenSelector({ selected, onChange, precio }) {
  return (
    <div className="space-y-3">
      <div className="bg-cream rounded-xl p-4 border border-gray-200">
        <h4 className="font-semibold text-gray-800 mb-3">SELECCIONA EL VOLUMEN</h4>
        <div className="grid grid-cols-2 gap-3">
          {VOLUMENES_PERFUME.map(({ ml, label }) => (
            <button
              key={ml}
              onClick={() => onChange(ml)}
              className={`relative flex flex-col items-center p-4 rounded-xl border-2 transition-all ${
                selected === ml
                  ? "border-amber-500 bg-amber-50 shadow-md"
                  : "border-gray-200 bg-white hover:border-amber-300"
              }`}
            >
              {/* Icono de frasco */}
              <svg className={`w-8 h-8 mb-1 ${selected === ml ? "text-amber-600" : "text-gray-400"}`} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5">
                <rect x="8" y="2" width="8" height="4" rx="1" />
                <rect x="7" y="6" width="10" height="15" rx="2" />
                <line x1="12" y1="10" x2="12" y2="17" />
                <line x1="9" y1="13" x2="15" y2="13" />
              </svg>
              <span className={`text-lg font-bold ${selected === ml ? "text-amber-700" : "text-gray-700"}`}>{ml} ml</span>
              <span className={`text-[10px] text-center mt-0.5 ${selected === ml ? "text-amber-600" : "text-gray-500"}`}>
                {label.split(" - ")[1] || label}
              </span>
              {ml === 100 && (
                <span className="absolute -top-2 -right-2 bg-gold text-white text-[10px] px-2 py-0.5 rounded-full font-bold shadow">
                  POPULAR
                </span>
              )}
            </button>
          ))}
        </div>
      </div>
    </div>
  )
}

function PiramideOlfativa({ piramide }) {
  if (!piramide) return null

  const capas = [
    {
      key: "salida", label: "NOTAS DE SALIDA", color: "#fbbf24",
      bg: "from-amber-300 via-amber-200 to-amber-100",
      desc: "Primeras impresiones — 15 a 30 minutos",
      icon: "M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707"
    },
    {
      key: "corazon", label: "NOTAS DE CORAZON", color: "#f472b6",
      bg: "from-pink-400 via-rose-300 to-pink-200",
      desc: "El alma de la fragancia — 2 a 4 horas",
      icon: "M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"
    },
    {
      key: "fondo", label: "NOTAS DE FONDO", color: "#fb923c",
      bg: "from-orange-400 via-orange-300 to-amber-200",
      desc: "La base que perdura — 6 a 12+ horas",
      icon: "M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"
    },
  ]

  return (
    <div className="space-y-4">
      <div className="relative mx-auto w-full max-w-sm">
        <svg viewBox="0 0 280 220" className="w-full drop-shadow-lg">
          <defs>
            <linearGradient id="gradSalida" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="#fcd34d" />
              <stop offset="100%" stopColor="#fde68a" />
            </linearGradient>
            <linearGradient id="gradCorazon" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="#f472b6" />
              <stop offset="100%" stopColor="#fbcfe8" />
            </linearGradient>
            <linearGradient id="gradFondo" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="#fb923c" />
              <stop offset="100%" stopColor="#fed7aa" />
            </linearGradient>
            <filter id="shadow3d">
              <feDropShadow dx="2" dy="3" stdDeviation="4" floodColor="#000" floodOpacity="0.15" />
            </filter>
          </defs>

          {/* Piramide 3D con degradados */}
          <polygon points="140,8 25,210 255,210" fill="url(#gradSalida)" stroke="#d97706" strokeWidth="2" filter="url(#shadow3d)" />
          <polygon points="65,120 140,8 215,120" fill="url(#gradCorazon)" stroke="#db2777" strokeWidth="2" />
          <polygon points="90,165 140,120 190,165" fill="url(#gradFondo)" stroke="#ea580c" strokeWidth="2" />

          {/* Divisiones horizontales */}
          <line x1="65" y1="120" x2="215" y2="120" stroke="#fff" strokeWidth="2.5" strokeDasharray="6,4" opacity="0.6" />
          <line x1="90" y1="165" x2="190" y2="165" stroke="#fff" strokeWidth="2.5" strokeDasharray="6,4" opacity="0.6" />

          {/* Etiqueta SALIDA */}
          <rect x="95" y="14" width="90" height="20" rx="10" fill="white" opacity="0.9" filter="url(#shadow3d)" />
          <text x="140" y="28" textAnchor="middle" fontSize="9" fontWeight="bold" fill="#92400e">SALIDA</text>
          <text x="140" y="50" textAnchor="middle" fontSize="7" fill="#78350f" opacity="0.8">{piramide.salida?.slice(0, 3).join(" · ")}</text>

          {/* Etiqueta CORAZON */}
          <rect x="88" y="80" width="104" height="20" rx="10" fill="white" opacity="0.9" filter="url(#shadow3d)" />
          <text x="140" y="94" textAnchor="middle" fontSize="9" fontWeight="bold" fill="#9d174d">CORAZON</text>
          <text x="140" y="112" textAnchor="middle" fontSize="7" fill="#831843" opacity="0.8">{piramide.corazon?.slice(0, 3).join(" · ")}</text>

          {/* Etiqueta FONDO */}
          <rect x="88" y="142" width="104" height="20" rx="10" fill="white" opacity="0.9" filter="url(#shadow3d)" />
          <text x="140" y="156" textAnchor="middle" fontSize="9" fontWeight="bold" fill="#9a3412">FONDO</text>
          <text x="140" y="172" textAnchor="middle" fontSize="7" fill="#7c2d12" opacity="0.8">{piramide.fondo?.slice(0, 3).join(" · ")}</text>

          {/* Icono de aroma */}
          <g transform="translate(260, 10)" opacity="0.3">
            <circle cx="0" cy="0" r="8" fill="#d4af37" />
            <circle cx="0" cy="0" r="4" fill="#fff" />
          </g>
        </svg>

        {/* indicador de proporcion */}
        <div className="absolute -right-2 top-1/2 -translate-y-1/2 flex flex-col gap-2 text-[8px] text-gray-400">
          <span>↑ Intensidad</span>
          <span>↓ Duracion</span>
        </div>
      </div>

      {/* Descripcion de la fragancia con diseño tipo carta perfumada */}
      {piramide.descripcion && (
        <div className="relative bg-gradient-to-br from-amber-50 to-orange-50 border border-amber-200 rounded-xl p-4 overflow-hidden">
          <div className="absolute -top-4 -right-4 w-16 h-16 bg-amber-200 rounded-full opacity-30" />
          <div className="absolute -bottom-4 -left-4 w-12 h-12 bg-orange-200 rounded-full opacity-30" />
          <div className="relative">
            <div className="flex items-center gap-2 mb-2">
              <svg className="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
              <h5 className="font-bold text-amber-800 text-sm uppercase tracking-wider">La Fragancia</h5>
            </div>
            <p className="text-sm text-amber-900 leading-relaxed italic">{piramide.descripcion}</p>
          </div>
        </div>
      )}

      {/* Tarjetas detalladas de cada capa */}
      <div className="grid grid-cols-3 gap-2">
        {capas.map(({ key, label, color: capColor, desc, icon }) => {
          const notas = piramide[key]
          if (!notas || notas.length === 0) return null
          const colorMap = {
            salida: { bg: "bg-amber-50", border: "border-amber-200", text: "text-amber-800", badge: "bg-amber-100", dot: "bg-amber-400" },
            corazon: { bg: "bg-pink-50", border: "border-pink-200", text: "text-pink-800", badge: "bg-pink-100", dot: "bg-pink-400" },
            fondo: { bg: "bg-orange-50", border: "border-orange-200", text: "text-orange-800", badge: "bg-orange-100", dot: "bg-orange-400" },
          }
          const c = colorMap[key]
          return (
            <div key={key} className={`${c.bg} border ${c.border} rounded-xl p-3 text-center`}>
              <div className={`w-3 h-3 rounded-full ${c.dot} mx-auto mb-1.5`} />
              <span className={`inline-block ${c.badge} ${c.text} text-[9px] font-bold px-2 py-0.5 rounded-full uppercase tracking-wider mb-1.5`}>{label}</span>
              <p className="text-xs text-gray-700 leading-tight font-medium">{notas.join(", ")}</p>
              <p className="text-[9px] text-gray-400 mt-1.5 italic border-t border-gray-200 pt-1">{desc}</p>
            </div>
          )
        })}
      </div>

      {/* Personalidad y ocasion con iconos */}
      {piramide.personalidad && (
        <div className="grid grid-cols-2 gap-3">
          <div className="bg-gradient-to-br from-purple-50 to-purple-100 border border-purple-200 rounded-xl p-3">
            <div className="flex items-center gap-2 mb-1">
              <svg className="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
              </svg>
              <p className="text-[10px] font-bold text-purple-700 uppercase tracking-wider">Personalidad</p>
            </div>
            <p className="text-sm text-gray-700 font-medium">{piramide.personalidad}</p>
          </div>
          {piramide.ocasion && (
            <div className="bg-gradient-to-br from-blue-50 to-blue-100 border border-blue-200 rounded-xl p-3">
              <div className="flex items-center gap-2 mb-1">
                <svg className="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                <p className="text-[10px] font-bold text-blue-700 uppercase tracking-wider">Ocasion</p>
              </div>
              <p className="text-sm text-gray-700 font-medium">{piramide.ocasion}</p>
            </div>
          )}
        </div>
      )}

      {/* Barra de duracion total */}
      <div className="bg-gray-50 rounded-lg p-3 border border-gray-200">
        <p className="text-[10px] font-semibold text-gray-500 uppercase tracking-wider mb-2">Duracion en la piel</p>
        <div className="flex h-3 rounded-full overflow-hidden">
          <div className="bg-amber-300 h-full" style={{ width: "20%" }} title="Salida" />
          <div className="bg-rose-300 h-full" style={{ width: "40%" }} title="Corazon" />
          <div className="bg-orange-300 h-full" style={{ width: "40%" }} title="Fondo" />
        </div>
        <div className="flex justify-between text-[9px] text-gray-400 mt-1">
          <span>0 min</span>
          <span>30 min</span>
          <span>2 h</span>
          <span>4 h</span>
          <span>8 h</span>
          <span>12+ h</span>
        </div>
      </div>
    </div>
  )
}

// Ficha tecnica
function FichaTecnica({ ficha }) {
  return (
    <div className="bg-cream rounded-xl p-4 border border-gray-200">
      <h4 className="font-semibold text-gray-800 mb-3">FICHA TECNICA</h4>
      <ul className="space-y-1 text-sm text-gray-700">
        {Object.entries(ficha).map(([key, value]) => (
          <li key={key} className="flex">
            <span className="text-gray-500 mr-1">-</span>
            <span className="capitalize">{key.replace(/([A-Z])/g, " $1").trim()}:</span>
            <span className="ml-1">{value}</span>
          </li>
        ))}
      </ul>
    </div>
  )
}

// Toast de producto anadido
function AddedToCartToast({ product, talla, onClose }) {
  return (
    <div className="fixed top-4 right-4 bg-white rounded-xl shadow-xl border border-gray-200 p-4 z-50 max-w-sm animate-slide-in">
      <div className="flex items-start gap-3">
        <div className="w-6 h-6 bg-emerald-500 rounded-full flex items-center justify-center flex-shrink-0">
          <svg className="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
          </svg>
        </div>
        <div className="flex-1">
          <p className="text-emerald-600 font-semibold text-sm">Producto anadido al carrito</p>
          <p className="text-gray-800 text-sm mt-1">
            {product.nombreCorto}
            <br />
            Talla {talla} - {formatPrice(product.precio)}
          </p>
          <Link 
            to="/carrito" 
            className="text-teal-600 text-sm font-semibold hover:underline block mt-2"
          >
            Ver carrito
          </Link>
        </div>
        <button onClick={onClose} className="text-gray-400 hover:text-gray-600">
          <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </div>
    </div>
  )
}

export default function ProductDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { addItem } = useCart()
  const [product, setProduct] = useState(null)
  const [loading, setLoading] = useState(true)
  const [selectedTalla, setSelectedTalla] = useState(16)
  const [selectedLargo, setSelectedLargo] = useState(45)
  const [quantity, setQuantity] = useState(1)
  const [showToast, setShowToast] = useState(false)
  const [notifyEmail, setNotifyEmail] = useState("")
  const [showNotifyForm, setShowNotifyForm] = useState(false)
  const [notifySent, setNotifySent] = useState(false)
  
  useEffect(() => {
    productsApi.get(id).then((p) => {
      setProduct(p)
      setLoading(false)
    })
  }, [id])

  const effectiveStock = product?.stock ?? 0

  const handleNotify = () => {
    if (!notifyEmail.trim()) return
    setNotifySent(true)
    setShowNotifyForm(false)
  }
  
  if (loading) {
    return (
      <div className="min-h-screen bg-background">
        <Header />
        <div className="max-w-4xl mx-auto py-20 text-center">
          <div className="animate-pulse">Cargando...</div>
        </div>
      </div>
    )
  }
  
  if (!product) {
    return (
      <div className="min-h-screen bg-background">
        <Header />
        <div className="max-w-4xl mx-auto py-20 text-center">
          <h1 className="text-2xl font-serif text-gray-800">Producto no encontrado</h1>
          <button 
            onClick={() => navigate("/")}
            className="mt-4 text-gold hover:underline"
          >
            Volver al catalogo
          </button>
        </div>
      </div>
    )
  }
  
  const handleAddToCart = () => {
    const selectedValue = product.tipoSelector === "largo" 
      ? `${selectedLargo} cm` 
      : product.tipoSelector === "talla" 
        ? `${selectedTalla} mm` 
        : null
    
    addItem(product, selectedValue, quantity)
    setShowToast(true)
    setTimeout(() => setShowToast(false), 5000)
  }
  
  // Breadcrumb
  const breadcrumbs = [
    { label: product.categoria, path: `/?categoria=${product.categoria}` },
    { label: product.subcategoria, path: "#" },
    { label: product.nombreCorto, path: "#" },
  ]
  
  return (
    <div className="min-h-screen bg-background">
      <Header />
      
      {showToast && (
        <AddedToCartToast 
          product={product} 
          talla={product.tipoSelector === "largo" ? `${selectedLargo} cm` : `${selectedTalla} mm`}
          onClose={() => setShowToast(false)} 
        />
      )}
      
      {/* Breadcrumb */}
      <div className="max-w-7xl mx-auto px-4 py-3 flex items-center gap-2 text-sm">
        <button onClick={() => navigate(-1)} className="flex items-center gap-1 text-gray-600 hover:text-gray-800">
          <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 19l-7-7 7-7" />
          </svg>
          Volver
        </button>
        <span className="text-gray-400">|</span>
        {breadcrumbs.map((crumb, i) => (
          <span key={i} className="flex items-center gap-2">
            <Link to={crumb.path} className="text-gray-600 hover:text-gold">
              {crumb.label}
            </Link>
            {i < breadcrumbs.length - 1 && <span className="text-gray-400">&gt;</span>}
          </span>
        ))}
      </div>
      
      {/* Main content */}
      <main className="max-w-7xl mx-auto px-4 pb-20 animate-fade-in-up">
        <div className="grid md:grid-cols-2 gap-8">
          {/* Imagen */}
          <div className="space-y-4">
            <div className="stagger-enter relative bg-cream rounded-2xl p-8 flex items-center justify-center overflow-hidden" style={{ animationDelay: "0s" }}>
              <div className="absolute inset-0 animate-shimmer pointer-events-none" />
              <img 
                src={product.imagen} 
                alt={product.nombre}
                className="relative max-h-80 object-contain transition-all duration-500 hover:scale-105"
              />
            </div>
            {effectiveStock === 0 ? (
              <div className="stagger-enter space-y-3" style={{ animationDelay: "0.1s" }}>
                {!showNotifyForm && !notifySent && (
                  <button
                    onClick={() => setShowNotifyForm(true)}
                    className="w-full py-3 rounded-full font-semibold text-white bg-blue-600 hover:bg-blue-700 transition-colors"
                  >
                    Notificarme cuando haya stock
                  </button>
                )}
                {showNotifyForm && !notifySent && (
                  <div className="space-y-2">
                    <input
                      type="email"
                      value={notifyEmail}
                      onChange={(e) => setNotifyEmail(e.target.value)}
                      placeholder="Tu correo electrónico"
                      className="w-full border border-gray-300 rounded-full px-4 py-2 text-sm focus:outline-none focus:border-blue-600"
                    />
                    <button
                      onClick={handleNotify}
                      disabled={!notifyEmail.trim()}
                      className="w-full py-2 rounded-full font-semibold text-white bg-blue-600 hover:bg-blue-700 transition-colors disabled:opacity-50"
                    >
                      Avisarme
                    </button>
                  </div>
                )}
                {notifySent && (
                  <p className="text-emerald-600 text-sm text-center font-medium">
                    Te avisaremos cuando este producto vuelva a estar disponible.
                  </p>
                )}
              </div>
            ) : (
              <div className="stagger-enter space-y-3" style={{ animationDelay: "0.1s" }}>
                <div className="flex items-center justify-between">
                  <span className="text-xs font-medium text-gray-500 uppercase tracking-wide">Cantidad</span>
                  <div className="flex items-center border border-gray-200 rounded-lg">
                    <button
                      onClick={() => setQuantity(Math.max(1, quantity - 1))}
                      className="w-9 h-9 flex items-center justify-center text-gray-500 hover:text-gray-900 hover:bg-gray-50 rounded-l-lg transition-colors"
                    >
                      <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M20 12H4" />
                      </svg>
                    </button>
                    <span className="w-10 text-center text-sm font-semibold text-gray-900">{quantity}</span>
                    <button
                      onClick={() => setQuantity(quantity + 1)}
                      className="w-9 h-9 flex items-center justify-center text-gray-500 hover:text-gray-900 hover:bg-gray-50 rounded-r-lg transition-colors"
                    >
                      <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
                      </svg>
                    </button>
                  </div>
                </div>
                <button
                  onClick={handleAddToCart}
                  className="w-full py-3.5 rounded-xl font-semibold text-white bg-gold hover:bg-gold-dark transition-colors flex items-center justify-center gap-2.5 shadow-sm"
                >
                  <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z" />
                  </svg>
                  Añadir al carrito
                </button>
              </div>
            )}
          </div>
          
          {/* Info */}
          <div className="space-y-4">
            <div className="stagger-enter" style={{ animationDelay: "0.1s" }}>
              <h1 className="font-serif text-2xl text-gray-900 uppercase tracking-wide">
                {product.nombre}
              </h1>
            </div>
            
            <div className="stagger-enter" style={{ animationDelay: "0.15s" }}>
              <StarRating rating={product.rating} reviews={product.resenas} />
            </div>
            
            <div className="stagger-enter" style={{ animationDelay: "0.2s" }}>
              <div className="flex flex-wrap items-center gap-x-4 gap-y-1.5">
                {product.peso && (
                  <span className="text-sm text-gray-500">
                    Peso <span className="font-semibold text-gray-700">{product.peso} g</span>
                  </span>
                )}
                {product.volumen && (
                  <span className="text-sm text-gray-500">
                    Volumen <span className="font-semibold text-gray-700">{product.volumen} ml</span>
                  </span>
                )}
                <span className="text-sm text-gray-500">
                  Precio <span className="font-bold text-lg text-gray-900">{formatPrice(product.precio)}</span>
                </span>
              </div>
            </div>
            
            <div className="stagger-enter" style={{ animationDelay: "0.25s" }}>
              <div className="flex items-center gap-3 flex-wrap">
                <StockBadge stock={effectiveStock} />
                {effectiveStock > 0 && (
                  <span className="inline-flex items-center gap-1.5 text-xs text-gray-400">
                    <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" strokeWidth={1.5}>
                      <path d="M14.5 3.5L21 3L20.5 9.5" />
                      <path d="M20.5 9.5L3 20L4.5 14.5" />
                      <path d="M14.5 3.5L9 12L4.5 14.5" />
                      <path d="M9 12L20.5 9.5" />
                    </svg>
                    {effectiveStock > 5 ? "Envío hoy" : "Entrega mañana"}
                  </span>
                )}
              </div>
            </div>
            
            {/* Selector segun tipo */}
            {product.tipoSelector === "talla" && (
              <div className="stagger-enter" style={{ animationDelay: "0.3s" }}>
                <TallaSelector 
                  selected={selectedTalla} 
                  onChange={setSelectedTalla} 
                />
              </div>
            )}
            
            {product.tipoSelector === "largo" && (
              <div className="stagger-enter" style={{ animationDelay: "0.3s" }}>
                <LargoSelector 
                  selected={selectedLargo} 
                  onChange={setSelectedLargo}
                  peso={product.peso}
                  precio={product.precio}
                />
              </div>
            )}

            {/* Descripcion */}
            <div className="stagger-enter bg-cream rounded-xl p-4 border border-gray-200" style={{ animationDelay: "0.35s" }}>
              <h4 className="font-semibold text-gray-800 mb-2">DESCRIPCION</h4>
              <p className="text-sm text-gray-700 leading-relaxed">{product.descripcion}</p>
            </div>
            
            {/* Piramide olfativa para perfumes */}
            {product.piramideOlfativa && (
              <div className="stagger-enter bg-cream rounded-xl p-4 border border-gray-200" style={{ animationDelay: "0.4s" }}>
                <PiramideOlfativa piramide={product.piramideOlfativa} />
              </div>
            )}
            
            {/* Ficha tecnica */}
            {product.fichaTecnica && (
              <div className="stagger-enter" style={{ animationDelay: "0.45s" }}>
                <FichaTecnica ficha={product.fichaTecnica} />
              </div>
            )}
            
            {/* Garantia de autenticidad */}
            {product.garantiaAutenticidad && (
              <div className="stagger-enter flex items-center gap-2 text-emerald-600" style={{ animationDelay: "0.5s" }}>
                <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                </svg>
                <span className="font-medium">Garantia de Autenticidad LuxorCollection</span>
              </div>
            )}
            
            {/* Recomendado para (perfumes) */}
            {product.recomendadoPara && (
              <div className="stagger-enter" style={{ animationDelay: "0.55s" }}>
                <p className="text-sm text-gray-700">
                  <span className="font-semibold">Recomendado para:</span> {product.recomendadoPara}
                </p>
              </div>
            )}
          </div>
        </div>
      </main>
      
      <ChatButton text="Dudas sobre autenticidad?" />
    </div>
  )
}
