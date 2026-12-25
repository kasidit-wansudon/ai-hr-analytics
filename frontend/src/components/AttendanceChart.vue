<script setup lang="ts">
import { computed } from 'vue'
import type { AttendanceDay } from '@/types'
import ChartBox from './ChartBox.vue'

const props = defineProps<{ days: AttendanceDay[] }>()

const option = computed(() => {
  const lowest = Math.min(...props.days.map((d) => d.rate))
  return {
    grid: { left: 48, right: 16, top: 24, bottom: 64 },
    tooltip: { trigger: 'axis' },
    legend: { bottom: 0 },
    xAxis: { type: 'category', data: props.days.map((d) => d.date.slice(5)) },
    // Round down, so that a bad day is never cut off.
    yAxis: { type: 'value', min: Math.floor(lowest / 10) * 10, max: 100, axisLabel: { formatter: '{value}%' } },
    series: [
      { name: 'Attendance rate', type: 'line', data: props.days.map((d) => d.rate), itemStyle: { color: '#4f46e5' }, symbolSize: 6 },
      {
        name: 'Day with unusual times',
        type: 'scatter',
        data: props.days.map((d) => (d.anomalies ? d.rate : null)),
        itemStyle: { color: '#dc2626' },
        symbolSize: 12,
        z: 3,
      },
    ],
  }
})
</script>

<template>
  <ChartBox heading="Attendance by day" :option="option" :empty="days.length === 0" />
</template>
