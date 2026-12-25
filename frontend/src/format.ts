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

/** Laravel sends an empty list instead of an empty object. */
export function entries(value: Record<string, number> | []): [string, number][] {
  return Array.isArray(value) ? [] : Object.entries(value)
}
