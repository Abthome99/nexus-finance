/**
 * Paramètres locaux du module 9 « Charges fixes & abonnements ».
 * Stockés dans localStorage (par appareil) — aucune donnée financière,
 * uniquement des préférences d'affichage et de seuil d'alerte.
 */
export interface Module9Settings {
    /** Nombre de jours avant échéance pour déclencher une alerte visuelle. */
    alert_days: number;
    /** Masquer les charges annulées dans les listes par défaut. */
    hide_cancelled: boolean;
}

const KEY = 'nexus.module9.settings';
const DEFAULTS: Module9Settings = { alert_days: 7, hide_cancelled: false };

export function getModule9Settings(): Module9Settings {
    try {
        const raw = localStorage.getItem(KEY);
        if (raw) {
            const parsed = JSON.parse(raw) as Partial<Module9Settings>;
            return {
                alert_days: Number(parsed.alert_days ?? DEFAULTS.alert_days) || DEFAULTS.alert_days,
                hide_cancelled: Boolean(parsed.hide_cancelled),
            };
        }
    } catch { /* préférences corrompues → défauts */ }
    return { ...DEFAULTS };
}

export function saveModule9Settings(s: Module9Settings): void {
    localStorage.setItem(KEY, JSON.stringify(s));
}