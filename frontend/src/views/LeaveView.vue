<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue'
import { api } from '@/api'
import { messageOf } from '@/api/client'
import { useLoad } from '@/api/useLoad'
import ListState from '@/components/ListState.vue'
import PageButtons from '@/components/PageButtons.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { day, daysAgo, title } from '@/format'
import { useAuthStore } from '@/stores/auth'
import type { LeaveType } from '@/types'

const auth = useAuthStore()
const filter = reactive({ status: '', page: 1 })
const { value: list, loading, error, run } = useLoad(api.leaves)
const { value: forecast, error: forecastError, run: loadForecast } = useLoad(api.leaveForecast)
const load = () => run({ ...filter })

const types: LeaveType[] = ['annual', 'sick', 'personal', 'parental']
const empty = () => ({ type: 'annual' as LeaveType, start_date: '', end_date: '', reason: '' })
const form = ref(empty())
const formError = ref('')
const note = ref('')
const saving = ref(false)

async function submit() {
  saving.value = true
  formError.value = ''
  note.value = ''
  try {
    const leave = await api.createLeave(form.value)
    form.value = empty()
    note.value = `Request sent, ${leave.days} working ${leave.days === 1 ? 'day' : 'days'}.`
    await load()
  } catch (e) {
    formError.value = messageOf(e)
  } finally {
    saving.value = false
  }
}

const deciding = ref(0)
const decisionError = ref('')
async function decide(id: number, decision: 'approve' | 'reject') {
  deciding.value = id
  decisionError.value = ''
  try {
    await api.decideLeave(id, decision)
  } catch (e) {
    decisionError.value = messageOf(e)
  }
  await load() // also after an error: somebody else may have decided
  deciding.value = 0
}

watch(() => filter.status, () => ((filter.page = 1), load()))
onMounted(() => {
  void load()
  if (auth.isAdmin) void loadForecast()
})

function go(page: number) {
  filter.page = page
  void load()
}
</script>

<template>
  <div class="page">
    <h1>Leave</h1>

    <section v-if="auth.isAdmin && (forecast || forecastError)" class="card">
      <h2>Next month</h2>
      <p v-if="forecastError" class="mt-1 text-gray-600">{{ forecastError }}</p>
      <p v-else-if="forecast" class="mt-1">
        About <strong>{{ forecast.predicted_days }} leave days</strong> in the company, if the last twelve months continue
        ({{ forecast.months.map((m) => m.days).join(', ') }}).
      </p>
    </section>

    <section v-if="auth.user?.employee_id" class="card">
      <h2>Ask for leave</h2>
      <form class="mt-4 grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_2fr_auto]" @submit.prevent="submit">
        <div class="field">
          <label for="type">Type</label>
          <select id="type" v-model="form.type" class="input"><option v-for="t in types" :key="t" :value="t">{{ title(t) }}</option></select>
        </div>
        <div class="field">
          <label for="start">First day</label>
          <input id="start" v-model="form.start_date" type="date" class="input" required :min="form.type === 'sick' ? daysAgo(30) : day(new Date())" />
        </div>
        <div class="field"><label for="end">Last day</label><input id="end" v-model="form.end_date" type="date" class="input" required :min="form.start_date" /></div>
        <div class="field"><label for="reason">Reason</label><input id="reason" v-model="form.reason" class="input" required maxlength="1000" /></div>
        <button type="submit" class="button button-primary" :disabled="saving">Send request</button>
      </form>
      <p v-if="formError" role="alert" class="mt-3 text-sm text-red-700">{{ formError }}</p>
      <p v-if="note" role="status" class="mt-3 text-sm text-green-800">{{ note }}</p>
    </section>

    <section class="rounded-lg bg-white shadow">
      <div class="flex flex-wrap items-center justify-between gap-3 p-4">
        <h2>Requests</h2>
        <select v-model="filter.status" class="input w-auto!" aria-label="Status">
          <option value="">All</option>
          <option v-for="s in ['pending', 'approved', 'rejected']" :key="s" :value="s">{{ title(s) }}</option>
        </select>
      </div>
      <p v-if="decisionError" role="alert" class="px-4 pb-3 text-sm text-red-700">{{ decisionError }}</p>
      <ul v-if="list?.data.length && !error" class="divide-y divide-gray-200 border-t border-gray-200">
        <li v-for="l in list.data" :key="l.id" class="grid gap-x-4 gap-y-1 p-4 text-sm sm:grid-cols-[12rem_1fr_auto] sm:items-center">
          <span class="font-medium">{{ l.employee.name }}</span>
          <span>
            {{ title(l.type) }}, {{ l.start_date }}{{ l.end_date === l.start_date ? '' : ` to ${l.end_date}` }}, {{ l.days }}
            {{ l.days === 1 ? 'day' : 'days' }}
            <span class="block break-words text-gray-600">{{ l.reason }}</span>
          </span>
          <span v-if="l.can_decide" class="mt-2 flex gap-2 sm:mt-0">
            <button type="button" class="button" :disabled="deciding > 0" @click="decide(l.id, 'approve')">Approve</button>
            <button type="button" class="button" :disabled="deciding > 0" @click="decide(l.id, 'reject')">Reject</button>
          </span>
          <span v-else class="sm:text-right"><StatusBadge :status="l.status" /><span v-if="l.decided_by" class="block text-gray-600">by {{ l.decided_by }}</span></span>
        </li>
      </ul>
      <ListState :loading="loading" :error="error" :empty="!list?.data.length" empty-text="No leave requests." />
      <PageButtons v-if="list?.data.length && !error" :meta="list.meta" @go="go" />
    </section>
  </div>
</template>
