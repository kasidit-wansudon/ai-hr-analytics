<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const open = ref(false) // only matters on small screens

const items = computed(() =>
  [
    { name: 'Dashboard', path: '/' },
    { name: 'Employees', path: '/employees' },
    { name: 'Attendance', path: '/attendance' },
    { name: 'Leave', path: '/leaves' },
    { name: 'Holidays', path: '/holidays' },
    { name: 'Reports', path: '/reports', admin: true },
    { name: 'Questions', path: '/chat' },
    { name: 'Accounts', path: '/accounts', admin: true },
    { name: 'Log', path: '/log', admin: true },
  ].filter((i) => !i.admin || auth.isAdmin),
)

const isActive = (path: string) => (path === '/' ? route.path === '/' : route.path.startsWith(path))

watch(() => route.path, () => (open.value = false))

async function logout() {
  await auth.logout()
  await router.push('/login')
}
</script>

<template>
  <header class="sticky top-0 z-10 bg-gray-900 text-white md:h-screen md:w-56 md:shrink-0">
    <div class="flex h-14 items-center justify-between px-4 md:h-16">
      <router-link to="/" class="flex min-h-11 items-center gap-2 text-lg font-bold">
        <img src="/icon.svg" alt="" width="24" height="24" />HR Analytics
      </router-link>
      <button
        type="button"
        class="min-h-11 cursor-pointer rounded-lg px-3 text-sm font-medium hover:bg-gray-700 md:hidden"
        :aria-expanded="open"
        aria-controls="menu"
        @click="open = !open"
      >
        {{ open ? 'Close' : 'Menu' }}
      </button>
    </div>
    <div id="menu" :class="open ? 'block' : 'hidden'" class="border-t border-gray-700 pb-3 md:flex md:h-[calc(100%-4rem)] md:flex-col">
      <nav class="py-2 md:flex-1">
        <router-link
          v-for="item in items"
          :key="item.path"
          :to="item.path"
          class="flex min-h-11 items-center px-4 text-sm"
          :class="isActive(item.path) ? 'bg-indigo-600 text-white' : 'text-gray-300 hover:bg-gray-800 hover:text-white'"
        >
          {{ item.name }}
        </router-link>
      </nav>
      <div class="border-t border-gray-700 px-4 pt-3 text-sm">
        <p v-if="auth.user" class="truncate text-gray-300">{{ auth.user.name }} ({{ auth.user.role }})</p>
        <router-link to="/password" class="flex min-h-11 items-center font-medium hover:underline">Change password</router-link>
        <button type="button" class="min-h-11 cursor-pointer font-medium hover:underline" @click="logout">Sign out</button>
      </div>
    </div>
  </header>
</template>
