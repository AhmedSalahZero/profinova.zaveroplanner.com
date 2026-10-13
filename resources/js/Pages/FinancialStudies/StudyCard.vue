<template>
  <div class="fv-company-card group">

    <!-- ── Card Header ── -->
    <div class="flex items-start justify-between gap-3 mb-4 pb-4 border-b fv-border">
      <div class="flex-1 min-w-0">
        <!-- Type badge + duration -->
        <div class="flex items-center gap-2 mb-1.5">
          <span :class="typeBadgeClass">
            {{ type === 'annual' ? 'Annual Plan' : 'Multi-Year Plan' }}
          </span>
          <span class="text-xs fv-text-muted font-mono">
            {{ study.duration_years }}Y
          </span>
        </div>
        <h3 class="font-bold fv-text-primary text-base leading-tight truncate">
          {{ study.name }}
        </h3>
      </div>
      <span class="text-xs font-mono fv-text-muted fv-card-bg border fv-border px-2 py-1 rounded flex-shrink-0">
        {{ study.study_currency }}
      </span>
    </div>

    <!-- ── Dates Row ── -->
    <div class="grid grid-cols-2 gap-3 text-xs mb-4">
      <div>
        <p class="fv-text-muted uppercase tracking-widest font-semibold mb-0.5">Start</p>
        <p class="fv-text-primary">{{ formatDate(study.study_start_date) }}</p>
      </div>
      <div>
        <p class="fv-text-muted uppercase tracking-widest font-semibold mb-0.5">End</p>
        <p class="fv-text-primary">{{ formatDate(study.study_end_date) }}</p>
      </div>
      <div>
        <p class="fv-text-muted uppercase tracking-widest font-semibold mb-0.5">Created</p>
        <p class="fv-text-primary">{{ formatDate(study.created_at) }}</p>
      </div>
      <div v-if="type === 'annual'">
        <p class="fv-text-muted uppercase tracking-widest font-semibold mb-0.5">Actuals</p>
        <p :class="study.has_actuals ? 'text-emerald-400' : 'fv-text-muted'">
          {{ study.has_actuals ? '✓ Entered' : 'Not yet' }}
        </p>
      </div>
    </div>

    <!-- ── Step Progress ── -->
    <div class="mb-4">
      <div class="flex items-center justify-between mb-1.5">
        <p class="text-xs fv-text-muted">Completion</p>
        <p class="text-xs font-medium" :class="completedSteps === totalSteps ? 'text-emerald-400' : 'fv-text-muted'">
          {{ completedSteps }} / {{ totalSteps }} steps
        </p>
      </div>
      <div class="flex gap-1">
        <div
          v-for="(step, i) in stepFlags"
          :key="i"
          :title="step.label"
          :class="[
            'flex-1 h-2 rounded-full transition-colors',
            step.done ? 'bg-emerald-500' : 'bg-white/5'
          ]"
        ></div>
      </div>
      <p v-if="completedSteps === totalSteps" class="text-xs text-emerald-400 mt-1.5 font-medium">
        ✓ All steps complete
      </p>
      <p v-else class="text-xs fv-text-muted mt-1.5">
        Next: {{ nextStepLabel }}
      </p>
    </div>

    <!-- ── Action Buttons ── -->
    <div class="flex items-center gap-2 pt-3 border-t fv-border">
      <!-- Edit Setup -->
      <Link
        :href="route('company.financial-studies.edit', { company: company.id, study: study.id })"
        class="fv-action-btn" title="Edit Setup">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
        </svg>
      </Link>

      <!-- Continue / Results -->
      <Link
        :href="continueLink"
        :class="[
          'flex-1 flex items-center justify-center gap-1.5 text-xs font-semibold px-3 py-2 rounded-lg transition-colors',
          completedSteps === totalSteps
            ? 'bg-emerald-600/20 text-emerald-400 border border-emerald-600/30 hover:bg-emerald-600/30'
            : (type === 'annual' ? 'bg-blue-600 hover:bg-blue-700 text-white' : 'bg-purple-600 hover:bg-purple-700 text-white')
        ]"
      >
        {{ completedSteps === totalSteps ? 'View Results' : 'Continue' }}
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
        </svg>
      </Link>

      <!-- Delete -->
      <button
        @click="$emit('delete', study)"
        class="fv-action-btn fv-action-btn-danger" title="Delete">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
        </svg>
      </button>
    </div>

  </div>
</template>

<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'

const props = defineProps({
  study:   { type: Object, required: true },
  company: { type: Object, required: true },
  type:    { type: String, required: true }, // 'annual' | 'multiyear'
})

defineEmits(['delete'])

// ── Step definitions ──────────────────────────────────────────────────────────
const STEPS = [
  { label: 'Setup',                flag: null                    },
  { label: 'General Assumptions',  flag: 'has_general_assumptions' },
  { label: 'Sales',                flag: 'has_sales'             },
  { label: 'Manpower',             flag: 'has_manpower'          },
  { label: 'Expenses',             flag: 'has_expenses'          },
  { label: 'Fixed Assets',         flag: 'has_fixed_assets'      },
  { label: 'Opening Balance',      flag: 'has_opening_balance'   },
  { label: 'Results',              flag: 'has_results'           },
]

const stepFlags = computed(() =>
  STEPS.map(s => ({
    label: s.label,
    done:  s.flag === null ? true : !!props.study[s.flag],
  }))
)

const totalSteps    = computed(() => STEPS.length)
const completedSteps = computed(() => stepFlags.value.filter(s => s.done).length)

const nextStepLabel = computed(() => {
  const first = stepFlags.value.findIndex(s => !s.done)
  return first === -1 ? 'Complete ✓' : `Step ${first + 1}: ${STEPS[first].label}`
})

const continueLink = computed(() => {
  const base = route('company.financial-studies.edit', { company: props.company.id, study: props.study.id })
  const flags = stepFlags.value
  const firstIncomplete = flags.findIndex(s => !s.done)
  if (firstIncomplete === -1) {
    return route('company.financial-studies.results', { company: props.company.id, study: props.study.id })
  }
  const stepName = STEPS[firstIncomplete].label.toLowerCase().replace(/ /g, '-')
  if (stepName === 'setup') return base
  if (stepName === 'general-assumptions') return route('company.financial-studies.general-assumptions', { company: props.company.id, study: props.study.id })
  return route(`company.financial-studies.${stepName}`, { company: props.company.id, study: props.study.id })
})

// ── Badges ────────────────────────────────────────────────────────────────────
const typeBadgeClass = computed(() =>
  props.type === 'annual'
    ? 'text-xs font-bold px-2 py-0.5 rounded-full bg-blue-600/20 text-blue-300 border border-blue-600/30'
    : 'text-xs font-bold px-2 py-0.5 rounded-full bg-purple-600/20 text-purple-300 border border-purple-600/30'
)

// ── Helpers ───────────────────────────────────────────────────────────────────
function formatDate(d) {
  if (!d) return '—'
  return new Date(d).toLocaleDateString('en-US', { year: 'numeric', month: 'short' })
}
</script>