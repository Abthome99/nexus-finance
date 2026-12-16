<script setup lang="ts">
/**
 * Dashboard « Charges fixes & abonnements » — design cockpit futuriste.
 * Graphiques 100 % CSS3 (conic-gradient, barres animées), thème sombre glassmorphism
 * autonome : aucune donnée financière ne quitte le serveur ; un seul appel API
 * /subscriptions/dashboard alimente toute la page.
 */
import { computed, onMounted, ref } from 'vue';
import { api, ApiError } from '../api/client';
import { getModule9Settings } from '../composables/module9';

interface BreakdownRow { name: string; value: number }
interface UpcomingRow { id: string; name: string; kind: string; amount: number; monthly_equivalent: number; next_due_date: string | null; days_until_due: number; overdue: boolean }
interface RecentRow { id: string; name: string; kind: string; amount: number; status: string; frequency: string; created_at: string | null }
interface MonthEvolution { month: string; label: string; total: number }
interface MonthComparison { category: string; current: number; previous: number }
interface DashboardPayload {
    kpis: Record<string, number>;
    upcoming: UpcomingRow[];
    recently_added: RecentRow[];
    charts: {
        charges_breakdown: BreakdownRow[];
        subscriptions_breakdown: BreakdownRow[];
        expenses_by_category: BreakdownRow[];
        monthly_evolution: MonthEvolution[];
        month_comparison: MonthComparison[];
        annual_by_provider: BreakdownRow[];
    };
    meta: Record<string, string>;
}

const PALETTE = ['#38bdf8', '#818cf8', '#a78bfa', '#f472b6', '#fb923c', '#fbbf24', '#34d399', '#2dd4bf'];
const colorOf = (i: number) => PALETTE[i % PALETTE.length];

const loading = ref(true);
const error = ref('');
const data = ref<DashboardPayload | null>(null);
const loadedAt = ref('');
const settings = getModule9Settings();

const fmtEUR = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });
const money = (n: number) => fmtEUR.format(Number.isFinite(n) ? n : 0);

const frMonthShort = (iso: string) => {
    try {
        return new Intl.DateTimeFormat('fr-FR', { month: 'short' }).format(new Date(`${iso}-15T12:00:00`));
    } catch { return iso; }
};

const kpi = (key: string): number => Number(data.value?.kpis[key] ?? 0);

/** Donut conic-gradient + légende avec pourcentages. */
function buildDonut(rows: BreakdownRow[]) {
    const clean = rows.filter((r) => r.value > 0).slice(0, 8);
    const total = clean.reduce((s, r) => s + r.value, 0);
    if (total <= 0 || clean.length === 0) {
        return { stops: 'rgba(148, 163, 184, 0.25) 0deg 360deg', total: 0, legend: [] as { name: string; value: number; pct: number; color: string }[] };
    }
    let acc = 0;
    const stopsParts: string[] = [];
    const legend: { name: string; value: number; pct: number; color: string }[] = [];
    clean.forEach((r, i) => {
        const start = acc;
        const end = acc + (r.value / total) * 360;
        stopsParts.push(`${colorOf(i)} ${start.toFixed(2)}deg ${end.toFixed(2)}deg`);
        legend.push({ name: r.name, value: r.value, pct: Math.round((r.value / total) * 100), color: colorOf(i) });
        acc = end;
    });
    return { stops: stopsParts.join(', '), total, legend };
}

const donutCharges = computed(() => buildDonut(data.value?.charts.charges_breakdown ?? []));
const donutSubs = computed(() => buildDonut(data.value?.charts.subscriptions_breakdown ?? []));

/** Barres horizontales génériques (largeur % du max). */
function barRows(rows: BreakdownRow[]) {
    const max = Math.max(...rows.map((r) => r.value), 1);
    return rows.slice(0, 10).map((r, i) => ({ ...r, pct: Math.max(2, (r.value / max) * 100), color: colorOf(i), delay: `${i * 90}ms` }));
}
const categoryBars = computed(() => barRows(data.value?.charts.expenses_by_category ?? []));
const providerBars = computed(() => barRows(data.value?.charts.annual_by_provider ?? []));

/** Évolution mensuelle : hauteur % du max, 12 colonnes. */
const trendMonths = computed(() => {
    const rows = data.value?.charts.monthly_evolution ?? [];
    const max = Math.max(...rows.map((r) => r.total), 1);
    return rows.map((r, i) => ({
        ...r,
        labelFr: frMonthShort(r.month),
        heightPct: Math.max(2, (r.total / max) * 100),
        isCurrent: r.month === data.value?.meta.month_current,
        delay: `${i * 60}ms`,
    }));
});
const trendMax = computed(() => Math.max(...trendMonths.value.map((m) => m.total), 0));

/** Comparaison mois courant / précédent : double barre par catégorie. */
const comparisonRows = computed(() => {
    const rows = data.value?.charts.month_comparison ?? [];
    const max = Math.max(...rows.flatMap((r) => [r.current, r.previous]), 1);
    return rows.map((r, i) => ({
        ...r,
        currentPct: Math.max(1.5, (r.current / max) * 100),
        previousPct: Math.max(1.5, (r.previous / max) * 100),
        delay: `${i * 70}ms`,
    }));
});

function dueBadge(u: UpcomingRow): { text: string; cls: string } {
    if (u.overdue) return { text: `Retard ${Math.abs(u.days_until_due)} j`, cls: 'badge-overdue' };
    if (u.days_until_due === 0) return { text: "Aujourd'hui", cls: 'badge-today' };
    if (u.days_until_due <= settings.alert_days) return { text: `Dans ${u.days_until_due} j`, cls: 'badge-soon' };
    return { text: `Dans ${u.days_until_due} j`, cls: 'badge-ok' };
}

function relativeDate(iso: string | null): string {
    if (!iso) return '';
    const days = Math.floor((Date.now() - new Date(`${iso}T12:00:00`).getTime()) / 86400000);
    if (days <= 0) return 'aujourd\u2019hui';
    if (days === 1) return 'hier';
    if (days < 30) return `il y a ${days} j`;
    const m = Math.floor(days / 30);
    return `il y a ${m} mois`;
}

async function load() {
    loading.value = true;
    error.value = '';
    try {
        data.value = await api<DashboardPayload>(`subscriptions/dashboard?alert_days=${settings.alert_days}`);
        loadedAt.value = new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Impossible de charger le dashboard.';
    } finally {
        loading.value = false;
    }
}
onMounted(load);
</script>

<template>
    <div class="fx-root">
        <!-- Décor : halos lumineux animés + grille holographique -->
        <div class="fx-bg" aria-hidden="true">
            <span class="blob b1"></span><span class="blob b2"></span><span class="blob b3"></span>
            <span class="grid-overlay"></span>
        </div>

        <header class="fx-header">
            <div>
                <h1>⚡ Dashboard Charges &amp; Abonnements</h1>
                <p>Vue d'ensemble cockpit · {{ loadedAt ? `mise à jour à ${loadedAt}` : 'chargement…' }}</p>
            </div>
            <button class="fx-refresh" :disabled="loading" @click="load()">
                {{ loading ? '⟳ …' : '⟳ Actualiser' }}
            </button>
        </header>

        <section v-if="error" class="fx-card fx-error-card">⚠️ {{ error }}</section>

        <div v-else-if="data" class="fx-content">
            <!-- ===================== KPIS ===================== -->
            <section class="kpi-grid">
                <article class="fx-card kpi-hero">
                    <p class="kpi-label">Dépenses récurrentes</p>
                    <p class="kpi-big glow-cyan">{{ money(kpi('recurring_total_monthly')) }}<span class="per">/mois</span></p>
                    <div class="hero-row">
                        <div><span>Coût annuel estimé</span><strong class="glow-violet">{{ money(kpi('estimated_yearly_cost')) }}</strong></div>
                        <div><span>Prélèvements 30 j</span><strong>{{ money(kpi('upcoming_total_30d')) }}</strong></div>
                    </div>
                    <div class="hero-ring" :style="{ background: donutCharges.stops }">
                        <div class="ring-hole"><span>Répartition<br />charges / abo.</span></div>
                    </div>
                </article>

                <article class="fx-card kpi-tile">
                    <p class="kpi-label">Charges fixes</p>
                    <p class="kpi-value glow-cyan">{{ money(kpi('charges_monthly')) }}</p>
                    <p class="kpi-sub">{{ kpi('active_charges_count') }} active(s) /mois</p>
                </article>
                <article class="fx-card kpi-tile">
                    <p class="kpi-label">Abonnements</p>
                    <p class="kpi-value glow-violet">{{ money(kpi('subscriptions_monthly')) }}</p>
                    <p class="kpi-sub">{{ kpi('active_subscriptions_count') }} actif(s) /mois</p>
                </article>
                <article class="fx-card kpi-tile" :class="kpi('overdue_count') > 0 ? 'tile-alert' : ''">
                    <p class="kpi-label">Paiements en retard</p>
                    <p class="kpi-value" :class="kpi('overdue_count') > 0 ? 'glow-rose' : 'glow-emerald'">{{ kpi('overdue_count') }}</p>
                    <p v-if="kpi('overdue_count') > 0" class="kpi-sub text-rose-300">{{ money(kpi('overdue_amount')) }} concerné(s)</p>
                    <p v-else class="kpi-sub">Tout est à jour ✓</p>
                </article>
                <article class="fx-card kpi-tile">
                    <p class="kpi-label">Échéances sous {{ settings.alert_days }} j</p>
                    <p class="kpi-value glow-amber">{{ kpi('due_soon_count') }}</p>
                    <p class="kpi-sub">alerte visuelle activée</p>
                </article>
            </section>

            <!-- ===================== LISTES ===================== -->
            <section class="mid-grid">
                <article class="fx-card">
                    <h2 class="card-title"><span class="dot dot-cyan"></span>Prochains prélèvements</h2>
                    <ul v-if="data.upcoming.length" class="due-list">
                        <li v-for="u in data.upcoming.slice(0, 8)" :key="u.id">
                            <div class="due-info">
                                <strong>{{ u.name }}</strong>
                                <span>{{ u.kind === 'charge' ? 'Charges fixes' : 'Abonnement' }} · {{ money(u.amount) }}</span>
                            </div>
                            <span class="due-badge" :class="dueBadge(u).cls">{{ dueBadge(u).text }}</span>
                        </li>
                    </ul>
                    <p v-else class="empty">Aucun prélèvement dans les 60 prochains jours.</p>
                </article>

                <article class="fx-card">
                    <h2 class="card-title"><span class="dot dot-violet"></span>Récemment ajoutés</h2>
                    <ul v-if="data.recently_added.length" class="due-list">
                        <li v-for="r in data.recently_added" :key="r.id">
                            <div class="due-info">
                                <strong>{{ r.name }}</strong>
                                <span>✨ {{ relativeDate(r.created_at) }} · {{ money(r.amount) }} · {{ r.kind === 'charge' ? 'Charge fixe' : 'Abonnement' }}</span>
                            </div>
                            <span class="due-badge" :class="r.status === 'active' ? 'badge-ok' : 'badge-muted'">{{ r.status === 'active' ? 'Actif' : r.status === 'paused' ? 'En pause' : 'Annulé' }}</span>
                        </li>
                    </ul>
                    <p v-else class="empty">Aucun ajout au cours des 90 derniers jours.</p>
                </article>
            </section>

            <!-- ===================== GRAPHIQUES CSS3 ===================== -->
            <section class="charts-grid">
                <!-- Répartition charges fixes : donut conic -->
                <article class="fx-card chart-card">
                    <h2 class="card-title"><span class="dot dot-cyan"></span>Répartition des charges fixes</h2>
                    <div v-if="donutCharges.legend.length" class="donut-wrap">
                        <div class="donut" :style="{ background: `conic-gradient(${donutCharges.stops})` }">
                            <div class="donut-hole"><span>{{ money(donutCharges.total) }}</span><small>/mois</small></div>
                        </div>
                        <ul class="legend">
                            <li v-for="(l, i) in donutCharges.legend" :key="`${l.name}-${i}`">
                                <span class="swatch" :style="{ background: l.color }"></span>
                                <span class="lg-name">{{ l.name }}</span>
                                <strong>{{ money(l.value) }}</strong>
                                <small>{{ l.pct }} %</small>
                            </li>
                        </ul>
                    </div>
                    <p v-else class="empty">Aucune charge fixe active à représenter.</p>
                </article>

                <!-- Répartition abonnements : donut conic -->
                <article class="fx-card chart-card">
                    <h2 class="card-title"><span class="dot dot-violet"></span>Répartition des abonnements</h2>
                    <div v-if="donutSubs.legend.length" class="donut-wrap">
                        <div class="donut" :style="{ background: `conic-gradient(${donutSubs.stops})` }">
                            <div class="donut-hole"><span>{{ money(donutSubs.total) }}</span><small>/mois</small></div>
                        </div>
                        <ul class="legend">
                            <li v-for="(l, i) in donutSubs.legend" :key="`${l.name}-${i}`">
                                <span class="swatch" :style="{ background: l.color }"></span>
                                <span class="lg-name">{{ l.name }}</span>
                                <strong>{{ money(l.value) }}</strong>
                                <small>{{ l.pct }} %</small>
                            </li>
                        </ul>
                    </div>
                    <p v-else class="empty">Aucun abonnement actif à représenter.</p>
                </article>

                <!-- Dépenses par catégorie (mois courant) -->
                <article class="fx-card chart-card">
                    <h2 class="card-title"><span class="dot dot-pink"></span>Dépenses par catégorie<span class="chip">ce mois-ci</span></h2>
                    <div v-if="categoryBars.length" class="hbars">
                        <div v-for="b in categoryBars" :key="b.name" class="hbar-row">
                            <div class="hbar-head"><span>{{ b.name }}</span><strong>{{ money(b.value) }}</strong></div>
                            <div class="hbar-track"><div class="hbar-fill" :style="{ width: b.pct + '%', '--c': b.color, animationDelay: b.delay }"></div></div>
                        </div>
                    </div>
                    <p v-else class="empty">Aucune dépense comptabilisée ce mois-ci.</p>
                </article>

                <!-- Évolution des dépenses mensuelles : 12 colonnes verticales -->
                <article class="fx-card chart-card">
                    <h2 class="card-title"><span class="dot dot-cyan"></span>Évolution des dépenses mensuelles</h2>
                    <div class="vbars" v-if="trendMonths.length">
                        <div v-for="m in trendMonths" :key="m.month" class="vbar" :title="`${m.labelFr} : ${money(m.total)}`">
                            <div class="vbar-fill" :class="{ current: m.isCurrent }" :style="{ height: m.heightPct + '%', animationDelay: m.delay }"></div>
                            <span v-if="m.isCurrent || m.total === trendMax" class="vbar-val">{{ money(m.total) }}</span>
                            <span class="vbar-label" :class="{ current: m.isCurrent }">{{ m.labelFr }}</span>
                        </div>
                    </div>
                    <p v-else class="empty">Pas encore de données.</p>
                </article>

                <!-- Comparaison entre mois -->
                <article class="fx-card chart-card">
                    <h2 class="card-title"><span class="dot dot-amber"></span>Comparaison entre mois</h2>
                    <div class="cmp-legend"><span><i class="swatch" style="background:#38bdf8"></i>Ce mois</span><span><i class="swatch" style="background:#64748b"></i>Mois précédent</span></div>
                    <div v-if="comparisonRows.length" class="cmp-rows">
                        <div v-for="c in comparisonRows" :key="c.category" class="cmp-row">
                            <span class="cmp-name">{{ c.category }}</span>
                            <div class="cmp-bars">
                                <div class="cmp-bar cur" :style="{ width: c.currentPct + '%', animationDelay: c.delay }"></div>
                                <div class="cmp-bar prev" :style="{ width: c.previousPct + '%', animationDelay: c.delay }"></div>
                            </div>
                            <span class="cmp-delta" :class="c.current > c.previous ? 'up' : c.current < c.previous ? 'down' : ''">
                                {{ c.current > c.previous ? '+' : '' }}{{ money(c.current - c.previous) }}
                            </span>
                        </div>
                    </div>
                    <p v-else class="empty">Pas encore assez d'historique pour comparer.</p>
                </article>

                <!-- Coût annuel par fournisseur -->
                <article class="fx-card chart-card">
                    <h2 class="card-title"><span class="dot dot-emerald"></span>Coût annuel par fournisseur</h2>
                    <div v-if="providerBars.length" class="prov-rows">
                        <div v-for="(p, i) in providerBars" :key="p.name" class="prov-row">
                            <span class="prov-rank">{{ i + 1 }}</span>
                            <div class="prov-main">
                                <div class="prov-head"><strong>{{ p.name }}</strong><span>{{ money(p.value) }} /an</span></div>
                                <div class="hbar-track slim"><div class="hbar-fill" :style="{ width: p.pct + '%', '--c': p.color, animationDelay: p.delay }"></div></div>
                            </div>
                        </div>
                    </div>
                    <p v-else class="empty">Aucun actif rattaché à un fournisseur.</p>
                </article>
            </section>
        </div>

        <!-- Squelette de chargement -->
        <div v-else-if="loading" class="fx-content">
            <section class="kpi-grid">
                <article v-for="i in 5" :key="i" class="fx-card skeleton"></article>
            </section>
        </div>
    </div>
</template>

<style scoped>
/* ============ Thème cockpit (autonome, insensible au thème clair/sombre de l'app) ============ */
.fx-root {
    position: relative;
    min-height: 100vh;
    margin: -6px -16px 0;
    padding: 24px 20px 48px;
    color: #e2e8f0;
    background: radial-gradient(1200px 600px at 85% -10%, rgba(56, 189, 248, 0.10), transparent 60%),
        radial-gradient(900px 500px at 10% 110%, rgba(129, 140, 248, 0.10), transparent 60%),
        linear-gradient(160deg, #0b1020 0%, #0f172a 55%, #111827 100%);
    overflow-x: hidden;
}
.fx-bg { position: absolute; inset: 0; pointer-events: none; }
.blob { position: absolute; border-radius: 9999px; filter: blur(90px); opacity: 0.28; animation: float 14s ease-in-out infinite alternate; }
.blob.b1 { width: 340px; height: 340px; top: -80px; right: 4%; background: #0ea5e9; }
.blob.b2 { width: 300px; height: 300px; bottom: -60px; left: -70px; background: #6366f1; animation-delay: -4s; }
.blob.b3 { width: 220px; height: 220px; top: 45%; left: 48%; background: #a855f7; opacity: 0.14; animation-delay: -8s; }
.grid-overlay {
    position: absolute; inset: 0;
    background-image: linear-gradient(rgba(148, 163, 184, 0.05) 1px, transparent 1px),
        linear-gradient(90deg, rgba(148, 163, 184, 0.05) 1px, transparent 1px);
    background-size: 44px 44px;
    mask-image: radial-gradient(circle at 50% 20%, black 30%, transparent 75%);
}
@keyframes float { from { transform: translate(0, 0) scale(1); } to { transform: translate(-26px, 22px) scale(1.08); } }

/* ============ Header ============ */
.fx-header { position: relative; display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 20px; }
.fx-header h1 {
    font-size: clamp(1.35rem, 2.4vw, 1.9rem); font-weight: 800; letter-spacing: -0.02em;
    background: linear-gradient(90deg, #67e8f9, #818cf8 55%, #c084fc);
    -webkit-background-clip: text; background-clip: text; color: transparent;
}
.fx-header p { margin-top: 2px; font-size: 0.8rem; color: #94a3b8; }
.fx-refresh {
    border: 1px solid rgba(148, 163, 184, 0.35); border-radius: 12px; padding: 8px 16px;
    font-size: 0.8rem; font-weight: 700; color: #e2e8f0; background: rgba(148, 163, 184, 0.08);
    backdrop-filter: blur(8px); transition: all 0.25s ease; cursor: pointer;
}
.fx-refresh:hover:not(:disabled) { border-color: #38bdf8; box-shadow: 0 0 18px rgba(56, 189, 248, 0.35); transform: translateY(-1px); }
.fx-refresh:disabled { opacity: 0.55; cursor: wait; }

/* ============ Cartes glassmorphism ============ */
.fx-card {
    position: relative;
    border-radius: 18px;
    padding: 20px;
    background: rgba(15, 23, 42, 0.62);
    border: 1px solid rgba(148, 163, 184, 0.16);
    backdrop-filter: blur(14px);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04), 0 12px 32px rgba(2, 6, 23, 0.45);
    transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
}
.fx-card:hover { transform: translateY(-3px); border-color: rgba(103, 232, 249, 0.4); box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.06), 0 18px 40px rgba(2, 6, 23, 0.55), 0 0 24px rgba(56, 189, 248, 0.10); }
.fx-error-card { border-color: rgba(244, 63, 94, 0.5); color: #fda4af; }
.skeleton { min-height: 120px; background: linear-gradient(90deg, rgba(148,163,184,.06) 25%, rgba(148,163,184,.14) 50%, rgba(148,163,184,.06) 75%); background-size: 200% 100%; animation: shimmer 1.4s infinite; }
@keyframes shimmer { from { background-position: 200% 0; } to { background-position: -200% 0; } }

/* ============ KPIs ============ */
.kpi-grid { position: relative; display: grid; gap: 14px; grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom: 16px; }
.kpi-hero { grid-row: span 2; display: flex; flex-direction: column; justify-content: space-between; overflow: hidden; }
.kpi-label { font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.14em; color: #7c93b5; font-weight: 700; }
.kpi-big { margin-top: 6px; font-size: clamp(1.8rem, 3vw, 2.5rem); font-weight: 800; line-height: 1.1; }
.kpi-big .per { font-size: 0.4em; color: #7c93b5; margin-left: 6px; font-weight: 600; }
.hero-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 18px; }
.hero-row div { border-radius: 12px; padding: 10px 12px; background: rgba(148, 163, 184, 0.07); border: 1px solid rgba(148, 163, 184, 0.12); }
.hero-row span { display: block; font-size: 0.62rem; text-transform: uppercase; letter-spacing: 0.1em; color: #7c93b5; margin-bottom: 3px; }
.hero-row strong { font-size: 0.95rem; }
.hero-ring { position: absolute; right: -46px; bottom: -46px; width: 168px; height: 168px; border-radius: 50%; opacity: 0.35; filter: blur(1px); }
.ring-hole { position: absolute; inset: 22px; border-radius: 50%; background: #0f172a; display: flex; align-items: center; justify-content: center; text-align: center; font-size: 0.6rem; color: #94a3b8; line-height: 1.25; }
.kpi-value { margin-top: 6px; font-size: 1.55rem; font-weight: 800; }
.kpi-sub { margin-top: 4px; font-size: 0.72rem; color: #94a3b8; }
.tile-alert { border-color: rgba(244, 63, 94, 0.55); box-shadow: inset 0 1px 0 rgba(255,255,255,.04), 0 12px 32px rgba(2,6,23,.45), 0 0 22px rgba(244,63,94,.18); }

/* Glow text (néon) */
.glow-cyan { color: #67e8f9; text-shadow: 0 0 18px rgba(56, 189, 248, 0.45); }
.glow-violet { color: #c4b5fd; text-shadow: 0 0 18px rgba(139, 92, 246, 0.45); }
.glow-emerald { color: #6ee7b7; text-shadow: 0 0 18px rgba(16, 185, 129, 0.45); }
.glow-rose { color: #fda4af; text-shadow: 0 0 18px rgba(244, 63, 94, 0.5); }
.glow-amber { color: #fcd34d; text-shadow: 0 0 18px rgba(245, 158, 11, 0.45); }

/* ============ Listes intermédiaires ============ */
.mid-grid { position: relative; display: grid; gap: 14px; grid-template-columns: repeat(2, minmax(0, 1fr)); margin-bottom: 16px; }
.card-title { display: flex; align-items: center; gap: 8px; font-size: 0.95rem; font-weight: 700; color: #f1f5f9; margin-bottom: 14px; }
.dot { width: 8px; height: 8px; border-radius: 50%; box-shadow: 0 0 10px currentColor; }
.dot-cyan { background: #38bdf8; color: #38bdf8; } .dot-violet { background: #a78bfa; color: #a78bfa; }
.dot-pink { background: #f472b6; color: #f472b6; } .dot-amber { background: #fbbf24; color: #fbbf24; }
.dot-emerald { background: #34d399; color: #34d399; }
.chip { margin-left: auto; font-size: 0.62rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: #7dd3fc; background: rgba(56, 189, 248, 0.12); border: 1px solid rgba(56, 189, 248, 0.3); border-radius: 9999px; padding: 3px 10px; }
.due-list { display: flex; flex-direction: column; gap: 10px; max-height: 300px; overflow-y: auto; padding-right: 4px; }
.due-list li { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 9px 12px; border-radius: 12px; background: rgba(148, 163, 184, 0.06); border: 1px solid rgba(148, 163, 184, 0.1); transition: border-color 0.2s ease, background 0.2s ease; }
.due-list li:hover { border-color: rgba(103, 232, 249, 0.45); background: rgba(56, 189, 248, 0.06); }
.due-info { min-width: 0; }
.due-info strong { display: block; font-size: 0.82rem; color: #f1f5f9; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.due-info span { font-size: 0.68rem; color: #7c93b5; }
.due-badge { flex-shrink: 0; font-size: 0.64rem; font-weight: 800; border-radius: 9999px; padding: 4px 10px; }
.badge-overdue { color: #fecdd3; background: rgba(244, 63, 94, 0.18); border: 1px solid rgba(244, 63, 94, 0.5); animation: pulse-red 1.6s ease-in-out infinite; }
.badge-today { color: #fde68a; background: rgba(245, 158, 11, 0.18); border: 1px solid rgba(245, 158, 11, 0.5); }
.badge-soon { color: #fef3c7; background: rgba(251, 191, 36, 0.14); border: 1px solid rgba(251, 191, 36, 0.35); }
.badge-ok { color: #a7f3d0; background: rgba(16, 185, 129, 0.14); border: 1px solid rgba(16, 185, 129, 0.35); }
.badge-muted { color: #cbd5e1; background: rgba(148, 163, 184, 0.12); border: 1px solid rgba(148, 163, 184, 0.25); }
@keyframes pulse-red { 0%, 100% { box-shadow: 0 0 0 rgba(244, 63, 94, 0); } 50% { box-shadow: 0 0 14px rgba(244, 63, 94, 0.45); } }
.empty { font-size: 0.8rem; color: #64748b; padding: 6px 0; }

/* ============ Grille des graphiques ============ */
.charts-grid { position: relative; display: grid; gap: 14px; grid-template-columns: repeat(3, minmax(0, 1fr)); }
.chart-card { min-height: 250px; }

/* Donuts conic-gradient */
.donut-wrap { display: flex; align-items: center; gap: 18px; }
.donut { position: relative; width: 148px; height: 148px; border-radius: 50%; flex-shrink: 0; box-shadow: 0 0 26px rgba(56, 189, 248, 0.12); }
.donut-hole { position: absolute; inset: 24px; border-radius: 50%; background: #0f172a; border: 1px solid rgba(148, 163, 184, 0.2); display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; }
.donut-hole span { font-size: 0.95rem; font-weight: 800; color: #f1f5f9; }
.donut-hole small { font-size: 0.6rem; color: #7c93b5; margin-top: 2px; }
.legend { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 6px; max-height: 170px; overflow-y: auto; }
.legend li { display: flex; align-items: center; gap: 8px; font-size: 0.72rem; }
.swatch { width: 10px; height: 10px; border-radius: 3px; flex-shrink: 0; box-shadow: 0 0 6px rgba(0, 0, 0, 0.3); }
.lg-name { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #cbd5e1; }
.legend strong { color: #f1f5f9; font-size: 0.7rem; }
.legend small { color: #64748b; width: 34px; text-align: right; }

/* Barres horizontales */
.hbars { display: flex; flex-direction: column; gap: 11px; }
.hbar-head { display: flex; justify-content: space-between; gap: 10px; font-size: 0.72rem; margin-bottom: 4px; }
.hbar-head span { color: #cbd5e1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 60%; }
.hbar-head strong { color: #f1f5f9; flex-shrink: 0; }
.hbar-track { height: 9px; border-radius: 9999px; background: rgba(148, 163, 184, 0.12); overflow: hidden; }
.hbar-track.slim { height: 7px; }
.hbar-fill {
    height: 100%; border-radius: 9999px;
    background: linear-gradient(90deg, var(--c, #38bdf8), color-mix(in srgb, var(--c, #38bdf8) 55%, white));
    box-shadow: 0 0 12px color-mix(in srgb, var(--c, #38bdf8) 65%, transparent);
    transform-origin: left center;
    animation: grow-x 0.9s cubic-bezier(0.22, 1, 0.36, 1) both;
}
@keyframes grow-x { from { transform: scaleX(0); } to { transform: scaleX(1); } }

/* Barres verticales (évolution mensuelle) */
.vbars { display: flex; align-items: flex-end; gap: 7px; height: 195px; padding-top: 24px; }
.vbar { position: relative; flex: 1; min-width: 0; height: 100%; display: flex; align-items: flex-end; justify-content: center; }
.vbar-fill {
    width: 100%; max-width: 26px; border-radius: 5px 5px 2px 2px;
    background: linear-gradient(180deg, rgba(129, 140, 248, 0.9), rgba(56, 189, 248, 0.35));
    transform-origin: bottom center;
    animation: grow-y 0.8s cubic-bezier(0.22, 1, 0.36, 1) both;
    transition: filter 0.2s ease;
}
.vbar:hover .vbar-fill { filter: brightness(1.4); }
.vbar-fill.current { background: linear-gradient(180deg, #67e8f9, rgba(56, 189, 248, 0.3)); box-shadow: 0 0 16px rgba(56, 189, 248, 0.5); }
.vbar-val { position: absolute; top: -2px; transform: translateY(-100%); font-size: 0.58rem; font-weight: 700; color: #e2e8f0; white-space: nowrap; text-shadow: 0 0 8px rgba(56, 189, 248, 0.4); }
.vbar-label { position: absolute; bottom: -18px; font-size: 0.58rem; color: #64748b; white-space: nowrap; }
.vbar-label.current { color: #67e8f9; font-weight: 700; }
@keyframes grow-y { from { transform: scaleY(0); } to { transform: scaleY(1); } }

/* Comparaison entre mois */
.cmp-legend { display: flex; gap: 14px; font-size: 0.66rem; color: #94a3b8; margin-bottom: 12px; }
.cmp-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 5px; vertical-align: middle; }
.cmp-rows { display: flex; flex-direction: column; gap: 12px; }
.cmp-row { display: grid; grid-template-columns: 92px 1fr auto; align-items: center; gap: 10px; }
.cmp-name { font-size: 0.7rem; color: #cbd5e1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cmp-bars { display: flex; flex-direction: column; gap: 3px; }
.cmp-bar { height: 8px; border-radius: 9999px; transform-origin: left center; animation: grow-x 0.8s cubic-bezier(0.22, 1, 0.36, 1) both; }
.cmp-bar.cur { background: linear-gradient(90deg, #38bdf8, #7dd3fc); box-shadow: 0 0 10px rgba(56, 189, 248, 0.4); }
.cmp-bar.prev { background: linear-gradient(90deg, #64748b, #94a3b8); opacity: 0.75; }
.cmp-delta { font-size: 0.66rem; font-weight: 800; color: #94a3b8; white-space: nowrap; min-width: 64px; text-align: right; }
.cmp-delta.up { color: #fda4af; } .cmp-delta.down { color: #6ee7b7; }

/* Coût annuel par fournisseur */
.prov-rows { display: flex; flex-direction: column; gap: 11px; }
.prov-row { display: flex; align-items: center; gap: 12px; }
.prov-rank {
    width: 26px; height: 26px; border-radius: 8px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.7rem; font-weight: 800; color: #0b1020;
    background: linear-gradient(135deg, #67e8f9, #a78bfa);
    box-shadow: 0 0 12px rgba(103, 232, 249, 0.35);
}
.prov-main { flex: 1; min-width: 0; }
.prov-head { display: flex; justify-content: space-between; gap: 8px; font-size: 0.72rem; margin-bottom: 4px; }
.prov-head strong { color: #f1f5f9; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
.prov-head span { color: #a5b4fc; flex-shrink: 0; font-weight: 700; }

/* ============ Responsive ============ */
@media (max-width: 1280px) { .charts-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 960px) {
    .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mid-grid { grid-template-columns: 1fr; }
}
@media (max-width: 640px) {
    .charts-grid { grid-template-columns: 1fr; }
    .kpi-grid { grid-template-columns: 1fr; }
    .hero-ring { display: none; }
    .cmp-row { grid-template-columns: 78px 1fr auto; }
}

/* Accessibilité : réduction des animations */
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after { animation-duration: 0.01ms !important; animation-iteration-count: 1 !important; transition-duration: 0.01ms !important; }
}
</style>