<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { api } from '@/api'
import { messageOf } from '@/api/client'
import { useLoad } from '@/api/useLoad'
import ListState from '@/components/ListState.vue'
import { useAuthStore } from '@/stores/auth'
import type { Holiday } from '@/types'

const auth = useAuthStore()
const year = ref(new Date().getFullYear())
const { value: list, loading, error, run } = useLoad(api.holidays)
const form = ref({ date: '', name: '' })
const note = ref({ text: '', bad: false })
const busy = ref(false)

const load = () => run(year.value)
watch(year, load)
onMounted(load)

const weekday = (date: string) => new Date(`${date}T12:00:00`).toLocaleDateString('en-US', { weekday: 'long' })

async function act(text: string, action: () => Promise<number>) {
  busy.value = true
  try {
    const recounted = await action()
    const more = recounted ? ` ${recounted} leave ${recounted === 1 ? 'request was' : 'requests were'} counted again.` : ''
    note.value = { text: text + more, bad: false }
    await load()
  } catch (e) {
    note.value = { text: messageOf(e), bad: true }
  } finally {
    busy.value = false
  }
}

const add = () =>
  act(`${form.value.name} added.`, async () => {
    const recounted = await api.createHoliday(form.value)
    year.value = Number(form.value.date.slice(0, 4))
    form.value = { date: '', name: '' }
    return recounted
  })

const remove = (holiday: Holiday) => act(`${holiday.name} removed.`, () => api.deleteHoliday(holiday.id))
</script>

<template>
  <div class="page">
    <h1>Public holidays</h1>
    <p class="text-sm text-gray-600">These days do not count as leave days. {{ auth.isAdmin ? 'Enter the ones of your company for every year.' : 'Your administrator enters them.' }}</p>
    <p v-if="note.text" :role="note.bad ? 'alert' : 'status'" class="rounded-lg p-3 text-sm" :class="note.bad ? 'bg-red-50 text-red-700' : 'bg-green-50 text-green-800'">{{ note.text }}</p>

    <form v-if="auth.isAdmin" class="card grid items-end gap-4 sm:grid-cols-[1fr_2fr_auto]" @submit.prevent="add">
      <div class="field"><label for="date">Day</label><input id="date" v-model="form.date" type="date" class="input" required min="2000-01-01" max="2100-12-31" /></div>
      <div class="field"><label for="name">Name</label><input id="name" v-model="form.name" class="input" required maxlength="100" /></div>
      <button type="submit" class="button button-primary" :disabled="busy">Add holiday</button>
    </form>

    <section class="rounded-lg bg-white shadow">
      <div class="flex flex-wrap items-center justify-between gap-3 p-4">
        <h2>{{ year }}</h2>
        <span class="flex gap-2">
          <button type="button" class="button" :disabled="year <= 2000" @click="year--">Previous year</button>
          <button type="button" class="button" :disabled="year >= 2100" @click="year++">Next year</button>
        </span>
      </div>
      <ul v-if="list?.length && !error" class="divide-y divide-gray-200 border-t border-gray-200">
        <li v-for="h in list" :key="h.id" class="flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
          <span class="min-w-0">
            <span class="block font-medium break-words">{{ h.name }}</span>
            <span class="text-gray-600">{{ h.date }}, {{ weekday(h.date) }}</span>
          </span>
          <button v-if="auth.isAdmin" type="button" class="button" :disabled="busy" :aria-label="`Remove ${h.name}`" @click="remove(h)">Remove</button>
        </li>
      </ul>
      <ListState :loading="loading" :error="error" :empty="!list?.length" empty-text="No holidays are entered for this year." />
    </section>
  </div>
</template>
