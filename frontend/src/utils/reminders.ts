import type { ReminderUnit, TaskReminder } from '@/types/api'

/** Máximo de avisos por tarea (igual que la API) */
export const MAX_REMINDERS = 5

/** Máximo por unidad (igual que la API): como mucho, un año antes */
export const REMINDER_UNIT_MAX: Record<ReminderUnit, number> = {
  minutes: 999,
  hours: 999,
  days: 365,
  weeks: 52,
  months: 12,
}

export const REMINDER_UNITS: ReminderUnit[] = ['minutes', 'hours', 'days', 'weeks', 'months']

const UNIT_NAMES: Record<ReminderUnit, [singular: string, plural: string, short: string]> = {
  minutes: ['minuto', 'minutos', 'min'],
  hours: ['hora', 'horas', 'h'],
  days: ['día', 'días', 'd'],
  weeks: ['semana', 'semanas', 'sem'],
  months: ['mes', 'meses', 'mes'],
}

/** Atajos del selector de avisos */
export const REMINDER_PRESETS: TaskReminder[] = [
  { amount: 0, unit: 'minutes' },
  { amount: 5, unit: 'minutes' },
  { amount: 15, unit: 'minutes' },
  { amount: 30, unit: 'minutes' },
  { amount: 1, unit: 'hours' },
  { amount: 2, unit: 'hours' },
  { amount: 1, unit: 'days' },
  { amount: 2, unit: 'days' },
  { amount: 1, unit: 'weeks' },
  { amount: 1, unit: 'months' },
]

/** Hora desde la que cuentan los avisos de las tareas de todo el día */
export const ALL_DAY_REMINDER_TIME = '09:00'

export function unitName(unit: ReminderUnit, amount: number): string {
  const [singular, plural] = UNIT_NAMES[unit]
  return amount === 1 ? singular : plural
}

/** "15 minutos antes", "1 día antes", "A la hora de inicio" */
export function formatReminder({ amount, unit }: TaskReminder, allDay = false): string {
  if (amount === 0) return allDay ? 'El mismo día a las 9 AM' : 'A la hora de inicio'
  return `${amount} ${unitName(unit, amount)} antes`
}

/** Versión corta para los atajos: "Al empezar", "15 min", "1 h", "2 d", "1 sem", "1 mes" */
export function formatReminderShort({ amount, unit }: TaskReminder): string {
  if (amount === 0) return 'Al empezar'
  if (unit === 'months') return `${amount} ${amount === 1 ? 'mes' : 'meses'}`
  return `${amount} ${UNIT_NAMES[unit][2]}`
}

/** Duración aproximada en minutos, para ordenar */
export function reminderMinutes({ amount, unit }: TaskReminder): number {
  const factor: Record<ReminderUnit, number> = { minutes: 1, hours: 60, days: 1440, weeks: 10080, months: 43200 }
  return amount * factor[unit]
}

export function sameReminder(a: TaskReminder, b: TaskReminder): boolean {
  return (a.amount === 0 && b.amount === 0) || (a.amount === b.amount && a.unit === b.unit)
}

/** Ordena de menor a mayor antelación y quita repetidos */
export function normalizeReminders(reminders: TaskReminder[]): TaskReminder[] {
  return [...reminders]
    .map((r) => (r.amount === 0 ? { amount: 0, unit: 'minutes' as const } : r))
    .filter((r, i, list) => list.findIndex((other) => sameReminder(other, r)) === i)
    .sort((a, b) => reminderMinutes(a) - reminderMinutes(b))
}
