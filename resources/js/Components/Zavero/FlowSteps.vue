<script setup>
import { Link } from '@inertiajs/vue3'
import { tx } from '@/i18n/tx'

// The steps of an analysis module (map the fields, upload the data, read the reports) in a page head.
// steps: [{ label, href?, done?, current? }] — a step with an href is a link; the current step is marked for screen readers.
defineProps({
  steps: { type: Array, required: true },
  label: { type: String, default: 'Steps' },
})
</script>

<template>
  <ol class="flow-steps" :aria-label="label">
    <li
      v-for="(step, i) in steps"
      :key="step.label"
      :class="{ done: step.done, current: step.current }"
      :aria-current="step.current ? 'step' : undefined"
    >
      <Link v-if="step.href" :href="step.href" class="flow-step">
        <span class="flow-no" aria-hidden="true">{{ step.done ? '✓' : i + 1 }}</span>{{ tx(step.label) }}
      </Link>
      <span v-else class="flow-step">
        <span class="flow-no" aria-hidden="true">{{ step.done ? '✓' : i + 1 }}</span>{{ tx(step.label) }}
      </span>
    </li>
  </ol>
</template>

<style scoped>
.flow-steps {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.flow-steps li {
  display: flex;
  align-items: center;
  gap: 6px;
}

/* a short line between two steps */
.flow-steps li + li::before {
  content: "";
  width: 18px;
  height: 1px;
  background: var(--line-2);
}

.flow-step {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 12px 4px 5px;
  border: 1px solid var(--line-2);
  border-radius: 999px;
  background: var(--card);
  color: var(--mute);
  font-size: 12.5px;
  font-weight: 600;
  white-space: nowrap;
}

a.flow-step:hover {
  border-color: var(--sec);
  color: var(--sec-ink);
}

.flow-no {
  display: grid;
  place-items: center;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  background: var(--surface-3);
  color: var(--ink);
  font-size: 11px;
  font-weight: 700;
}

.done .flow-no {
  background: var(--green-soft);
  color: var(--green-ink);
}

.current .flow-step {
  border-color: transparent;
  background: var(--sec-btn);
  color: white;
}

.current .flow-no {
  background: var(--card);
  color: var(--sec-ink);
}
</style>
