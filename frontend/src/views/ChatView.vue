<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'
import { api } from '@/api'
import { messageOf } from '@/api/client'
import type { ChatEntry } from '@/types'

const examples = {
  data: ['Who left this year, by department?', 'Attendance rate last month', 'How many people were late last week?'],
  policy: ['How many sick days do I get?', 'Can I work from home?', 'May I accept a gift from a supplier?'],
}

const history = ref<ChatEntry[]>([])
const mode = ref<'data' | 'policy'>('data')
const question = ref('')
const waiting = ref('')
// Until the history is here nobody can ask: it would replace the new answer.
const ready = ref(false)
const error = ref('')
const end = ref<HTMLElement | null>(null)

const scroll = async () => {
  await nextTick()
  end.value?.scrollIntoView({ block: 'end' })
}

async function ask(text: string) {
  text = text.trim()
  if (!text || waiting.value || !ready.value) return
  waiting.value = text
  error.value = ''
  question.value = ''
  void scroll()
  try {
    history.value.push(await api.chat(mode.value, text))
  } catch (e) {
    error.value = messageOf(e)
    question.value = text // so nobody has to type it again
  } finally {
    waiting.value = ''
    void scroll()
  }
}

function key(event: KeyboardEvent) {
  // Enter also ends the input of Thai, Chinese or Japanese words.
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault()
    void ask(question.value)
  }
}

onMounted(async () => {
  try {
    history.value = await api.chatHistory()
  } catch (e) {
    error.value = messageOf(e)
  }
  ready.value = true
  if (history.value.length) void scroll()
})
</script>

<template>
  <div class="page max-w-3xl! pb-48!">
    <h1>Questions</h1>
    <p class="text-gray-600">
      Questions about data are answered with numbers you may see. Questions about policies are answered from the sample policies of the demo company.
    </p>
    <ol class="space-y-6" aria-live="polite">
      <li v-for="(entry, i) in history" :key="i" class="space-y-2">
        <p class="ml-auto w-fit max-w-[85%] rounded-lg bg-indigo-600 px-4 py-2 break-words whitespace-pre-wrap text-white">{{ entry.question }}</p>
        <div class="w-fit max-w-[95%] rounded-lg bg-white px-4 py-2 shadow">
          <p class="break-words whitespace-pre-wrap">{{ entry.answer }}</p>
          <p v-if="entry.sources.length" class="mt-2 text-sm text-gray-600">{{ entry.sources.join('; ') }}</p>
        </div>
      </li>
      <li v-if="waiting" class="space-y-2">
        <p class="ml-auto w-fit max-w-[85%] rounded-lg bg-indigo-600 px-4 py-2 break-words whitespace-pre-wrap text-white">{{ waiting }}</p>
        <p class="text-gray-600">Looking it up</p>
      </li>
    </ol>
    <p v-if="error" role="alert" class="text-red-700">{{ error }}</p>
    <div ref="end" class="scroll-mb-48" />

    <div class="fixed inset-x-0 bottom-0 border-t border-gray-200 bg-white p-4 md:left-56">
      <form class="mx-auto max-w-3xl space-y-3" @submit.prevent="ask(question)">
        <div class="flex flex-wrap gap-x-6" role="radiogroup" aria-label="Kind of question">
          <label v-for="(name, m) in { data: 'About data', policy: 'About policies' }" :key="m" class="flex min-h-11 items-center gap-2 text-sm font-medium">
            <input v-model="mode" type="radio" name="mode" :value="m" class="size-4 accent-indigo-600" />{{ name }}
          </label>
        </div>
        <div class="flex gap-3">
          <textarea v-model="question" rows="1" class="input resize-none" aria-label="Question" placeholder="Your question" maxlength="1000" @keydown="key" />
          <button type="submit" class="button button-primary" :disabled="!ready || !question.trim() || !!waiting">Ask</button>
        </div>
      </form>
    </div>

    <div v-if="ready && !history.length && !waiting" class="card">
      <h2>For example</h2>
      <button v-for="e in examples[mode]" :key="e" type="button" class="block min-h-11 cursor-pointer text-left text-indigo-700 hover:underline" @click="ask(e)">{{ e }}</button>
    </div>
  </div>
</template>
