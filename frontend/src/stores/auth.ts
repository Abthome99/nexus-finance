import { defineStore } from 'pinia';
import { api, asList, getToken, setToken, getHouseholdId, setHouseholdId } from '../api/client';

export interface Household { id: string; name: string; base_currency: string; }

interface UserShape { id: string; name: string; email: string; }

export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: null as UserShape | null,
        households: [] as Household[],
        activeHousehold: null as Household | null,
        loading: false,
        error: '',
    }),
    getters: {
        isAuthenticated: () => !!getToken(),
        householdId: (s) => s.activeHousehold?.id ?? getHouseholdId(),
        household: (s) => s.activeHousehold,
        displayName: (s) => s.user?.name ?? 'Utilisateur',
    },
    actions: {
        async register(payload: { name: string; email: string; password: string; password_confirmation: string; household_name?: string }) {
            this.loading = true; this.error = '';
            try {
                const res = await api<{ token: string }>('/auth/register', { method: 'POST', body: payload });
                setToken(res.token);
                await this.loadHouseholds();
            } catch (e) { this.error = e instanceof Error ? e.message : String(e); throw e; }
            finally { this.loading = false; }
        },

        async login(email: string, password: string) {
            this.loading = true; this.error = '';
            try {
                const res = await api<{ token: string }>('/auth/login', { method: 'POST', body: { email, password } });
                setToken(res.token);
                await this.loadHouseholds();
                await this.loadMe();
            } catch (e) { this.error = e instanceof Error ? e.message : String(e); throw e; }
            finally { this.loading = false; }
        },

        async loadHouseholds() {
            const raw = await api<unknown>('/households');
            this.households = asList<Household>(raw);
            const stored = getHouseholdId();
            this.activeHousehold = this.households.find((h) => h.id === stored) ?? this.households[0] ?? null;
            setHouseholdId(this.activeHousehold?.id ?? null);
        },

        async loadMe() {
            try { this.user = await api<UserShape>('/auth/me'); } catch { this.user = null; }
        },

        logout() {
            setToken(null); setHouseholdId(null);
            this.user = null; this.households = []; this.activeHousehold = null;
            // Le serveur révoque le token si joignable (best effort).
            void api('/auth/logout', { method: 'POST' }).catch(() => undefined);
        },
    },
});
