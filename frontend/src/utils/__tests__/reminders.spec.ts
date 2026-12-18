import { describe, expect, it } from 'vitest'
import { formatReminder, formatReminderShort, normalizeReminders } from '../reminders'

describe('formatReminder', () => {
  it('usa singular y plural', () => {
    expect(formatReminder({ amount: 1, unit: 'hours' })).toBe('1 hora antes')
    expect(formatReminder({ amount: 15, unit: 'minutes' })).toBe('15 minutos antes')
    expect(formatReminder({ amount: 2, unit: 'days' })).toBe('2 días antes')
    expect(formatReminder({ amount: 1, unit: 'months' })).toBe('1 mes antes')
    expect(formatReminder({ amount: 3, unit: 'months' })).toBe('3 meses antes')
  })

  it('el aviso 0 depende de si la tarea tiene hora', () => {
    expect(formatReminder({ amount: 0, unit: 'minutes' })).toBe('A la hora de inicio')
    expect(formatReminder({ amount: 0, unit: 'minutes' }, true)).toBe('El mismo día a las 9 AM')
  })
})

describe('formatReminderShort', () => {
  it('abrevia las unidades', () => {
    expect(formatReminderShort({ amount: 0, unit: 'minutes' })).toBe('Al empezar')
    expect(formatReminderShort({ amount: 30, unit: 'minutes' })).toBe('30 min')
    expect(formatReminderShort({ amount: 1, unit: 'weeks' })).toBe('1 sem')
    expect(formatReminderShort({ amount: 2, unit: 'months' })).toBe('2 meses')
  })
})

describe('normalizeReminders', () => {
  it('ordena por antelación y quita repetidos', () => {
    expect(
      normalizeReminders([
        { amount: 1, unit: 'days' },
        { amount: 0, unit: 'hours' },
        { amount: 90, unit: 'minutes' },
        { amount: 1, unit: 'days' },
        { amount: 0, unit: 'minutes' },
      ]),
    ).toEqual([
      { amount: 0, unit: 'minutes' },
      { amount: 90, unit: 'minutes' },
      { amount: 1, unit: 'days' },
    ])
  })
})
