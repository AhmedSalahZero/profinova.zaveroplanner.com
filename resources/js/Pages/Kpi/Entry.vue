<template>
  <Head :title="tx('KPI Entry — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="route('company.kpis.index', company.id)" class="backlink">{{ tx('← Back to KPI Dashboard') }}</Link>
        <p class="eyebrow mt2">{{ tx('KPIs') }}</p>
        <h2>{{ tx('KPI Data Entry') }}</h2>
        <p class="lead mb0">{{ tx('{name} — Enter targets and actuals', { name: company.name }) }}</p>
      </div>
    </div>

    <p v-if="$page.props.flash?.success" class="note ok">✅ {{ $page.props.flash.success }}</p>

    <!-- the period -->
    <section class="card row kpi-bar">
      <div class="fld">
        <label class="fld-label" for="kpi-type">{{ tx('Period Type') }}</label>
        <select id="kpi-type" v-model="form.period_type" class="sel" @change="onPeriodChange">
          <option value="monthly">{{ tx('Monthly') }}</option>
          <option value="quarterly">{{ tx('Quarterly') }}</option>
          <option value="annual">{{ tx('Annual') }}</option>
        </select>
      </div>
      <div class="fld">
        <label class="fld-label" for="kpi-period">{{ tx('Period') }}</label>
        <input v-if="form.period_type === 'monthly'" id="kpi-period" v-model="form.period_label" type="month" class="inp" @change="onPeriodChange" />
        <input v-else-if="form.period_type === 'annual'" id="kpi-period" v-model="form.period_label" type="number" min="2000" max="2100" placeholder="2025" class="inp kpi-year" @change="onPeriodChange" />
        <select v-else id="kpi-period" v-model="form.period_label" class="sel" @change="onPeriodChange">
          <option v-for="q in quarterOptions" :key="q" :value="q">{{ q }}</option>
        </select>
      </div>
    </section>

    <!-- the financial KPIs -->
    <p class="eyebrow">{{ tx('💰 Financial KPIs') }}</p>
    <div class="tw nomax">
      <table>
        <thead>
          <tr>
            <th>{{ tx('KPI') }}</th>
            <th>{{ tx('Unit') }} <span v-if="companyCurrency !== 'USD'" class="kpi-cur">({{ companyCurrency }})</span></th>
            <th class="num">{{ tx('Target') }}</th>
            <th class="num">{{ tx('Actual') }}</th>
            <th>{{ tx('Notes') }}</th>
            <th class="tc">{{ tx('Source') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in financialRows" :key="row.kpi_definition_id">
            <td class="name-cell"><strong>{{ tx(row.name) }}</strong></td>
            <td class="mute small"><span v-if="row.unit === 'currency'">{{ companyCurrency }}</span><span v-else>{{ tx(formatUnit(row.unit)) }}</span></td>
            <td class="num"><input v-model="form.entries[row._idx].target" type="number" step="any" class="inp kpi-num" placeholder="—" :aria-label="tx('{name} target', { name: row.name })" /></td>
            <td class="num">
              <div v-if="row.auto_synced" class="kpi-synced">
                <strong class="kpi-auto-v">{{ formatValue(row.actual, row.unit) }}</strong>
                <span class="mute small">{{ tx('⚡ Auto-synced') }}</span>
              </div>
              <input v-else v-model="form.entries[row._idx].actual" type="number" step="any" class="inp kpi-num" placeholder="—" :aria-label="tx('{name} actual', { name: row.name })" />
            </td>
            <td><input v-model="form.entries[row._idx].notes" type="text" class="inp kpi-note" :placeholder="tx('Optional note')" :aria-label="tx('{name} note', { name: row.name })" /></td>
            <td class="tc"><span class="badge kpi-tone" :class="row.source === 'auto_fs' ? 'tone-cyan' : 'kpi-plain'">{{ row.source === 'auto_fs' ? tx('⚡ Auto') : tx('✏️ Manual') }}</span></td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- the non-financial KPIs -->
    <p class="eyebrow kpi-nf">{{ tx('📋 Non-Financial KPIs') }}</p>
    <div class="tw nomax">
      <table>
        <thead>
          <tr>
            <th>{{ tx('KPI') }}</th>
            <th>{{ tx('Unit') }}</th>
            <th class="num">{{ tx('Target') }}</th>
            <th class="num">{{ tx('Actual') }}</th>
            <th>{{ tx('Notes') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in nonFinancialRows" :key="row.kpi_definition_id">
            <td class="name-cell"><strong>{{ tx(row.name) }}</strong></td>
            <td class="mute small kpi-unit">{{ tx(formatUnit(row.unit)) }}</td>
            <td class="num"><input v-model="form.entries[row._idx].target" type="number" step="any" class="inp kpi-num" placeholder="—" :aria-label="tx('{name} target', { name: row.name })" /></td>
            <td class="num"><input v-model="form.entries[row._idx].actual" type="number" step="any" class="inp kpi-num" placeholder="—" :aria-label="tx('{name} actual', { name: row.name })" /></td>
            <td><input v-model="form.entries[row._idx].notes" type="text" class="inp kpi-note" :placeholder="tx('Optional note')" :aria-label="tx('{name} note', { name: row.name })" /></td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="row kpi-save">
      <button type="button" class="btn" :disabled="form.processing" @click="submit">{{ form.processing ? tx('Saving...') : tx('Save KPI Data') }}</button>
    </div>

  </ZaveroLayout>
</template>

<script setup>
import { computed } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:     Object,
  rows:        Array,
  periodType:  String,
  periodLabel: String,
})

// This now reads the real currency from the company
const companyCurrency = computed(() => {
  return (props.company?.currency || 'USD').toUpperCase().trim()
})

const entriesInit = props.rows.map(row => ({
  kpi_definition_id: row.kpi_definition_id,
  target:            row.target ?? '',
  actual:            row.actual ?? '',
  notes:             row.notes ?? '',
}))

const form = useForm({
  period_type:  props.periodType,
  period_label: props.periodLabel,
  entries:      entriesInit,
})

const rowsWithIdx      = props.rows.map((row, i) => ({ ...row, _idx: i }))
const financialRows    = computed(() => rowsWithIdx.filter(r => r.category === 'financial'))
const nonFinancialRows = computed(() => rowsWithIdx.filter(r => r.category === 'non_financial'))

const quarterOptions = computed(() => {
  const opts = []
  const currentYear = new Date().getFullYear()
  const from = currentYear - 3
  const to   = currentYear + 2
  for (let y = from; y <= to; y++)
    for (let q = 1; q <= 4; q++)
      opts.push(`${y}-Q${q}`)
  return opts
})

function onPeriodChange() {
  router.get(route('company.kpis.entry', props.company.id), {
    period_type:  form.period_type,
    period_label: form.period_label,
  }, { preserveState: true, preserveScroll: true })
}

function submit() {
  form.post(route('company.kpis.save-entry', props.company.id))
}

// NEW FORMAT FUNCTION – uses the real company currency
function formatUnit(unit) {
  if (!unit) return ''
  return unit.charAt(0).toUpperCase() + unit.slice(1)
}

function formatValue(val, unit) {
  if (val === null || val === undefined || val === '') return '—'

  if (unit === 'currency') {
    try {
      const formatter = new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: companyCurrency.value,
        maximumFractionDigits: 0,
        minimumFractionDigits: 0,
      })
      return formatter.format(val)
    } catch (err) {
      console.warn(tx('Invalid currency code:'), companyCurrency.value)
      return new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(val) + ' ' + companyCurrency.value
    }
  }

  if (unit === 'percentage') return val.toFixed(1) + '%'
  if (unit === 'ratio')      return val.toFixed(2) + 'x'

  return new Intl.NumberFormat('en-US').format(val)
}
</script>








<!-- <script setup>
import { computed } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  company:     Object,
  rows:        Array,
  periodType:  String,
  periodLabel: String,
})

const entriesInit = props.rows.map(row => ({
  kpi_definition_id: row.kpi_definition_id,
  target:            row.target ?? '',
  actual:            row.actual ?? '',
  notes:             row.notes ?? '',
}))

const form = useForm({
  period_type:  props.periodType,
  period_label: props.periodLabel,
  entries:      entriesInit,
})

const rowsWithIdx      = props.rows.map((row, i) => ({ ...row, _idx: i }))
const financialRows    = computed(() => rowsWithIdx.filter(r => r.category === 'financial'))
const nonFinancialRows = computed(() => rowsWithIdx.filter(r => r.category === 'non_financial'))

const quarterOptions = computed(() => {
  const opts = []
  const currentYear = new Date().getFullYear()
  const from = currentYear - 3
  const to   = currentYear + 2
  for (let y = from; y <= to; y++)
    for (let q = 1; q <= 4; q++)
      opts.push(`${y}-Q${q}`)
  return opts
})

function onPeriodChange() {
  router.get(route('company.kpis.entry', props.company.id), {
    period_type:  form.period_type,
    period_label: form.period_label,
  })
}

function submit() {
  form.post(route('company.kpis.save-entry', props.company.id))
}

function formatValue(val, unit) {
  if (val === null || val === undefined || val === '') return '—'
  if (unit === 'currency')   return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 0 }).format(val)
  if (unit === 'percentage') return val.toFixed(1) + '%'
  if (unit === 'ratio')      return val.toFixed(2) + 'x'
  return new Intl.NumberFormat('en-US').format(val)
}
</script> -->

<style scoped>
.kpi-bar {
  align-items: flex-end;
  gap: var(--s3) var(--s4);
}

.kpi-year {
  width: 110px;
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.kpi-cur {
  font-weight: 500;
  text-transform: none;
}

.kpi-nf {
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
}

.kpi-unit {
  text-transform: capitalize;
}

.kpi-num {
  width: 140px;
  text-align: end;
}

.kpi-note {
  width: 190px;
}

.kpi-synced {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
}

.kpi-auto-v {
  color: color-mix(in srgb, var(--k6) 72%, var(--ink));
}

.kpi-tone {
  background: color-mix(in srgb, var(--tone, var(--faint)) 14%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--mute)) 72%, var(--ink));
}

.kpi-plain {
  background: var(--surface-3);
  color: var(--mute);
}

.kpi-save {
  justify-content: flex-end;
  margin-top: var(--s4);
}
</style>
