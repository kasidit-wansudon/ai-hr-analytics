<script setup lang="ts">
import { useRoute } from 'vue-router'
import AppNav from '@/components/AppNav.vue'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const auth = useAuthStore()
</script>

<template>
  <div class="min-h-screen bg-gray-50 text-gray-900 md:flex">
    <AppNav v-if="!route.meta.public" />
    <main class="min-w-0 flex-1">
      <p v-if="!route.meta.public && auth.user?.email_changed_by" role="status" class="bg-amber-50 p-4 text-sm text-amber-900">
        {{ auth.user.email_changed_by }} changed the address of your account. The next time you sign in, use
        <strong class="wrap-anywhere">{{ auth.user.email }}</strong> and your password as before.
      </p>
      <router-view :key="route.path" />
    </main>
  </div>
</template>
