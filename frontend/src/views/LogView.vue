<script setup lang="ts">
import { onMounted, reactive, watch } from 'vue'
import { api } from '@/api'
import { useLoad } from '@/api/useLoad'
import ListState from '@/components/ListState.vue'
import PageButtons from '@/components/PageButtons.vue'
import { dateTime, describe } from '@/format'

const kinds = [
  { value: 'account', label: 'Accounts and roles' },
  { value: 'salary', label: 'Salaries' },
  { value: 'leave', label: 'Leave decisions' },
  { value: 'employee', label: 'Employees who left' },
  { value: 'holiday', label: 'Public holidays' },
]
const filter = reactive({ kind: '', search: '', page: 1 })
const { value: list, loading, error, run } = useLoad(api.log)

const load = () => run({ ...filter, per_page: 30 })
let timer = 0
watch(() => filter.search, () => {
  window.clearTimeout(timer)
  timer = window.setTimeout(() => ((filter.page = 1), load()), 250)
})
watch(() => filter.kind, () => ((filter.page = 1), load()))
onMounted(load)

function go(page: number) {
  filter.page = page
  void load()
}
</script>

<template>
  <div class="page">
    <h1>Log</h1>
    <div class="grid gap-4 sm:grid-cols-[2fr_1fr]">
      <div class="field">
        <label for="search">Name of anybody involved</label>
        <input id="search" v-model="filter.search" type="search" class="input" maxlength="100" />
      </div>
      <div class="field">
        <label for="kind">Show</label>
        <select id="kind" v-model="filter.kind" class="input">
          <option value="">Everything</option>
          <option v-for="k in kinds" :key="k.value" :value="k.value">{{ k.label }}</option>
        </select>
      </div>
    </div>

    <section class="rounded-lg bg-white shadow">
      <ul v-if="list?.data.length && !error" class="divide-y divide-gray-200">
        <li v-for="e in list.data" :key="e.id" class="grid gap-x-4 gap-y-1 p-4 text-sm sm:grid-cols-[9rem_12rem_1fr]">
          <time :datetime="e.at" class="text-gray-600 tabular-nums">{{ dateTime(e.at) }}</time>
          <span class="font-medium break-words">{{ e.about }}</span>
          <span class="break-words">{{ describe(e) }}<span class="block text-gray-600">by {{ e.by }}</span></span>
        </li>
      </ul>
      <ListState :loading="loading" :error="error" :empty="!list?.data.length" :empty-text="filter.kind || filter.search ? 'No entry matches these filters.' : 'Nothing has been changed yet.'" />
      <PageButtons v-if="list?.data.length && !error" :meta="list.meta" @go="go" />
    </section>
  </div>
</template>
