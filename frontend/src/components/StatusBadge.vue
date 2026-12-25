<script setup lang="ts">
import { title } from '@/format'

defineProps<{ status: string }>()

const colours: Record<string, string> = {
  active: 'bg-green-100 text-green-800',
  present: 'bg-green-100 text-green-800',
  approved: 'bg-green-100 text-green-800',
  low: 'bg-green-100 text-green-800',
  late: 'bg-yellow-100 text-yellow-900',
  pending: 'bg-yellow-100 text-yellow-900',
  medium: 'bg-yellow-100 text-yellow-900',
  absent: 'bg-red-100 text-red-800',
  rejected: 'bg-red-100 text-red-800',
  off: 'bg-red-100 text-red-800',
  terminated: 'bg-red-100 text-red-800',
  high: 'bg-red-100 text-red-800',
}
</script>

<template>
  <span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-medium" :class="colours[status] ?? 'bg-gray-100 text-gray-800'">
    {{ title(status) }}
  </span>
</template>
