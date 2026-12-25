import axios, { AxiosError } from 'axios'

const tokenKey = 'auth_token'

export const token = {
  get: () => localStorage.getItem(tokenKey),
  set: (value: string) => localStorage.setItem(tokenKey, value),
  clear: () => localStorage.removeItem(tokenKey),
}

/** Is called when the server does not accept the token any more. */
export const session = { onExpired: () => {} }

export const client = axios.create({ baseURL: '/api', headers: { Accept: 'application/json' } })

client.interceptors.request.use((config) => {
  const value = token.get()
  if (value) config.headers.Authorization = `Bearer ${value}`
  // Laravel reads an empty text as a filter for nothing.
  if (config.params) {
    config.params = Object.fromEntries(
      Object.entries(config.params).filter(([, v]) => v !== '' && v !== null && v !== undefined),
    )
  }
  return config
})

client.interceptors.response.use(undefined, (error: AxiosError) => {
  if (error.response?.status === 401 && token.get()) {
    token.clear()
    session.onExpired()
  }
  return Promise.reject(error)
})

/** The message of the server, or one that says what happened. */
export function messageOf(error: unknown): string {
  if (!axios.isAxiosError(error)) return 'Something went wrong. Please try again.'
  if (!error.response) return 'The server cannot be reached.'
  const body: unknown = error.response.data
  if (body && typeof body === 'object') {
    const { errors, message } = body as { errors?: Record<string, string[]>; message?: string }
    if (errors) return Object.values(errors).flat().join(' ')
    if (message?.startsWith('No query results')) return 'This record does not exist.'
    if (message && error.response.status < 500) return message
    if (message && error.response.status === 503) return message
  }
  return `The server could not do this (status ${error.response.status}).`
}
