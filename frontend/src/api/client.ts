/**
 * Client API centralisé NEXUS Finance.
 * Token Sanctum + foyer actif stockés localement ; erreurs normalisées en Error.message français.
 */
const TOKEN_KEY = 'nexus_token';
const HH_KEY = 'nexus_household_id';

export function getToken(): string | null {
    return localStorage.getItem(TOKEN_KEY);
}

export function setToken(token: string | null): void {
    if (token) localStorage.setItem(TOKEN_KEY, token);
    else localStorage.removeItem(TOKEN_KEY);
}

export function getHouseholdId(): string | null {
    return localStorage.getItem(HH_KEY);
}

export function setHouseholdId(id: string | null): void {
    if (id) localStorage.setItem(HH_KEY, id);
    else localStorage.removeItem(HH_KEY);
}

export class ApiError extends Error {
    status: number;
    constructor(status: number, message: string) {
        super(message);
        this.status = status;
    }
}

/** Requête binaire (exports XLSX/PDF…) — mêmes en-têtes d'auth que api(), renvoie un Blob. */
export async function fetchBinary(path: string): Promise<Blob> {
    const headers: Record<string, string> = { Accept: '*/*' };
    const token = getToken();
    if (token) headers.Authorization = `Bearer ${token}`;
    const hh = getHouseholdId();
    if (hh) headers['X-Household-Id'] = hh;

    const res = await fetch(`/api/v1/${path.replace(/^\//, '')}`, { headers });
    if (res.status === 401) {
        setToken(null);
        throw new ApiError(401, 'Session expirée — reconnectez-vous.');
    }
    if (!res.ok) {
        throw new ApiError(res.status, `Export indisponible (${res.status}).`);
    }
    return res.blob();
}

/** Déclenche le téléchargement d'un Blob avec un nom de fichier propre. */
export function downloadBlob(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 3000);
}

/** Requête JSON générique — gère tableaux simples ou enveloppes {data:...}. */
export async function api<T>(path: string, options: { method?: string; body?: unknown } = {}): Promise<T> {
    const isFormData = options.body instanceof FormData;
    const headers: Record<string, string> = { Accept: 'application/json' };
    const token = getToken();
    if (token) headers.Authorization = `Bearer ${token}`;
    const hh = getHouseholdId();
    if (hh) headers['X-Household-Id'] = hh;
    // FormData : le navigateur pose lui-même le boundary Content-Type.
    if (!isFormData && options.body !== undefined) headers['Content-Type'] = 'application/json';

    const res = await fetch(`/api/v1/${path.replace(/^\//, '')}`, {
        method: options.method ?? 'GET',
        headers,
        body: isFormData ? options.body as FormData
            : options.body !== undefined ? JSON.stringify(options.body) : undefined,
    });

    if (res.status === 401) {
        setToken(null);
        throw new ApiError(401, 'Session expirée — reconnectez-vous.');
    }

    let json: unknown = null;
    try { json = await res.json(); } catch { /* réponse vide */ }

    if (!res.ok) {
        const msg = (json && typeof json === 'object' && 'message' in json)
            ? String((json as Record<string, unknown>).message)
            : `Erreur HTTP ${res.status}`;
        throw new ApiError(res.status, msg);
    }
    return json as T;
}

/** Extrait une liste quel que soit le format renvoyé par l'API. */
export function asList<T>(payload: unknown): T[] {
    if (Array.isArray(payload)) return payload as T[];
    if (payload && typeof payload === 'object' && 'data' in (payload as object)) {
        const inner = (payload as Record<string, unknown>).data;
        if (Array.isArray(inner)) return inner as T[];
        if (inner && typeof inner === 'object' && 'data' in (inner as object)) {
            return ((inner as Record<string, unknown>).data as T[]) ?? [];
        }
    }
    return [];
}

export const fmtEUR = (n: number | string): string =>
    new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(Number(n) || 0);
