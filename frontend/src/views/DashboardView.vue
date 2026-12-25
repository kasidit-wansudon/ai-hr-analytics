<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { api } from '@/api'
import { useLoad } from '@/api/useLoad'
import AttendanceChart from '@/components/AttendanceChart.vue'
import ChartBox from '@/components/ChartBox.vue'
import StatCard from '@/components/StatCard.vue'
import { entries, percent } from '@/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const { value: data, loading, error, run } = useLoad(api.dashboard)
onMounted(() => run())

const departments = computed(() => entries(data.value?.departments ?? []).reverse())
const departmentChart = computed(() => ({
  grid: { left: 130, right: 24, top: 16, bottom: 32 },
  tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
  xAxis: { type: 'value', minInterval: 1 },
  yAxis: { type: 'category', data: departments.value.map(([name]) => name) },
  series: [{ name: 'Employees', type: 'bar', data: departments.value.map(([, n]) => n), itemStyle: { color: '#4f46e5' }, barMaxWidth: 28, label: { show: true, position: 'right' } }],
}))

const risk = computed(() => {
  const levels = data.value?.risk_levels
  if (!levels) return []
  const total = levels.low + levels.medium + levels.high
  return ([['Low', levels.low, 'bg-green-600'], ['Medium', levels.medium, 'bg-yellow-500'], ['High', levels.high, 'bg-red-600']] as const).map(
    ([name, count, colour]) => ({ name, count, colour, share: total ? (100 * count) / total : 0 }),
  )
})
</script>

<template>
  <div class="page">
    <h1>Dashboard</h1>
    <p v-if="error" role="alert" class="card text-red-700">{{ error }}</p>
    <p v-else-if="loading && !data" class="card text-gray-600">Loading</p>
    <template v-if="data">
      <div class="grid gap-4 sm:grid-cols-3">
        <StatCard title="Employees" :value="data.headcount" />
        <StatCard title="Attendance rate" :value="percent(data.attendance_rate)" note="Last 30 days" />
        <StatCard title="Open leave requests" :value="data.pending_leaves" />
      </div>
      <div class="grid gap-6 lg:grid-cols-2">
        <AttendanceChart :days="data.attendance_by_day" />
        <ChartBox heading="Employees by department" :option="departmentChart" :empty="departments.length === 0" />
      </div>
      <section v-if="auth.user?.role !== 'employee'" class="card">
        <h2>Turnover risk</h2>
        <p v-if="!data.risk_levels" class="mt-2 text-gray-600">The analysis service is not available.</p>
        <template v-else>
          <p class="mt-1 text-sm text-gray-600">A rough score from time in the company, salary, absences and leave. The weights are assumptions, not learned from data.</p>
          <dl class="mt-4 space-y-3">
            <div v-for="level in risk" :key="level.name" class="grid grid-cols-[5rem_1fr_2.5rem] items-center gap-3">
              <dt class="text-sm">{{ level.name }}</dt>
              <dd class="h-3 rounded-full bg-gray-100"><div class="h-3 rounded-full" :class="level.colour" :style="{ width: `${level.share}%` }" /></dd>
              <dd class="text-right font-semibold tabular-nums">{{ level.count }}</dd>
            </div>
          </dl>
        </template>
      </section>
    </template>
  </div>
</template>
