import { describe, expect, it } from 'vitest'
import { asList } from '../src/api/client'

describe('asList — dépilepaginateur imbriqué / liste simple / enveloppe data', () => {
  it('retourne un tableau simple tel quel', () => {
    expect(asList([{ id: 1 }, { id: 2 }])).toEqual([{ id: 1 }, { id: 2 }])
  })

  it('dépile le paginateur IMBRIQUÉ de Laravel ({data:{data:[…]}}) — bug « totaux à 0 » d\'autrefois', () => {
    const paginator = { current_page: 1, data: { current_page: 1, data: [{ id: 'a' }, { id: 'b' }], per_page: 50 } }
    const result = asList<{ id: string }>(paginator)
    expect(result).toHaveLength(2)
    expect(result[0].id).toBe('a')
  })

  it('dépile l\'enveloppe {data:[…]} des endpoints non paginés', () => {
    expect(asList({ data: [{ id: 'x' }] })).toEqual([{ id: 'x' }])
  })

  it('retourne [] sur données vides/invalides (jamais d\'exception)', () => {
    expect(asList(null)).toEqual([])
    expect(asList(undefined)).toEqual([])
    expect(asList('nimportequoi')).toEqual([])
  })
})