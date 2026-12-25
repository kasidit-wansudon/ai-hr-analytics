import type { LogEntry } from '@/types'

export const title = (text: string): string => text.charAt(0).toUpperCase() + text.slice(1).replaceAll('_', ' ')

export const percent = (value: number | null): string => (value === null ? '-' : `${value}%`)

/** "2026-03-01" for a local date; toISOString would give the day of UTC. */
export function day(date: Date): string {
  const two = (n: number) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${two(date.getMonth() + 1)}-${two(date.getDate())}`
}

export function daysAgo(days: number, from = new Date()): string {
  return day(new Date(from.getFullYear(), from.getMonth(), from.getDate() - days))
}

/** The fields of a form that differ from what was loaded. */
export function changes<T extends object>(before: T, after: T): Partial<T> {
  return Object.fromEntries(Object.entries(after).filter(([key, value]) => value !== before[key as keyof T])) as Partial<T>
}

/** Names of the factors that the scoring service returns. */
export function factor(name: string): string {
  const names: Record<string, string> = {
    tenure_months: 'Time in the company',
    salary: 'Salary',
    absence_rate: 'Absences in the last 90 days',
    performance_score: 'Performance',
    recent_leave_days: 'Leave in the last 90 days',
  }
  return names[name] ?? (name.startsWith('dept_') ? 'Department' : title(name))
}

/** One line for an entry of the log. */
export function describe({ action, details }: Pick<LogEntry, 'action' | 'details'>): string {
  const d = Array.isArray(details) ? {} : details
  const money = (value: unknown) => Number(value).toLocaleString('en-US')
  const recounted = d.recounted ? `, ${d.recounted} leave ${d.recounted === 1 ? 'request' : 'requests'} counted again` : ''
  switch (action) {
    case 'account.created':
      return `Account created as ${d.role}`
    case 'account.name':
      return `Name changed from ${d.from} to ${d.to}`
    case 'account.email':
      return `Address for signing in changed from ${d.from} to ${d.to}`
    case 'account.role':
      return `Role changed from ${d.from} to ${d.to}`
    case 'account.employee':
      if (d.from && d.to) return `Link moved from ${d.from} to ${d.to}`
      return d.to ? `Linked to ${d.to}` : `No longer linked to ${d.from}`
    case 'account.switched_off':
      return 'Account switched off'
    case 'account.switched_on':
      return 'Account switched on'
    case 'account.reset_link':
      return 'Link for a new password made'
    case 'account.password_reset':
      return 'New password chosen with a link'
    case 'account.password_changed':
      return 'Password changed'
    case 'employee.status':
      return `Status changed from ${d.from} to ${d.to}`
    case 'employee.deleted':
      return 'Employee deleted'
    case 'salary.set':
      return d.from === null ? `Yearly salary set to ${money(d.to)}` : `Yearly salary changed from ${money(d.from)} to ${money(d.to)}`
    case 'leave.approved':
    case 'leave.rejected':
      return `${title(String(d.type))} leave ${action.slice(6)}: ${d.start_date}${d.end_date === d.start_date ? '' : ` to ${d.end_date}`}, ${d.days} ${d.days === 1 ? 'day' : 'days'}`
    case 'holiday.added':
      return `Holiday added on ${d.date}${recounted}`
    case 'holiday.removed':
      return `Holiday on ${d.date} removed${recounted}`
    default:
      return title(action.replace('.', ' '))
  }
}

export const dateTime = (iso: string): string => {
  const date = new Date(iso)
  return `${day(date)} ${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`
}

/** The code stands behind the #, which browsers never send to a server. */
export const resetLink = (origin: string, code: string): string => `${origin}/reset#${code}`

/** Laravel sends an empty list instead of an empty object. */
export function entries(value: Record<string, number> | []): [string, number][] {
  return Array.isArray(value) ? [] : Object.entries(value)
}
