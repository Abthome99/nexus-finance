/** Formatage monétaire français — montants reçus en chaînes décimales (jamais re-flottés côté calculs critiques). */
export function fmtEur(amount: string | number): string {
  const n = typeof amount === 'string' ? Number(amount) : amount
  if (!Number.isFinite(n)) return '—'
  return new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(n)
}

/** Couleur de progression selon le pourcentage (seuils projet : 75 / 90 / dépassement). */
export function pctTone(percent: string | number): 'ok' | 'warn' | 'over' {
  const p = Number(percent)
  if (!Number.isFinite(p)) return 'ok'
  if (p >= 100) return 'over'
  if (p >= 90) return 'warn'
  return 'ok'
}

/** Libellés français des types métier (API → UI). */
export const TYPE_LABELS: Record<string, string> = {
  revenu: 'Revenu',
  depense: 'Dépense',
  virement: 'Virement interne',
  remboursement: 'Remboursement',
  pret_immobilier: 'Prêt immobilier',
  credit_auto: 'Crédit auto',
  credit_conso: 'Crédit à la consommation',
  autre: 'Autre',
}

export function typeLabel(type: string): string {
  return TYPE_LABELS[type] ?? type
}