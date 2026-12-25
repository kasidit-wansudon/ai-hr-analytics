<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/api'
import { messageOf } from '@/api/client'
import ListState from '@/components/ListState.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { changes, dateTime, resetLink, title } from '@/format'
import { useAuthStore } from '@/stores/auth'
import type { Account, FreeEmployee, ResetCode, Role } from '@/types'

const props = defineProps<{ id: number }>()
const router = useRouter()
const auth = useAuthStore()
const roles: Role[] = ['employee', 'manager', 'admin']

const account = ref<Account | null>(null)
const employees = ref<FreeEmployee[]>([])
const form = ref({ name: '', email: '', role: 'employee' as Role, employee_id: null as number | null })
const reset = ref<ResetCode | null>(null)
const note = ref({ text: '', bad: false })
const busy = ref(false)
const link = computed(() => (reset.value ? resetLink(window.location.origin, reset.value.code) : ''))

const fields = ({ name, email, role, employee }: Account) => ({ name, email, role, employee_id: employee?.id ?? null })

async function show(value: Account) {
  account.value = value
  form.value = fields(value)
  employees.value = await api.employeesWithoutAccount()
}

async function act(action: () => Promise<string>) {
  busy.value = true
  note.value = { text: '', bad: false }
  try {
    note.value = { text: await action(), bad: false }
  } catch (e) {
    note.value = { text: messageOf(e), bad: true }
  } finally {
    busy.value = false
  }
}

const save = () =>
  act(async () => {
    const before = fields(account.value!)
    // Only what was changed here: another admin may have corrected the rest since this page was opened.
    const saved = await api.updateAccount(props.id, changes(before, form.value))
    if (saved.is_self) {
      await auth.reload() // the own menu and pages depend on it
      if (!auth.isAdmin) return (await router.push('/'), '')
    }
    await show(saved)
    if (saved.email === before.email) return 'Saved.'
    if (saved.is_self) return `Saved. From now on you sign in with ${saved.email}.`
    return `Saved. From now on ${saved.name} signs in with ${saved.email}, and the password stays the same. Tell ${saved.name} about it, because no e-mail is sent.`
  })

const switchTo = (is_active: boolean) =>
  act(async () => {
    await show(await api.updateAccount(props.id, { is_active }))
    if (!is_active) reset.value = null
    return is_active ? 'The account is on again.' : 'The account is off and all its sessions have ended.'
  })

const makeLink = () =>
  act(async () => {
    reset.value = await api.makeResetCode(props.id)
    return ''
  })

async function copy() {
  try {
    await navigator.clipboard.writeText(link.value)
    note.value = { text: 'Copied.', bad: false }
  } catch {
    note.value = { text: 'The browser did not allow to copy. Select the link instead.', bad: true }
  }
}

onMounted(() => act(async () => (await show(await api.account(props.id)), '')))
</script>

<template>
  <div class="page max-w-3xl!">
    <router-link to="/accounts" class="inline-flex min-h-11 items-center text-sm text-indigo-700 hover:underline">All accounts</router-link>
    <ListState v-if="!account" :loading="busy" :error="note.text" :empty="true" empty-text="" />
    <template v-else>
      <div>
        <h1>
          {{ account.name }}
          <StatusBadge v-if="!account.is_active" status="off" class="align-middle" />
          <StatusBadge v-else-if="account.employee?.has_left" status="left" class="align-middle" />
        </h1>
        <p class="break-all text-gray-600">{{ account.email }}</p>
      </div>
      <p v-if="note.text" :role="note.bad ? 'alert' : 'status'" class="rounded-lg p-3 text-sm" :class="note.bad ? 'bg-red-50 text-red-700' : 'bg-green-50 text-green-800'">{{ note.text }}</p>

      <form class="card grid gap-4 sm:grid-cols-2" @submit.prevent="save">
        <div class="field"><label for="name">Name</label><input id="name" v-model="form.name" class="input" required maxlength="255" autocomplete="off" /></div>
        <div class="field"><label for="mail">Email, for signing in</label><input id="mail" v-model="form.email" type="email" class="input" required maxlength="255" autocomplete="off" /></div>
        <div class="field">
          <label for="role">Role</label>
          <select id="role" v-model="form.role" class="input"><option v-for="r in roles" :key="r" :value="r">{{ title(r) }}</option></select>
        </div>
        <div class="field">
          <label for="employee">Employee</label>
          <select id="employee" v-model="form.employee_id" class="input" :disabled="account.employee?.has_left">
            <option :value="null">Nobody</option>
            <option v-if="account.employee" :value="account.employee.id">{{ account.employee.name }}</option>
            <option v-for="e in employees" :key="e.id" :value="e.id">{{ e.name }} ({{ e.code }})</option>
          </select>
        </div>
        <p class="text-sm text-gray-600 sm:col-span-2">
          An admin sees the company, a manager the own department without salaries, an employee the own record.
        </p>
        <div class="sm:col-span-2"><button type="submit" class="button button-primary" :disabled="busy">Save</button></div>
      </form>

      <section class="card">
        <h2>Password</h2>
        <p v-if="account.is_self" class="mt-1 text-sm">
          This is your own account. <router-link to="/password" class="text-indigo-700 hover:underline">Change password</router-link>
        </p>
        <p v-else-if="!account.is_active || account.employee?.has_left" class="mt-1 text-sm text-gray-600">This person cannot sign in.</p>
        <template v-else>
          <p class="mt-1 text-sm text-gray-600">
            Make a link with which {{ account.name }} chooses a new password. It works once and for one hour. Give it to nobody else.
          </p>
          <div v-if="reset" class="mt-4 space-y-3">
            <div class="field">
              <label for="link">Link, valid until {{ dateTime(reset.expires_at) }}. It is shown only now.</label>
              <input id="link" class="input" readonly :value="link" @focus="($event.target as HTMLInputElement).select()" />
            </div>
            <button type="button" class="button button-primary" @click="copy">Copy link</button>
          </div>
          <button type="button" class="button mt-4" :disabled="busy" @click="makeLink">{{ reset ? 'Make another link' : 'Make link' }}</button>
        </template>
      </section>

      <section class="card">
        <h2>Access</h2>
        <p v-if="account.is_self" class="mt-1 text-sm text-gray-600">You cannot switch off your own account.</p>
        <template v-else>
          <p class="mt-1 text-sm text-gray-600">
            {{ account.is_active ? 'Switching the account off ends all its sessions at once. The records stay.' : 'Nobody can sign in with this account.' }}
          </p>
          <button type="button" class="button mt-4" :disabled="busy" @click="switchTo(!account.is_active)">
            {{ account.is_active ? 'Switch off' : 'Switch on' }}
          </button>
        </template>
      </section>
    </template>
  </div>
</template>
