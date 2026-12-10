import { describe, expect, it } from 'vitest'

import { draftOf, emptyDraft, valueOf } from '../conditionValue'

describe('valueOf', () => {
  it('turns what was typed into the value the operator expects', () => {
    expect(valueOf('none', 'enum', emptyDraft())).toBeNull()
    expect(valueOf('single', 'enum', { ...emptyDraft(), single: 'female' })).toBe('female')
    expect(valueOf('single', 'number', { ...emptyDraft(), single: '30' })).toBe(30)
    expect(valueOf('single', 'date', { ...emptyDraft(), single: '2026-01-31' })).toBe('2026-01-31')
    expect(valueOf('list', 'enum', { ...emptyDraft(), list: ['gold', 'platinum'] })).toEqual([
      'gold',
      'platinum',
    ])
    expect(valueOf('range', 'number', { ...emptyDraft(), from: '25', to: '40' })).toEqual([25, 40])
    expect(valueOf('days', 'date', { ...emptyDraft(), days: '14' })).toBe(14)
  })

  it('sends a blank input as null so the server names what is missing', () => {
    expect(valueOf('single', 'number', emptyDraft())).toBeNull()
    expect(valueOf('range', 'number', { ...emptyDraft(), from: '25' })).toEqual([25, null])
    expect(valueOf('days', 'date', emptyDraft())).toBeNull()
  })
})

describe('draftOf', () => {
  it('fills the inputs from a saved condition', () => {
    expect(draftOf({ field: 'age', operator: 'between', value: [25, 40] })).toMatchObject({
      from: '25',
      to: '40',
    })
    expect(draftOf({ field: 'gender', operator: 'in', value: ['female'] }).list).toEqual(['female'])
    expect(draftOf({ field: 'age', operator: 'gt', value: 30 }).single).toBe('30')
    expect(draftOf({ field: 'last_login_at', operator: 'within_last_days', value: 7 }).days).toBe(
      '7',
    )
    expect(draftOf({ field: 'age', operator: 'is_null', value: null })).toEqual(emptyDraft())
  })
})
