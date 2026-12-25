import { AxiosError, type AxiosResponse } from 'axios'
import { afterEach, expect, test, vi } from 'vitest'
import { api, type EmployeeForm } from '@/api'
import { client, messageOf, session, token } from '@/api/client'
import { useLoad } from '@/api/useLoad'
import * as format from '@/format'

const store = new Map<string, string>()
vi.stubGlobal('localStorage', {
  getItem: (k: string) => store.get(k) ?? null,
  setItem: (k: string, v: string) => store.set(k, v),
  removeItem: (k: string) => store.delete(k),
})
afterEach(() => store.clear())

const failure = (status: number, data: unknown) =>
  new AxiosError('failed', undefined, undefined, {}, { status, data } as AxiosResponse)

test('messages of the server reach the user, details of a crash do not', () => {
  expect(messageOf(failure(422, { message: 'x', errors: { email: ['Email is taken.'], salary: ['Too low.'] } }))).toBe('Email is taken. Too low.')
  expect(messageOf(failure(409, { message: 'Decided already.' }))).toBe('Decided already.')
  expect(messageOf(failure(404, { message: 'No query results for model [App\\Models\\User] 9' }))).toBe('This record does not exist.')
  expect(messageOf(failure(503, { message: 'The analysis service cannot be reached.' }))).toBe('The analysis service cannot be reached.')
  expect(messageOf(failure(500, { message: 'SQLSTATE[HY000]' }))).toBe('The server could not do this (status 500).')
  expect(messageOf(new AxiosError('Network Error'))).toBe('The server cannot be reached.')
})

test('requests carry the token and no empty filters', async () => {
  token.set('abc')
  let sent: { headers: Record<string, unknown>; params: unknown } | undefined
  client.defaults.adapter = async (config) => {
    sent = { headers: config.headers.toJSON(), params: config.params }
    return { data: {}, status: 200, statusText: '', headers: {}, config }
  }
  await client.get('/employees', { params: { search: '', status: 'active', page: 1, department_id: undefined } })
  expect(sent?.headers.Authorization).toBe('Bearer abc')
  expect(sent?.params).toEqual({ status: 'active', page: 1 })
})

test('an expired token ends the session, a wrong password does not', async () => {
  const expired = vi.spyOn(session, 'onExpired')
  client.defaults.adapter = async () => {
    throw failure(401, {})
  }
  await expect(client.post('/auth/login')).rejects.toThrow()
  expect(expired).not.toHaveBeenCalled()
  token.set('old')
  await expect(client.get('/employees')).rejects.toThrow()
  expect(expired).toHaveBeenCalledOnce()
  expect(token.get()).toBeNull()
})

test('a slow old answer does not replace a new one', async () => {
  const answers: ((v: string) => void)[] = []
  const { value, loading, run } = useLoad((_: string) => new Promise<string>((resolve) => answers.push(resolve)))
  const first = run('a')
  const second = run('ab')
  answers[1]!('new')
  await second
  answers[0]!('old')
  await first
  expect(value.value).toBe('new')
  expect(loading.value).toBe(false)
})

test('every entry of the log has a sentence', () => {
  const sentences: [string, Record<string, string | number | null> | [], string][] = [
    ['account.created', { role: 'manager' }, 'Account created as manager'],
    ['account.name', { from: 'Jane Do', to: 'Jane Doe' }, 'Name changed from Jane Do to Jane Doe'],
    ['account.email', { from: 'jane@example.com', to: 'doe@example.com' }, 'Address for signing in changed from jane@example.com to doe@example.com'],
    ['account.role', { from: 'employee', to: 'admin' }, 'Role changed from employee to admin'],
    ['account.employee', { from: null, to: 'Jane Doe' }, 'Linked to Jane Doe'],
    ['account.employee', { from: 'Jane Doe', to: null }, 'No longer linked to Jane Doe'],
    ['account.employee', { from: 'Jane Doe', to: 'Bob Smith' }, 'Link moved from Jane Doe to Bob Smith'],
    ['account.switched_off', [], 'Account switched off'],
    ['account.switched_on', [], 'Account switched on'],
    ['account.reset_link', [], 'Link for a new password made'],
    ['account.password_reset', [], 'New password chosen with a link'],
    ['account.password_changed', [], 'Password changed'],
    ['employee.status', { from: 'active', to: 'resigned' }, 'Status changed from active to resigned'],
    ['employee.deleted', [], 'Employee deleted'],
    ['salary.set', { from: null, to: 75000 }, 'Yearly salary set to 75,000'],
    ['salary.set', { from: 0, to: 80000.5 }, 'Yearly salary changed from 0 to 80,000.5'],
    ['leave.approved', { type: 'sick', start_date: '2026-03-09', end_date: '2026-03-10', days: 2 }, 'Sick leave approved: 2026-03-09 to 2026-03-10, 2 days'],
    ['leave.rejected', { type: 'annual', start_date: '2026-03-09', end_date: '2026-03-09', days: 1 }, 'Annual leave rejected: 2026-03-09, 1 day'],
    ['holiday.added', { date: '2026-03-11', recounted: 0 }, 'Holiday added on 2026-03-11'],
    ['holiday.removed', { date: '2026-03-11', recounted: 2 }, 'Holiday on 2026-03-11 removed, 2 leave requests counted again'],
  ]
  for (const [action, details, sentence] of sentences) expect(format.describe({ action, details })).toBe(sentence)
})

test('the code of a reset link never reaches a server log', () => {
  const link = new URL(format.resetLink('https://hr.example.com', 'secret'))
  expect(link.pathname + link.search).toBe('/reset')
  expect(link.hash).toBe('#secret')
})

test('format', () => {
  expect(format.day(new Date(2026, 0, 5, 23, 59))).toBe('2026-01-05')
  expect(format.daysAgo(5, new Date(2026, 2, 3))).toBe('2026-02-26')
  expect(format.percent(null)).toBe('-')
  expect(format.entries([])).toEqual([])
  expect(format.factor('dept_sales')).toBe('Department')
  expect(format.factor('absence_rate')).toBe('Absences in the last 90 days')
})

test('a form sends only what was changed in it', () => {
  const before = { name: 'Jane', email: 'old@example.com', role: 'employee', employee_id: 3 as number | null }
  expect(format.changes(before, { ...before, role: 'manager', employee_id: null })).toEqual({ role: 'manager', employee_id: null })
  expect(format.changes(before, { ...before })).toEqual({})
})

test('an employee form that was open for long does not undo what others changed', async () => {
  const loaded: EmployeeForm = {
    first_name: 'Jane', last_name: 'Doe', email: 'jane@example.com', phone: '', employee_code: 'E1', department_id: 1, position_id: 2,
    hire_date: '2024-01-15', salary: 72000, status: 'active',
  }
  const sent: unknown[] = []
  client.defaults.adapter = async (config) => {
    sent.push(JSON.parse(config.data))
    return { data: { data: {} }, status: 200, statusText: '', headers: {}, config }
  }
  await api.updateEmployee(3, loaded, { ...loaded, phone: '555' })
  await api.updateEmployee(3, loaded, { ...loaded, department_id: 5, position_id: 9 })
  expect(sent).toEqual([{ phone: '555' }, { department_id: 5, position_id: 9 }])
})
