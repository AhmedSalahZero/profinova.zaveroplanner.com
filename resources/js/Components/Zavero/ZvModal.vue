<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ZvIcon from './ZvIcon.vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
  wide: { type: Boolean, default: false },
})

const emit = defineEmits(['close'])
const { t } = useI18n()
const box = ref(null)

function onKey(event) {
  if (event.key === 'Escape') emit('close')
}

watch(
  () => props.open,
  async (open) => {
    document.removeEventListener('keydown', onKey)
    if (!open) return
    document.addEventListener('keydown', onKey)
    await nextTick()
    // a page that put the focus inside the dialog itself (the password box of the delete question) keeps it
    if (box.value?.contains(document.activeElement)) return
    box.value?.querySelector('input, select, textarea, button')?.focus()
  },
  { immediate: true },
)

onBeforeUnmount(() => document.removeEventListener('keydown', onKey))
</script>

<template>
  <Teleport to="body">
    <Transition name="modal">
      <div v-if="open" class="modal-bg" @mousedown.self="emit('close')">
        <section ref="box" class="modal zv-modal" :class="{ wide }" role="dialog" aria-modal="true" :aria-label="title">
          <header class="zv-modal-head">
            <div>
              <h3>{{ title }}</h3>
              <p v-if="subtitle" class="mute small mb0">{{ subtitle }}</p>
            </div>
            <button type="button" class="zv-modal-x" :aria-label="t('shell.close')" @click="emit('close')">
              <ZvIcon name="close" :size="19" />
            </button>
          </header>
          <div class="zv-modal-body"><slot /></div>
          <footer class="acts">
            <slot name="footer">
              <button type="button" class="btn" @click="emit('close')">{{ t('shell.done') }}</button>
            </slot>
          </footer>
        </section>
      </div>
    </Transition>
  </Teleport>
</template>
