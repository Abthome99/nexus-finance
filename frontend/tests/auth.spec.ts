import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useAuthStore } from '../src/stores/auth'

// Mock fetch global : simule l'API Laravel Sanctum sans serveur.
function mockFetch(routes: Record<string, unknown>): void {
  vi.stubGlobal('fetch', async (url: string, init?: RequestInit) => {
    const path = String(url).replace('/api', '')
    const method = init?.method ?? 'GET'
    const key = `${method} ${path}`
    const body = routes[key] ?? routes[path]
    if (body === undefined) {
      return new Response(JSON.stringify({ message: 'Not found' }), { status: 404, headers: { 'Content-Type': 'application/json' } })
    }
    return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } })
  })
}

describe('auth store — connexion et foyers', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('login : stocke le jeton, restaure l\'utilisateur et charge les foyers', async () => {
    mockFetch({
      'POST /auth/login': { user: { id: 1, name: 'Test', email: 't@t.fr' }, token: '***' },
      'GET /households': { data: [{ id: 'h-1', name: 'Maison Test', role: 'owner' }] },
    })

    const auth = useAuthStore()
    await auth.login('t@t.fr', 'secret')

    expect(auth.user?.email).toBe('t@t.fr')
    expect(localStorage.getItem('nexus_token')).toBe('***')
    expect(localStorage.getItem('nexus_household')).toBe('h-1')
    expect(auth.currentHousehold?.name).toBe('Maison Test')
  })

  it('login échoué : propage l\'erreur et n\'écrit aucun jeton', async () => {
    mockFetch({ 'POST /auth/login': { message: 'Identifiants incorrects.' } })
    // 404 simulé ci-dessus → on force plutôt une erreur via stub direct.
    vi.unstubAllGlobals()
    vi.stubGlobal('fetch', async () => new Response(JSON.stringify({ message: 'Identifiants incorrects.' }), { status: 422, headers: { 'Content-Type': 'application/json' } }))

    const auth = useAuthStore()
    await expect(auth.login('t@t.fr', 'mauvais')).rejects.toThrow()
    expect(localStorage.getItem('nexus_token')).toBe(null)
    expect(auth.error).toBeTruthy()
  })

  it('logout : révoque et nettoie la session locale', async () => {
    mockFetch({ 'POST /auth/logout': { message: 'Déconnecté.' } })
    localStorage.setItem('nexus_token', '***')
    localStorage.setItem('nexus_household', 'h-1')

    const auth = useAuthStore()
    await auth.logout()

    expect(localStorage.getItem('nexus_token')).toBe(null)
    expect(auth.user).toBe(null)
  })
})