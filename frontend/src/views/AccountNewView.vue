<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/api'
import { messageOf } from '@/api/client'
import { title } from '@/format'
import type { FreeEmployee, Role } from '@/types'

const router = useRouter()
const roles: Role[] = ['employee', 'manager', 'admin']
const employees = ref<FreeEmployee[]>([])
const form = ref({ name: '', email: '', role: 'employee' as Role, employee_id: null as number | null })
const ready = ref(false)
const saving = ref(false)
const error = ref('')

onMounted(async () => {
  try {
    employees.value = await api.employeesWithoutAccount()
    ready.value = true
  } catch (e) {
    error.value = messageOf(e)
  }
})

// Name and address follow the employee, unless something else was typed.
watch(() => form.value.employee_id, (now, before) => {
  const find = (id: number | null) => employees.value.find((e) => e.id === id)
  for (const field of ['name', 'email'] as const) {
    if (form.value[field] === (find(before)?.[field] ?? '')) form.value[field] = find(now)?.[field] ?? ''
  }
})

async function save() {
  saving.value = true
  error.value = ''
  try {
    const account = await api.createAccount(form.value)
    await router.push(`/accounts/${account.id}`)
  } catch (e) {
    error.value = messageOf(e)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="page max-w-3xl!">
    <h1>New account</h1>
    <p v-if="error" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
    <form v-if="ready" class="card grid gap-4 sm:grid-cols-2" @submit.prevent="save">
      <div class="field">
        <label for="employee">Employee</label>
        <select id="employee" v-model="form.employee_id" class="input">
          <option :value="null">Nobody</option>
          <option v-for="e in employees" :key="e.id" :value="e.id">{{ e.name }} ({{ e.code }})</option>
        </select>
      </div>
      <div class="field">
        <label for="role">Role</label>
        <select id="role" v-model="form.role" class="input"><option v-for="r in roles" :key="r" :value="r">{{ title(r) }}</option></select>
      </div>
      <div class="field"><label for="name">Name</label><input id="name" v-model="form.name" class="input" required maxlength="255" autocomplete="off" /></div>
      <div class="field"><label for="mail">Email</label><input id="mail" v-model="form.email" type="email" class="input" required maxlength="255" autocomplete="off" /></div>
      <p class="text-sm text-gray-600 sm:col-span-2">
        The account has no password yet. On the next page you make a link with which the person chooses one.
      </p>
      <div class="flex gap-3 sm:col-span-2">
        <button type="submit" class="button button-primary" :disabled="saving">Create account</button>
        <router-link to="/accounts" class="button">Cancel</router-link>
      </div>
    </form>
  </div>
</template>
