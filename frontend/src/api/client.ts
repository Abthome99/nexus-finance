/**
 * Client API NEXUS Finance — leçons du projet absorbées :
 * - En-tête X-Household-Id porté sur CHAQUE requête (isolation foyer).
 * - Bearer token Sanctum ; 401 → déconnexion propre.
 * - Les endpoints paginés peuvent renvoyer un paginateur IMBRIQUÉ ({data:{data:[…]}})
 *   ou une liste simple : asList() dépile les deux formes (bug « totaux à 0 » d'autrefois).
 */

const BASE = '/api'

export interface ApiError extends Error {
  status: number
}

function headers(): Record<string, string> {
  const token = localStorage.getItem('nexus_token')
  const household = localStorage.getItem('nexus_household')
  const h: Record<string, string> = { Accept: 'application/json', 'Content-Type': 'application/json' }
  if (token) h.Authorization = `Bearer ${token}`
  if (household) h['X-Household-Id'] = household
  return h
}

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const res = await fetch(BASE + path, { ...init, headers: { ...headers(), ...(init?.headers ?? {}) } })

  if (res.status === 401) {
    // Session expirée : nettoyage local honnête, redirection gérée par le store.
    localStorage.removeItem('nexus_token')
    window.dispatchEvent(new CustomEvent('nexus:unauthorized'))
  }

  if (!res.ok) {
    let message = `Erreur ${res.status}`
    try {
      const body = (await res.json()) as { message?: string }
      if (body.message) message = body.message
    } catch { /* corps non JSON : message par défaut */ }
    const err = new Error(message) as ApiError
    err.status = res.status
    throw err
  }

  if (res.status === 204) return undefined as T
  return (await res.json()) as T
}

export const api = {
  get: <T>(path: string) => request<T>(path),
  post: <T>(path: string, body?: unknown) =>
    request<T>(path, { method: 'POST', body: body !== undefined ? JSON.stringify(body) : undefined }),
  patch: <T>(path: string, body?: unknown) =>
    request<T>(path, { method: 'PATCH', body: body !== undefined ? JSON.stringify(body) : undefined }),
  delete: <T>(path: string) => request<T>(path, { method: 'DELETE' }),
}

/** Dépile paginateur imbriqué OU liste simple OU enveloppe {data:[…]} — toujours un tableau. */
export function asList<T>(payload: unknown): T[] {
  if (Array.isArray(payload)) return payload as T[]
  if (payload && typeof payload === 'object') {
    const obj = payload as Record<string, unknown>
    if (Array.isArray(obj.data)) return asList<T>(obj.data) // paginateur imbriqué : data.data
    if (obj.data && typeof obj.data === 'object' && Array.isArray((obj.data as Record<string, unknown>).data)) {
      return asList<T>((obj.data as Record<string, unknown>).data)
    }
  }
  return []
}

export function setSession(token: string, householdId?: string): void {
  localStorage.setItem('nexus_token', token)
  if (householdId) localStorage.setItem('nexus_household', householdId)
}

export function clearSession(): void {
  localStorage.removeItem('nexus_token')
  localStorage.removeItem('nexus_household')
}