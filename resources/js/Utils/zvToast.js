import { ref } from 'vue'

// One toast for the whole app, shared at module level.
// A page renders <ZaveroLayout> inside its own template, so the layout is the page's child:
// a value the layout provides can never be injected by the page that wants to show a message.
const message = ref('')

function showToast(value) {
  message.value = value || ''
}

function clearToast() {
  message.value = ''
}

const toast = { message, showToast, clearToast }

// Used by ZaveroLayout, which renders the toast.
export function provideZvToast() {
  return toast
}

// Used by a page (or any component) to show a message in that toast.
export function useZvToast() {
  return toast
}
