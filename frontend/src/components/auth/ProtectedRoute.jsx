/**
 * Restringe una ruta a usuarios autenticados y a los roles autorizados.
 */

import { Navigate, useLocation } from "react-router-dom"
import { useAuth } from "../../contexts/AuthContext.jsx"

/**
 * Restringe el acceso a rutas segun los roles permitidos.
 *
 * Uso:
 *   <ProtectedRoute roles={["admin"]}>
 *     <PanelAdmin />
 *   </ProtectedRoute>
 *
 * Si no se pasa la prop `roles`, basta con estar autenticado.
 */
export default function ProtectedRoute({ children, roles }) {
  const { isAuthenticated, role, loading } = useAuth()
  const location = useLocation()

  if (loading) {
    return (
      <div className="flex min-h-screen items-center justify-center text-ink-muted">
        Cargando sesion...
      </div>
    )
  }

  if (!isAuthenticated) {
    return <Navigate to="/login" state={{ from: location }} replace />
  }

  if (roles && roles.length > 0 && !roles.includes(role)) {
    return <Navigate to="/" replace />
  }

  return children
}
