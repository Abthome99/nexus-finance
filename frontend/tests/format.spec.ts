import { describe, expect, it } from 'vitest'
import { fmtEur, pctTone, typeLabel } from '../src/utils/format'

/** Intl fr-FR utilise U+202F (espace fine) — on normalise pour des assertions stables. */
function norm(s: string): string {
  return s.replace(/[\u00a0\u202f]/g, ' ')
}

describe('fmtEur — formatage monétaire français', () => {
  it('formate une chaîne décimale en euros', () => {
    expect(norm(fmtEur('2500.75'))).toBe('2 500,75 €')
  })
  it('gère zéro et les nombres (2 décimales, convention fr-FR)', () => {
    expect(norm(fmtEur(0))).toBe('0,00 €')
    expect(norm(fmtEur('0'))).toBe('0,00 €')
    expect(norm(fmtEur('1234.5'))).toBe('1 234,50 €')
  })
  it('retourne un tiret sur donnée non numérique (jamais d\'invention)', () => {
    expect(fmtEur('nimportequoi')).toBe('—')
    expect(fmtEur(Number.NaN)).toBe('—')
  })
})

describe('pctTone — seuils d\'alerte (75/90/dépassement)', () => {
  it('ok sous 90, warn à 90+, over à 100+', () => {
    expect(pctTone('50')).toBe('ok')
    expect(pctTone('89.99')).toBe('ok')
    expect(pctTone('90')).toBe('warn')
    expect(pctTone('95')).toBe('warn')
    expect(pctTone('100')).toBe('over')
    expect(pctTone('142.5')).toBe('over')
  })
  it('valeur non numérique → ok (pas de faux signal)', () => {
    expect(pctTone('???')).toBe('ok')
  })
})

describe('typeLabel — libellés français des types métier', () => {
  it('traduit les types connus', () => {
    expect(typeLabel('revenu')).toBe('Revenu')
    expect(typeLabel('depense')).toBe('Dépense')
    expect(typeLabel('virement')).toBe('Virement interne')
    expect(typeLabel('pret_immobilier')).toBe('Prêt immobilier')
  })
  it('laisse le type inconnu tel quel (honnêteté)', () => {
    expect(typeLabel('type_inexistant')).toBe('type_inexistant')
  })
})