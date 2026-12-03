<script setup>
import { tx } from '@/i18n/tx'

/**
 * Number cell with optional suffix and "copy forward" (⋯) button.
 * Matches manufacturing-pro CopyInput: always white .inp (never yellow .in).
 */
const model = defineModel({ type: [Number, String, null], default: null })

defineProps({
  ariaLabel: { type: String, default: '' },
  invalid: { type: Boolean, default: false },
  min: { type: [Number, String], default: undefined },
  max: { type: [Number, String], default: undefined },
  step: { type: [Number, String], default: 'any' },
  suffix: { type: String, default: '' },
  copy: { type: Boolean, default: true },
  disabled: { type: Boolean, default: false },
  readonly: { type: Boolean, default: false },
  inputClass: { type: String, default: '' },
  title: { type: String, default: '' },
})

const emit = defineEmits(['change', 'copy', 'focus'])
</script>

<template>
  <span class="cin">
    <input
      v-model.number="model"
      :class="['inp', inputClass]"
      dir="ltr"
      type="number"
      :step="step"
      :min="min"
      :max="max"
      :disabled="disabled"
      :readonly="readonly"
      :title="title"
      :aria-label="ariaLabel"
      :aria-invalid="invalid || undefined"
      @focus="($event) => { $event.target.select(); emit('focus', $event) }"
      @change="emit('change', $event)"
    >
    <span v-if="suffix" class="cin-suffix" aria-hidden="true">{{ suffix }}</span>
    <button
      v-if="copy && !disabled"
      type="button"
      class="cin-dots"
      :title="tx('Repeat this value for the rest of the row')"
      :aria-label="tx('Repeat this value for the rest of the row')"
      @click="emit('copy')"
    >
      ⋯
    </button>
  </span>
</template>
