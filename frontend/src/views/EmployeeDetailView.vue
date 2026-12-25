<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { api } from '@/api'
import { useLoad } from '@/api/useLoad'
import ListState from '@/components/ListState.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { entries, factor, title } from '@/format'
import { useAuthStore } from '@/stores/auth'

const props = defineProps<{ id: number }>()
const auth = useAuthStore()

const { value: answer, loading, error, run } = useLoad(api.employee)
const { value: risk, error: riskError, run: loadRisk } = useLoad(api.risk)
const { value: attendance, loading: loadingAttendance, error: attendanceError, run: loadAttendance } = useLoad(api.attendance)
const { value: leaves, loading: loadingLeaves, error: leavesError, run: loadLeaves } = useLoad(api.leaves)

onMounted(async () => {
  await run(props.id)
  if (!answer.value) return
  void loadAttendance({ employee_id: props.id, per_page: 7 })
  void loadLeaves({ employee_id: props.id, per_page: 7 })
  if (answer.value.data.can_view_risk) void loadRisk(props.id)
})

const employee = computed(() => answer.value?.data)
const facts = computed(() => {
  const e = employee.value
  if (!e) return []
  return [
    ['Code', e.employee_code],
    ['Department', e.department.name],
    ['Position', e.position.title],
    ['Email', e.email],
    ['Phone', e.phone ?? '-'],
    ['First day', e.hire_date],
    ...(e.resign_date ? [['Last day', e.resign_date]] : []),
    ...(e.salary === undefined ? [] : [['Yearly salary', e.salary.toLocaleString()]]),
  ]
})
</script>

<template>
  <div class="page">
    <router-link to="/employees" class="inline-flex min-h-11 items-center text-sm text-indigo-700 hover:underline">All employees</router-link>
    <ListState v-if="!employee" :loading="loading" :error="error" :empty="true" empty-text="" />
    <template v-if="employee && answer">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <h1>{{ employee.full_name }} <StatusBadge :status="employee.status" class="align-middle" /></h1>
        <router-link v-if="auth.isAdmin" :to="`/employees/${id}/edit`" class="button">Edit</router-link>
      </div>

      <div class="grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2">
          <h2>Details</h2>
          <dl class="mt-4 grid gap-4 sm:grid-cols-2">
            <div v-for="[name, text] in facts" :key="name">
              <dt class="text-sm text-gray-600">{{ name }}</dt>
              <dd class="font-medium break-words">{{ text }}</dd>
            </div>
          </dl>
        </section>
        <section v-if="employee.can_view_risk" class="card">
          <h2>Turnover risk</h2>
          <p v-if="riskError" class="mt-4 text-gray-600">{{ riskError }}</p>
          <template v-else-if="risk">
            <p class="mt-4 text-4xl font-bold tabular-nums">{{ Math.round(100 * risk.risk_score) }}%</p>
            <StatusBadge :status="risk.risk_level" class="mt-1" />
            <p v-if="!entries(risk.factors).length" class="mt-4 text-sm text-gray-600">Nothing sets this person apart from a typical employee.</p>
            <ul v-else class="mt-4 space-y-1 text-sm">
              <li v-for="[name, effect] in entries(risk.factors)" :key="name" class="flex justify-between gap-3">
                <span>{{ factor(name) }}</span>
                <span :class="effect > 0 ? 'text-red-700' : 'text-green-700'">{{ effect > 0 ? 'raises' : 'lowers' }}</span>
              </li>
            </ul>
            <p class="mt-4 text-sm text-gray-600">The weights are assumptions. Do not decide about people with this number.</p>
          </template>
        </section>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <section class="card">
          <h2>Attendance</h2>
          <p class="mt-1 text-sm text-gray-600">
            Last 90 days: {{ answer.summary.attendance_90_days.present }} on time, {{ answer.summary.attendance_90_days.late }} late,
            {{ answer.summary.attendance_90_days.absent }} absent
          </p>
          <ul class="mt-3 divide-y divide-gray-100 text-sm">
            <li v-for="a in attendance?.data ?? []" :key="a.id" class="flex items-center justify-between gap-3 py-2">
              <span>{{ a.date }}</span>
              <span class="tabular-nums">{{ a.check_in ? `${a.check_in} to ${a.check_out ?? 'now'}` : '' }}</span>
              <StatusBadge :status="a.status" />
            </li>
          </ul>
          <ListState :loading="loadingAttendance" :error="attendanceError" :empty="!attendance?.data.length" empty-text="No records in the last 30 days." />
        </section>
        <section class="card">
          <h2>Leave</h2>
          <p class="mt-1 text-sm text-gray-600">
            Approved this year:
            {{ entries(answer.summary.leave_this_year).map(([type, days]) => `${title(type)} ${days}`).join(', ') || 'none' }}
          </p>
          <ul class="mt-3 divide-y divide-gray-100 text-sm">
            <li v-for="l in leaves?.data ?? []" :key="l.id" class="flex items-center justify-between gap-3 py-2">
              <span>{{ title(l.type) }}</span>
              <span>{{ l.start_date }}, {{ l.days }} {{ l.days === 1 ? 'day' : 'days' }}</span>
              <StatusBadge :status="l.status" />
            </li>
          </ul>
          <ListState :loading="loadingLeaves" :error="leavesError" :empty="!leaves?.data.length" empty-text="No leave requests." />
        </section>
      </div>
    </template>
  </div>
</template>
