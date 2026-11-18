import { inject, provide, ref } from 'vue'

const KEY = 'zvToast'

export function provideZvToast() {
  const message = ref('')
  function showToast(value) {
    message.value = value || ''
  }
  function clearToast() {
    message.value = ''
  }
  provide(KEY, { message, showToast, clearToast })
  return { message, showToast, clearToast }
}

export function useZvToast() {
  const api = inject(KEY, null)
  if (!api) {
    const message = ref('')
    return {
      message,
      showToast: (value) => { message.value = value || '' },
      clearToast: () => { message.value = '' },
    }
  }
  return api
}
