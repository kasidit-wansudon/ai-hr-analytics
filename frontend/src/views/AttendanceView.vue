<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api } from '@/api'
import { messageOf } from '@/api/client'
import { useLoad } from '@/api/useLoad'
import AttendanceChart from '@/components/AttendanceChart.vue'
import ListState from '@/components/ListState.vue'
import PageButtons from '@/components/PageButtons.vue'
import StatCard from '@/components/StatCard.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { day, daysAgo, percent } from '@/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const filter = reactive({ date_from: daysAgo(29), date_to: day(new Date()), status: '', page: 1 })
const { value: list, loading, error, run } = useLoad(api.attendance)
const { value: stats, run: loadStats } = useLoad(api.attendanceStats)
const note = ref({ text: '', bad: false })
const busy = ref(false)

const loadList = () => run({ ...filter, anomalies: filter.status === 'anomalies' ? 1 : '', status: filter.status === 'anomalies' ? '' : filter.status })

function load() {
  filter.page = 1
  return Promise.all([loadList(), loadStats({ date_from: filter.date_from, date_to: filter.date_to })])
}

function go(page: number) {
  filter.page = page
  void loadList()
}

async function act(action: () => Promise<string>) {
  busy.value = true
  try {
    note.value = { text: await action(), bad: false }
    await load()
  } catch (e) {
    note.value = { text: messageOf(e), bad: true }
  } finally {
    busy.value = false
  }
}

const checkIn = () => act(async () => `Checked in at ${(await api.checkIn()).check_in}.`)
const checkOut = () => act(async () => `Checked out after ${(await api.checkOut()).hours_worked} hours.`)
const detect = () => act(async () => `${(await api.detectAnomalies()).anomalies} unusual days in the last 90 days.`)

onMounted(load)
</script>

<template>
  <div class="page">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <h1>Attendance</h1>
      <div class="flex flex-wrap gap-3">
        <template v-if="auth.user?.employee_id">
          <button type="button" class="button button-primary" :disabled="busy" @click="checkIn">Check in</button>
          <button type="button" class="button" :disabled="busy" @click="checkOut">Check out</button>
        </template>
        <button v-if="auth.isAdmin" type="button" class="button" :disabled="busy" @click="detect">Find unusual days</button>
      </div>
    </div>
    <p v-if="note.text" role="status" class="rounded-lg p-3 text-sm" :class="note.bad ? 'bg-red-50 text-red-700' : 'bg-green-50 text-green-800'">{{ note.text }}</p>

    <form class="card grid items-end gap-4 sm:grid-cols-4" @submit.prevent="load">
      <div class="field"><label for="from">From</label><input id="from" v-model="filter.date_from" type="date" class="input" required :max="filter.date_to" /></div>
      <div class="field"><label for="to">To</label><input id="to" v-model="filter.date_to" type="date" class="input" required :min="filter.date_from" /></div>
      <div class="field">
        <label for="show">Show</label>
        <select id="show" v-model="filter.status" class="input">
          <option value="">All records</option>
          <option value="present">On time</option>
          <option value="late">Late</option>
          <option value="absent">Absent</option>
          <option value="anomalies">Unusual times</option>
        </select>
      </div>
      <button type="submit" class="button button-primary">Apply</button>
    </form>

    <template v-if="stats">
      <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard title="Attendance rate" :value="percent(stats.attendance_rate)" />
        <StatCard title="Late arrivals" :value="stats.late_days" />
        <StatCard title="Absent days" :value="stats.absent_days" />
        <StatCard title="Unusual days" :value="stats.anomalies" />
      </div>
      <AttendanceChart :days="stats.by_day" />
    </template>

    <section class="rounded-lg bg-white shadow">
      <h2 class="px-4 pt-4">Records</h2>
      <div v-if="list?.data.length && !error" class="overflow-x-auto">
        <table class="table">
          <thead>
            <tr>
              <th scope="col">Date</th>
              <th scope="col">Employee</th>
              <th scope="col">Status</th>
              <th scope="col">In</th>
              <th scope="col">Out</th>
              <th scope="col">Hours</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200">
            <tr v-for="a in list.data" :key="a.id" :class="{ 'bg-red-50': a.is_anomaly }">
              <td>{{ a.date }}</td>
              <td>{{ a.employee.name }}</td>
              <td><StatusBadge :status="a.status" /><span v-if="a.is_anomaly" class="ml-2 text-red-700">unusual</span></td>
              <td>{{ a.check_in ?? '-' }}</td>
              <td>{{ a.check_out ?? '-' }}</td>
              <td>{{ a.hours_worked ?? '-' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <ListState :loading="loading" :error="error" :empty="!list?.data.length" empty-text="No records for this period." />
      <PageButtons v-if="list?.data.length && !error" :meta="list.meta" @go="go" />
    </section>
  </div>
</template>
