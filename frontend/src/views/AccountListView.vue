<script setup lang="ts">
import { onMounted, reactive, watch } from 'vue'
import { api } from '@/api'
import { useLoad } from '@/api/useLoad'
import ListState from '@/components/ListState.vue'
import PageButtons from '@/components/PageButtons.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { title } from '@/format'

const filter = reactive({ search: '', page: 1 })
const { value: list, loading, error, run } = useLoad(api.accounts)

const load = () => run({ ...filter })
let timer = 0
watch(() => filter.search, () => {
  window.clearTimeout(timer)
  timer = window.setTimeout(() => ((filter.page = 1), load()), 250)
})
onMounted(load)

function go(page: number) {
  filter.page = page
  void load()
}
</script>

<template>
  <div class="page">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <h1>Accounts</h1>
      <router-link to="/accounts/new" class="button button-primary">Add account</router-link>
    </div>

    <div class="field max-w-md">
      <label for="search">Name or email</label>
      <input id="search" v-model="filter.search" type="search" class="input" maxlength="100" />
    </div>

    <div class="rounded-lg bg-white shadow">
      <div v-if="list?.data.length && !error" class="overflow-x-auto">
        <table class="table">
          <thead>
            <tr>
              <th scope="col">Name</th>
              <th scope="col" class="hidden sm:table-cell">Role</th>
              <th scope="col" class="hidden md:table-cell">Employee</th>
              <th scope="col">Access</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200">
            <tr v-for="a in list.data" :key="a.id" class="hover:bg-gray-50">
              <td class="whitespace-normal!">
                <router-link :to="`/accounts/${a.id}`" class="-my-3 inline-flex min-h-11 flex-col justify-center font-medium text-indigo-700 hover:underline">
                  {{ a.name }}
                </router-link>
                <span class="block break-all text-gray-600">{{ a.email }}</span>
                <span class="block text-gray-600 sm:hidden">{{ title(a.role) }}</span>
              </td>
              <td class="hidden sm:table-cell">{{ title(a.role) }}</td>
              <td class="hidden md:table-cell">{{ a.employee?.name ?? '-' }}</td>
              <td>
                <StatusBadge v-if="!a.is_active" status="off" />
                <StatusBadge v-else-if="a.employee?.has_left" status="left" />
                <StatusBadge v-else status="active" />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <ListState :loading="loading" :error="error" :empty="!list?.data.length" empty-text="No account matches this search." />
      <PageButtons v-if="list?.data.length && !error" :meta="list.meta" @go="go" />
    </div>
  </div>
</template>
