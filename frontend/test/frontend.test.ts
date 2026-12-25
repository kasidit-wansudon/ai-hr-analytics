import { AxiosError, type AxiosResponse } from 'axios'
import { afterEach, expect, test, vi } from 'vitest'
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

test('format', () => {
  expect(format.day(new Date(2026, 0, 5, 23, 59))).toBe('2026-01-05')
  expect(format.daysAgo(5, new Date(2026, 2, 3))).toBe('2026-02-26')
  expect(format.percent(null)).toBe('-')
  expect(format.entries([])).toEqual([])
  expect(format.factor('dept_sales')).toBe('Department')
  expect(format.factor('absence_rate')).toBe('Absences in the last 90 days')
})
