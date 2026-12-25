<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { messageOf } from '@/api/client'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const email = ref('')
const password = ref('')
const error = ref('')
const loading = ref(false)

async function login() {
  error.value = ''
  loading.value = true
  try {
    await auth.login(email.value, password.value)
    const next = route.query.next
    await router.push(typeof next === 'string' && /^\/(?!\/)/.test(next) ? next : '/')
  } catch (e) {
    error.value = messageOf(e)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="flex min-h-screen items-center justify-center px-4">
    <form class="card w-full max-w-md space-y-5" @submit.prevent="login">
      <div class="text-center">
        <img src="/icon.svg" alt="" width="56" height="56" class="mx-auto mb-4" />
        <h1 class="text-2xl font-bold">HR Analytics</h1>
      </div>
      <p v-if="error" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
      <div class="field">
        <label for="email">Email address</label>
        <input id="email" v-model="email" class="input" type="email" required autocomplete="email" />
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input id="password" v-model="password" class="input" type="password" required autocomplete="current-password" />
      </div>
      <button type="submit" class="button button-primary w-full" :disabled="loading">Sign in</button>
      <p class="text-center text-sm text-gray-600">Your administrator creates accounts and, if you have forgotten your password, a link for a new one.</p>
    </form>
  </div>
</template>
