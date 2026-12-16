/**
 * Centraliza el estado de autenticaci?n web, la sesi?n del usuario y las acciones de acceso/salida.
 */

import { createContext, useContext, useEffect, useMemo, useState } from "react"
import { authApi, setToken, setUser, getToken, getUser } from "../services/api"

export const ROLES = Object.freeze({
  CLIENTE: "cliente",
  ADMIN: "admin",
  REPARTIDOR: "repartidor",
})

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUserState] = useState(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    try {
      const storedUser = getUser()
      const token = getToken()
      if (storedUser && token) {
        setUserState(storedUser)
      }
    } catch {
    } finally {
      setLoading(false)
    }
  }, [])

  const login = async (credentials) => {
    try {
      const response = await authApi.login(credentials)
      setUserState(response.user)
      return response
    } catch (error) {
      throw error
    }
  }

  const register = async (data) => {
    try {
      const response = await authApi.register(data)
      setUserState(response.user)
      return response
    } catch (error) {
      throw error
    }
  }

  const logout = async () => {
    try {
      await authApi.logout()
    } catch {
    }
    setToken(null)
    setUser(null)
    setUserState(null)
  }

  const value = useMemo(
    () => ({
      user,
      role: user?.role?.toLowerCase() ?? user?.rol?.toLowerCase() ?? null,
      isAuthenticated: Boolean(user),
      loading,
      login,
      register,
      logout,
    }),
    [user, loading]
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth() {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error("useAuth debe usarse dentro de <AuthProvider>")
  return ctx
}