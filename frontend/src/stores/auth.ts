import { defineStore } from 'pinia'
import { api, asList, clearSession, setSession } from '../api/client'

export interface User {
  id: number
  name: string
  email: string
}

export interface Household {
  id: string
  name: string
  role?: string
}

interface AuthState {
  user: User | null
  households: Household[]
  currentHousehold: Household | null
  loading: boolean
  error: string | null
}

export const useAuthStore = defineStore('auth', {
  state: (): AuthState => ({
    user: null,
    households: [],
    currentHousehold: null,
    loading: false,
    error: null,
  }),

  getters: {
    isAuthenticated: (state) => Boolean(localStorage.getItem('nexus_token')) && state.user !== null,
  },

  actions: {
    async login(email: string, password: string): Promise<void> {
      this.loading = true
      this.error = null
      try {
        const res = await api.post<{ user: User; token: string }>('/auth/login', { email, password })
        setSession(res.token)
        this.user = res.user
        await this.loadHouseholds()
      } catch (e) {
        this.error = e instanceof Error ? e.message : 'Connexion impossible'
        throw e
      } finally {
        this.loading = false
      }
    },

    async register(name: string, email: string, password: string, passwordConfirmation: string): Promise<void> {
      this.loading = true
      this.error = null
      try {
        const res = await api.post<{ user: User; token: string }>('/auth/register', {
          name, email, password, password_confirmation: passwordConfirmation,
        })
        setSession(res.token)
        this.user = res.user
        await this.loadHouseholds()
      } catch (e) {
        this.error = e instanceof Error ? e.message : 'Inscription impossible'
        throw e
      } finally {
        this.loading = false
      }
    },

    async loadHouseholds(): Promise<void> {
      const res = await api.get<{ data: Household[] }>('/households')
      this.households = asList<Household>(res)
      const saved = localStorage.getItem('nexus_household')
      this.currentHousehold = this.households.find((h) => h.id === saved) ?? this.households[0] ?? null
      if (this.currentHousehold) setSession(localStorage.getItem('nexus_token') ?? '', this.currentHousehold.id)
    },

    selectHousehold(household: Household): void {
      this.currentHousehold = household
      setSession(localStorage.getItem('nexus_token') ?? '', household.id)
    },

    async logout(): Promise<void> {
      try { await api.post('/auth/logout') } catch { /* jeton déjà révoqué : on nettoie quand même */ }
      clearSession()
      this.user = null
      this.households = []
      this.currentHousehold = null
    },

    restoreUser(): void {
      if (!localStorage.getItem('nexus_token')) return
      api.get<{ data: User }>('/auth/me')
        .then((res) => { this.user = res.data })
        .catch(() => { this.user = null; clearSession() })
    },
  },
})