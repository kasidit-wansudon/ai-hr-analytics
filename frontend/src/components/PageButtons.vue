<script setup lang="ts">
defineProps<{ meta: { current_page: number; last_page: number; total: number } }>()
defineEmits<{ go: [page: number] }>()
</script>

<template>
  <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 px-4 py-3 text-sm text-gray-700">
    <span>Page {{ meta.current_page }} of {{ meta.last_page }}, {{ meta.total }} in total</span>
    <span v-if="meta.last_page > 1" class="flex gap-2">
      <button type="button" class="button" :disabled="meta.current_page <= 1" @click="$emit('go', meta.current_page - 1)">Previous</button>
      <button type="button" class="button" :disabled="meta.current_page >= meta.last_page" @click="$emit('go', meta.current_page + 1)">Next</button>
    </span>
  </div>
</template>
