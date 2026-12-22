<template>
    <div class="mx-auto max-w-4xl space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Famille</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Membres du foyer, rôles et limites — vos données restent 100 % locales.</p>
        </header>

        <!-- Foyer -->
        <section v-if="household" class="rounded-2xl border border-cyan-200 bg-cyan-50/60 p-5 dark:border-cyan-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-xs uppercase tracking-wide text-cyan-600">Foyer actuel</p>
                    <h2 class="mt-1 text-xl font-bold text-slate-900 dark:text-white">{{ household.name }}</h2>
                </div>
                <div class="text-right">
                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ members.length }} membre(s)</p>
                    <p class="text-xs text-slate-500">Devise : {{ household.currency }}</p>
                </div>
            </div>
        </section>

        <!-- Membres -->
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800">
            <h2 class="border-b border-slate-100 px-5 py-4 text-sm font-bold uppercase tracking-wide text-slate-500 dark:border-slate-700">👥 Membres</h2>
            <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                <li v-for="m in members" :key="m.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div>
                        <p class="font-medium text-slate-800 dark:text-slate-100">
                            {{ m.name }}
                            <span v-if="m.is_me" class="ml-1 rounded-full bg-violet-100 px-2 py-0.5 text-[10px] font-bold text-violet-700 dark:bg-violet-950/40">vous</span>
                        </p>
                        <p class="text-xs text-slate-400">{{ m.email }}<span v-if="m.monthly_limit"> · limite mensuelle {{ fmtEUR(m.monthly_limit) }}</span></p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="roleClass(m.role)">{{ roleLabel(m.role) }}</span>
                        <template v-if="canManage && !m.is_me && m.role !== 'owner'">
                            <select :value="m.role" @change="changeRole(m, ($event.target as HTMLSelectElement).value)"
                                    class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-900">
                                <option value="admin">Admin</option>
                                <option value="member">Membre</option>
                                <option value="viewer">Lecture seule</option>
                            </select>
                            <button @click="removeMember(m)" class="rounded-lg px-2 py-1 text-xs font-semibold text-rose-500 transition hover:bg-rose-50 dark:hover:bg-rose-950/40">🗑 Retirer</button>
                        </template>
                    </div>
                </li>
            </ul>
        </section>

        <p class="rounded-lg bg-slate-50 px-4 py-3 text-xs text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
            ℹ️ Les invitations par e-mail arrivent dans une prochaine version — en attendant, un membre rejoint le foyer sur inscription avec le même compte existant. Les rôles se gèrent ici (propriétaire / admin / membre / lecture seule).
        </p>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
        <p v-else-if="success" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 dark:bg-emerald-900/30">{{ success }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { api, fmtEUR } from '../api/client';

interface MemberRow {
    id: number; user_id: string; name: string; email?: string | null;
    role: string; monthly_limit?: string | null; is_me?: boolean;
}

const members = ref<MemberRow[]>([]);
const household = ref<{ id?: string; name?: string; currency?: string } | null>(null);
const myRole = ref('');
const error = ref(''); const success = ref('');

const canManage = computed(() => ['owner', 'admin'].includes(myRole.value));

const ROLE_LABELS: Record<string, string> = { owner: 'Propriétaire', admin: 'Admin', member: 'Membre', viewer: 'Lecture seule' };
const roleLabel = (r: string) => ROLE_LABELS[r] ?? r;
const roleClass = (r: string) => ({
    owner: 'bg-violet-100 text-violet-700 dark:bg-violet-950/40',
    admin: 'bg-cyan-100 text-cyan-700 dark:bg-cyan-950/40',
    member: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40',
}[r] ?? 'bg-slate-100 text-slate-600 dark:bg-slate-700');

async function load() {
    error.value = ''; 
    try {
        const r = await api<{ household?: { id?: string; name?: string; currency?: string }; members?: MemberRow[]; my_role?: string }>('/family/members');
        household.value = r.household ?? null;
        members.value = r.members ?? [];
        myRole.value = r.my_role ?? '';
    } catch (e) { error.value = e instanceof Error ? e.message : 'Chargement impossible.'; }
}

async function changeRole(m: MemberRow, role: string) {
    error.value = ''; success.value = '';
    try {
        await api(`/family/members/${m.id}/role`, { method: 'PATCH', body: { role } });
        success.value = `Rôle de « ${m.name} » mis à jour.`;
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Mise à jour impossible.'; }
}

async function removeMember(m: MemberRow) {
    if (!window.confirm(`Retirer « ${m.name} » du foyer ?`)) return;
    error.value = ''; success.value = '';
    try {
        await api(`/family/members/${m.id}`, { method: 'DELETE' });
        success.value = `« ${m.name} » retiré du foyer.`;
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Retrait impossible.'; }
}

onMounted(load);
</script>
