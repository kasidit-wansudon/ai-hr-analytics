<script setup lang="ts">
defineProps<{ loading: boolean; error: string; empty: boolean; emptyText: string }>()
</script>

<template>
  <p v-if="error" role="alert" class="p-6 text-center text-red-700">{{ error }}</p>
  <p v-else-if="loading && empty" class="p-6 text-center text-gray-600">Loading</p>
  <p v-else-if="empty" class="p-6 text-center text-gray-600">{{ emptyText }}</p>
</template>
