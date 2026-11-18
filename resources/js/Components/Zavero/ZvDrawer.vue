<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ZvIcon from './ZvIcon.vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
  eyebrow: { type: String, default: '' },
  wide: { type: Boolean, default: false },
})

const emit = defineEmits(['close'])
const { t } = useI18n()
const panel = ref(null)

function close() {
  emit('close')
}

function onKey(event) {
  if (event.key === 'Escape') close()
}

watch(
  () => props.open,
  async (open) => {
    document.removeEventListener('keydown', onKey)
    if (!open) return
    document.addEventListener('keydown', onKey)
    await nextTick()
    panel.value?.focus()
  },
  { immediate: true },
)

onBeforeUnmount(() => document.removeEventListener('keydown', onKey))
</script>

<template>
  <Teleport to="body">
    <Transition name="zv-drawer">
      <div v-if="open" class="drawer-bg" @mousedown.self="close">
        <aside
          ref="panel"
          class="drawer"
          :class="{ wide }"
          role="dialog"
          aria-modal="true"
          :aria-label="title"
          tabindex="-1"
        >
          <header class="drawer-head">
            <div class="drawer-title">
              <p v-if="eyebrow" class="eyebrow">{{ eyebrow }}</p>
              <h3>{{ title }}</h3>
              <p v-if="subtitle" class="mute small mb0">{{ subtitle }}</p>
            </div>
            <div class="drawer-head-actions">
              <slot name="actions" />
              <button type="button" class="drawer-x" :aria-label="t('shell.close')" @click="close">
                <ZvIcon name="close" :size="20" />
              </button>
            </div>
          </header>
          <div class="drawer-body"><slot /></div>
          <footer v-if="$slots.footer" class="drawer-foot"><slot name="footer" /></footer>
        </aside>
      </div>
    </Transition>
  </Teleport>
</template>
