<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api } from '@/api'
import { messageOf } from '@/api/client'
import { useLoad } from '@/api/useLoad'
import ListState from '@/components/ListState.vue'
import PageButtons from '@/components/PageButtons.vue'
import { day, daysAgo, title } from '@/format'
import type { Report, ReportType } from '@/types'

const types: ReportType[] = ['comprehensive', 'attendance', 'leave', 'turnover', 'department']
const { value: list, loading, error, run } = useLoad(api.reports)
const form = ref({ type: 'comprehensive' as ReportType, title: '', date_from: daysAgo(29), date_to: day(new Date()) })
const busy = ref(false)
const problem = ref('')

async function act(action: () => Promise<void>) {
  busy.value = true
  problem.value = ''
  try {
    await action()
  } catch (e) {
    problem.value = messageOf(e)
  } finally {
    busy.value = false
  }
}

const create = () =>
  act(async () => {
    await api.createReport({ ...form.value, title: form.value.title.trim() || null })
    form.value.title = ''
    await run(1)
  })

const download = (report: Report) =>
  act(async () => {
    const url = URL.createObjectURL(await api.downloadReport(report.id))
    const link = document.createElement('a')
    link.href = url
    link.download = `${report.title}.pdf`
    link.click()
    window.setTimeout(() => URL.revokeObjectURL(url), 10_000)
  })

onMounted(() => run(1))
</script>

<template>
  <div class="page">
    <h1>Reports</h1>
    <form class="card grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-[1fr_2fr_1fr_1fr_auto]" @submit.prevent="create">
      <div class="field">
        <label for="type">Content</label>
        <select id="type" v-model="form.type" class="input">
          <option v-for="t in types" :key="t" :value="t">{{ t === 'comprehensive' ? 'Everything' : title(t) }}</option>
        </select>
      </div>
      <div class="field"><label for="title">Title (optional)</label><input id="title" v-model="form.title" class="input" maxlength="255" /></div>
      <div class="field"><label for="from">From</label><input id="from" v-model="form.date_from" type="date" class="input" required :max="form.date_to" /></div>
      <div class="field"><label for="to">To</label><input id="to" v-model="form.date_to" type="date" class="input" required :min="form.date_from" /></div>
      <button type="submit" class="button button-primary" :disabled="busy">Create PDF</button>
    </form>
    <p v-if="problem" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ problem }}</p>

    <section class="rounded-lg bg-white shadow">
      <ul v-if="list?.data.length && !error" class="divide-y divide-gray-200">
        <li v-for="r in list.data" :key="r.id" class="flex flex-wrap items-center justify-between gap-3 p-4">
          <span class="min-w-0">
            <span class="block font-medium break-words">{{ r.title }}</span>
            <span class="text-sm text-gray-600">{{ r.date_from }} to {{ r.date_to }}</span>
          </span>
          <button type="button" class="button" :disabled="busy" @click="download(r)">Download</button>
        </li>
      </ul>
      <ListState :loading="loading" :error="error" :empty="!list?.data.length" empty-text="No reports yet." />
      <PageButtons v-if="list?.data.length && !error" :meta="list.meta" @go="run" />
    </section>
  </div>
</template>
