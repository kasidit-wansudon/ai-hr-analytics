<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, type EmployeeForm } from '@/api'
import { messageOf } from '@/api/client'
import { day, title } from '@/format'
import type { Department } from '@/types'

const props = defineProps<{ id?: number }>()
const router = useRouter()

const departments = ref<Department[]>([])
const form = ref<EmployeeForm>({
  first_name: '', last_name: '', email: '', phone: '', employee_code: '', department_id: '', position_id: '',
  hire_date: day(new Date()), salary: '', status: 'active',
})
let before = { ...form.value }
const ready = ref(false)
const saving = ref(false)
const error = ref('')
const positions = computed(() => departments.value.find((d) => d.id === form.value.department_id)?.positions ?? [])

onMounted(async () => {
  try {
    departments.value = await api.departments()
    if (props.id) {
      const { data: e } = await api.employee(props.id)
      form.value = {
        first_name: e.first_name, last_name: e.last_name, email: e.email, phone: e.phone ?? '', employee_code: e.employee_code,
        department_id: e.department.id, position_id: e.position.id, hire_date: e.hire_date, salary: e.salary ?? '', status: e.status,
      }
      before = { ...form.value }
    }
    ready.value = true
  } catch (e) {
    error.value = messageOf(e)
  }
})

async function save() {
  saving.value = true
  error.value = ''
  try {
    const employee = props.id ? await api.updateEmployee(props.id, before, form.value) : await api.createEmployee(form.value)
    await router.push(`/employees/${employee.id}`)
  } catch (e) {
    error.value = messageOf(e)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="page max-w-3xl!">
    <h1>{{ id ? 'Edit employee' : 'New employee' }}</h1>
    <p v-if="error" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
    <form v-if="ready" class="card grid gap-4 sm:grid-cols-2" @submit.prevent="save">
      <div class="field"><label for="first">First name</label><input id="first" v-model="form.first_name" class="input" required maxlength="255" /></div>
      <div class="field"><label for="last">Last name</label><input id="last" v-model="form.last_name" class="input" required maxlength="255" /></div>
      <div class="field"><label for="mail">Email</label><input id="mail" v-model="form.email" type="email" class="input" required maxlength="255" /></div>
      <div class="field"><label for="phone">Phone (optional)</label><input id="phone" v-model="form.phone" type="tel" class="input" maxlength="20" /></div>
      <div class="field"><label for="code">Employee code</label><input id="code" v-model="form.employee_code" class="input" required maxlength="50" /></div>
      <div class="field"><label for="hired">First day</label><input id="hired" v-model="form.hire_date" type="date" class="input" required /></div>
      <div class="field">
        <label for="dep">Department</label>
        <select id="dep" v-model="form.department_id" class="input" required @change="form.position_id = ''">
          <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
        </select>
      </div>
      <div class="field">
        <label for="pos">Position</label>
        <select id="pos" v-model="form.position_id" class="input" required :disabled="!form.department_id">
          <option v-for="p in positions" :key="p.id" :value="p.id">{{ p.title }}</option>
        </select>
      </div>
      <div class="field"><label for="salary">Yearly salary</label><input id="salary" v-model="form.salary" type="number" min="0" step="0.01" class="input" required /></div>
      <div v-if="id" class="field">
        <label for="state">Status</label>
        <select id="state" v-model="form.status" class="input">
          <option v-for="s in ['active', 'resigned', 'terminated']" :key="s" :value="s">{{ title(s) }}</option>
        </select>
      </div>
      <div class="flex gap-3 sm:col-span-2">
        <button type="submit" class="button button-primary" :disabled="saving">Save</button>
        <router-link :to="id ? `/employees/${id}` : '/employees'" class="button">Cancel</router-link>
      </div>
    </form>
  </div>
</template>
