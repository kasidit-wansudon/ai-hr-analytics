<script setup lang="ts">
import { ref } from 'vue'
import { api } from '@/api'
import { messageOf } from '@/api/client'
import NewPassword from '@/components/NewPassword.vue'

const current = ref('')
const busy = ref(false)
const error = ref('')
const done = ref(false)

async function save(password: string) {
  busy.value = true
  error.value = ''
  try {
    await api.changePassword(current.value, password)
    done.value = true
  } catch (e) {
    error.value = messageOf(e)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="page max-w-xl!">
    <h1>Change password</h1>
    <p v-if="error" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
    <p v-if="done" role="status" class="rounded-lg bg-green-50 p-3 text-sm text-green-800">
      Your password is changed. You stay signed in here; all your other sessions have ended.
    </p>
    <div v-else class="card">
      <NewPassword :busy="busy" button="Change password" @save="save">
        <div class="field">
          <label for="current">Current password</label>
          <input id="current" v-model="current" class="input" type="password" required autocomplete="current-password" />
        </div>
      </NewPassword>
      <p class="mt-4 text-sm text-gray-600">All your other sessions end when you change it.</p>
    </div>
  </div>
</template>
