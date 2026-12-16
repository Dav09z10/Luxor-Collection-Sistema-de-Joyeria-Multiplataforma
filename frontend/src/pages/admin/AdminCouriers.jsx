/**
 * Permite al administrador registrar repartidores y configurar sus zonas de cobertura.
 */

import { useEffect, useState } from "react"
import { adminCouriersApi } from "../../services/api.js"

export default function AdminCouriers() {
  const [form, setForm] = useState({ nombre: "", email: "", password: "", departamentos: [] })
  const [departments, setDepartments] = useState([])
  const [saving, setSaving] = useState(false)
  const [loadingDepartments, setLoadingDepartments] = useState(true)
  const [message, setMessage] = useState("")
  const [error, setError] = useState("")

  useEffect(() => {
    adminCouriersApi.departments()
      .then(setDepartments)
      .catch((loadError) => setError(loadError.message || "No se pudieron cargar los departamentos."))
      .finally(() => setLoadingDepartments(false))
  }, [])

  const submit = async (event) => {
    event.preventDefault()
    if (form.departamentos.length === 0) {
      setError("Selecciona al menos un departamento de cobertura.")
      return
    }
    setSaving(true)
    setMessage("")
    setError("")
    try {
      await adminCouriersApi.create(form)
      setMessage("Cuenta creada. Los pedidos se asignarán a un repartidor activo habilitado para el departamento de entrega, priorizando quien tenga menos pedidos activos.")
      setForm({ nombre: "", email: "", password: "", departamentos: [] })
    } catch (saveError) {
      setError(saveError.message || "No se pudo crear el repartidor.")
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="max-w-2xl space-y-5">
      <div>
        <h1 className="text-2xl font-semibold text-gray-900">Repartidores</h1>
        <p className="mt-1 text-sm text-gray-600">
          Solo el administrador crea estas cuentas. Selecciona las zonas que cubre cada repartidor; se asignarán pedidos de todos los métodos de pago únicamente dentro de esos departamentos.
        </p>
      </div>
      <form onSubmit={submit} className="space-y-4 rounded-xl border bg-white p-6">
        {error && <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{error}</p>}
        {message && <p role="status" className="rounded-lg bg-green-50 p-3 text-sm text-green-800">{message}</p>}
        <label className="block text-sm text-gray-700">
          Nombre completo
          <input required minLength={3} value={form.nombre} onChange={(e) => setForm({ ...form, nombre: e.target.value })}
            className="mt-1 w-full rounded-lg border px-3 py-2" />
        </label>
        <label className="block text-sm text-gray-700">
          Correo de acceso
          <input required type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })}
            className="mt-1 w-full rounded-lg border px-3 py-2" />
        </label>
        <label className="block text-sm text-gray-700">
          Contraseña temporal
          <input required type="password" minLength={8} value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })}
            className="mt-1 w-full rounded-lg border px-3 py-2" />
          <span className="mt-1 block text-xs text-gray-500">Debe incluir mayúscula, minúscula, número y símbolo.</span>
        </label>
        <fieldset disabled={loadingDepartments || saving} className="space-y-2">
          <legend className="text-sm font-medium text-gray-700">Departamentos de cobertura</legend>
          <p className="text-xs text-gray-500">Puedes seleccionar varios. Los pedidos sin cobertura registrada quedarán pendientes de asignación.</p>
          {loadingDepartments ? (
            <p className="text-sm text-gray-500">Cargando departamentos...</p>
          ) : (
            <div className="grid max-h-56 grid-cols-1 gap-2 overflow-y-auto rounded-lg border p-3 sm:grid-cols-2">
              {departments.map((department) => (
                <label key={department} className="flex items-center gap-2 text-sm text-gray-700">
                  <input
                    type="checkbox"
                    checked={form.departamentos.includes(department)}
                    onChange={(event) => setForm((current) => ({
                      ...current,
                      departamentos: event.target.checked
                        ? [...current.departamentos, department]
                        : current.departamentos.filter((item) => item !== department),
                    }))}
                  />
                  {department}
                </label>
              ))}
            </div>
          )}
        </fieldset>
        <button disabled={saving || loadingDepartments || departments.length === 0} className="rounded-lg bg-gold px-5 py-2 font-semibold text-white disabled:opacity-50">
          {saving ? "Creando..." : "Crear cuenta de repartidor"}
        </button>
      </form>
    </div>
  )
}
