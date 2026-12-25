<script setup lang="ts">
import { useRoute } from 'vue-router'
import AppNav from '@/components/AppNav.vue'

const route = useRoute()
</script>

<template>
  <div class="min-h-screen bg-gray-50 text-gray-900 md:flex">
    <AppNav v-if="!route.meta.public" />
    <main class="min-w-0 flex-1">
      <router-view :key="route.path" />
    </main>
  </div>
</template>
