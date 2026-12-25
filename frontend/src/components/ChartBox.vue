<script setup lang="ts">
import { BarChart, LineChart, ScatterChart } from 'echarts/charts'
import { AriaComponent, GridComponent, LegendComponent, TooltipComponent } from 'echarts/components'
import { type EChartsCoreOption, use } from 'echarts/core'
import { CanvasRenderer } from 'echarts/renderers'
import VChart from 'vue-echarts'

use([CanvasRenderer, BarChart, LineChart, ScatterChart, AriaComponent, GridComponent, LegendComponent, TooltipComponent])

defineProps<{ heading: string; option: EChartsCoreOption; empty: boolean }>()
</script>

<template>
  <section class="card">
    <h2>{{ heading }}</h2>
    <p v-if="empty" class="py-24 text-center text-gray-600">No data for this period</p>
    <!-- The chart fills its parent; its own styles would win over a height class on it. -->
    <div v-else class="h-72">
      <VChart :option="{ aria: { enabled: true }, textStyle: { fontFamily: 'inherit' }, ...option }" autoresize />
    </div>
  </section>
</template>
