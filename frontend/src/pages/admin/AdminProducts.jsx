/**
 * Administra el cat?logo: consulta, alta, edici?n, archivo y restauraci?n de productos.
 */

import { useEffect, useState, useRef } from "react"
import { formatPrice } from "../../data/products.js"
import { productsApi } from "../../services/api.js"

const CATEGORIAS = ["Anillos", "Cadenas", "Relojes", "Perfumes", "Pulseras", "Dijes"]
const MATERIALES = ["Oro 18k", "Oro 14k", "Plata 925", "Platino", "Acero"]

export default function AdminProducts() {
  const [productos, setProductos] = useState([])
  const [loading, setLoading] = useState(true)
  const [showForm, setShowForm] = useState(false)
  const [editingId, setEditingId] = useState(null)
  const [uploading, setUploading] = useState(false)
  const [imagenPreview, setImagenPreview] = useState(null)
  const [successMessage, setSuccessMessage] = useState(null)
  const [searchTerm, setSearchTerm] = useState("")
  const fileInputRef = useRef(null)
  const [formData, setFormData] = useState({
    nombre: "", sku: "", categoria: "Anillos", material: "Oro 18k",
    precio: "", stock: "", peso_neto: "", descripcion: "",
  })

  useEffect(() => {
    const fetchProductos = async () => {
      try {
        setLoading(true)
        const data = await productsApi.list({ perPage: 1000, incluirArchivados: true })
        if (data.items) setProductos(data.items)
      } catch (err) {
        console.error("Error cargando productos:", err)
      } finally {
        setLoading(false)
      }
    }
    fetchProductos()
  }, [])

  const kpis = (() => {
    const activos = productos.filter((p) => Number(p.activo) !== 0)
    const total = activos.length
    const inventario = activos.reduce((s, p) => s + (p.stock || 0), 0)
    const valor = activos.reduce((s, p) => s + (p.precio || 0) * (p.stock || 0), 0)
    const stockBajo = activos.filter((p) => p.stock > 0 && p.stock <= 5).length
    const sinStock = activos.filter((p) => !p.stock || p.stock === 0).length
    return { total, inventario, valor, stockBajo, sinStock }
  })()

  const filtrados = productos.filter((p) =>
    (p.nombre || "").toLowerCase().includes(searchTerm.toLowerCase()) ||
    (p.sku || "").toLowerCase().includes(searchTerm.toLowerCase()) ||
    (p.categoria || "").toLowerCase().includes(searchTerm.toLowerCase())
  )

  const handleImageChange = (e) => {
    const file = e.target.files[0]
    if (file) {
      const reader = new FileReader()
      reader.onload = (ev) => setImagenPreview(ev.target.result)
      reader.readAsDataURL(file)
    }
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setUploading(true)
    try {
      const productoData = {
        ...formData,
        precio: parseFloat(formData.precio) || 0,
        stock: parseInt(formData.stock) || 0,
        peso_neto: parseFloat(formData.peso_neto) || 0,
      }

      let productId = editingId
      let mensaje = ""

      if (editingId) {
        const res = await productsApi.update(editingId, productoData)
        mensaje = res.mensaje || "Producto actualizado correctamente"
      } else {
        const result = await productsApi.create(productoData)
        productId = result.id
        mensaje = "Producto creado correctamente"
      }

      const file = fileInputRef.current?.files?.[0]
      if (file && productId) {
        const imgRes = await productsApi.uploadImage(productId, file)
        mensaje = imgRes.mensaje || mensaje
      }

      const data = await productsApi.list({ perPage: 1000, incluirArchivados: true })
      if (data.items) setProductos(data.items)

      setShowForm(false)
      setEditingId(null)
      setImagenPreview(null)
      if (fileInputRef.current) fileInputRef.current.value = ""
      setFormData({ nombre: "", sku: "", categoria: "Anillos", material: "Oro 18k", precio: "", stock: "", peso_neto: "", descripcion: "" })

      setSuccessMessage(mensaje)
      setTimeout(() => setSuccessMessage(null), 4000)
    } catch (err) {
      console.error("Error guardando producto:", err)
      alert("Error al guardar el producto: " + (err.message || "Verifica los datos"))
    } finally {
      setUploading(false)
    }
  }

  const handleEdit = (producto) => {
    setFormData({
      nombre: producto.nombre || "", sku: producto.sku || "", categoria: producto.categoria || "Anillos",
      material: producto.material || "Oro 18k", precio: producto.precio || "", stock: producto.stock || "",
      peso_neto: producto.peso_neto || "", descripcion: producto.descripcion || "",
    })
    setImagenPreview(producto.imagen || null)
    setEditingId(producto.id)
    setShowForm(true)
  }

  const handleDelete = async (id) => {
    if (confirm("El producto se archivará y dejará de aparecer en el catálogo. Los pedidos históricos se conservarán. ¿Continuar?")) {
      try {
        const result = await productsApi.delete(id)
        const data = await productsApi.list({ perPage: 1000, incluirArchivados: true })
        if (data.items) setProductos(data.items)
        setSuccessMessage(result.mensaje || "Producto archivado correctamente")
        setTimeout(() => setSuccessMessage(null), 4000)
      } catch (err) {
        console.error("Error archivando producto:", err)
        alert("Error al archivar el producto: " + (err.message || "No se pudo archivar"))
      }
    }
  }

  const handleRestore = async (id) => {
    try {
      const result = await productsApi.restore(id)
      const data = await productsApi.list({ perPage: 1000, incluirArchivados: true })
      if (data.items) setProductos(data.items)
      setSuccessMessage(result.mensaje || "Producto restaurado correctamente")
      setTimeout(() => setSuccessMessage(null), 4000)
    } catch (err) {
      console.error("Error restaurando producto:", err)
      alert("Error al restaurar el producto: " + (err.message || "No se pudo restaurar"))
    }
  }

  const resetForm = () => {
    setEditingId(null)
    setImagenPreview(null)
    setFormData({ nombre: "", sku: "", categoria: "Anillos", material: "Oro 18k", precio: "", stock: "", peso_neto: "", descripcion: "" })
    if (fileInputRef.current) fileInputRef.current.value = ""
    setShowForm(true)
  }

  return (
    <div className="space-y-6">
      {successMessage && (
        <div className="fixed top-4 right-4 z-50 bg-emerald-600 text-white px-6 py-3 rounded-2xl shadow-lg text-sm font-medium animate-slide-in">
          {successMessage}
        </div>
      )}

      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-ink">Productos</h1>
          <p className="text-sm text-ink-soft mt-0.5">Gestiona el catálogo de productos de joyería</p>
        </div>
        <button
          onClick={resetForm}
          className="inline-flex items-center gap-2 px-4 py-2.5 bg-gold text-white rounded-xl text-sm font-semibold hover:bg-gold-dark transition-colors shadow-sm"
        >
          <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
          </svg>
          Nuevo Producto
        </button>
      </div>

      {/* KPIs */}
      <div className="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div className="bg-white rounded-2xl border border-gray-200 p-4">
          <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Total</p>
          <p className="text-xl font-bold text-ink mt-1">{kpis.total}</p>
          <p className="text-[11px] text-ink-muted mt-0.5">productos</p>
        </div>
        <div className="bg-white rounded-2xl border border-gray-200 p-4">
          <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Inventario</p>
          <p className="text-xl font-bold text-ink mt-1">{kpis.inventario}</p>
          <p className="text-[11px] text-ink-muted mt-0.5">unidades</p>
        </div>
        <div className="bg-white rounded-2xl border border-emerald-200 p-4">
          <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Valor total</p>
          <p className="text-lg font-bold text-emerald-700 mt-1">{formatPrice(kpis.valor)}</p>
          <p className="text-[11px] text-ink-muted mt-0.5">en inventario</p>
        </div>
        <div className="bg-white rounded-2xl border border-amber-200 p-4">
          <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Stock bajo</p>
          <p className="text-xl font-bold text-amber-700 mt-1">{kpis.stockBajo}</p>
          <p className="text-[11px] text-ink-muted mt-0.5">≤ 5 unidades</p>
        </div>
        <div className="bg-white rounded-2xl border border-red-200 p-4">
          <p className="text-xs font-medium uppercase tracking-wider text-ink-soft">Sin stock</p>
          <p className="text-xl font-bold text-red-700 mt-1">{kpis.sinStock}</p>
          <p className="text-[11px] text-ink-muted mt-0.5">agotados</p>
        </div>
      </div>

      {/* Search */}
      <div className="bg-white rounded-2xl border border-gray-200 p-4">
        <div className="relative">
          <svg className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-ink-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
          <input
            type="text"
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
            placeholder="Buscar por nombre, SKU o categoría..."
            className="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30"
          />
        </div>
      </div>

      {/* Modal */}
      {showForm && (
        <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-2xl max-w-2xl w-full shadow-xl max-h-[90vh] overflow-y-auto">
            <div className="flex items-center justify-between px-6 py-4 border-b border-gray-200">
              <h3 className="text-lg font-bold text-ink">
                {editingId ? "Editar Producto" : "Nuevo Producto"}
              </h3>
              <button
                onClick={() => setShowForm(false)}
                className="p-1.5 rounded-lg hover:bg-gray-100 text-ink-soft transition-colors"
              >
                <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>
            <form onSubmit={handleSubmit} className="p-6 space-y-5">
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Nombre *</label>
                  <input type="text" value={formData.nombre} onChange={(e) => setFormData({ ...formData, nombre: e.target.value })} required
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30" />
                </div>
                <div>
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">SKU *</label>
                  <input type="text" value={formData.sku} onChange={(e) => setFormData({ ...formData, sku: e.target.value })} required
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30" />
                </div>
                <div>
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Categoría</label>
                  <select value={formData.categoria} onChange={(e) => setFormData({ ...formData, categoria: e.target.value })}
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30">
                    {CATEGORIAS.map((c) => <option key={c}>{c}</option>)}
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Material</label>
                  <select value={formData.material} onChange={(e) => setFormData({ ...formData, material: e.target.value })}
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30">
                    {MATERIALES.map((m) => <option key={m}>{m}</option>)}
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Precio ($)</label>
                  <input type="number" step="0.01" value={formData.precio} onChange={(e) => setFormData({ ...formData, precio: e.target.value })}
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30" />
                </div>
                <div>
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Stock (unidades)</label>
                  <input type="number" value={formData.stock} onChange={(e) => setFormData({ ...formData, stock: e.target.value })}
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30" />
                </div>
                <div className="col-span-2">
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Peso Neto (g)</label>
                  <input type="number" step="0.01" value={formData.peso_neto} onChange={(e) => setFormData({ ...formData, peso_neto: e.target.value })}
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30" />
                </div>
                <div className="col-span-2">
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Descripción</label>
                  <textarea value={formData.descripcion} onChange={(e) => setFormData({ ...formData, descripcion: e.target.value })}
                    className="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:border-gold focus:ring-1 focus:ring-gold/30 h-24 resize-none" />
                </div>
                <div className="col-span-2">
                  <label className="block text-xs font-medium text-ink-soft mb-1.5">Imagen del producto</label>
                  <div className="border-2 border-dashed border-gray-300 rounded-xl p-4 text-center hover:border-gold/50 transition-colors cursor-pointer" onClick={() => fileInputRef.current?.click()}>
                    <input ref={fileInputRef} type="file" accept="*/*" onChange={handleImageChange} className="hidden" />
                    {imagenPreview ? (
                      <div className="flex items-center gap-4 justify-center">
                        <img src={imagenPreview} alt="Preview" className="h-16 w-16 object-cover rounded-lg border" />
                        <span className="text-sm text-ink-soft">Haz clic para cambiar imagen</span>
                      </div>
                    ) : (
                      <div className="text-ink-soft">
                        <svg className="w-8 h-8 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                        <p className="text-sm">Arrastra o haz clic para subir una imagen</p>
                      </div>
                    )}
                  </div>
                </div>
              </div>
              <div className="flex gap-3 justify-end pt-2 border-t border-gray-100">
                <button type="button" onClick={() => setShowForm(false)}
                  className="px-5 py-2.5 border border-gray-300 rounded-xl text-sm font-medium text-ink-soft hover:bg-cream transition-colors">
                  Cancelar
                </button>
                <button type="submit" disabled={uploading}
                  className="px-5 py-2.5 bg-gold text-white rounded-xl text-sm font-semibold hover:bg-gold-dark transition-colors disabled:opacity-50">
                  {uploading ? "Guardando..." : editingId ? "Actualizar Producto" : "Crear Producto"}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Table */}
      <div className="bg-white rounded-2xl border border-gray-200 overflow-hidden">
        {loading ? (
          <div className="flex flex-col items-center justify-center py-16">
            <div className="animate-spin rounded-full h-10 w-10 border-2 border-gold/30 border-t-gold mb-3" />
            <p className="text-sm text-ink-muted">Cargando productos...</p>
          </div>
        ) : filtrados.length === 0 ? (
          <div className="flex flex-col items-center justify-center py-16 text-ink-muted">
            <svg className="w-12 h-12 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
            </svg>
            <p className="text-sm">No hay productos {searchTerm ? "que coincidan con la búsqueda" : "aún"}</p>
          </div>
        ) : (
          <>
            <div className="flex items-center justify-between px-5 py-3 border-b border-gray-200 bg-cream">
              <p className="text-xs font-semibold uppercase tracking-wider text-ink-soft">
                {filtrados.length} {filtrados.length === 1 ? "producto" : "productos"}
              </p>
              <p className="text-xs text-ink-muted">SKU · Categoría · Stock</p>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="bg-ink/5">
                    <th className="px-5 py-3.5 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Producto</th>
                    <th className="px-5 py-3.5 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">SKU</th>
                    <th className="px-5 py-3.5 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Categoría</th>
                    <th className="px-5 py-3.5 text-left font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Estado</th>
                    <th className="px-5 py-3.5 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Precio</th>
                    <th className="px-5 py-3.5 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Stock</th>
                    <th className="px-5 py-3.5 text-right font-semibold text-ink-soft text-[11px] uppercase tracking-wider">Acciones</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {filtrados.map((producto) => (
                    <tr key={producto.id} className="hover:bg-cream/50 transition-colors">
                      <td className="px-5 py-4">
                        <div className="flex items-center gap-3">
                          <img
                            src={producto.imagen}
                            alt={producto.nombre}
                            className="h-11 w-11 rounded-xl object-cover border border-gray-200 bg-gray-50 flex-shrink-0"
                            onError={(e) => { e.target.src = "/placeholder.svg" }}
                          />
                          <div>
                            <p className="font-medium text-ink">{producto.nombre || producto.nombreCorto}</p>
                            <p className="text-xs text-ink-muted mt-0.5">{producto.material}</p>
                          </div>
                        </div>
                      </td>
                      <td className="px-5 py-4">
                        <span className="font-mono text-xs text-ink-soft bg-ink/5 px-2 py-1 rounded-md">{producto.sku}</span>
                      </td>
                      <td className="px-5 py-4">
                        <span className="inline-block px-2.5 py-1 rounded-lg text-xs font-medium bg-gold/10 text-gold-dark">
                          {producto.categoria}
                        </span>
                      </td>
                      <td className="px-5 py-4">
                        <span className={`inline-block px-2.5 py-1 rounded-lg text-xs font-medium ${
                          Number(producto.activo) === 0 ? "bg-gray-100 text-gray-600" : "bg-emerald-100 text-emerald-700"
                        }`}>
                          {Number(producto.activo) === 0 ? "Archivado" : "Activo"}
                        </span>
                      </td>
                      <td className="px-5 py-4 text-right font-semibold text-ink">{formatPrice(producto.precio)}</td>
                      <td className="px-5 py-4 text-right">
                        <span className={`inline-block px-2.5 py-1 rounded-lg text-xs font-medium ${
                          producto.stock > 5 ? "bg-emerald-100 text-emerald-700" :
                          producto.stock > 0 ? "bg-amber-100 text-amber-700" :
                          "bg-red-100 text-red-700"
                        }`}>
                          {producto.stock || 0} {producto.stock === 1 ? "uni." : "unis."}
                        </span>
                      </td>
                      <td className="px-5 py-4 text-right">
                        <div className="inline-flex items-center gap-1">
                          <button
                            onClick={() => handleEdit(producto)}
                            className="p-1.5 rounded-lg text-ink-soft hover:text-gold hover:bg-gold/10 transition-colors"
                            title="Editar"
                          >
                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                          </button>
                          <button
                            onClick={() => handleDelete(producto.id)}
                            disabled={Number(producto.activo) === 0}
                            className="p-1.5 rounded-lg text-ink-soft hover:text-red-600 hover:bg-red-50 transition-colors disabled:opacity-40 disabled:hover:bg-transparent"
                            title={Number(producto.activo) === 0 ? "Producto archivado" : "Archivar"}
                          >
                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                          </button>
                          {Number(producto.activo) === 0 && (
                            <button
                              onClick={() => handleRestore(producto.id)}
                              className="px-2 py-1 rounded-lg text-xs text-emerald-700 hover:bg-emerald-50 transition-colors"
                              title="Restaurar al catálogo"
                            >
                              Restaurar
                            </button>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </>
        )}
      </div>
    </div>
  )
}
