<script setup lang="ts">
import { computed, ref } from 'vue'

/** The new password, typed twice. The page around it sends it. */
defineProps<{ busy: boolean; button: string }>()
const emit = defineEmits<{ save: [password: string] }>()

const password = ref('')
const again = ref('')
const different = computed(() => again.value !== '' && again.value !== password.value)

function save() {
  if (password.value === again.value) emit('save', password.value)
}
</script>

<template>
  <form class="space-y-4" @submit.prevent="save">
    <slot />
    <div class="field">
      <label for="new">New password, at least 12 characters</label>
      <input id="new" v-model="password" class="input" type="password" required minlength="12" autocomplete="new-password" />
    </div>
    <div class="field">
      <label for="again">New password again</label>
      <input id="again" v-model="again" class="input" type="password" required autocomplete="new-password" :aria-invalid="different" aria-describedby="different" />
      <p id="different" class="mt-1 text-sm text-red-700">{{ different ? 'The two passwords are different.' : '' }}</p>
    </div>
    <button type="submit" class="button button-primary" :disabled="busy || different">{{ button }}</button>
  </form>
</template>
