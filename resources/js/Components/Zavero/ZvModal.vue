<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ZvIcon from './ZvIcon.vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
  wide: { type: Boolean, default: false },
  // what closes the dialog besides its own buttons. 'all': a press outside and Esc. A dialog the user types into
  // takes 'backdrop' (Esc does nothing) or 'none', so typed work is not lost.
  dismiss: { type: String, default: 'all' },
})

const emit = defineEmits(['close'])
const { t } = useI18n()
const box = ref(null)

function onBackdrop() {
  if (props.dismiss !== 'none') emit('close')
}

function onKey(event) {
  if (event.key === 'Escape' && props.dismiss === 'all') emit('close')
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
    // A dialog with fields takes the focus itself. On the close button, Enter would close what the user came to fill.
    // In a field, the Enter that opened the dialog is let go there and sends the form before the user sees it.
    const hasFields = box.value?.querySelector('.zv-modal-body :is(input, select, textarea)')
    if (hasFields) box.value.focus({ preventScroll: true })
    else box.value?.querySelector('button')?.focus()
  },
  { immediate: true },
)

onBeforeUnmount(() => document.removeEventListener('keydown', onKey))
</script>

<template>
  <Teleport to="body">
    <Transition name="modal">
      <div v-if="open" class="modal-bg" @mousedown.self="onBackdrop">
        <section ref="box" class="modal zv-modal" :class="{ wide }" role="dialog" aria-modal="true" :aria-label="title" tabindex="-1">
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
