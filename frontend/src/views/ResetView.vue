<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '@/api'
import { messageOf } from '@/api/client'
import NewPassword from '@/components/NewPassword.vue'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const auth = useAuthStore()
const code = computed(() => route.hash.slice(1))
const busy = ref(false)
const error = ref('')
const email = ref('')

async function save(password: string) {
  busy.value = true
  error.value = ''
  try {
    const account = await api.resetPassword(code.value, password)
    auth.forget() // whoever was signed in here before
    email.value = account.email
  } catch (e) {
    error.value = messageOf(e)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="flex min-h-screen items-center justify-center px-4">
    <div class="card w-full max-w-md space-y-5">
      <h1 class="text-center text-2xl font-bold">Choose a new password</h1>
      <p v-if="error" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
      <template v-if="email">
        <p role="status" class="rounded-lg bg-green-50 p-3 text-sm text-green-800">Your new password is set. Sign in with <strong class="wrap-anywhere">{{ email }}</strong>.</p>
        <router-link to="/login" class="button button-primary w-full">Sign in</router-link>
      </template>
      <p v-else-if="!code" class="text-sm">This link is not complete. Open the whole link that you got from your administrator.</p>
      <NewPassword v-else :busy="busy" button="Save password" @save="save" />
    </div>
  </div>
</template>
