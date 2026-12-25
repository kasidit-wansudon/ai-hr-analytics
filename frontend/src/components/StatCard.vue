<script setup lang="ts">
defineProps<{ title: string; value: string | number; note?: string }>()
</script>

<template>
  <div class="card">
    <p class="text-sm font-medium text-gray-600">{{ title }}</p>
    <p class="mt-1 text-3xl font-bold tabular-nums">{{ value }}</p>
    <p v-if="note" class="mt-1 text-sm text-gray-600">{{ note }}</p>
  </div>
</template>
