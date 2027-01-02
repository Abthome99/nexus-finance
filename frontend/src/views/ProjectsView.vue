<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import NavBar from '../components/NavBar.vue'
import { fmtEur } from '../utils/format'

// Contrats vérifiés côté backend (ProjectTest, 11 tests) — jamais d'interfaces inventées.
interface ProgressInfo { total: number; done: number; percent: string; overdue: number }
interface BudgetInfo {
  planned: string | null; spent: string; remaining: string | null
  percent: string | null; alert: string | null
}
interface CommentRow { id: string; body: string; author: string | null; created_at: string | null }
interface TaskRow {
  id: string; parent_task_id: string | null; title: string; description: string | null
  status: 'a_faire' | 'en_cours' | 'fait'; priority: string
  assignee_user_id: number | null; due_date: string | null; start_date: string | null; is_milestone: boolean
  completed_at: string | null; position: number; comments: CommentRow[]
}
interface ProjectRow {
  id: string; name: string; description: string | null; status: string; priority: string
  kind: string; category: string | null; tags: string[]; color: string | null; icon: string | null
  start_date: string | null; end_date: string | null; budget_total: string | null; created_at: string | null
  progress: ProgressInfo; budget: BudgetInfo
}
interface Overview {
  projects_count: number; active_count: number; total_budget: string
  by_status: Record<string, number>; by_kind: Record<string, number>
}
interface MemberRow { id: string; user_id: number; name?: string | null; email?: string | null }

const router = useRouter()
const projects = ref<ProjectRow[]>([])
const overview = ref<Overview | null>(null)
const members = ref<MemberRow[]>([])
const selected = ref<ProjectRow | null>(null)
const detailTasks = ref<TaskRow[]>([])
const error = ref<string | null>(null)
const busy = ref(false)

const filters = ref({ status: '', kind: '', q: '', include_archived: false })

const form = ref({
  name: '', kind: 'personnel', priority: 'normale', budget_total: '',
  start_date: '', end_date: '', color: '', tags: '', description: '',
})

const taskForm = ref({
  title: '', status: 'a_faire', priority: 'normale', due_date: '', start_date: '',
  is_milestone: false, parent_task_id: '', assignee_user_id: '',
})

const commentDrafts = ref<Record<string, string>>({})

const STATUS_LABELS: Record<string, string> = {
  planifie: 'Planifié', en_cours: 'En cours', pause: 'En pause', termine: 'Terminé', archive: 'Archivé',
}
const PRIORITY_LABELS: Record<string, string> = { faible: 'Faible', normale: 'Normale', haute: 'Haute', urgente: 'Urgente' }
const KIND_LABELS: Record<string, string> = {
  personnel: 'Personnel', familial: 'Familial', professionnel: 'Professionnel',
  immobilier: 'Immobilier', voyage: 'Voyage', achat: 'Achat', epargne: 'Épargne',
}
const TASK_STATUS_LABELS: Record<string, string> = { a_faire: 'À faire', en_cours: 'En cours', fait: 'Fait' }
const ALERT_LABELS: Record<string, string> = {
  seuil_50: 'Seuil 50 %', seuil_75: 'Seuil 75 %', seuil_90: 'Seuil 90 %', depassé: 'Dépassé',
}

const filteredProjects = computed(() => projects.value)

function memberLabel(m: MemberRow): string {
  return m.name ?? m.email ?? `Membre ${m.user_id}`
}

async function load(): Promise<void> {
  error.value = null
  try {
    const params = new URLSearchParams()
    if (filters.value.status) params.set('status', filters.value.status)
    if (filters.value.kind) params.set('kind', filters.value.kind)
    if (filters.value.q) params.set('q', filters.value.q)
    if (filters.value.include_archived) params.set('include_archived', '1')
    const qs = params.toString()

    const [pRes, oRes] = await Promise.all([
      api.get<unknown>(`/projects${qs ? '?' + qs : ''}`),
      api.get<{ data: Overview }>('/projects/overview'),
    ])
    projects.value = asList<ProjectRow>(pRes)
    overview.value = oRes.data

    if (members.value.length === 0) {
      try {
        const fRes = await api.get<{ data: { members: MemberRow[] } }>('/family')
        members.value = fRes.data.members ?? []
      } catch { /* foyer sans détails : assignation optionnelle */ }
    }

    // Si un projet était ouvert, on rafraîchit son détail (progression/budget à jour).
    if (selected.value) {
      const id = selected.value.id
      await openProject(id, true)
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

async function openProject(id: string, silent = false): Promise<void> {
  if (!silent) error.value = null
  try {
    const res = await api.get<{ data: ProjectRow; tasks: TaskRow[]; progress: ProgressInfo; budget: BudgetInfo }>(`/projects/${id}`)
    selected.value = { ...res.data, progress: res.progress, budget: res.budget }
    detailTasks.value = res.tasks
    await refreshTab(activeTab.value) // l'onglet ouvert reste fraîche (progression/budget/ressources à jour)
  } catch (e) {
    if (!silent) error.value = e instanceof Error ? e.message : 'Détail impossible'
    selected.value = null
    detailTasks.value = []
  }
}

async function createProject(): Promise<void> {
  error.value = null
  busy.value = true
  try {
    const body: Record<string, unknown> = {
      name: form.value.name,
      kind: form.value.kind,
      priority: form.value.priority,
    }
    if (form.value.budget_total) body.budget_total = String(Number(form.value.budget_total))
    if (form.value.start_date) body.start_date = form.value.start_date
    if (form.value.end_date) body.end_date = form.value.end_date
    if (form.value.color) body.color = form.value.color
    if (form.value.description) body.description = form.value.description
    const tags = form.value.tags.split(',').map((t) => t.trim()).filter(Boolean).slice(0, 20)
    if (tags.length > 0) body.tags = tags

    await api.post('/projects', body)
    form.value = { name: '', kind: 'personnel', priority: 'normale', budget_total: '', start_date: '', end_date: '', color: '', tags: '', description: '' }
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Création impossible'
  } finally {
    busy.value = false
  }
}

async function setStatus(p: ProjectRow, status: string): Promise<void> {
  error.value = null
  try {
    await api.patch(`/projects/${p.id}`, { status })
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Modification impossible'
  }
}

async function duplicateProject(p: ProjectRow): Promise<void> {
  error.value = null
  try {
    const res = await api.post<{ data: ProjectRow }>(`/projects/${p.id}/duplicate`, {})
    await load()
    await openProject(res.data.id)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Duplication impossible'
  }
}

async function removeProject(p: ProjectRow): Promise<void> {
  if (!window.confirm(`Supprimer « ${p.name} » ? Les transactions rattachées sont conservées (lien relâché).`)) return
  error.value = null
  try {
    await api.delete(`/projects/${p.id}`)
    if (selected.value?.id === p.id) { selected.value = null; detailTasks.value = [] }
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
  }
}

async function addTask(): Promise<void> {
  if (!selected.value) return
  error.value = null
  try {
    const body: Record<string, unknown> = {
      title: taskForm.value.title,
      status: taskForm.value.status,
      priority: taskForm.value.priority,
      is_milestone: taskForm.value.is_milestone,
    }
    if (taskForm.value.due_date) body.due_date = taskForm.value.due_date
    if (taskForm.value.start_date) body.start_date = taskForm.value.start_date
    if (taskForm.value.parent_task_id) body.parent_task_id = taskForm.value.parent_task_id
    if (taskForm.value.assignee_user_id) body.assignee_user_id = Number(taskForm.value.assignee_user_id)

    await api.post(`/projects/${selected.value.id}/tasks`, body)
    taskForm.value = { title: '', status: 'a_faire', priority: 'normale', due_date: '', start_date: '', is_milestone: false, parent_task_id: '', assignee_user_id: '' }
    await openProject(selected.value.id, true)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Ajout de tâche impossible'
  }
}

async function setTaskStatus(t: TaskRow, status: string): Promise<void> {
  if (!selected.value) return
  error.value = null
  try {
    await api.patch(`/projects/${selected.value.id}/tasks/${t.id}`, { status })
    await openProject(selected.value.id, true)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Modification de tâche impossible'
  }
}

async function removeTask(t: TaskRow): Promise<void> {
  if (!selected.value || !window.confirm(`Supprimer la tâche « ${t.title} » ?`)) return
  error.value = null
  try {
    await api.delete(`/projects/${selected.value.id}/tasks/${t.id}`)
    await openProject(selected.value.id, true)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression de tâche impossible'
  }
}

async function addComment(t: TaskRow): Promise<void> {
  if (!selected.value) return
  const body = (commentDrafts.value[t.id] ?? '').trim()
  if (!body) return
  error.value = null
  try {
    await api.post(`/projects/${selected.value.id}/tasks/${t.id}/comments`, { body })
    commentDrafts.value[t.id] = ''
    await openProject(selected.value.id, true)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Commentaire impossible'
  }
}

// —————————————————————————————————————————————————————————————
// §4A volets 4/6/7/8/9/10/11 — ressources projet (onglets du détail).
// Contrats vérifiés : ProjectResourcesTest (7 tests, 73 ass.) + TransactionProjectFilterTest.
// Honnêteté : prévisions = cadence observée × jours restants ; scénarios = hypothèses étiquetées ;
// sans données → réponse « indisponible », jamais de chiffre inventé.
// —————————————————————————————————————————————————————————————
interface BudgetLineRow { id: string; category: string; planned: string; spent: string; remaining: string; percent: string; over: boolean }
interface FinancingRow { id: string; kind: string; label: string; amount: string; funded_on: string | null }
interface BudgetDetail {
  global: BudgetInfo
  lines: BudgetLineRow[]
  unexpected_total: string | null
  financings: FinancingRow[]
  financed_total: string
  funding_gap: string | null
}
interface PlanningTask {
  id: string; title: string; status: string; priority: string; is_milestone: boolean
  assignee: string | null; start_date: string | null; due_date: string | null
  overdue: boolean; completed_at: string | null
}
interface PlanningData { tasks: PlanningTask[]; overdue_count: number; upcoming_7d: PlanningTask[]; range: { start: string | null; end: string | null } }
interface DocumentRow { id: string; kind: string; original_name: string; mime: string; size: number; note: string | null; uploaded_by: string | null; created_at: string | null; folder_id: string | null }
interface FolderRow { id: string; name: string; created_at: string | null; document_count: number }
interface ForecastData {
  available: boolean; reason: string | null; spent: string; elapsed_days: number | null
  burn_per_day: string | null; estimated_end_date: string | null; days_remaining: number | null
  projected_final_cost: string | null; scenarios: Record<string, string | null>; hypotheses: string; transactions_count: number
}
interface ActivityRow { id: string; action: string; label: string; author: string | null; created_at: string | null }
interface AssistantReply {
  message: { id: string; role: string; content: string; meta: Record<string, unknown> | null; created_at: string | null }
  conversation: { id: string; title: string | null }
}
interface LinkedTransactionRow { id: string; type: string; amount: string; entry_date: string | null; description: string | null; category: string | null; payment_stage: string | null }
interface CalendarDay { iso: string; day: number; inMonth: boolean; tasks: PlanningTask[] }

const TABS = ['taches', 'budget', 'planning', 'documents', 'previsions', 'assistant', 'journal'] as const
type Tab = (typeof TABS)[number]
const TAB_LABELS: Record<Tab, string> = {
  taches: 'Tâches & jalons', budget: 'Budget', planning: 'Planning',
  documents: 'Documents', previsions: 'Prévisions', assistant: 'Assistant IA', journal: 'Journal',
}
const activeTab = ref<Tab>('taches')

const budgetDetail = ref<BudgetDetail | null>(null)
const planningData = ref<PlanningData | null>(null)
const docList = ref<DocumentRow[]>([])
const forecast = ref<ForecastData | null>(null)
const activityList = ref<ActivityRow[]>([])
const linkedTransactions = ref<LinkedTransactionRow[]>([])
const assistantQuestion = ref('')
const assistantReply = ref<AssistantReply | null>(null)
const sectionBusy = ref(false)
const assistantBusy = ref(false)

const lineForm = ref({ category: '', planned: '' })
const editingLineId = ref<string | null>(null)
const financingForm = ref({ kind: 'apport', label: '', amount: '', funded_on: '' })
const docKind = ref('autre')
const docNote = ref('')
const docFile = ref<File | null>(null)
// Dossiers (§4A volet 8) + calendrier mensuel (§4A volet 6).
const folders = ref<FolderRow[]>([])
const folderName = ref('')
const docFolderId = ref('')
const calendarCursor = ref({ year: new Date().getFullYear(), month: new Date().getMonth() })

// KINDS vérifiés côté backend (ProjectFinancing::KINDS / ProjectDocument::KINDS).
const FINANCING_KINDS: Record<string, string> = { apport: 'Apport personnel', pret: 'Prêt', subvention: 'Subvention', vente: 'Vente', autre: 'Autre' }
const DOC_KINDS: Record<string, string> = { devis: 'Devis', contrat: 'Contrat', facture: 'Facture', justificatif: 'Justificatif', photo: 'Photo', autre: 'Autre' }

function authHeaders(): Record<string, string> {
  const h: Record<string, string> = { Accept: 'application/json' }
  const token = localStorage.getItem('nexus_token')
  const household = localStorage.getItem('nexus_household')
  if (token) h.Authorization = `Bearer ${token}`
  if (household) h['X-Household-Id'] = household
  return h
}

async function switchTab(tab: Tab): Promise<void> {
  activeTab.value = tab
  await refreshTab(tab)
}

async function refreshTab(tab: Tab): Promise<void> {
  const id = selected.value?.id
  if (!id) return
  error.value = null
  try {
    if (tab === 'budget') {
      // Volet 4 (budget par catégorie + financements + imprévus) + volet 7 (historique financier).
      const [b, t] = await Promise.all([
        api.get<{ data: BudgetDetail }>(`/projects/${id}/budget`),
        api.get<unknown>(`/transactions?project_id=${id}`),
      ])
      budgetDetail.value = b.data
      linkedTransactions.value = asList<LinkedTransactionRow>(t)
    } else if (tab === 'planning') {
      planningData.value = (await api.get<{ data: PlanningData }>(`/projects/${id}/planning`)).data
    } else if (tab === 'documents') {
      const [d, f] = await Promise.all([
        api.get<unknown>(`/projects/${id}/documents`),
        api.get<unknown>(`/projects/${id}/folders`),
      ])
      docList.value = asList<DocumentRow>(d)
      folders.value = asList<FolderRow>(f)
    } else if (tab === 'previsions') {
      forecast.value = (await api.get<{ data: ForecastData }>(`/projects/${id}/forecast`)).data
    } else if (tab === 'journal') {
      activityList.value = asList<ActivityRow>(await api.get<unknown>(`/projects/${id}/activities`))
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

// ——— Dossiers de documents (§4A volet 8) ———
async function createFolder(): Promise<void> {
  if (!selected.value) return
  error.value = null
  sectionBusy.value = true
  try {
    await api.post(`/projects/${selected.value.id}/folders`, { name: folderName.value.trim() })
    folderName.value = ''
    await refreshTab('documents')
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Création du dossier impossible'
  } finally {
    sectionBusy.value = false
  }
}

async function removeFolder(f: FolderRow): Promise<void> {
  if (!selected.value || !window.confirm(`Supprimer le dossier « ${f.name} » ? Les documents restent non classés (jamais supprimés).`)) return
  error.value = null
  try {
    await api.delete(`/projects/${selected.value.id}/folders/${f.id}`)
    if (docFolderId.value === f.id) docFolderId.value = ''
    await refreshTab('documents')
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
  }
}

function folderNameOf(id: string | null): string {
  if (!id) return '—'
  return folders.value.find((f) => f.id === id)?.name ?? '—'
}

// ——— Calendrier mensuel (§4A volet 6) : tâches placées sur leur échéance, semaine commençant le lundi ———
const MONTH_NAMES = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const DAY_NAMES = ['lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim']

function localDateIso(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function shiftCalendar(delta: number): void {
  const cursor = calendarCursor.value
  const first = new Date(cursor.year, cursor.month + delta, 1)
  calendarCursor.value = { year: first.getFullYear(), month: first.getMonth() }
}

function resetCalendar(): void {
  const n = new Date()
  calendarCursor.value = { year: n.getFullYear(), month: n.getMonth() }
}

const tasksByDue = computed(() => {
  const map = new Map<string, PlanningTask[]>()
  for (const t of planningData.value?.tasks ?? []) {
    if (!t.due_date) continue
    const list = map.get(t.due_date) ?? []
    list.push(t)
    map.set(t.due_date, list)
  }
  return map
})

const calendarDays = computed<CalendarDay[]>(() => {
  const { year, month } = calendarCursor.value
  const daysInMonth = new Date(year, month + 1, 0).getDate()
  const offset = (new Date(year, month, 1).getDay() + 6) % 7 // lundi = colonne 0
  const cells: CalendarDay[] = []
  for (let i = 0; i < offset; i++) cells.push({ iso: '', day: 0, inMonth: false, tasks: [] })
  for (let d = 1; d <= daysInMonth; d++) {
    const iso = localDateIso(new Date(year, month, d))
    cells.push({ iso, day: d, inMonth: true, tasks: tasksByDue.value.get(iso) ?? [] })
  }
  return cells
})

// ——— Budget par catégorie (volet 4) : lignes prévisionnelles vs réel bcmath ———
async function saveLine(): Promise<void> {
  if (!selected.value) return
  error.value = null
  sectionBusy.value = true
  try {
    const body = { category: lineForm.value.category.trim(), planned: String(Number(lineForm.value.planned)) }
    if (editingLineId.value) await api.patch(`/projects/${selected.value.id}/budget-lines/${editingLineId.value}`, body)
    else await api.post(`/projects/${selected.value.id}/budget-lines`, body)
    cancelEditLine()
    await refreshTab('budget')
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Enregistrement impossible'
  } finally {
    sectionBusy.value = false
  }
}

function editLine(l: BudgetLineRow): void {
  editingLineId.value = l.id
  lineForm.value = { category: l.category, planned: l.planned }
}

function cancelEditLine(): void {
  editingLineId.value = null
  lineForm.value = { category: '', planned: '' }
}

async function removeLine(l: BudgetLineRow): Promise<void> {
  if (!selected.value) return
  if (!window.confirm(`Supprimer la ligne « ${l.category} » ?`)) return
  error.value = null
  try {
    await api.delete(`/projects/${selected.value.id}/budget-lines/${l.id}`)
    if (editingLineId.value === l.id) cancelEditLine()
    await refreshTab('budget')
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
  }
}

async function saveFinancing(): Promise<void> {
  if (!selected.value) return
  error.value = null
  sectionBusy.value = true
  try {
    const body: Record<string, unknown> = {
      kind: financingForm.value.kind,
      label: financingForm.value.label.trim(),
      amount: String(Number(financingForm.value.amount)),
    }
    if (financingForm.value.funded_on) body.funded_on = financingForm.value.funded_on
    await api.post(`/projects/${selected.value.id}/financings`, body)
    financingForm.value = { kind: 'apport', label: '', amount: '', funded_on: '' }
    await refreshTab('budget')
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Enregistrement impossible'
  } finally {
    sectionBusy.value = false
  }
}

async function removeFinancing(f: FinancingRow): Promise<void> {
  if (!selected.value || !window.confirm(`Supprimer le financement « ${f.label} » ?`)) return
  error.value = null
  try {
    await api.delete(`/projects/${selected.value.id}/financings/${f.id}`)
    await refreshTab('budget')
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
  }
}

// ——— Documents (volet 8) : stockage 100 % local, aucun cloud ———
function onDocFileChange(e: Event): void {
  docFile.value = (e.target as HTMLInputElement).files?.[0] ?? null
}

async function uploadDocument(): Promise<void> {
  if (!selected.value || !docFile.value) return
  error.value = null
  sectionBusy.value = true
  try {
    const fd = new FormData()
    fd.append('file', docFile.value)
    fd.append('kind', docKind.value)
    if (docFolderId.value) fd.append('folder_id', docFolderId.value)
    if (docNote.value.trim()) fd.append('note', docNote.value.trim())
    // multipart : le browser génère le boundary — pas de Content-Type JSON ici.
    const res = await fetch(`/api/projects/${selected.value.id}/documents`, {
      method: 'POST', headers: authHeaders(), body: fd,
    })
    if (!res.ok) {
      let message = `Erreur ${res.status}`
      try { const body = (await res.json()) as { message?: string }; if (body.message) message = body.message } catch { /* corps non JSON */ }
      throw new Error(message)
    }
    docFile.value = null
    docNote.value = ''
    await refreshTab('documents')
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Envoi du document impossible'
  } finally {
    sectionBusy.value = false
  }
}

async function downloadDocument(d: DocumentRow): Promise<void> {
  if (!selected.value) return
  error.value = null
  try {
    // Jeton Bearer requis → fetch + blob (un lien <a> simple ne porterait pas l'authentification).
    const res = await fetch(`/api/projects/${selected.value.id}/documents/${d.id}`, { headers: authHeaders() })
    if (!res.ok) throw new Error(`Téléchargement impossible (HTTP ${res.status})`)
    const blob = await res.blob()
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = d.original_name
    a.click()
    URL.revokeObjectURL(url)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Téléchargement impossible'
  }
}

async function removeDocument(d: DocumentRow): Promise<void> {
  if (!selected.value || !window.confirm(`Supprimer « ${d.original_name} » ?`)) return
  error.value = null
  try {
    await api.delete(`/projects/${selected.value.id}/documents/${d.id}`)
    await refreshTab('documents')
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
  }
}

// ——— Assistant IA projet (volet 10) : Ollama local, contexte lecture seule ———
async function askAssistant(): Promise<void> {
  if (!selected.value || !assistantQuestion.value.trim()) return
  error.value = null
  assistantBusy.value = true
  assistantReply.value = null
  try {
    const res = await api.post<{ data: AssistantReply }>(`/projects/${selected.value.id}/assistant`, { question: assistantQuestion.value.trim() })
    assistantReply.value = res.data
    assistantQuestion.value = ''
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Question impossible'
  } finally {
    assistantBusy.value = false
  }
}

function assistantHasError(reply: AssistantReply | null): boolean {
  return Boolean(reply?.message.meta && reply.message.meta.error === true)
}

// ——— Gantt simplifié (volet 6) : géométrie CSS depuis la plage du planning ———
const MS_DAY = 86400000
function ganttStyle(t: PlanningTask): { left: string; width: string } | null {
  const range = planningData.value?.range
  if (!range || !range.start || !range.end) return null
  const startMs = Date.parse(t.start_date ?? range.start)
  const endMs = Date.parse(t.due_date ?? t.start_date ?? range.start)
  const rangeStartMs = Date.parse(range.start)
  const rangeEndMs = Date.parse(range.end)
  if (!Number.isFinite(startMs) || !Number.isFinite(endMs) || !Number.isFinite(rangeStartMs) || !Number.isFinite(rangeEndMs)) return null
  const totalDays = Math.max(1, Math.round((rangeEndMs - rangeStartMs) / MS_DAY))
  const leftDays = Math.max(0, Math.round((startMs - rangeStartMs) / MS_DAY))
  const durationDays = Math.max(1, Math.round((endMs - startMs) / MS_DAY) + 1)
  const left = Math.min(100, (leftDays / totalDays) * 100)
  const width = Math.max(0.5, Math.min(100 - left, (durationDays / totalDays) * 100))
  return { left: `${left.toFixed(2)}%`, width: `${width.toFixed(2)}%` }
}

function progressTone(percent: string): string {
  const p = Number(percent)
  if (!Number.isFinite(p)) return 'ok'
  if (p >= 90) return 'warn'
  return 'ok'
}

onMounted(() => {
  if (!localStorage.getItem('nexus_token')) {
    router.push({ name: 'login' })
    return
  }
  void load()
})
</script>

<template>
  <div class="page">
    <NavBar />
    <h1>Projets</h1>
    <p class="sub">Suivi budgétaire et planning — progression réelle calculée depuis les tâches, budget prévisionnel comparé aux dépenses rattachées (jamais de valeur inventée).</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <!-- Vue générale (volet 1) -->
    <section v-if="overview" class="grid overview">
      <div class="card stat">
        <span class="k">Projets</span>
        <b class="v">{{ overview.projects_count }}</b>
        <span class="s">{{ overview.active_count }} actifs</span>
      </div>
      <div class="card stat">
        <span class="k">Budget prévisionnel (actifs)</span>
        <b class="v">{{ fmtEur(overview.total_budget) }}</b>
        <span class="s">somme des budgets saisis (projets actifs)</span>
      </div>
      <div class="card stat wide">
        <span class="k">Par statut</span>
        <div class="chips">
          <span v-for="(count, status) in overview.by_status" :key="status" class="chip" :class="'st-' + status">
            {{ STATUS_LABELS[String(status)] ?? status }} · {{ count }}
          </span>
        </div>
      </div>
    </section>

    <!-- Filtres -->
    <section class="card filters">
      <select v-model="filters.status" class="input" @change="load()">
        <option value="">Tous les statuts</option>
        <option v-for="(label, key) in STATUS_LABELS" :key="key" :value="key">{{ label }}</option>
      </select>
      <select v-model="filters.kind" class="input" @change="load()">
        <option value="">Tous les types</option>
        <option v-for="(label, key) in KIND_LABELS" :key="key" :value="key">{{ label }}</option>
      </select>
      <input v-model="filters.q" class="input" placeholder="Rechercher (nom, description, catégorie)…" @keyup.enter="load()" />
      <button class="btn btn-ghost" @click="load()">Filtrer</button>
      <label class="check">
        <input type="checkbox" v-model="filters.include_archived" @change="load()" /> Inclure les archivés
      </label>
    </section>

    <div class="columns">
      <!-- Création (volet 2) -->
      <section class="card">
        <h3>Nouveau projet</h3>
        <form class="form" @submit.prevent="createProject">
          <input v-model="form.name" class="input" placeholder="Nom du projet (ex : Rénovation toiture)" required maxlength="150" />
          <div class="two">
            <select v-model="form.kind" class="input">
              <option v-for="(label, key) in KIND_LABELS" :key="key" :value="key">{{ label }}</option>
            </select>
            <select v-model="form.priority" class="input">
              <option v-for="(label, key) in PRIORITY_LABELS" :key="key" :value="key">{{ label }}</option>
            </select>
          </div>
          <input v-model="form.budget_total" type="number" step="0.01" min="0" class="input" placeholder="Budget prévisionnel (€)" />
          <div class="two">
            <input v-model="form.start_date" type="date" class="input" title="Date de début" />
            <input v-model="form.end_date" type="date" class="input" title="Date de fin" />
          </div>
          <div class="two">
            <input v-model="form.color" class="input" placeholder="Couleur #rrggbb" pattern="#[0-9A-Fa-f]{6}" title="Hexadécimal, ex : #22d3ee" />
            <input v-model="form.tags" class="input" placeholder="Tags (séparés par des virgules)" />
          </div>
          <textarea v-model="form.description" class="input" rows="2" placeholder="Description…" maxlength="5000"></textarea>
          <button class="btn btn-main" :disabled="busy">Créer le projet</button>
        </form>
      </section>

      <!-- Liste des projets -->
      <section class="projects">
        <p v-if="filteredProjects.length === 0" class="card empty">Aucun projet — créez le premier ci-contre, ou ajustez les filtres.</p>
        <article v-for="p in filteredProjects" :key="p.id" class="card project" :class="{ active: selected?.id === p.id }">
          <header class="phead">
            <span v-if="p.color" class="dot" :style="{ background: p.color }"></span>
            <h3>{{ p.name }}</h3>
            <span class="badge" :class="'st-' + p.status">{{ STATUS_LABELS[p.status] ?? p.status }}</span>
          </header>
          <p class="meta">
            {{ KIND_LABELS[p.kind] ?? p.kind }} · Priorité {{ PRIORITY_LABELS[p.priority] ?? p.priority }}
            <template v-if="p.tags.length > 0"> · {{ p.tags.join(', ') }}</template>
          </p>

          <!-- Progression réelle (volet 6) -->
          <div class="progress-row">
            <div class="bar"><div class="fill" :class="progressTone(p.progress.percent)" :style="{ width: Math.min(100, Number(p.progress.percent)) + '%' }"></div></div>
            <span class="pct">{{ p.progress.percent }} %</span>
            <span v-if="p.progress.overdue > 0" class="late">{{ p.progress.overdue }} en retard</span>
          </div>

          <!-- Budget réel vs prévisionnel (volet 4) -->
          <div class="budget-row">
            <template v-if="p.budget.planned !== null">
              <span>Budget : {{ fmtEur(p.budget.spent) }} / {{ fmtEur(p.budget.planned) }}</span>
              <span :class="'alert-' + (p.budget.alert ?? 'none')">
                {{ p.budget.alert ? (ALERT_LABELS[p.budget.alert] ?? p.budget.alert) : `Reste ${fmtEur(p.budget.remaining ?? '0')}` }}
              </span>
            </template>
            <template v-else>
              <span>Dépenses rattachées : {{ fmtEur(p.budget.spent) }}</span>
              <span class="alert-none">pas de prévision saisie</span>
            </template>
          </div>

          <footer class="actions">
            <button class="btn btn-ghost" @click="openProject(p.id)">Détail & tâches</button>
            <select class="input slim" :value="p.status" @change="setStatus(p, ($event.target as HTMLSelectElement).value)" title="Changer le statut">
              <option v-for="(label, key) in STATUS_LABELS" :key="key" :value="key">{{ label }}</option>
            </select>
            <button class="btn btn-ghost" @click="duplicateProject(p)">Dupliquer</button>
            <button class="btn btn-ghost danger" @click="removeProject(p)">Supprimer</button>
          </footer>
        </article>
      </section>
    </div>

    <!-- Détail projet : volets 4 à 11 (§4A) — contrats vérifiés ProjectResourcesTest 7/7 -->
    <section v-if="selected" class="card detail">
      <h3>{{ selected.name }}</h3>
      <nav class="tabs" role="tablist">
        <button v-for="t in TABS" :key="t" class="tab" :class="{ active: activeTab === t }" role="tab" @click="switchTab(t)">
          {{ TAB_LABELS[t] }}<span v-if="t === 'taches'" class="tab-count"> ({{ detailTasks.length }})</span>
        </button>
      </nav>

      <div v-show="activeTab === 'taches'">
      <form class="form task-form" @submit.prevent="addTask">
        <input v-model="taskForm.title" class="input" placeholder="Titre de la tâche…" required maxlength="200" />
        <div class="two">
          <select v-model="taskForm.status" class="input">
            <option v-for="(label, key) in TASK_STATUS_LABELS" :key="key" :value="key">{{ label }}</option>
          </select>
          <select v-model="taskForm.priority" class="input">
            <option v-for="(label, key) in PRIORITY_LABELS" :key="key" :value="key">{{ label }}</option>
          </select>
        </div>
        <div class="three">
          <input v-model="taskForm.due_date" type="date" class="input" title="Échéance" />
          <input v-model="taskForm.start_date" type="date" class="input" title="Début (planning / Gantt)" />
          <select v-model="taskForm.parent_task_id" class="input" title="Tâche parente (sous-tâche)">
            <option value="">Tâche racine</option>
            <option v-for="t in detailTasks" :key="t.id" :value="t.id">{{ t.title }}</option>
          </select>
        </div>
        <div class="two">
          <select v-model="taskForm.assignee_user_id" class="input" title="Responsable (membre du foyer)">
            <option value="">Pas de responsable</option>
            <option v-for="m in members" :key="m.user_id" :value="String(m.user_id)">{{ memberLabel(m) }}</option>
          </select>
          <label class="check">
            <input type="checkbox" v-model="taskForm.is_milestone" /> Jalon
          </label>
        </div>
        <button class="btn btn-main">Ajouter la tâche</button>
      </form>

      <ul class="tasks">
        <li v-for="t in detailTasks" :key="t.id" class="task" :class="{ done: t.status === 'fait' }">
          <div class="trow">
            <input class="check-inline" type="checkbox" :checked="t.status === 'fait'" :title="t.status === 'fait' ? 'Retenter en cours' : 'Marquer fait (horodatage serveur)'" @change="setTaskStatus(t, t.status === 'fait' ? 'en_cours' : 'fait')" />
            <span v-if="t.is_milestone" class="milestone" title="Jalon">◆</span>
            <strong :class="{ strike: t.status === 'fait' }">{{ t.parent_task_id ? '↳ ' : '' }}{{ t.title }}</strong>
            <span class="badge" :class="'tk-' + t.status">{{ TASK_STATUS_LABELS[t.status] ?? t.status }}</span>
            <span v-if="t.due_date" class="due" :class="{ past: t.status !== 'fait' && t.due_date < new Date().toISOString().slice(0, 10) }">échéance {{ t.due_date }}</span>
            <button class="btn btn-ghost danger small" @click="removeTask(t)">✕</button>
          </div>
          <div v-if="t.comments.length > 0" class="comments">
            <p v-for="c in t.comments" :key="c.id" class="comment">
              <b>{{ c.author ?? '—' }}</b> <span class="when">{{ (c.created_at ?? '').slice(0, 10) }}</span> : {{ c.body }}
            </p>
          </div>
          <form class="comment-form" @submit.prevent="addComment(t)">
            <input v-model="commentDrafts[t.id]" class="input" placeholder="Commenter (traçabilité foyer)…" maxlength="2000" />
            <button class="btn btn-ghost small">Commenter</button>
          </form>
        </li>
      </ul>
      </div>

      <!-- Volet 4 + 7 : budget par catégorie, financements, imprévus, historique financier -->
      <div v-show="activeTab === 'budget'" class="panel">
        <h4>Budget prévisionnel par catégorie <span class="hint">— dépenses rattachées comparées ligne à ligne (bcmath, jamais de flottants)</span></h4>
        <form class="form line-form" @submit.prevent="saveLine">
          <input v-model="lineForm.category" class="input" placeholder="Catégorie (ex : Carrelage)" required maxlength="100" list="project-line-categories" />
          <datalist id="project-line-categories">
            <option v-for="l in budgetDetail?.lines ?? []" :key="l.category" :value="l.category" />
          </datalist>
          <input v-model="lineForm.planned" type="number" step="0.01" min="0" class="input" placeholder="Montant prévu (€)" required />
          <button class="btn btn-main small" :disabled="sectionBusy">{{ editingLineId ? 'Mettre à jour' : 'Ajouter la ligne' }}</button>
          <button v-if="editingLineId" class="btn btn-ghost small" @click="cancelEditLine">Annuler</button>
        </form>
        <table v-if="budgetDetail && budgetDetail.lines.length > 0" class="table">
          <thead><tr><th>Catégorie</th><th>Prévu</th><th>Dépensé</th><th>Reste</th><th></th></tr></thead>
          <tbody>
            <tr v-for="l in budgetDetail.lines" :key="l.id" :class="{ over: l.over }">
              <td>{{ l.category }}{{ l.over ? ' ⚠ dépassé' : '' }}</td>
              <td>{{ fmtEur(l.planned) }}</td>
              <td>{{ fmtEur(l.spent) }} ({{ l.percent }} %)</td>
              <td>{{ fmtEur(l.remaining) }}</td>
              <td class="row-actions">
                <button class="btn btn-ghost small" @click="editLine(l)">Modifier</button>
                <button class="btn btn-ghost danger small" @click="removeLine(l)">✕</button>
              </td>
            </tr>
          </tbody>
        </table>
        <p v-else class="muted">Aucune ligne de prévision — sans référence saisie, les imprévus ne sont pas calculés (jamais de 0 inventé).</p>
        <p v-if="budgetDetail" class="budget-totals">
          Imprévus (hors prévision) : <b>{{ budgetDetail.unexpected_total === null ? 'non calculable' : fmtEur(budgetDetail.unexpected_total) }}</b>
          · Financements : <b>{{ fmtEur(budgetDetail.financed_total) }}</b>
          · Écart de financement : <b>{{ budgetDetail.funding_gap === null ? 'budget non saisi' : fmtEur(budgetDetail.funding_gap) }}</b>
        </p>

        <h4>Financements</h4>
        <form class="form line-form" @submit.prevent="saveFinancing">
          <select v-model="financingForm.kind" class="input" title="Nature du financement">
            <option v-for="(label, key) in FINANCING_KINDS" :key="key" :value="key">{{ label }}</option>
          </select>
          <input v-model="financingForm.label" class="input" placeholder="Libellé (ex : apport personnel)" required maxlength="150" />
          <input v-model="financingForm.amount" type="number" step="0.01" min="0.01" class="input" placeholder="Montant (€)" required />
          <input v-model="financingForm.funded_on" type="date" class="input" title="Date de versement (facultatif)" />
          <button class="btn btn-main small" :disabled="sectionBusy">Ajouter</button>
        </form>
        <ul v-if="budgetDetail && budgetDetail.financings.length > 0" class="simple-list">
          <li v-for="f in budgetDetail.financings" :key="f.id">
            <span class="badge">{{ FINANCING_KINDS[f.kind] ?? f.kind }}</span>
            {{ f.label }} — {{ fmtEur(f.amount) }}<span v-if="f.funded_on" class="muted">({{ f.funded_on }})</span>
            <button class="btn btn-ghost danger small" @click="removeFinancing(f)">✕</button>
          </li>
        </ul>
        <p v-else class="muted">Aucun financement déclaré.</p>

        <h4>Historique financier — transactions rattachées au projet</h4>
        <ul v-if="linkedTransactions.length > 0" class="simple-list">
          <li v-for="t in linkedTransactions" :key="t.id">
            <span class="date">{{ t.entry_date ?? '—' }}</span>
            <strong>{{ t.description ?? '(sans libellé)' }}</strong>
            <span v-if="t.category" class="muted">· {{ t.category }}</span>
            <span :class="t.type === 'depense' ? 'down' : 'up'">{{ t.type === 'depense' ? '−' : '+' }}{{ fmtEur(t.amount) }}</span>
            <span v-if="t.payment_stage" class="badge" :title="'Stade de règlement (§4A volet 7)'">{{ t.payment_stage === 'acompte' ? 'Acompte' : 'Solde' }}</span>
          </li>
        </ul>
        <p v-else class="muted">Aucune transaction rattachée à ce projet.</p>
      </div>

      <!-- Volet 6 : planning chronologique, retards, rappels 7 jours, Gantt -->
      <div v-show="activeTab === 'planning'" class="panel">
        <h4>Planning <span class="hint">— vue chronologique, retards, rappels des 7 prochains jours et Gantt</span></h4>
        <template v-if="planningData">
          <div class="chips planning-chips">
            <span class="chip" :class="{ late: planningData.overdue_count > 0 }">{{ planningData.overdue_count }} en retard</span>
            <span class="chip">{{ planningData.upcoming_7d.length }} échéance(s) sous 7 jours</span>
            <span v-if="planningData.range.start && planningData.range.end" class="chip">Plage : {{ planningData.range.start }} → {{ planningData.range.end }}</span>
          </div>
          <ul v-if="planningData.upcoming_7d.length > 0" class="simple-list reminders">
            <li v-for="r in planningData.upcoming_7d" :key="'r-' + r.id">🔔 {{ r.title }} — échéance {{ r.due_date }}</li>
          </ul>
          <div class="calendar">
            <div class="cal-head">
              <button class="btn btn-ghost small" @click="shiftCalendar(-1)" title="Mois précédent">◀</button>
              <b>{{ MONTH_NAMES[calendarCursor.month] }} {{ calendarCursor.year }}</b>
              <button class="btn btn-ghost small" @click="shiftCalendar(1)" title="Mois suivant">▶</button>
              <button class="btn btn-ghost small" @click="resetCalendar">Aujourd'hui</button>
            </div>
            <div class="cal-grid">
              <span v-for="d in DAY_NAMES" :key="'wd-' + d" class="cal-weekday">{{ d }}</span>
              <div v-for="(cell, i) in calendarDays" :key="'cd-' + i" class="cal-cell"
                   :class="{ blank: !cell.inMonth, today: cell.inMonth && cell.iso === localDateIso(new Date()) }">
                <span v-if="cell.inMonth" class="cal-day">{{ cell.day }}</span>
                <span v-for="t in cell.tasks" :key="'ct-' + t.id" class="cal-task"
                      :class="{ done: t.status === 'fait', late: t.overdue }" :title="t.title">
                  {{ t.is_milestone ? '◆ ' : '' }}{{ t.title }}
                </span>
              </div>
            </div>
          </div>
          <div v-if="planningData.tasks.length > 0" class="gantt">
            <div v-for="t in planningData.tasks" :key="'g-' + t.id" class="gantt-row">
              <span class="gantt-label" :title="t.title">{{ t.is_milestone ? '◆ ' : '' }}{{ t.title }}</span>
              <div class="gantt-track">
                <div v-if="ganttStyle(t)" class="gantt-bar" :class="{ late: t.overdue, done: t.status === 'fait' }"
                     :style="{ left: ganttStyle(t)?.left ?? '0%', width: ganttStyle(t)?.width ?? '0%' }"
                     :title="`${t.start_date ?? '?'} → ${t.due_date ?? '?'}`"></div>
              </div>
              <span class="gantt-dates">{{ t.start_date ?? '—' }} → {{ t.due_date ?? '—' }}</span>
            </div>
          </div>
          <table class="table">
            <thead><tr><th>Tâche</th><th>Statut</th><th>Début</th><th>Échéance</th><th>Retard</th></tr></thead>
            <tbody>
              <tr v-for="t in planningData.tasks" :key="t.id">
                <td>{{ t.is_milestone ? '◆ ' : '' }}{{ t.title }}</td>
                <td><span class="badge" :class="'tk-' + t.status">{{ TASK_STATUS_LABELS[t.status] ?? t.status }}</span></td>
                <td>{{ t.start_date ?? '—' }}</td>
                <td>{{ t.due_date ?? '—' }}</td>
                <td>{{ t.overdue ? '⚠ en retard' : (t.status === 'fait' ? 'faite' : '—') }}</td>
              </tr>
            </tbody>
          </table>
        </template>
        <p v-else class="muted">Chargement du planning…</p>
      </div>

      <!-- Volet 8 : documents (stockage local uniquement) -->
      <div v-show="activeTab === 'documents'" class="panel">
        <h4>Documents du projet <span class="hint">— stockage 100 % local (aucun cloud) ; PDF, images, CSV, texte — 10 Mo max</span></h4>
        <div class="folder-bar">
          <form class="line-form" @submit.prevent="createFolder">
            <input v-model="folderName" class="input" placeholder="Nouveau dossier (ex : Devis 2027)" required maxlength="100" />
            <button class="btn btn-main small" :disabled="sectionBusy || !folderName.trim()">Créer le dossier</button>
          </form>
          <div v-if="folders.length > 0" class="chips">
            <span v-for="f in folders" :key="f.id" class="chip folder-chip">
              📁 {{ f.name }} ({{ f.document_count }})
              <button class="folder-del" @click="removeFolder(f)" title="Supprimer le dossier — les documents restent non classés (jamais supprimés)">✕</button>
            </span>
          </div>
        </div>
        <form class="form line-form" @submit.prevent="uploadDocument">
          <select v-model="docKind" class="input" title="Nature du document">
            <option v-for="(label, key) in DOC_KINDS" :key="key" :value="key">{{ label }}</option>
          </select>
          <select v-model="docFolderId" class="input" title="Dossier cible (facultatif)">
            <option value="">Aucun dossier</option>
            <option v-for="f in folders" :key="f.id" :value="f.id">{{ f.name }}</option>
          </select>
          <input type="file" class="input" accept=".pdf,.png,.jpg,.jpeg,.webp,.csv,.txt" @change="onDocFileChange" />
          <input v-model="docNote" class="input" placeholder="Note (facultatif)" maxlength="2000" />
          <button class="btn btn-main small" :disabled="!docFile || sectionBusy">Envoyer</button>
        </form>
        <ul v-if="docList.length > 0" class="simple-list">
          <li v-for="d in docList" :key="d.id">
            <span class="badge">{{ DOC_KINDS[d.kind] ?? d.kind }}</span>
            <strong>{{ d.original_name }}</strong>
            <span v-if="d.folder_id" class="badge" title="Classé dans un dossier">📁 {{ folderNameOf(d.folder_id) }}</span>
            <span class="muted">{{ Math.max(1, Math.round(d.size / 1024)) }} Ko · {{ d.uploaded_by ?? '—' }} · {{ (d.created_at ?? '').slice(0, 10) }}</span>
            <span v-if="d.note" class="muted">— {{ d.note }}</span>
            <button class="btn btn-ghost small" @click="downloadDocument(d)">Télécharger</button>
            <button class="btn btn-ghost danger small" @click="removeDocument(d)">✕</button>
          </li>
        </ul>
        <p v-else class="muted">Aucun document — devis, contrats, factures, justificatifs et photos restent sur le stockage local du serveur.</p>
      </div>

      <!-- Volet 9 : prévisions honnêtes -->
      <div v-show="activeTab === 'previsions'" class="panel">
        <h4>Prévisions <span class="hint">— coût final projeté = dépensé + cadence observée × jours restants ; scénarios = hypothèses, jamais des données</span></h4>
        <template v-if="forecast">
          <p v-if="!forecast.available" class="muted">⚠ {{ forecast.reason }}</p>
          <template v-else>
            <div class="chips planning-chips">
              <span class="chip">Dépensé : {{ fmtEur(forecast.spent) }}</span>
              <span class="chip">Jours écoulés : {{ forecast.elapsed_days ?? '—' }}</span>
              <span class="chip">Cadence : {{ forecast.burn_per_day !== null ? fmtEur(forecast.burn_per_day) + ' / jour' : '—' }}</span>
              <span class="chip">Fin estimée : {{ forecast.estimated_end_date ?? '—' }}</span>
              <span class="chip">Jours restants : {{ forecast.days_remaining ?? '—' }}</span>
            </div>
            <p class="forecast-main">Coût final projeté : <b>{{ forecast.projected_final_cost !== null ? fmtEur(forecast.projected_final_cost) : '—' }}</b></p>
            <div class="chips scenarios">
              <span class="chip">Optimiste : {{ forecast.scenarios.optimiste !== null && forecast.scenarios.optimiste !== undefined ? fmtEur(forecast.scenarios.optimiste) : '—' }}</span>
              <span class="chip">Normal : {{ forecast.scenarios.normal !== null && forecast.scenarios.normal !== undefined ? fmtEur(forecast.scenarios.normal) : '—' }}</span>
              <span class="chip">Pessimiste : {{ forecast.scenarios.pessimiste !== null && forecast.scenarios.pessimiste !== undefined ? fmtEur(forecast.scenarios.pessimiste) : '—' }}</span>
            </div>
            <p class="hint">{{ forecast.hypotheses }}</p>
          </template>
        </template>
        <p v-else class="muted">Chargement des prévisions…</p>
      </div>

      <!-- Volet 10 : assistant IA projet (Ollama local) -->
      <div v-show="activeTab === 'assistant'" class="panel">
        <h4>Assistant IA du projet <span class="hint">— Ollama local, contexte LECTURE SEULE construit par le backend ; aucune donnée vers un service cloud</span></h4>
        <form class="form line-form" @submit.prevent="askAssistant">
          <input v-model="assistantQuestion" class="input" placeholder="Votre question (ex : Où en est le projet ? Y a-t-il des risques de dépassement ?)" maxlength="2000" required />
          <button class="btn btn-main small" :disabled="!assistantQuestion.trim() || assistantBusy">Demander</button>
        </form>
        <div v-if="assistantReply" class="assistant-reply">
          <p v-if="assistantHasError(assistantReply)" class="error-msg">{{ assistantReply.message.content }}</p>
          <p v-else class="reply-content">{{ assistantReply.message.content }}</p>
          <p class="hint">Conversation : {{ assistantReply.conversation.title ?? '—' }}</p>
        </div>
        <p v-else-if="assistantBusy" class="muted">L'assistant local réfléchit…</p>
      </div>

      <!-- Volet 11 : journal d'activité (traçabilité foyer) -->
      <div v-show="activeTab === 'journal'" class="panel">
        <h4>Journal d'activité <span class="hint">— qui a fait quoi, quand ; le journal survit à la suppression du projet</span></h4>
        <ul v-if="activityList.length > 0" class="simple-list">
          <li v-for="a in activityList" :key="a.id">
            <span class="date">{{ (a.created_at ?? '').slice(0, 16).replace('T', ' ') }}</span>
            <strong>{{ a.label }}</strong>
            <span class="muted">par {{ a.author ?? '—' }}</span>
          </li>
        </ul>
        <p v-else class="muted">Aucune activité enregistrée.</p>
      </div>
    </section>
  </div>
</template>

<style scoped>
.overview { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 14px; }
.stat { display: flex; flex-direction: column; gap: 4px; }
.stat .k { font-size: 0.78rem; color: var(--txt-2); text-transform: uppercase; letter-spacing: 0.04em; }
.stat .v { font-size: 1.5rem; font-weight: 800; }
.stat .s { font-size: 0.78rem; color: var(--txt-2); }
.chips { display: flex; flex-wrap: wrap; gap: 6px; }
.chip { padding: 3px 10px; border-radius: 999px; font-size: 0.75rem; font-weight: 600; background: var(--glass); border: 1px solid var(--glass-border); }
.filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 14px; }
.check { display: flex; align-items: center; gap: 6px; font-size: 0.82rem; color: var(--txt-2); }
.columns { display: grid; grid-template-columns: 340px 1fr; gap: 14px; align-items: start; }
@media (max-width: 900px) { .columns { grid-template-columns: 1fr; } }
.two { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.projects { display: flex; flex-direction: column; gap: 12px; }
.empty { color: var(--txt-2); }
.project .phead { display: flex; align-items: center; gap: 8px; }
.project h3 { margin: 0; font-size: 1.02rem; }
.dot { width: 12px; height: 12px; border-radius: 999px; flex: none; }
.meta { font-size: 0.8rem; color: var(--txt-2); margin: 6px 0; }
.badge { padding: 2px 10px; border-radius: 999px; font-size: 0.72rem; font-weight: 700; background: var(--glass); border: 1px solid var(--glass-border); }
.badge.st-planifie, .chip.st-planifie { color: #7dd3fc; }
.badge.st-en_cours, .chip.st-en_cours { color: #86efac; }
.badge.st-archive, .chip.st-archive { color: #9ca3af; }
.badge.st-termine, .chip.st-termine { color: #c4b5fd; }
.progress-row { display: flex; align-items: center; gap: 10px; margin: 8px 0; }
.bar { flex: 1; height: 8px; border-radius: 999px; background: var(--glass); overflow: hidden; }
.fill { height: 100%; border-radius: 999px; background: var(--grad-main); transition: width 0.3s; }
.fill.warn { background: linear-gradient(90deg, #f59e0b, #ef4444); }
.pct { font-size: 0.8rem; font-weight: 700; }
.late { font-size: 0.75rem; color: #fca5a5; font-weight: 600; }
.budget-row { display: flex; justify-content: space-between; gap: 10px; font-size: 0.82rem; color: var(--txt-2); margin-bottom: 8px; }
.alert-none { color: var(--txt-2); }
.alert-seuil_50, .alert-seuil_75, .alert-seuil_90 { color: #fbbf24; font-weight: 600; }
.alert-depassé { color: #fca5a5; font-weight: 700; }
.actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.slim { width: auto; min-width: 120px; padding: 6px 10px; font-size: 0.8rem; }
.danger { color: #fca5a5; }
.small { padding: 4px 10px; font-size: 0.78rem; }
.project.active { border-color: var(--grad-main); }
.detail { margin-top: 14px; }
.task-form { display: grid; gap: 8px; margin-bottom: 12px; }
.tasks { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 10px; }
.task { border: 1px solid var(--glass-border); border-radius: 12px; padding: 10px; background: var(--glass); }
.trow { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.check-inline { width: auto; }
.milestone { color: #c4b5fd; }
.strike { text-decoration: line-through; opacity: 0.7; }
.badge.tk-fait { color: #86efac; }
.badge.tk-en_cours { color: #7dd3fc; }
.due { font-size: 0.75rem; color: var(--txt-2); }
.due.past { color: #fca5a5; font-weight: 700; }
.comments { margin: 8px 0 0 24px; display: flex; flex-direction: column; gap: 4px; }
.comment { font-size: 0.8rem; color: var(--txt-2); margin: 0; }
.comment .when { opacity: 0.7; }
.comment-form { display: flex; gap: 8px; margin: 8px 0 0 24px; }
.comment-form .input { flex: 1; }
/* §4A ressources projet : onglets + panneaux */
.tabs { display: flex; flex-wrap: wrap; gap: 6px; margin: 10px 0 14px; border-bottom: 1px solid var(--glass-border); padding-bottom: 8px; }
.tab { padding: 6px 14px; border-radius: 999px; border: 1px solid var(--glass-border); background: transparent; color: var(--txt-2); font-size: 0.8rem; font-weight: 600; cursor: pointer; transition: 0.15s; }
.tab:hover { background: var(--glass); }
.tab.active { background: var(--grad-main); color: #fff; border-color: transparent; }
.tab-count { opacity: 0.75; font-weight: 400; }
.panel h4 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.06em; color: var(--txt-3); margin: 14px 0 8px; }
.panel h4:first-child { margin-top: 0; }
.hint { font-size: 0.75rem; color: var(--txt-3); font-weight: 400; text-transform: none; letter-spacing: 0; }
.three { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; }
.line-form { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 10px; }
.line-form .input { flex: 1 1 140px; min-width: 120px; }
.table { width: 100%; border-collapse: collapse; font-size: 0.82rem; margin-bottom: 10px; }
.table th { text-align: left; padding: 6px 8px; color: var(--txt-3); font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 1px solid var(--glass-border); }
.table td { padding: 6px 8px; border-bottom: 1px solid var(--glass-border); }
.table tr.over td { color: #fca5a5; }
.row-actions { display: flex; gap: 6px; }
.budget-totals { font-size: 0.82rem; color: var(--txt-2); margin: 8px 0; }
.simple-list { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 6px; }
.simple-list li { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-size: 0.82rem; padding: 6px 0; border-bottom: 1px solid var(--glass-border); }
.muted { color: var(--txt-3); font-size: 0.8rem; }
.date { color: var(--txt-3); font-size: 0.75rem; white-space: nowrap; }
.up { color: var(--green); }
.down { color: var(--red); }
.planning-chips { margin-bottom: 10px; }
.chip.late { color: #fca5a5; border-color: #fca5a5; }
.reminders li { color: #fbbf24; }
.gantt { display: flex; flex-direction: column; gap: 6px; margin: 10px 0; }
.gantt-row { display: grid; grid-template-columns: 180px 1fr 160px; gap: 10px; align-items: center; font-size: 0.78rem; }
.gantt-label { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.gantt-track { position: relative; height: 14px; border-radius: 999px; background: var(--glass); overflow: hidden; }
.gantt-bar { position: absolute; top: 0; height: 100%; border-radius: 999px; background: var(--grad-main); opacity: 0.85; }
.gantt-bar.late { background: linear-gradient(90deg, #f59e0b, #ef4444); }
.gantt-bar.done { background: #86efac; }
.gantt-dates { color: var(--txt-3); font-size: 0.72rem; white-space: nowrap; }
.forecast-main { font-size: 1rem; margin: 10px 0; }
.scenarios { margin-top: 6px; }
.assistant-reply { margin-top: 10px; padding: 10px; border: 1px solid var(--glass-border); border-radius: 12px; background: var(--glass); }
.reply-content { font-size: 0.88rem; white-space: pre-wrap; margin: 0 0 6px; }
/* Dossiers (§4A volet 8) */
.folder-bar { margin-bottom: 10px; }
.folder-chip { display: inline-flex; gap: 6px; align-items: center; }
.folder-del { background: transparent; border: none; color: #fca5a5; cursor: pointer; font-size: 0.7rem; padding: 0 2px; }
/* Calendrier mensuel (§4A volet 6) */
.calendar { margin: 10px 0 14px; }
.cal-head { display: flex; gap: 8px; align-items: center; margin-bottom: 8px; }
.cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; }
.cal-weekday { font-size: 0.7rem; color: var(--txt-3); text-transform: uppercase; text-align: center; padding: 4px 0; }
.cal-cell { min-height: 64px; border: 1px solid var(--glass-border); border-radius: 8px; padding: 4px; background: var(--glass); display: flex; flex-direction: column; gap: 2px; }
.cal-cell.blank { visibility: hidden; }
.cal-cell.today { border-color: var(--grad-main); }
.cal-day { font-size: 0.72rem; color: var(--txt-3); }
.cal-task { font-size: 0.68rem; padding: 1px 4px; border-radius: 4px; background: var(--glass-border); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cal-task.done { text-decoration: line-through; opacity: 0.6; color: #86efac; }
.cal-task.late { background: rgba(239, 68, 68, 0.25); color: #fca5a5; font-weight: 600; }
@media (max-width: 900px) { .three { grid-template-columns: 1fr; } .gantt-row { grid-template-columns: 1fr; } .gantt-dates { display: none; } }
</style>
