<template>
    <div class="mx-auto max-w-3xl space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Paramètres et alertes</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Préférences du module « Charges fixes & abonnements » — seuil d’alerte et affichage des listes.</p>
        </header>

        <form @submit.prevent="save" class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-700 dark:bg-slate-800">
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-600 dark:text-slate-300">Seuil d’alerte (jours avant échéance)</span>
                <input v-model.number="form.alert_days" type="number" min="1" max="60" required
                    class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                <span class="mt-1 block text-xs text-slate-400">Les échéances à moins de ce seuil apparaîtront en orange dans « Échéances à venir » et la vue générale. Les retards restent toujours en rouge.</span>
            </label>

            <label class="mt-5 flex cursor-pointer items-center gap-3">
                <input v-model="form.hide_cancelled" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                <span class="text-sm font-medium text-slate-600 dark:text-slate-300">Masquer les éléments annulés dans les listes par défaut</span>
            </label>

            <div class="mt-6 flex gap-3">
                <button type="submit" class="rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-bold text-white transition hover:bg-indigo-700">Enregistrer les préférences</button>
                <router-link to="/subscriptions/upcoming" class="rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 dark:border-slate-700">Tester sur les échéances →</router-link>
            </div>
        </form>

        <!-- Alertes serveur (spec §8) : seuils + alertes spécifiques, stockées par foyer -->
        <form @submit.prevent="saveServerAlerts" class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-700 dark:bg-slate-800">
            <h2 class="mb-1 font-bold text-slate-900 dark:text-white">🔔 Alertes de prélèvements (serveur)</h2>
            <p class="mb-4 text-xs text-slate-400">Générées pour chaque foyer via l'API — pas de données financières envoyées à l'extérieur.</p>

            <fieldset class="mb-5">
                <legend class="mb-2 text-sm font-semibold text-slate-600 dark:text-slate-300">Seuil d'avertissement (jours avant)</legend>
                <div class="flex flex-wrap gap-4">
                    <label v-for="t in [30, 15, 7, 3]" :key="t" class="flex cursor-pointer items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                        <input type="checkbox" v-model="serverAlerts[`threshold_${t}` as keyof ServerAlerts]" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                        {{ t }} jours
                    </label>
                    <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                        <input type="checkbox" v-model="serverAlerts.threshold_day_of_due" class="h-4 w-4 rounded border-slate-300 text-indigo-600">Le jour J
                    </label>
                </div>
            </fieldset>

            <fieldset class="mb-5">
                <legend class="mb-2 text-sm font-semibold text-slate-600 dark:text-slate-300">Alertes automatiques</legend>
                <div class="flex flex-wrap gap-4">
                    <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-600 dark:text-slate-300"><input type="checkbox" v-model="serverAlerts.alert_missed" class="h-4 w-4 rounded border-slate-300 text-indigo-600">Échéance manquée</label>
                    <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-600 dark:text-slate-300"><input type="checkbox" v-model="serverAlerts.alert_trial_end" class="h-4 w-4 rounded border-slate-300 text-indigo-600">Fin de période d'essai</label>
                    <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-600 dark:text-slate-300"><input type="checkbox" v-model="serverAlerts.specific_flags.price_increase" class="h-4 w-4 rounded border-slate-300 text-indigo-600">Hausse de tarif</label>
                    <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-600 dark:text-slate-300"><input type="checkbox" v-model="serverAlerts.specific_flags.double_debit" class="h-4 w-4 rounded border-slate-300 text-indigo-600">Double prélèvement suspecté</label>
                    <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-600 dark:text-slate-300"><input type="checkbox" v-model="serverAlerts.specific_flags.forgotten" class="h-4 w-4 rounded border-slate-300 text-indigo-600">Abonnement oublié</label>
                </div>
            </fieldset>

            <button type="submit" class="rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-bold text-white transition hover:bg-indigo-700">Enregistrer les alertes serveur</button>
        </form>

        <div class="rounded-2xl border border-indigo-200 bg-indigo-50/50 p-5 text-sm text-indigo-900 dark:border-indigo-900 dark:bg-indigo-950/30">
            <p class="font-semibold">🔒 Où sont stockées ces préférences ?</p>
            <p class="mt-1 text-indigo-800/80 dark:text-indigo-200/80">Elles sont enregistrées <strong>localement, sur cet appareil</strong> (navigateur), à des fins d’affichage uniquement. Aucune donnée financière ni préférence n’est envoyée vers un service extérieur — conformément au principe « IA et données 100 % locales » de NEXUS Finance.</p>
        </div>

        <p v-if="saved" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 dark:bg-emerald-900/30">Préférences enregistrées sur cet appareil ✓</p>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { api } from '../api/client';
import { getModule9Settings, saveModule9Settings } from '../composables/module9';

interface ServerAlerts {
    threshold_30: boolean; threshold_15: boolean; threshold_7: boolean; threshold_3: boolean;
    threshold_day_of_due: boolean; alert_missed: boolean; alert_trial_end: boolean;
    specific_flags: { price_increase: boolean; double_debit: boolean; forgotten: boolean };
}

const serverAlerts = reactive<ServerAlerts>({
    threshold_30: true, threshold_15: true, threshold_7: true, threshold_3: true,
    threshold_day_of_due: true, alert_missed: true, alert_trial_end: true,
    specific_flags: { price_increase: true, double_debit: true, forgotten: true },
});
const serverSaved = ref(false);

async function loadServerAlerts() {
    try {
        const s = await api<Partial<ServerAlerts>>('/recurring/alerts-settings');
        Object.assign(serverAlerts, {
            threshold_30: s.threshold_30 ?? true, threshold_15: s.threshold_15 ?? true,
            threshold_7: s.threshold_7 ?? true, threshold_3: s.threshold_3 ?? true,
            threshold_day_of_due: s.threshold_day_of_due ?? true,
            alert_missed: s.alert_missed ?? true, alert_trial_end: s.alert_trial_end ?? true,
            specific_flags: { price_increase: true, double_debit: true, forgotten: true, ...(s.specific_flags ?? {}) },
        });
    } catch { /* défauts conservés si API indisponible */ }
}

async function saveServerAlerts() {
    try {
        await api('/recurring/alerts-settings', { method: 'PUT', body: { ...serverAlerts } });
        serverSaved.value = true;
        window.setTimeout(() => { serverSaved.value = false; }, 2500);
    } catch { /* erreur silencieuse : pas bloquant pour les préférences locales */ }
}

onMounted(loadServerAlerts);

const initial = getModule9Settings();
const form = reactive({ alert_days: initial.alert_days, hide_cancelled: initial.hide_cancelled });
const saved = ref(false);

function save() {
    const days = Math.max(1, Math.min(60, Number(form.alert_days) || 7));
    saveModule9Settings({ alert_days: days, hide_cancelled: form.hide_cancelled });
    form.alert_days = days;
    saved.value = true;
    window.setTimeout(() => { saved.value = false; }, 2500);
}
</script>