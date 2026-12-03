<template>
  <Head :title="tx('KPI Dashboard — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}`" class="backlink">{{ tx('← Back to {name}', { name: company.name }) }}</Link>
        <p class="eyebrow mt2">{{ tx('KPIs') }}</p>
        <h2>{{ tx('KPI Dashboard') }}</h2>
        <p class="lead mb0">{{ tx('{name} — Performance tracking', { name: company.name }) }}</p>
      </div>
      <div class="actions">
        <Link :href="route('company.kpis.entry', { company: company.id, period_type: selectedType, period_label: selectedLabel })" class="btn">{{ tx('Enter / Edit KPIs') }}</Link>
        <Link :href="route('company.kpis.library', company.id)" class="btn btn-line">{{ tx('KPI Library') }}</Link>
      </div>
    </div>

    <p v-if="page.props.flash?.success" class="note ok">✅ {{ page.props.flash.success }}</p>

    <!-- the period and the filter -->
    <section class="card row kpi-bar">
      <div class="fld">
        <label class="fld-label" for="kpi-type">{{ tx('Period Type') }}</label>
        <select id="kpi-type" v-model="selectedType" class="sel" @change="onTypeChange">
          <option value="monthly">{{ tx('Monthly') }}</option>
          <option value="quarterly">{{ tx('Quarterly') }}</option>
          <option value="annual">{{ tx('Annual') }}</option>
        </select>
      </div>
      <div class="fld">
        <label class="fld-label" for="kpi-period">{{ tx('Period') }}</label>
        <input v-if="selectedType === 'monthly'" id="kpi-period" v-model="selectedLabel" type="month" class="inp" @change="onPeriodChange" />
        <input v-else-if="selectedType === 'annual'" id="kpi-period" v-model="selectedLabel" type="number" min="2000" max="2100" placeholder="2025" class="inp kpi-year" @change="onPeriodChange" />
        <select v-else id="kpi-period" v-model="selectedLabel" class="sel" @change="onPeriodChange">
          <option v-for="q in quarterOptions" :key="q" :value="q">{{ q }}</option>
        </select>
      </div>
      <div class="seg kpi-filter" role="group" :aria-label="tx('Category')">
        <button v-for="cat in ['all', 'financial', 'non_financial']" :key="cat" type="button" class="btn sm" :class="{ 'btn-line': localFilterCat !== cat }" :aria-pressed="String(localFilterCat === cat)" @click="localFilterCat = cat">
          {{ cat === 'all' ? tx('All') : cat === 'financial' ? tx('💰 Financial') : tx('📋 Non-Financial') }}
        </button>
      </div>
    </section>

    <!-- the cards -->
    <p class="eyebrow">{{ tx('Performance Overview') }}</p>
    <p v-if="filteredCards.length === 0" class="mute small tc">{{ tx('No KPIs to display for this filter.') }}</p>
    <div class="kpi-cards">
      <section v-for="card in filteredCards" :key="card.id" class="card kpi-card">
        <div class="row kpi-card-head">
          <span class="kpi-cat" :class="card.category === 'financial' ? 'tone-blue' : 'tone-violet'">{{ card.category === 'financial' ? tx('Financial') : tx('Non-Financial') }}</span>
          <span class="kpi-dot" :class="statusDot(card.status)" :title="statusLabel(card.status)"></span>
        </div>
        <p class="kpi-name">{{ tx(card.name) }}</p>
        <p class="kpi-actual"><span class="num">{{ formatValue(card.actual, card.unit) }}</span></p>
        <p class="kpi-target pos">{{ tx('Target:') }} <span class="num">{{ formatValue(card.target, card.unit) }}</span></p>
        <div v-if="card.actual !== null && card.target !== null" class="row gap2">
          <span class="badge num" :class="varianceBadge(card.status)">{{ card.variance_pct !== null ? (card.variance_pct > 0 ? '+' : '') + card.variance_pct.toFixed(1) + '%' : '—' }}</span>
          <span class="kpi-status" :class="statusText(card.status)">{{ statusLabel(card.status) }}</span>
        </div>
        <p v-else class="mute small mb0"><i>{{ tx('No data entered') }}</i></p>
        <div class="kpi-spark" aria-hidden="true">
          <span v-for="(t, i) in card.trend" :key="i" :class="t.actual !== null ? 'kpi-v' : 'kpi-gap'" :style="{ height: sparkHeight(t.actual, card.trend) + '%' }"></span>
        </div>
      </section>
    </div>

    <!-- the detail table -->
    <p class="eyebrow">{{ tx('Detailed Breakdown') }}</p>
    <div class="tw nomax">
      <table>
        <thead>
          <tr>
            <th>{{ tx('KPI') }}</th>
            <th>{{ tx('Category') }}</th>
            <th class="num">{{ tx('Target') }}</th>
            <th class="num">{{ tx('Actual') }}</th>
            <th class="num">{{ tx('Variance') }}</th>
            <th class="tc">{{ tx('Status') }}</th>
            <th>{{ tx('Source') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="card in filteredCards" :key="'t' + card.id">
            <td class="name-cell"><strong>{{ tx(card.name) }}</strong></td>
            <td><span class="badge kpi-tone" :class="card.category === 'financial' ? 'tone-blue' : 'tone-violet'">{{ card.category === 'financial' ? tx('Financial') : tx('Non-Financial') }}</span></td>
            <td class="num mute">{{ formatValue(card.target, card.unit) }}</td>
            <td class="num"><strong>{{ formatValue(card.actual, card.unit) }}</strong></td>
            <td class="num">
              <span v-if="card.variance_pct !== null" class="badge" :class="varianceBadge(card.status)">{{ (card.variance_pct > 0 ? '+' : '') + card.variance_pct.toFixed(1) + '%' }}</span>
              <span v-else class="mute">—</span>
            </td>
            <td class="tc"><span :class="statusBadge(card.status)">{{ statusLabel(card.status) }}</span></td>
            <td><span class="badge kpi-tone" :class="card.source === 'auto_fs' ? 'tone-cyan' : 'kpi-plain'">{{ card.source === 'auto_fs' ? tx('⚡ Auto') : tx('✏️ Manual') }}</span></td>
          </tr>
        </tbody>
      </table>
    </div>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { tx } from '@/i18n/tx'

const page = usePage()
const props = defineProps({
  company:     Object,
  cards:       Array,
  periodType:  String,
  periodLabel: String,
})

const companyCurrency = computed(() => {
  return (props.company?.currency || 'EGP').toUpperCase().trim()
})

const selectedType  = ref(props.periodType  ?? 'monthly')
const selectedLabel = ref(props.periodLabel ?? '')

// ── Bug Fix 2: use a local ref for category filter (not mutating props) ──────
const localFilterCat = ref('all')

// ── Bug Fix 3: when the period TYPE changes, reset the label to a valid
//    default for the new type so the picker is never left with a stale value ──
function onTypeChange() {
  const now = new Date()

  if (selectedType.value === 'monthly') {
    const y = now.getFullYear()
    const m = String(now.getMonth() + 1).padStart(2, '0')
    selectedLabel.value = `${y}-${m}`

  } else if (selectedType.value === 'quarterly') {
    const y = now.getFullYear()
    const q = Math.ceil((now.getMonth() + 1) / 3)
    selectedLabel.value = `${y}-Q${q}`

  } else {
    // annual
    selectedLabel.value = String(now.getFullYear())
  }

  // Now fire the actual navigation with the fresh label
  onPeriodChange()
}

function onPeriodChange() {
  if (!selectedLabel.value) return
  router.get(
    route('company.kpis.index', props.company.id),
    { period_type: selectedType.value, period_label: String(selectedLabel.value) },
    { preserveState: true }
  )
}

// Quarter options: 3 years back → 2 years forward
const quarterOptions = computed(() => {
  const opts = []
  const now  = new Date()
  const from = now.getFullYear() - 3
  const to   = now.getFullYear() + 2
  for (let y = from; y <= to; y++)
    for (let q = 1; q <= 4; q++)
      opts.push(`${y}-Q${q}`)
  return opts
})

// ── Bug Fix 2: filteredCards now uses localFilterCat (reactive) ──────────────
const filteredCards = computed(() => {
  const all = props.cards ?? []
  if (localFilterCat.value === 'all') return all
  return all.filter(c => c.category === localFilterCat.value)
})

function formatValue(val, unit) {
  if (val === null || val === undefined) return '—'

  if (unit === 'currency') {
    try {
      return new Intl.NumberFormat('en-US', {
        style:                'currency',
        currency:             companyCurrency.value,
        maximumFractionDigits: 0,
        minimumFractionDigits: 0,
      }).format(val)
    } catch {
      return new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(val) + ' ' + companyCurrency.value
    }
  }

  if (unit === 'percentage') return val.toFixed(1) + '%'
  if (unit === 'ratio')      return val.toFixed(2) + 'x'
  return new Intl.NumberFormat('en-US').format(val)
}

// the colours of a status, as ZAVERO classes: on track green, watch amber, at risk red, no data grey
function statusDot(s) {
  return { on_track: 'tone-green', watch: 'tone-amber', at_risk: 'tone-red' }[s] ?? ''
}
function statusText(s) {
  return { on_track: 'pos', watch: 't-amber', at_risk: 'neg', no_data: 'mute' }[s] ?? 'mute'
}
function statusLabel(s) {
  return { on_track: tx('On Track'), watch: 'Watch', at_risk: tx('At Risk'), no_data: tx('No Data') }[s] ?? '—'
}
function statusBadge(s) {
  return { on_track: 'badge b-green', watch: 'badge b-amber', at_risk: 'badge b-red' }[s] ?? 'badge kpi-plain'
}
function varianceBadge(s) {
  return { on_track: 'b-green', watch: 'b-amber', at_risk: 'b-red' }[s] ?? 'kpi-plain'
}
function sparkHeight(val, trend) {
  const vals = (trend ?? []).map(t => t.actual).filter(v => v !== null)
  if (!vals.length || val === null) return 20
  const min = Math.min(...vals), max = Math.max(...vals)
  if (max === min) return 50
  return Math.max(10, ((val - min) / (max - min)) * 100)
}
</script>

<style scoped>
.kpi-bar {
  align-items: flex-end;
  gap: var(--s3) var(--s4);
}

.kpi-year {
  width: 110px;
}

.kpi-filter {
  margin-inline-start: auto;
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

/* the KPI cards */
.kpi-cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 240px), 1fr));
  gap: var(--s4);
  margin-bottom: var(--s4);
}

.kpi-card {
  margin-bottom: 0;
}

.kpi-card-head {
  justify-content: space-between;
  margin-bottom: var(--s2);
}

.kpi-cat {
  color: color-mix(in srgb, var(--tone, var(--mute)) 72%, var(--ink));
  font-size: 11.5px;
  font-weight: 700;
  letter-spacing: .05em;
  text-transform: uppercase;
}

/* the status dot: green, amber, red, or grey for no data */
.kpi-dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: var(--tone, var(--faint));
}

.kpi-name {
  margin: 0 0 var(--s2);
  font-weight: 600;
  line-height: 1.3;
}

.kpi-actual {
  margin: 0;
  font-size: 24px;
  font-weight: 700;
}

.kpi-target {
  margin: 2px 0 var(--s2);
  font-size: 13px;
}

.kpi-status {
  font-size: 11.5px;
  font-weight: 700;
  letter-spacing: .04em;
  text-transform: uppercase;
}

/* the sparkline: one bar per period, grey where there is no figure */
.kpi-spark {
  display: flex;
  align-items: flex-end;
  gap: 2px;
  height: 28px;
  margin-top: var(--s3);
}

.kpi-spark > span {
  flex: 1;
  border-radius: 2px;
}

.kpi-v {
  background: color-mix(in srgb, var(--blue) 60%, transparent);
}

.kpi-gap {
  background: var(--surface-3);
}

/* a badge in the tone of its category or source */
.kpi-tone {
  background: color-mix(in srgb, var(--tone, var(--faint)) 14%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--mute)) 72%, var(--ink));
}

.kpi-plain {
  background: var(--surface-3);
  color: var(--mute);
}
</style>
