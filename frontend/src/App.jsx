/**
 * Configura las rutas de la aplicaci?n y las vistas disponibles seg?n la sesi?n y el rol.
 */

import { Routes, Route, Navigate } from "react-router-dom"
import CatalogPage from "./pages/CatalogPage.jsx"
import LoginPage from "./pages/LoginPage.jsx"
import ProductDetailPage from "./pages/ProductDetailPage.jsx"
import CartPage from "./pages/CartPage.jsx"
import CheckoutPage from "./pages/CheckoutPage.jsx"
import OrderConfirmationPage from "./pages/OrderConfirmationPage.jsx"
import AccountPage from "./pages/AccountPage.jsx"
import TrackingPage from "./pages/TrackingPage.jsx"
import ProtectedRoute from "./components/auth/ProtectedRoute.jsx"
import AdminLayout from "./components/admin/AdminLayout.jsx"
import AdminDashboard from "./pages/admin/AdminDashboard.jsx"
import AdminProducts from "./pages/admin/AdminProducts.jsx"
import AdminOrders from "./pages/admin/AdminOrders.jsx"
import AdminClients from "./pages/admin/AdminClients.jsx"
import AdminReports from "./pages/admin/AdminReports.jsx"
import AdminConciliation from "./pages/admin/AdminConciliation.jsx"
import AdminPrices from "./pages/admin/AdminPrices.jsx"
import AdminKYC from "./pages/admin/AdminKYC.jsx"
import AdminCouriers from "./pages/admin/AdminCouriers.jsx"
import CourierDashboard from "./pages/CourierDashboard.jsx"
import { ROLES } from "./contexts/AuthContext.jsx"

export default function App() {
  return (
    <Routes>
      {/* Publico */}
      <Route path="/" element={<CatalogPage />} />
      <Route path="/catalogo" element={<CatalogPage />} />
      <Route path="/login" element={<LoginPage />} />
      <Route path="/producto/:id" element={<ProductDetailPage />} />
      <Route path="/carrito" element={<CartPage />} />
      <Route path="/checkout" element={<CheckoutPage />} />
      <Route path="/pedido-confirmado/:orderId" element={<OrderConfirmationPage />} />
      <Route path="/rastrear" element={<TrackingPage />} />
      <Route path="/rastrear/:guia" element={<TrackingPage />} />
      <Route
        path="/repartidor"
        element={
          <ProtectedRoute roles={[ROLES.REPARTIDOR]}>
            <CourierDashboard />
          </ProtectedRoute>
        }
      />

      {/* Cliente */}
      <Route
        path="/cuenta"
        element={
          <ProtectedRoute roles={[ROLES.CLIENTE]}>
            <AccountPage />
          </ProtectedRoute>
        }
      />

      {/* Administrador (solo admin) */}
      <Route
        path="/admin"
        element={
          <ProtectedRoute roles={[ROLES.ADMIN]}>
            <AdminLayout />
          </ProtectedRoute>
        }
      >
        <Route index element={<AdminDashboard />} />
        <Route path="productos" element={<AdminProducts />} />
        <Route path="ordenes" element={<AdminOrders />} />
        <Route path="clientes" element={<AdminClients />} />
        <Route path="reportes" element={<AdminReports />} />
        <Route path="conciliacion" element={<AdminConciliation />} />
        <Route path="precios" element={<AdminPrices />} />
        <Route path="kyc" element={<AdminKYC />} />
        <Route path="repartidores" element={<AdminCouriers />} />
      </Route>

      {/* Fallback */}
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}
