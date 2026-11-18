<script setup>
import { onBeforeUnmount, watch } from 'vue'

const props = defineProps({
  message: { type: [String, Object], default: '' },
  duration: { type: Number, default: 5000 },
})

const emit = defineEmits(['clear'])
let timer

watch(
  () => props.message,
  (message) => {
    clearTimeout(timer)
    if (!message) return
    const kind = typeof message === 'object' ? message.type : 'success'
    timer = window.setTimeout(() => emit('clear'), kind === 'error' ? Math.max(7000, props.duration) : props.duration)
  },
  { immediate: true, deep: true },
)

onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <div
    class="toast"
    :class="{
      on: !!message,
      bad: !!message && typeof message === 'object' && message.type === 'error',
    }"
    role="status"
    aria-live="polite"
  >
    {{ message && typeof message === 'object' ? message.message : message }}
  </div>
</template>
