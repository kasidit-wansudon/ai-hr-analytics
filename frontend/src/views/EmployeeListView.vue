<script setup lang="ts">
import { onMounted, reactive, watch } from 'vue'
import { api } from '@/api'
import { useLoad } from '@/api/useLoad'
import ListState from '@/components/ListState.vue'
import PageButtons from '@/components/PageButtons.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { title } from '@/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const filter = reactive({ search: '', department_id: '' as number | '', status: 'active', sort: 'name', direction: 'asc', page: 1 })
const { value: list, loading, error, run } = useLoad(api.employees)
const { value: departments, run: loadDepartments } = useLoad(api.departments)

const load = () => run({ ...filter })
let timer = 0
watch(() => filter.search, () => {
  window.clearTimeout(timer)
  timer = window.setTimeout(() => ((filter.page = 1), load()), 250)
})
watch(() => [filter.department_id, filter.status, filter.sort, filter.direction], () => ((filter.page = 1), load()))
onMounted(() => Promise.all([load(), loadDepartments()]))

const columns = [
  { key: 'name', label: 'Name' },
  { key: '', label: 'Department', hide: 'hidden md:table-cell' },
  { key: '', label: 'Position', hide: 'hidden lg:table-cell' },
  { key: 'hire_date', label: 'Since', hide: 'hidden sm:table-cell' },
  { key: 'status', label: 'Status' },
]

function sort(key: string) {
  filter.direction = filter.sort === key && filter.direction === 'asc' ? 'desc' : 'asc'
  filter.sort = key
}

function go(page: number) {
  filter.page = page
  void load()
}
</script>

<template>
  <div class="page">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <h1>Employees</h1>
      <router-link v-if="auth.isAdmin" to="/employees/new" class="button button-primary">Add employee</router-link>
    </div>

    <div class="grid gap-4 sm:grid-cols-[2fr_1fr_1fr]">
      <div class="field">
        <label for="search">Name, email or code</label>
        <input id="search" v-model="filter.search" type="search" class="input" maxlength="100" />
      </div>
      <div class="field">
        <label for="department">Department</label>
        <select id="department" v-model="filter.department_id" class="input">
          <option value="">All</option>
          <option v-for="d in departments ?? []" :key="d.id" :value="d.id">{{ d.name }}</option>
        </select>
      </div>
      <div class="field">
        <label for="status">Status</label>
        <select id="status" v-model="filter.status" class="input">
          <option value="">All</option>
          <option v-for="s in ['active', 'resigned', 'terminated']" :key="s" :value="s">{{ title(s) }}</option>
        </select>
      </div>
    </div>

    <div class="rounded-lg bg-white shadow">
      <div v-if="list?.data.length && !error" class="overflow-x-auto">
        <table class="table">
          <thead>
            <tr>
              <th
                v-for="c in columns"
                :key="c.label"
                scope="col"
                :class="c.hide"
                :aria-sort="c.key === filter.sort ? (filter.direction === 'asc' ? 'ascending' : 'descending') : undefined"
              >
                <button v-if="c.key" type="button" class="-my-3 min-h-11 cursor-pointer hover:underline" @click="sort(c.key)">
                  {{ c.label }}<span v-if="c.key === filter.sort" aria-hidden="true">{{ filter.direction === 'asc' ? ' ↑' : ' ↓' }}</span>
                </button>
                <template v-else>{{ c.label }}</template>
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200">
            <tr v-for="e in list.data" :key="e.id" class="hover:bg-gray-50">
              <td>
                <router-link :to="`/employees/${e.id}`" class="-my-3 inline-flex min-h-11 flex-col justify-center font-medium text-indigo-700 hover:underline">
                  {{ e.full_name }}
                </router-link>
                <span class="block text-gray-600">{{ e.employee_code }}</span>
              </td>
              <td class="hidden md:table-cell">{{ e.department.name }}</td>
              <td class="hidden lg:table-cell">{{ e.position.title }}</td>
              <td class="hidden sm:table-cell">{{ e.hire_date }}</td>
              <td><StatusBadge :status="e.status" /></td>
            </tr>
          </tbody>
        </table>
      </div>
      <ListState :loading="loading" :error="error" :empty="!list?.data.length" empty-text="No employee matches these filters." />
      <PageButtons v-if="list?.data.length && !error" :meta="list.meta" @go="go" />
    </div>
  </div>
</template>
