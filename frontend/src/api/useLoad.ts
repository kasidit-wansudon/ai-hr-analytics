import { ref, type Ref, shallowRef } from 'vue'
import { messageOf } from './client'

/**
 * Loads something and remembers its state. When it is called again before the
 * first answer has arrived, only the last answer counts.
 */
export function useLoad<T, A extends unknown[]>(load: (...args: A) => Promise<T>) {
  const value: Ref<T | null> = shallowRef(null)
  const loading = ref(false)
  const error = ref('')
  let latest = 0

  async function run(...args: A): Promise<void> {
    const mine = ++latest
    loading.value = true
    error.value = ''
    try {
      const answer = await load(...args)
      if (mine === latest) value.value = answer
    } catch (e) {
      if (mine === latest) error.value = messageOf(e)
    } finally {
      if (mine === latest) loading.value = false
    }
  }

  return { value, loading, error, run }
}
