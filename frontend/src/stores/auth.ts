import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { api } from '@/api'
import { token } from '@/api/client'
import type { User } from '@/types'

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)
  const isAdmin = computed(() => user.value?.role === 'admin')

  async function login(email: string, password: string) {
    const answer = await api.login(email, password)
    token.set(answer.token)
    user.value = answer.user
  }

  function forget() {
    token.clear()
    user.value = null
  }

  async function logout() {
    try {
      await api.logout()
    } catch {
      // Without the server the token stays valid there until it expires, but it is gone here.
    }
    forget()
  }

  /** Loads the user once after the page was opened with a saved token. */
  async function restore(): Promise<boolean> {
    if (user.value) return true
    if (!token.get()) return false
    user.value = await api.me()
    return true
  }

  async function reload() {
    user.value = await api.me()
  }

  return { user, isAdmin, login, logout, forget, restore, reload }
})
