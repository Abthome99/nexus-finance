<template>
    <div class="mx-auto max-w-3xl py-10">
        <article class="relative overflow-hidden rounded-3xl border border-white/10 bg-slate-950/45 p-8 backdrop-blur-xl">
            <span aria-hidden="true" class="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-cyan-500/15 blur-3xl"></span>
            <span aria-hidden="true" class="pointer-events-none absolute -bottom-16 -left-10 h-40 w-40 rounded-full bg-violet-600/15 blur-3xl"></span>

            <div class="relative z-10 text-center">
                <div class="mx-auto mb-4 grid h-16 w-16 place-items-center rounded-2xl bg-gradient-to-br from-cyan-500 to-violet-600 shadow-[0_0_30px_rgba(99,102,241,.5)]">
                    <svg class="h-8 w-8 text-white" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                </div>
                <h1 class="text-2xl font-extrabold text-white">{{ moduleName }}</h1>
                <p class="mt-2 inline-flex items-center gap-2 rounded-full border border-amber-400/30 bg-amber-500/10 px-3.5 py-1.5 text-xs font-bold text-amber-300">
                    🚧 En construction — pas encore de fausse fonctionnalité ici
                </p>
            </div>

            <div class="relative z-10 mt-8 rounded-2xl border border-white/10 bg-white/[.04] p-6">
                <p class="mb-4 text-xs font-bold uppercase tracking-wide text-slate-400">Ce que ce module proposera (selon votre cahier des charges)</p>
                <ul class="grid gap-2.5 sm:grid-cols-2">
                    <li v-for="f in features" :key="f" class="flex items-start gap-2.5 text-sm text-slate-300">
                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-cyan-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m9 12.75 3 3L15 9.75m-6 3 3 3m9-9a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                        {{ f }}
                    </li>
                </ul>
            </div>

            <div class="relative z-10 mt-6 flex flex-wrap justify-center gap-3">
                <button @click="router.push('/dashboard')" class="rounded-xl bg-gradient-to-r from-cyan-500 to-violet-600 px-5 py-2.5 text-sm font-bold text-white shadow-[0_10px_30px_rgba(99,102,241,.35)] transition hover:brightness-110">← Retour au tableau de bord</button>
                <p class="self-center text-xs text-slate-500">Ce module sera le prochain développé — dites-le-moi et je l'attaque dès la prochaine étape.</p>
            </div>
        </article>
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';

const route = useRoute();
const router = useRouter();

const moduleName = computed(() => String(route.meta.module ?? 'Module'));

const FEATURE_MAP: Record<string, string[]> = {
    'Épargne': ['Objectifs d\u2019épargne avec date cible', 'Versements et retraits suivis', 'Progression animée vers l\u2019objectif', 'Alertes dès qu\u2019un seuil est atteint'],
    'Patrimoine': ['Actifs (immobilier, véhicules, comptes…)', 'Passifs et dettes diverses', 'Patrimoine net calculé automatiquement', 'Évolution patrimoniale et répartition'],
    'Crédits & emprunts': ['Capital restant dû et taux', 'Échéancier d\u2019amortissement en partie double', 'Coût total du crédit', 'Simulations de remboursement anticipé'],
    'Investissements': ['Portefeuille multi-positions', 'Quantités, prix d\u2019acquisition et valorisation', 'Dividendes enregistrés', 'Plus-values / moins-values — estimation toujours identifiée comme telle'],
    'Prévisions financières': ['Projections à 7 / 30 / 60 / 90 jours', 'Scénarios optimiste, réaliste et prudent', 'Hypothèses affichées avec leur niveau d\u2019incertitude'],
    'Rapports & statistiques': ['Rapports détaillés filtrables par période', 'Comparaisons mois/mois et année/année', 'Exports CSV, XLSX et PDF', 'Graphiques ECharts interactifs'],
    'Automatisations': ['Règles d\u2019alertes personnalisables', 'Rappels d\u2019échéance automatiques', 'Détection d\u2019anomalies et de double prélèvement', 'Historique d\u2019exécution des règles'],
    'Famille & partage': ['Membres et rôles du foyer', 'Comptes, budgets et dépenses partagés', 'Permissions individuelles', 'Historique des actions'],
};

const features = computed(() => FEATURE_MAP[moduleName.value] ?? ['Modèle de données adapté à vos besoins réels']);
</script>
