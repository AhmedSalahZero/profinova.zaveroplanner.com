<template>
  <Head :title="tx('Statistica')" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <Link href="/companies" class="small sx-back">{{ tx('← Portfolio Companies') }}</Link>
        <h2><span aria-hidden="true">📊</span> {{ tx('Statistica') }}</h2>
        <p class="lead mb0">{{ tx('{name} · Macro market data tracker', { name: company.name }) }}</p>
      </div>
      <div class="actions">
        <Link :href="`/companies/${props.company.id}/statistica/compare`" class="btn btn-line">{{ tx('Compare Series') }}</Link>
        <Link :href="route('company.statistica.multivariate-forecast', { company: company.id })" class="btn btn-line">{{ tx('Multivariate Forecast') }}</Link>
        <button v-if="canEdit" type="button" class="btn" @click="openCreate">{{ tx('+ New Series') }}</button>
        <span v-else class="badge sx-viewonly">{{ tx('View Only') }}</span>
      </div>
    </div>

    <nav class="subtabs" :aria-label="tx('Categories')">
      <button v-for="cat in categories" :key="cat.key" type="button" :class="{ on: activeCategory === cat.key }" :aria-pressed="String(activeCategory === cat.key)" @click="activeCategory = cat.key">
        <span aria-hidden="true">{{ cat.icon }}</span> {{ tx(cat.label) }} <span class="sx-count">{{ countByCategory(cat.key) }}</span>
      </button>
    </nav>

    <p v-if="$page.props.flash?.success" class="note ok">{{ $page.props.flash.success }}</p>

    <div v-if="filteredSeries.length === 0" class="empty sx-empty">
      <strong>{{ tx('No data series yet') }}</strong>
      <p class="mute small mb0">{{ tx('Create your first series to start tracking FX rates, commodity prices, or any market metric.') }}</p>
      <button v-if="canEdit" type="button" class="btn" @click="openCreate">{{ tx('+ Create First Series') }}</button>
    </div>

    <!-- each series in its own colour, the one it was saved with -->
    <div v-else class="sx-grid">
      <article v-for="s in filteredSeries" :key="s.id" class="card sx-card" :style="{ '--series': s.color }">
        <div class="sx-card-head">
          <div class="sx-card-title">
            <div class="row gap2">
              <span class="badge sx-cat">{{ categoryLabel(s.category) }}</span>
              <span class="badge sx-freq">{{ s.frequency }}</span>
            </div>
            <h3 class="mb0">{{ s.name }}</h3>
            <p v-if="s.source" class="mute small mb0">{{ tx('Source: {source}', { source: s.source }) }}</p>
          </div>
          <div v-if="canEdit" class="sx-tools">
            <button type="button" class="sx-ic" :aria-label="tx('Edit {name}', { name: s.name })" :title="tx('Edit {name}', { name: s.name })" @click="openEdit(s)">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
            </button>
            <button type="button" class="sx-ic dng" :aria-label="tx('Delete {name}', { name: s.name })" :title="tx('Delete {name}', { name: s.name })" @click="confirmDelete(s)">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
            </button>
          </div>
        </div>

        <div class="sx-value-row">
          <div>
            <p v-if="s.latest_value !== null" class="mb0"><b class="num sx-value">{{ formatValue(s.latest_value) }}</b> <span class="mute small">{{ s.unit }}</span></p>
            <p v-else class="mute small mb0"><em>{{ tx('No data yet') }}</em></p>
            <p v-if="s.latest_date" class="mute small mb0">{{ tx('{formatDate} · {entry_count} entries', { formatDate: formatDate(s.latest_date), entry_count: s.entry_count }) }}</p>
          </div>
          <span v-if="s.change_pct !== null" class="badge num" :class="s.change_pct > 0 ? 'b-green' : s.change_pct < 0 ? 'b-red' : 'sx-flat'">{{ s.change_pct > 0 ? '▲' : s.change_pct < 0 ? '▼' : '–' }} {{ Math.abs(s.change_pct) }}%</span>
        </div>

        <svg v-if="s.sparkline && s.sparkline.length > 1" class="sx-spark" viewBox="0 0 200 48" preserveAspectRatio="none" aria-hidden="true">
          <defs>
            <linearGradient :id="`grad-${s.id}`" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" class="sx-stop" stop-opacity="0.3" />
              <stop offset="100%" class="sx-stop" stop-opacity="0" />
            </linearGradient>
          </defs>
          <path :d="buildSparklineFill(s.sparkline, 200, 48)" :fill="`url(#grad-${s.id})`" />
          <path :d="buildSparkline(s.sparkline, 200, 48)" class="sx-spark-line" />
        </svg>
        <div v-else class="sx-spark sx-spark-none"><span></span></div>

        <Link :href="`/companies/${props.company.id}/statistica/${s.id}`" class="btn btn-line sx-open">{{ tx('View Detail & Forecast') }}</Link>
      </article>
    </div>

    <!-- the series form -->
    <ZvModal :open="modal.show" :title="modal.editing ? tx('Edit Series') : tx('New Data Series')" dismiss="none" @close="modal.show = false">
      <div class="sx-form">
        <div class="fld">
          <span id="sx-category-label" class="fld-label">{{ tx('Category') }}</span>
          <div class="sx-cats" role="group" aria-labelledby="sx-category-label">
            <button v-for="cat in categories.filter(c => c.key !== 'all')" :key="cat.key" type="button" class="btn sm" :class="{ 'btn-line': form.category !== cat.key }" :aria-pressed="String(form.category === cat.key)" @click="form.category = cat.key"><span aria-hidden="true">{{ cat.icon }}</span> {{ tx(cat.label) }}</button>
          </div>
        </div>

        <div v-if="presets[form.category] && presets[form.category].length > 0" class="fld">
          <span id="sx-presets-label" class="fld-label">{{ tx('Quick Presets') }}</span>
          <div class="row gap2 sx-presets" role="group" aria-labelledby="sx-presets-label">
            <button v-for="p in presets[form.category]" :key="p.name" type="button" class="btn btn-line sm" @click="applyPreset(p)">{{ p.name }}</button>
          </div>
        </div>

        <div class="sx-fields">
          <div class="fld sx-wide">
            <label class="fld-label" for="sx-name">{{ tx('Series Name *') }}</label>
            <input id="sx-name" v-model="form.name" type="text" :placeholder="tx('e.g. USD / EGP Daily Rate')" class="inp" />
          </div>
          <div class="fld">
            <label class="fld-label" for="sx-unit">{{ tx('Unit') }}</label>
            <input id="sx-unit" v-model="form.unit" type="text" :placeholder="tx('e.g. EGP, USD/bbl, %')" class="inp" />
          </div>
          <div class="fld">
            <label class="fld-label" for="sx-frequency">{{ tx('Frequency *') }}</label>
            <select id="sx-frequency" v-model="form.frequency" class="sel">
              <option value="daily">{{ tx('Daily') }}</option>
              <option value="weekly">{{ tx('Weekly') }}</option>
              <option value="monthly">{{ tx('Monthly') }}</option>
              <option value="quarterly">{{ tx('Quarterly') }}</option>
            </select>
          </div>
          <div class="fld">
            <label class="fld-label" for="sx-source">{{ tx('Source') }}</label>
            <input id="sx-source" v-model="form.source" type="text" :placeholder="tx('e.g. CBE, Bloomberg')" class="inp" />
          </div>
          <div class="fld">
            <label class="fld-label" for="sx-colour">{{ tx('Chart Color') }}</label>
            <div class="row gap2 sx-colours">
              <input id="sx-colour" v-model="form.color" type="color" class="inp sx-colour" />
              <button v-for="c in colorPalette" :key="c" type="button" class="sx-sw" :class="{ on: form.color === c }" :style="{ '--sw': c }" :aria-label="tx('Colour {c}', { c: c })" :aria-pressed="String(form.color === c)" @click="form.color = c"></button>
            </div>
          </div>
        </div>

        <div class="fld">
          <label class="fld-label" for="sx-description">{{ tx('Description') }}</label>
          <textarea id="sx-description" v-model="form.description" rows="2" :placeholder="tx('Optional notes about this series...')" class="inp"></textarea>
        </div>
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="modal.show = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="!form.name || !form.category" @click="saveForm">{{ modal.editing ? tx('Save Changes') : tx('Create Series') }}</button>
      </template>
    </ZvModal>

    <!-- the delete question -->
    <ZvModal :open="deleteModal.show" :title="tx('Delete Series')" @close="deleteModal.show = false">
      <p class="mb0">{{ tx('This will permanently delete') }} <strong>{{ deleteModal.series?.name }}</strong> {{ tx('and all its historical entries.') }}</p>
      <p class="neg small mb0"><strong>{{ tx('This action cannot be undone.') }}</strong></p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="deleteModal.show = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-red" @click="executeDelete">{{ tx('Delete Series') }}</button>
      </template>
    </ZvModal>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, Link, useForm, router, usePage } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { SERIES_PALETTE, DEFAULT_SERIES_COLOUR } from '@/Utils/seriesColours.js'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company: Object,
  series:  Array,
})

// Only admin and super-admin can create / edit / delete series and entries
const page    = usePage()
const canEdit = computed(() => {
  const user = page.props.auth?.user
  return user?.is_super_admin || ['company_admin', 'manager'].includes(user?.role)
})

const activeCategory = ref('all')

const categories = [
  { key: 'all',           label: tx('All'),             icon: '📊' },
  { key: 'fx_rates',      label: tx('FX Rates'),        icon: '💱' },
  { key: 'oil_energy',    label: tx('Oil & Energy'),     icon: '🛢️' },
  { key: 'commodities',   label: tx('Commodities'),      icon: '🌾' },
  { key: 'interest_rates',label: tx('Interest Rates'),   icon: '🏦' },
  { key: 'custom',        label: tx('Custom'),           icon: '⚙️' },
]

const presets = {
  fx_rates: [
    { name: 'USD / EGP', unit: 'EGP', frequency: 'daily', source: 'CBE' },
    { name: 'EUR / EGP', unit: 'EGP', frequency: 'daily', source: 'CBE' },
    { name: 'GBP / EGP', unit: 'EGP', frequency: 'daily', source: 'CBE' },
    { name: 'USD / EUR', unit: 'EUR', frequency: 'daily', source: 'ECB' },
    { name: 'SAR / EGP', unit: 'EGP', frequency: 'daily', source: 'CBE' },
  ],
  oil_energy: [
    { name: tx('Brent Crude Oil'), unit: 'USD/bbl', frequency: 'daily', source: 'ICE' },
    { name: tx('WTI Crude Oil'),   unit: 'USD/bbl', frequency: 'daily', source: 'NYMEX' },
    { name: tx('Natural Gas'),     unit: 'USD/MMBtu', frequency: 'daily', source: 'NYMEX' },
    { name: tx('Gasoline Egypt'),  unit: 'EGP/L',   frequency: 'monthly', source: 'EGPC' },
  ],
  commodities: [
    { name: tx('Steel (HRC)'),   unit: 'USD/ton', frequency: 'weekly', source: 'LME' },
    { name: tx('Wheat'),         unit: 'USD/bu',  frequency: 'weekly', source: 'CBOT' },
    { name: tx('Cotton'),        unit: 'USD/lb',  frequency: 'weekly', source: 'ICE' },
    { name: tx('Copper'),        unit: 'USD/ton', frequency: 'daily',  source: 'LME' },
    { name: tx('Aluminum'),      unit: 'USD/ton', frequency: 'daily',  source: 'LME' },
    { name: tx('Gold'),          unit: 'USD/oz',  frequency: 'daily',  source: 'COMEX' },
  ],
  interest_rates: [
    { name: tx('CBE Overnight Deposit'),  unit: '%', frequency: 'monthly', source: 'CBE' },
    { name: tx('CBE Overnight Lending'),  unit: '%', frequency: 'monthly', source: 'CBE' },
    { name: tx('Egypt T-Bill 91D'),       unit: '%', frequency: 'weekly',  source: 'CBE' },
    { name: 'SOFR',                   unit: '%', frequency: 'daily',   source: 'Fed' },
    { name: 'EURIBOR 3M',             unit: '%', frequency: 'daily',   source: 'ECB' },
  ],
  custom: [],
}

// the colours a series can be saved with: data the user chooses, kept exactly as they were
const colorPalette = SERIES_PALETTE

const filteredSeries = computed(() =>
  activeCategory.value === 'all'
    ? props.series
    : props.series.filter(s => s.category === activeCategory.value)
)

const countByCategory = (key) =>
  key === 'all' ? props.series.length : props.series.filter(s => s.category === key).length

const categoryLabel = (key) => categories.find(c => c.key === key)?.label ?? key

// ── Modal state ──────────────────────────────────────────────────────────────
const modal = reactive({ show: false, editing: null })
const form  = reactive({
  name: '', category: 'fx_rates', unit: '', frequency: 'daily',
  color: DEFAULT_SERIES_COLOUR, description: '', source: '',
})

const openCreate = () => {
  Object.assign(form, { name: '', category: 'fx_rates', unit: '', frequency: 'daily', color: DEFAULT_SERIES_COLOUR, description: '', source: '' })
  modal.editing = null
  modal.show    = true
}

const openEdit = (s) => {
  Object.assign(form, {
    name: s.name, category: s.category, unit: s.unit,
    frequency: s.frequency, color: s.color,
    description: s.description ?? '', source: s.source ?? '',
  })
  modal.editing = s.id
  modal.show    = true
}

const applyPreset = (p) => {
  form.name      = p.name
  form.unit      = p.unit
  form.frequency = p.frequency
  form.source    = p.source
}

const saveForm = () => {
  if (modal.editing) {
    router.put(`/companies/${props.company.id}/statistica/${modal.editing}`, { ...form }, {
      onSuccess: () => { modal.show = false }
    })
  } else {
    router.post(`/companies/${props.company.id}/statistica`, { ...form }, {
      onSuccess: () => { modal.show = false }
    })
  }
}

// ── Delete ───────────────────────────────────────────────────────────────────
const deleteModal = reactive({ show: false, series: null })

const confirmDelete = (s) => {
  deleteModal.series = s
  deleteModal.show   = true
}

const executeDelete = () => {
  router.delete(`/companies/${props.company.id}/statistica/${deleteModal.series.id}`, {
    onSuccess: () => { deleteModal.show = false }
  })
}

// ── Sparkline builder ────────────────────────────────────────────────────────
const buildSparkline = (points, w, h) => {
  if (!points || points.length < 2) return ''
  const vals   = points.map(p => p.value)
  const minVal = Math.min(...vals)
  const maxVal = Math.max(...vals)
  const range  = maxVal - minVal || 1
  const pad    = 4
  const pts    = points.map((p, i) => {
    const x = (i / (points.length - 1)) * (w - pad * 2) + pad
    const y = h - pad - ((p.value - minVal) / range) * (h - pad * 2)
    return `${x},${y}`
  })
  return 'M' + pts.join(' L')
}

const buildSparklineFill = (points, w, h) => {
  const line = buildSparkline(points, w, h)
  if (!line) return ''
  const pad = 4
  return line + ` L${w - pad},${h - pad} L${pad},${h - pad} Z`
}

const formatValue = (v) => {
  if (v === null || v === undefined) return '—'
  if (Math.abs(v) >= 1000) return v.toLocaleString('en-US', { maximumFractionDigits: 2 })
  return v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 4 })
}

const formatDate = (d) => {
  if (!d) return ''
  return new Date(d).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' })
}
</script>

<style scoped>
.sx-back {
  display: inline-block;
  margin-bottom: 4px;
  color: var(--mute);
}

.sx-back:hover {
  color: var(--ink);
}

.sx-viewonly {
  background: var(--surface-3);
  color: var(--mute);
}

/* a count inside a filled tab keeps its own colours */
.sx-count {
  margin-inline-start: 4px;
  padding: 0 7px;
  border-radius: 999px;
  background: var(--surface-3);
  color: var(--mute);
  font-size: 11.5px;
}

.subtabs button.on .sx-count {
  background: var(--card);
  color: var(--sec-ink);
}

.sx-empty {
  max-width: none;
  align-items: center;
  text-align: center;
}

.sx-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 260px), 1fr));
  gap: var(--s4);
}

/* a series card carries its own saved colour on the top edge, the tag and the sparkline */
.sx-card {
  display: flex;
  flex-direction: column;
  gap: var(--s3);
  margin-bottom: 0;
  border-top: 4px solid var(--series, var(--blue));
}

.sx-card-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--s2);
}

.sx-card-title {
  display: grid;
  gap: 6px;
  min-width: 0;
}

.sx-card h3 {
  overflow-wrap: anywhere;
}

.sx-cat {
  background: color-mix(in srgb, var(--series, var(--blue)) 14%, var(--card));
  color: color-mix(in srgb, var(--series, var(--blue)) 60%, var(--ink));
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.sx-freq,
.sx-flat {
  background: var(--surface-3);
  color: var(--mute);
}

/* the edit and delete buttons show on hover and on keyboard focus */
.sx-tools {
  display: flex;
  gap: 4px;
  opacity: 0;
  transition: opacity 0.15s;
}

.sx-card:hover .sx-tools,
.sx-card:focus-within .sx-tools {
  opacity: 1;
}

.sx-ic {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 30px;
  height: 30px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--mute);
  cursor: pointer;
}

.sx-ic:hover {
  color: var(--ink);
  background: var(--surface-3);
}

.sx-ic.dng:hover {
  color: var(--red-ink);
  background: var(--red-soft);
}

.sx-ic svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 2;
}

.sx-value-row {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: var(--s2);
}

.sx-value {
  font-size: 26px;
  line-height: 1.2;
}

.sx-spark {
  display: block;
  width: 100%;
  height: 48px;
}

.sx-stop {
  stop-color: var(--series, var(--blue));
}

.sx-spark-line {
  fill: none;
  stroke: var(--series, var(--blue));
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 1.5;
}

.sx-spark-none {
  display: flex;
  align-items: center;
}

.sx-spark-none span {
  width: 100%;
  height: 1px;
  background: var(--line);
}

.sx-open {
  justify-content: center;
  margin-top: auto;
}

/* the series form */
.sx-form {
  display: grid;
  gap: var(--s4);
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.sx-cats {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s2);
}

.sx-cats .btn {
  justify-content: flex-start;
}

.sx-presets {
  flex-wrap: wrap;
}

.sx-fields {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s3);
}

.sx-wide {
  grid-column: 1 / -1;
}

.sx-colours {
  flex-wrap: wrap;
}

input.inp.sx-colour {
  width: 42px;
  height: 36px;
  padding: 3px;
  cursor: pointer;
}

/* a swatch shows a saved series colour as it is */
.sx-sw {
  width: 22px;
  height: 22px;
  padding: 0;
  border: 2px solid transparent;
  border-radius: 50%;
  background: var(--sw);
  cursor: pointer;
}

.sx-sw.on {
  border-color: var(--ink);
  transform: scale(1.12);
}
</style>
