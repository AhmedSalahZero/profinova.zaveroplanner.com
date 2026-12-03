<template>
  <Head :title="tx('{name} — Statistica', { name: series.name })" />
  <ZaveroLayout accent="blue">
    <!-- the series keeps the colour it was saved with: the page reads it as --series -->
    <div class="sx-page" :style="{ '--series': series.color }">
      <div class="pagehead">
        <div class="sx-title">
          <Link :href="`/companies/${props.company.id}/statistica`" class="small sx-back">{{ tx('← Statistica') }}</Link>
          <div class="row gap2 sx-name">
            <h2 class="mb0">{{ series.name }}</h2>
            <span class="badge sx-cat">{{ series.category.replace('_', ' ') }}</span>
          </div>
          <p class="lead mb0">{{ series.frequency }}<span v-if="series.unit">{{ ' ' }}{{ tx('· Unit: {unit}', { unit: series.unit }) }}</span><span v-if="series.source">{{ ' ' }}{{ tx('· Source: {source}', { source: series.source }) }}</span></p>
        </div>
        <div class="actions">
          <template v-if="canEdit">
            <button type="button" class="btn btn-line" @click="importModal.show = true">{{ tx('Import CSV / Excel') }}</button>
            <a :href="`/companies/${props.company.id}/statistica/template`" class="btn btn-line">{{ tx('Template') }}</a>
            <button type="button" class="btn" @click="openEntryModal(null)">{{ tx('+ Add Entry') }}</button>
          </template>
          <span v-else class="badge sx-viewonly">{{ tx('View Only') }}</span>
        </div>
      </div>

      <p v-if="$page.props.flash?.success" class="note ok">{{ $page.props.flash.success }}</p>

      <div class="tiles sx-tiles">
        <div class="tile">
          <span>{{ tx('Latest Value') }}</span>
          <b class="num">{{ latestEntry ? formatValue(latestEntry.value) : '—' }}</b>
          <span>{{ latestEntry ? [series.unit, formatDate(latestEntry.entry_date)].filter(Boolean).join(' · ') : tx('No data') }}</span>
        </div>
        <div class="tile" :class="popChange === null ? 'sx-none' : popChange >= 0 ? 'ok' : 'bad'">
          <span>{{ tx('Period Change') }}</span>
          <b class="num">{{ popChange !== null ? (popChange >= 0 ? '+' : '') + popChange.toFixed(4) : '—' }}</b>
          <span><bdi class="num">{{ popChangePct !== null ? (popChangePct >= 0 ? '+' : '') + popChangePct.toFixed(2) + '%' : '' }}</bdi></span>
        </div>
        <div class="tile">
          <span>{{ tx('Data Points') }}</span>
          <b class="num">{{ entries.length }}</b>
          <span>{{ entries.length > 0 ? formatDate(entries[0].entry_date) + ' → ' + formatDate(entries[entries.length - 1].entry_date) : tx('No range') }}</span>
        </div>
        <div class="tile" :class="!lastYoy ? 'sx-none' : lastYoy >= 0 ? 'ok' : 'bad'">
          <span>{{ tx('YoY Change') }}</span>
          <b class="num">{{ lastYoy ? (lastYoy >= 0 ? '+' : '') + lastYoy.toFixed(1) + '%' : '—' }}</b>
          <span>{{ tx('vs same period last year') }}</span>
        </div>
      </div>

      <!-- the chart and the forecast -->
      <section class="card">
        <div class="row sx-head">
          <h3 class="mb0">{{ tx('Historical Chart') }}</h3>
          <div class="row sx-controls">
            <div class="seg" role="group" :aria-label="tx('Date range')">
              <button v-for="r in quickRanges" :key="r.key" type="button" class="btn sm" :class="{ 'btn-line': activeQuickRange !== r.key }" :aria-pressed="String(activeQuickRange === r.key)" @click="applyQuickRange(r.key)">{{ tx(r.label) }}</button>
            </div>
            <div class="row gap2 sx-dates">
              <label for="sx-from" class="small mute">{{ tx('From') }}</label>
              <input id="sx-from" v-model="customStart" type="date" class="inp" />
              <label for="sx-to" class="small mute">{{ tx('To') }}</label>
              <input id="sx-to" v-model="customEnd" type="date" class="inp" />
              <button type="button" class="btn btn-line sm" @click="applyCustomRange">{{ tx('Apply') }}</button>
            </div>
            <span class="row gap2">
              <input id="sx-forecast" v-model="showForecast" type="checkbox" role="switch" class="sx-switch" />
              <label for="sx-forecast" class="small">{{ tx('Show Forecast') }}</label>
            </span>
          </div>
        </div>

        <div class="sx-chart">
          <svg v-if="chartData.points.length > 0" ref="chartSvgRef" width="100%" height="100%" :viewBox="`0 0 ${chartW} ${chartH}`" preserveAspectRatio="none" class="sx-chart-svg" role="img" :aria-label="tx('{name} history{v}', { name: series.name, v: showForecast && forecast.length ? ' and forecast' : '' })" @mousemove="onChartMouseMove" @mouseleave="onChartMouseLeave">
            <defs>
              <linearGradient id="chartGrad" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" class="sx-stop" stop-opacity="0.25" />
                <stop offset="100%" class="sx-stop" stop-opacity="0" />
              </linearGradient>
              <linearGradient id="forecastGrad" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" class="sx-fc-stop" stop-opacity="0.15" />
                <stop offset="100%" class="sx-fc-stop" stop-opacity="0" />
              </linearGradient>
            </defs>

            <template v-for="(tick, i) in chartData.yTicks" :key="i">
              <line :x1="chartPad.l" :x2="chartW - chartPad.r" :y1="tick.y" :y2="tick.y" class="sx-grid-line" />
              <text :x="chartPad.l - 6" :y="tick.y + 4" font-size="9" text-anchor="end" class="sx-axis sx-mono">{{ formatValue(tick.value) }}</text>
            </template>

            <path v-if="showForecast && forecastBandPath" :d="forecastBandPath" fill="url(#forecastGrad)" />
            <path :d="chartData.areaPath" fill="url(#chartGrad)" />
            <path :d="chartData.linePath" class="sx-line" />
            <path v-if="showForecast && forecastLinePath" :d="forecastLinePath" class="sx-fc-line" />
            <path v-if="showForecast && forecastUpperPath" :d="forecastUpperPath" class="sx-fc-limit" />
            <path v-if="showForecast && forecastLowerPath" :d="forecastLowerPath" class="sx-fc-limit" />

            <template v-for="(tick, i) in chartData.xTicks" :key="i">
              <text :x="tick.x" :y="chartH - 4" font-size="9" text-anchor="middle" class="sx-axis">{{ tx(tick.label) }}</text>
            </template>

            <template v-if="tooltip.visible">
              <line :x1="tooltip.x" :x2="tooltip.x" :y1="chartPad.t" :y2="chartH - chartPad.b" class="sx-cross" />
              <circle :cx="tooltip.x" :cy="tooltip.y" r="4" class="sx-hover-dot" :class="{ 'sx-is-fc': tooltip.isForecast }" />
              <circle :cx="tooltip.x" :cy="tooltip.y" r="7" class="sx-hover-halo" :class="{ 'sx-is-fc': tooltip.isForecast }" />
            </template>

            <rect :x="chartPad.l" :y="chartPad.t" :width="chartW - chartPad.l - chartPad.r" :height="chartH - chartPad.t - chartPad.b" class="sx-hit" />
          </svg>

          <Teleport to="body">
            <div v-if="tooltip.visible && chartSvgRef" class="sx-tip" :class="{ 'sx-is-fc': tooltip.isForecast }" :style="{ ...tooltipStyle, '--series': series.color }">
              <p class="small mute mb0 sx-mono">{{ formatDate(tooltip.date) }}</p>
              <p class="mb0"><b class="num">{{ formatValue(tooltip.value) }}</b> <span class="small mute">{{ series.unit }}</span></p>
              <p v-if="tooltip.isForecast" class="small mb0 sx-fc-text">{{ tx('✨ Forecast') }}</p>
              <p v-if="tooltip.isForecast && tooltip.upper !== null" class="small mute mb0">{{ tx('Range: {formatValue} – {formatValue2}', { formatValue: formatValue(tooltip.lower), formatValue2: formatValue(tooltip.upper) }) }}</p>
            </div>
          </Teleport>

          <p v-if="chartData.points.length === 0" class="mute small mb0 sx-chart-empty">{{ tx('Not enough data to display chart. Add at least 2 entries.') }}</p>
        </div>

        <div v-if="showForecast && forecast.length > 0" class="chart-leg sx-legend">
          <span class="sx-leg-hist"><i aria-hidden="true"></i>{{ tx('Historical') }}</span>
          <span class="sx-leg-fc"><i aria-hidden="true"></i>{{ tx('Forecast (Holt-Winters)') }}</span>
          <span class="sx-leg-band"><i aria-hidden="true"></i>{{ tx('95% Confidence Band') }}</span>
          <span class="sx-leg-note">{{ tx('Projecting {n} {v} ahead', { n: forecast.length, v: series.frequency === 'daily' ? 'days' : series.frequency === 'weekly' ? 'weeks' : series.frequency === 'monthly' ? 'months' : 'quarters' }) }}</span>
        </div>
      </section>

      <!-- the growth from period to period -->
      <section v-if="growth.pop && growth.pop.length > 1" class="card">
        <h3>{{ tx('Period-on-Period Growth Rate') }}</h3>
        <div class="sx-growth">
          <svg width="100%" height="100%" :viewBox="`0 0 ${chartW} 120`" preserveAspectRatio="none" role="img" :aria-label="tx('Growth from one period to the next')">
            <line :x1="chartPad.l" :x2="chartW - chartPad.r" :y1="60" :y2="60" class="sx-zero" />
            <template v-for="(p, i) in growthBars" :key="i">
              <rect :x="p.x - p.w / 2" :y="p.y" :width="p.w" :height="p.h" rx="1" :class="p.positive ? 'sx-up' : 'sx-down'" />
            </template>
            <template v-for="(tick, i) in growthXTicks" :key="i">
              <text :x="tick.x" y="118" font-size="8" text-anchor="middle" class="sx-axis">{{ tx(tick.label) }}</text>
            </template>
          </svg>
        </div>
      </section>

      <div class="sx-data">
        <!-- the entries -->
        <section class="card sx-entries">
          <div class="row sx-head">
            <h3 class="mb0">{{ tx('Historical Data') }}</h3>
            <div class="row gap2">
              <template v-if="selectedIds.size > 0 && canEdit">
                <span class="small sx-selected">{{ tx('{size} selected', { size: selectedIds.size }) }}</span>
                <button type="button" class="btn btn-line sm dng" @click="confirmBulkDelete">{{ tx('Delete Selected') }}</button>
                <button type="button" class="btn btn-line sm" @click="selectedIds.clear()">{{ tx('Clear') }}</button>
              </template>
              <span class="small mute">{{ tx('{n} entries · newest first', { n: entries.length }) }}</span>
            </div>
          </div>
          <div class="tw sx-table">
            <table>
              <thead>
                <tr>
                  <th v-if="canEdit" class="sx-check"><input type="checkbox" :aria-label="tx('Select all entries')" :checked="allSelected" :indeterminate="someSelected" @change="toggleSelectAll" /></th>
                  <th>{{ tx('Date') }}</th>
                  <th class="num">{{ tx('Value') }}</th>
                  <th class="num">{{ tx('Change') }}</th>
                  <th>{{ tx('Notes') }}</th>
                  <th class="tc">{{ tx('Actions') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="entries.length === 0">
                  <td :colspan="canEdit ? 6 : 5" class="tc mute">{{ tx('No entries yet. Click "Add Entry" to start recording data.') }}</td>
                </tr>
                <tr v-for="(entry, i) in reversedEntries" :key="entry.id" :class="{ 'sx-row-on': selectedIds.has(entry.id) }">
                  <td v-if="canEdit" class="sx-check"><input type="checkbox" :aria-label="tx('Select {formatDate}', { formatDate: formatDate(entry.entry_date) })" :checked="selectedIds.has(entry.id)" @change="toggleSelect(entry.id)" /></td>
                  <td class="small sx-mono">{{ formatDate(entry.entry_date) }}</td>
                  <td class="num"><strong>{{ formatValue(entry.value) }}</strong> <span class="small mute">{{ series.unit }}</span></td>
                  <td class="num">
                    <span v-if="entryChange(i)" class="small" :class="entryChange(i) > 0 ? 'pos' : 'neg'">{{ entryChange(i) > 0 ? '+' : '' }}{{ entryChange(i).toFixed(4) }}</span>
                    <span v-else class="small mute">—</span>
                  </td>
                  <td class="name-cell small mute sx-notes">{{ entry.notes || '' }}</td>
                  <td class="tc">
                    <div v-if="canEdit" class="sx-row-tools">
                      <button type="button" class="sx-ic" :aria-label="tx('Edit {formatDate}', { formatDate: formatDate(entry.entry_date) })" :title="tx('Edit {formatDate}', { formatDate: formatDate(entry.entry_date) })" @click="openEntryModal(entry)">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                      </button>
                      <button type="button" class="sx-ic dng" :aria-label="tx('Delete {formatDate}', { formatDate: formatDate(entry.entry_date) })" :title="tx('Delete {formatDate}', { formatDate: formatDate(entry.entry_date) })" @click="confirmDeleteEntry(entry)">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- the forecast -->
        <section class="card">
          <h3 class="mb0"><span aria-hidden="true">✨</span> {{ tx('AI Forecast') }}</h3>
          <p class="mute small">{{ tx('Holt-Winters exponential smoothing') }}</p>
          <p v-if="forecast.length === 0" class="mute small tc mb0">{{ tx('Add at least 4 data points to generate a forecast.') }}</p>
          <div v-else class="tw sx-table">
            <table>
              <thead>
                <tr>
                  <th>{{ tx('Date') }}</th>
                  <th class="num">{{ tx('Forecast') }}</th>
                  <th class="num">{{ tx('Range') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(f, i) in forecast" :key="i">
                  <td class="small mute sx-mono">{{ formatDate(f.date) }}</td>
                  <td class="num sx-fc-text"><strong>{{ formatValue(f.value) }}</strong></td>
                  <td class="num small mute">{{ formatValue(f.lower) }}–{{ formatValue(f.upper) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>
    </div>

    <!-- add or edit an entry -->
    <ZvModal :open="entryModal.show" :title="entryModal.editing ? tx('Edit Entry') : tx('Add Entry')" dismiss="none" @close="entryModal.show = false">
      <div class="sx-form">
        <div class="fld">
          <label class="fld-label" for="sx-entry-date">{{ tx('Date *') }}</label>
          <input id="sx-entry-date" v-model="entryForm.entry_date" type="date" class="inp" />
        </div>
        <div class="fld">
          <label class="fld-label" for="sx-entry-value">{{ tx('Value') }} <span class="mute">({{ series.unit || tx('number') }})</span></label>
          <input id="sx-entry-value" v-model="entryForm.value" type="number" step="any" :placeholder="tx('e.g. 30.55')" class="inp" />
        </div>
        <div class="fld">
          <label class="fld-label" for="sx-entry-notes">{{ tx('Notes (optional)') }}</label>
          <input id="sx-entry-notes" v-model="entryForm.notes" type="text" :placeholder="tx('Optional note...')" class="inp" />
        </div>
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="entryModal.show = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="!entryForm.entry_date || entryForm.value === ''" @click="saveEntry">{{ entryModal.editing ? tx('Save Changes') : tx('Add Entry') }}</button>
      </template>
    </ZvModal>

    <!-- delete one entry -->
    <ZvModal :open="deleteEntryModal.show" :title="tx('Delete Entry')" @close="deleteEntryModal.show = false">
      <p class="mb0">{{ tx('Remove the entry for') }} <strong>{{ deleteEntryModal.entry ? formatDate(deleteEntryModal.entry.entry_date) : '' }}</strong>?</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="deleteEntryModal.show = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-red" @click="executeDeleteEntry">{{ tx('Delete') }}</button>
      </template>
    </ZvModal>

    <!-- import a file -->
    <ZvModal :open="importModal.show" :title="tx('Import CSV / Excel')" dismiss="none" @close="importModal.show = false; importError = ''">
      <div class="sx-form">
        <div class="note info small mb0 sx-format">
          <strong>{{ tx('File format (CSV or Excel):') }}</strong>
          <span>{{ tx('Column A: Date (any recognizable format, e.g. 2026-01-15)') }}</span>
          <span>{{ tx('Column B: Value (numeric)') }}</span>
          <span>{{ tx('Column C: Notes (optional)') }}</span>
          <span>{{ tx('First row is treated as a header and skipped. Duplicate dates will be updated.') }}</span>
        </div>
        <p v-if="importError" class="note bad mb0">{{ importError }}</p>
        <div class="fld">
          <label class="fld-label" for="sx-import-file">{{ tx('Select File') }}</label>
          <input id="sx-import-file" ref="fileInput" type="file" accept=".csv,.xlsx,.xls" class="inp sx-file" @change="importForm.file = $event.target.files[0]; importError = ''" />
        </div>
      </div>
      <template #footer>
        <a :href="`/companies/${props.company.id}/statistica/template`" class="btn btn-line">{{ tx('📥 Download Template') }}</a>
        <button type="button" class="btn" :disabled="!importForm.file || importLoading" @click="submitImport">{{ importLoading ? tx('Importing…') : tx('Import') }}</button>
      </template>
    </ZvModal>

    <!-- delete the chosen entries -->
    <ZvModal :open="bulkDeleteModal.show" :title="tx('Delete {size} {v}', { size: selectedIds.size, v: selectedIds.size === 1 ? 'Entry' : 'Entries' })" @close="bulkDeleteModal.show = false">
      <p class="mb0">{{ tx('This will permanently delete') }} <strong>{{ selectedIds.size }} {{ selectedIds.size === 1 ? tx('entry') : tx('entries') }}</strong>{{ tx('. This cannot be undone.') }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="bulkDeleteModal.show = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-red" @click="executeBulkDelete">{{ tx('Delete {size} {v}', { size: selectedIds.size, v: selectedIds.size === 1 ? 'Entry' : 'Entries' }) }}</button>
      </template>
    </ZvModal>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:  Object,
  series:   Object,
  entries:  Array,
  forecast: Array,
  growth:   Object,
  filters:  Object,
})

// Only admin and super-admin can add / edit / delete entries and import
const page    = usePage()
const canEdit = computed(() => {
  const user = page.props.auth?.user
  return user?.is_super_admin || ['company_admin', 'manager'].includes(user?.role)
})

// ── Chart config ─────────────────────────────────────────────────────────────
const chartW   = 800
const chartH   = 200
const chartPad = { l: 60, r: 20, t: 10, b: 20 }

// ── Tooltip state ─────────────────────────────────────────────────────────────
const tooltip     = reactive({ visible: false, x: 0, y: 0, date: '', value: null, isForecast: false, upper: null, lower: null })
const chartSvgRef = ref(null)

const onChartMouseMove = (e) => {
  const pts = filteredEntries.value
  const sc  = scale.value
  if (!pts.length || !chartSvgRef.value || !sc) return

  // Convert mouse position to SVG coordinate space
  const rect   = chartSvgRef.value.getBoundingClientRect()
  const mouseX = ((e.clientX - rect.left) / rect.width) * chartW

  const allPts = sc.includeForecast ? [...pts, ...props.forecast] : pts

  // Find nearest point index
  let   nearest = 0
  let   minDist = Infinity
  for (let i = 0; i < sc.n; i++) {
    const d = Math.abs(sc.toX(i) - mouseX)
    if (d < minDist) { minDist = d; nearest = i }
  }

  const pt         = allPts[nearest]
  const isForecast = nearest >= pts.length

  tooltip.visible    = true
  tooltip.x          = sc.toX(nearest)
  tooltip.y          = sc.toY(pt.value)
  tooltip.date       = pt.entry_date ?? pt.date
  tooltip.value      = pt.value
  tooltip.isForecast = isForecast
  tooltip.upper      = isForecast ? pt.upper : null
  tooltip.lower      = isForecast ? pt.lower : null
}

const onChartMouseLeave = () => { tooltip.visible = false }

const quickRanges = [
  { key: '1m',   label: tx('1M')  },
  { key: '3m',   label: tx('3M')  },
  { key: '6m',   label: tx('6M')  },
  { key: '1y',   label: tx('1Y')  },
  { key: 'all',  label: tx('All') },
]
const showForecast = ref(true)

// Initialise from server-side filters prop
const customStart = ref(props.filters?.start_date ?? '')
const customEnd   = ref(props.filters?.end_date   ?? '')

// Detect which quick-range button to highlight
const activeQuickRange = computed(() => {
  if (!props.filters || props.filters.mode === 'all') return 'all'
  const start = props.filters.start_date
  const end   = props.filters.end_date
  if (!start || !end) return null
  const diffDays = Math.round((new Date(end) - new Date(start)) / 86400000)
  if (diffDays <= 31)  return '1m'
  if (diffDays <= 92)  return '3m'
  if (diffDays <= 184) return '6m'
  if (diffDays <= 366) return '1y'
  return null
})

const navigateWithDates = (start, end) => {
  router.get(
    `/companies/${props.company.id}/statistica/${props.series.id}`,
    { start_date: start, end_date: end },
    { preserveScroll: false, preserveState: false }
  )
}

const applyQuickRange = (key) => {
  if (key === 'all') {
    navigateWithDates('', '')
    return
  }
  const days = { '1m': 30, '3m': 90, '6m': 180, '1y': 365 }[key]
  const end   = new Date()
  const start = new Date(end)
  start.setDate(start.getDate() - days)   // calendar days, so a clock change cannot shift it
  const fmt   = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
  customStart.value = fmt(start)
  customEnd.value   = fmt(end)
  navigateWithDates(fmt(start), fmt(end))
}

const applyCustomRange = () => {
  if (!customStart.value || !customEnd.value) return
  navigateWithDates(customStart.value, customEnd.value)
}

// filteredEntries is now just the server-returned entries (already filtered)
const filteredEntries = computed(() => props.entries)

// ONE shared coordinate system for the history line, the forecast line, the
// forecast band and the hover tooltip, so they always line up.
const scale = computed(() => {
  const pts = filteredEntries.value
  if (pts.length < 2) return null
  const includeForecast = showForecast.value && props.forecast.length > 0
  const all = includeForecast ? [...pts, ...props.forecast] : pts
  const n   = all.length
  const vals = all.map(p => p.value)
  if (includeForecast) {
    props.forecast.forEach(f => { vals.push(f.upper, f.lower) })
  }
  const clean  = vals.filter(v => v !== null && v !== undefined && !Number.isNaN(Number(v))).map(Number)
  const minVal = Math.min(...clean)
  const maxVal = Math.max(...clean)
  const range  = maxVal - minVal || 1
  const pad    = chartPad
  return {
    includeForecast, n, minVal, maxVal, range,
    toX: (i) => pad.l + (i / (n - 1)) * (chartW - pad.l - pad.r),
    toY: (v) => pad.t + ((maxVal - v) / range) * (chartH - pad.t - pad.b),
  }
})

const chartData = computed(() => {
  const pts = filteredEntries.value
  const sc  = scale.value
  if (!sc) return { points: [], linePath: '', areaPath: '', yTicks: [], xTicks: [] }
  const pad = chartPad

  const points = pts.map((p, i) => ({ x: sc.toX(i), y: sc.toY(p.value), value: p.value, date: p.entry_date }))
  const linePath = 'M' + points.map(p => `${p.x},${p.y}`).join(' L')
  const areaPath = linePath + ` L${points[points.length-1].x},${chartH - pad.b} L${points[0].x},${chartH - pad.b} Z`

  // Y ticks (5 lines)
  const yTicks = Array.from({ length: 5 }, (_, i) => {
    const v = sc.minVal + (i / 4) * sc.range
    return { value: v, y: sc.toY(v) }
  })

  // X ticks (up to 6)
  const step = Math.max(1, Math.floor(pts.length / 6))
  const xTicks = []
  pts.forEach((p, idx) => {
    if (idx % step === 0 || idx === pts.length - 1) xTicks.push({ x: sc.toX(idx), label: formatDateShort(p.entry_date) })
  })

  return { points, linePath, areaPath, yTicks, xTicks }
})

const forecastReady = () => scale.value && scale.value.includeForecast

// Forecast chart paths (same coordinate space as the history)
const forecastLinePath = computed(() => {
  if (!forecastReady()) return ''
  const sc = scale.value
  const hist = filteredEntries.value
  const fPts = props.forecast.map((f, i) => `${sc.toX(hist.length + i)},${sc.toY(f.value)}`)
  const startPt = `${sc.toX(hist.length - 1)},${sc.toY(hist[hist.length - 1].value)}`
  return `M${startPt} L` + fPts.join(' L')
})

const forecastBandPath = computed(() => {
  if (!forecastReady()) return ''
  const sc = scale.value
  const hl = filteredEntries.value.length
  const upper = props.forecast.map((f, i) => `${sc.toX(hl + i)},${sc.toY(f.upper)}`)
  const lower = props.forecast.map((f, i) => `${sc.toX(hl + i)},${sc.toY(f.lower)}`).reverse()
  return `M${upper.join(' L')} L${lower.join(' L')} Z`
})

const forecastUpperPath = computed(() => {
  if (!forecastReady()) return ''
  const sc = scale.value
  const hl = filteredEntries.value.length
  return 'M' + props.forecast.map((f, i) => `${sc.toX(hl + i)},${sc.toY(f.upper)}`).join(' L')
})

const forecastLowerPath = computed(() => {
  if (!forecastReady()) return ''
  const sc = scale.value
  const hl = filteredEntries.value.length
  return 'M' + props.forecast.map((f, i) => `${sc.toX(hl + i)},${sc.toY(f.lower)}`).join(' L')
})

// ── Tooltip position (screen coordinates) ────────────────────────────────────
const tooltipStyle = computed(() => {
  if (!tooltip.visible || !chartSvgRef.value) return {}
  const svg    = chartSvgRef.value
  const rect   = svg.getBoundingClientRect()
  // Convert SVG x back to screen x
  const scaleX = rect.width / chartW
  const scaleY = rect.height / chartH
  const screenX = rect.left + tooltip.x * scaleX
  const screenY = rect.top  + tooltip.y * scaleY
  // Keep tooltip from going off right edge
  const offsetX = screenX > window.innerWidth - 180 ? -160 : 16
  const offsetY = -40
  return {
    left: `${screenX + offsetX}px`,
    top:  `${screenY + offsetY}px`,
  }
})
const growthBars = computed(() => {
  const pop = props.growth?.pop ?? []
  if (!pop.length) return []
  const maxAbs = Math.max(...pop.map(p => Math.abs(p.pct)), 0.01)
  const w  = (chartW - chartPad.l - chartPad.r) / pop.length
  const midY = 60
  return pop.map((p, i) => {
    const barH   = Math.abs(p.pct / maxAbs) * 50
    const positive = p.pct >= 0
    return {
      x: chartPad.l + i * w + w / 2,
      w: Math.max(w - 2, 1),
      y: positive ? midY - barH : midY,
      h: barH,
      positive,
    }
  })
})

const growthXTicks = computed(() => {
  const pop = props.growth?.pop ?? []
  if (!pop.length) return []
  const step = Math.max(1, Math.floor(pop.length / 6))
  const w    = (chartW - chartPad.l - chartPad.r) / pop.length
  return pop
    .filter((_, i) => i % step === 0)
    .map((p, _, arr) => {
      const i = pop.indexOf(p)
      return { x: chartPad.l + i * w + w / 2, label: formatDateShort(p.date) }
    })
})

// ── Stats ─────────────────────────────────────────────────────────────────────
const reversedEntries = computed(() => [...props.entries].reverse())
const latestEntry     = computed(() => props.entries.length ? props.entries[props.entries.length - 1] : null)

const popChange = computed(() => {
  const n = props.entries.length
  if (n < 2) return null
  return round4(props.entries[n-1].value - props.entries[n-2].value)
})
const popChangePct = computed(() => {
  const n = props.entries.length
  if (n < 2 || props.entries[n-2].value === 0) return null
  return round2((props.entries[n-1].value - props.entries[n-2].value) / Math.abs(props.entries[n-2].value) * 100)
})

const lastYoy = computed(() => {
  const yoy = props.growth?.yoy ?? []
  return yoy.length ? yoy[yoy.length - 1]?.pct ?? null : null
})

const entryChange = (i) => {
  const reversed = reversedEntries.value
  if (i >= reversed.length - 1) return null
  return round4(reversed[i].value - reversed[i+1].value)
}

// ── Entry modal ───────────────────────────────────────────────────────────────
const entryModal = reactive({ show: false, editing: null })
const entryForm  = reactive({ entry_date: '', value: '', notes: '' })

const openEntryModal = (entry) => {
  if (entry) {
    Object.assign(entryForm, { entry_date: entry.entry_date, value: entry.value, notes: entry.notes ?? '' })
    entryModal.editing = entry.id
  } else {
    const n = new Date()
    const p2 = (v) => String(v).padStart(2, '0')
    const today = `${n.getFullYear()}-${p2(n.getMonth() + 1)}-${p2(n.getDate())}`
    Object.assign(entryForm, { entry_date: today, value: '', notes: '' })
    entryModal.editing = null
  }
  entryModal.show = true
}

const saveEntry = () => {
  if (entryModal.editing) {
    router.put(`/companies/${props.company.id}/statistica/${props.series.id}/entries/${entryModal.editing}`, { ...entryForm }, {
      onSuccess: () => { entryModal.show = false }
    })
  } else {
    router.post(`/companies/${props.company.id}/statistica/${props.series.id}/entries`, { ...entryForm }, {
      onSuccess: () => { entryModal.show = false }
    })
  }
}

const deleteEntryModal = reactive({ show: false, entry: null })
const confirmDeleteEntry = (entry) => {
  deleteEntryModal.entry = entry
  deleteEntryModal.show  = true
}
const executeDeleteEntry = () => {
  router.delete(`/companies/${props.company.id}/statistica/${props.series.id}/entries/${deleteEntryModal.entry.id}`, {
    onSuccess: () => { deleteEntryModal.show = false }
  })
}

// ── Checkbox selection ────────────────────────────────────────────────────────
const selectedIds = reactive(new Set())

const allSelected = computed(() =>
  reversedEntries.value.length > 0 && reversedEntries.value.every(e => selectedIds.has(e.id))
)
const someSelected = computed(() =>
  reversedEntries.value.some(e => selectedIds.has(e.id)) && !allSelected.value
)

const toggleSelect = (id) => {
  if (selectedIds.has(id)) selectedIds.delete(id)
  else selectedIds.add(id)
}
const toggleSelectAll = () => {
  if (allSelected.value) {
    reversedEntries.value.forEach(e => selectedIds.delete(e.id))
  } else {
    reversedEntries.value.forEach(e => selectedIds.add(e.id))
  }
}

// ── Bulk delete ───────────────────────────────────────────────────────────────
const bulkDeleteModal = reactive({ show: false })

const confirmBulkDelete = () => {
  if (selectedIds.size === 0) return
  bulkDeleteModal.show = true
}
const executeBulkDelete = () => {
  router.post(
    `/companies/${props.company.id}/statistica/${props.series.id}/bulk-delete`,
    { ids: [...selectedIds] },
    {
      preserveScroll: false,
      preserveState: false,
      onSuccess: () => {
        bulkDeleteModal.show = false
        selectedIds.clear()
      },
    }
  )
}

// ── Import modal ──────────────────────────────────────────────────────────────
const importModal  = reactive({ show: false })
const importForm   = reactive({ file: null })
const importError  = ref('')
const importLoading = ref(false)
const fileInput    = ref(null)

const submitImport = () => {
  if (!importForm.file) return
  importError.value   = ''
  importLoading.value = true

  const data = new FormData()
  data.append('file', importForm.file)

  router.post(
    `/companies/${props.company.id}/statistica/${props.series.id}/import`,
    data,
    {
      forceFormData: true,
      preserveScroll: false,
      preserveState: false,
      onSuccess: () => {
        importModal.show    = false
        importForm.file     = null
        importLoading.value = false
        if (fileInput.value) fileInput.value.value = ''
      },
      onError: (errors) => {
        importError.value   = errors.file ?? tx('Import failed. Please check your file and try again.')
        importLoading.value = false
      },
    }
  )
}

// ── Helpers ───────────────────────────────────────────────────────────────────
const formatValue = (v) => {
  if (v === null || v === undefined) return '—'
  if (Math.abs(v) >= 1000) return Number(v).toLocaleString('en-US', { maximumFractionDigits: 2 })
  return Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 4 })
}
const formatDate = (d) => {
  if (!d) return ''
  return new Date(d + 'T00:00:00Z').toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' })
}
const formatDateShort = (d) => {
  if (!d) return ''
  return new Date(d + 'T00:00:00Z').toLocaleDateString('en-GB', { day: '2-digit', month: 'short', timeZone: 'UTC' })
}
const round2 = (v) => Math.round(v * 100) / 100
const round4 = (v) => Math.round(v * 10000) / 10000
</script>

<style scoped>
.sx-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.sx-page .card,
.sx-page .tiles,
.sx-page .note {
  margin-bottom: 0;
}

.sx-back {
  display: inline-block;
  margin-bottom: 4px;
  color: var(--mute);
}

.sx-back:hover {
  color: var(--ink);
}

.sx-title {
  min-width: 0;
}

.sx-name {
  flex-wrap: wrap;
}

.sx-name h2 {
  overflow-wrap: anywhere;
}

/* the heading bar takes the series colour */
.sx-name h2::before {
  background: var(--series, var(--blue));
}

.sx-dot {
  display: inline-block;
  flex-shrink: 0;
  width: 12px;
  height: 12px;
  border-radius: 50%;
  background: var(--series, var(--blue));
}

.sx-cat {
  background: color-mix(in srgb, var(--series, var(--blue)) 14%, var(--card));
  color: color-mix(in srgb, var(--series, var(--blue)) 60%, var(--ink));
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.sx-viewonly {
  background: var(--surface-3);
  color: var(--mute);
}

.sx-tiles {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
}

.sx-tiles > .tile > b {
  font-size: 24px;
}

.tiles > .tile.ok { --tc: var(--k3); }
.tiles > .tile.bad { --tc: var(--red); }
.tiles > .tile.bad > b { color: var(--red-ink); }
.tiles > .tile.sx-none > b { color: var(--mute); }

.sx-head {
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--s3);
  margin-bottom: var(--s3);
}

.sx-controls {
  flex-wrap: wrap;
  gap: var(--s3);
}

.sx-dates input.inp {
  width: 150px;
  height: 30px;
  font-size: 12.5px;
}

/* the forecast switch */
.sx-switch {
  position: relative;
  width: 34px;
  height: 18px;
  margin: 0;
  border-radius: 999px;
  background: var(--line-2);
  cursor: pointer;
  appearance: none;
}

.sx-switch::after {
  position: absolute;
  top: 2px;
  inset-inline-start: 2px;
  width: 14px;
  height: 14px;
  border-radius: 50%;
  background: var(--card);
  content: "";
  transition: inset-inline-start 0.15s;
}

.sx-switch:checked {
  background: var(--blue);
}

.sx-switch:checked::after {
  inset-inline-start: 18px;
}

.sx-switch:focus-visible {
  outline: 2px solid var(--blue);
  outline-offset: 2px;
}

/* the chart, drawn in the tokens and the series colour */
.sx-chart {
  position: relative;
  height: 280px;
}

.sx-chart-svg {
  overflow: visible;
}

.sx-chart-empty {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
}

.sx-grid-line {
  stroke: var(--line);
  stroke-dasharray: 4 4;
  stroke-width: 0.5;
}

.sx-axis {
  fill: var(--mute);
  font-family: inherit;
}

.sx-mono {
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
}

.sx-stop {
  stop-color: var(--series, var(--blue));
}

.sx-fc-stop {
  stop-color: var(--k4);
}

.sx-line {
  fill: none;
  stroke: var(--series, var(--blue));
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 1.5;
}

.sx-fc-line,
.sx-fc-limit {
  fill: none;
  stroke: var(--k4);
  stroke-linecap: round;
}

.sx-fc-line {
  stroke-dasharray: 5 4;
  stroke-width: 1.5;
}

.sx-fc-limit {
  opacity: 0.5;
  stroke-dasharray: 2 3;
  stroke-width: 0.7;
}

.sx-cross {
  opacity: 0.4;
  stroke: var(--ink);
  stroke-dasharray: 3 3;
  stroke-width: 0.5;
}

.sx-hover-dot {
  fill: var(--series, var(--blue));
  stroke: var(--card);
  stroke-width: 1.5;
}

.sx-hover-halo {
  fill: var(--series, var(--blue));
  opacity: 0.2;
}

.sx-hover-dot.sx-is-fc,
.sx-hover-halo.sx-is-fc {
  fill: var(--k4);
}

.sx-hit {
  cursor: crosshair;
  fill: transparent;
}

/* the floating tooltip, teleported to the page body */
.sx-tip {
  position: fixed;
  z-index: 50;
  min-width: 140px;
  padding: 9px 13px;
  border: 1px solid var(--line-2);
  border-inline-start: 4px solid var(--series, var(--blue));
  border-radius: var(--r-md);
  background: var(--card);
  box-shadow: var(--shadow-pop);
  color: var(--ink);
  pointer-events: none;
}

.sx-tip.sx-is-fc {
  border-inline-start-color: var(--k4);
}

.sx-fc-text {
  color: color-mix(in srgb, var(--k4) 70%, var(--ink));
}

.sx-legend {
  margin-top: var(--s3);
  padding-top: var(--s3);
  border-top: 1px solid var(--line);
}

.sx-leg-hist i { color: var(--series, var(--blue)); }
.sx-leg-fc i { border-top-style: dashed; color: var(--k4); }
.sx-leg-band i {
  height: 10px;
  border: 0;
  background: color-mix(in srgb, var(--k4) 30%, var(--card));
}

.sx-leg-note {
  margin-inline-start: auto;
}

.sx-growth {
  height: 120px;
}

.sx-zero {
  stroke: var(--line-2);
  stroke-width: 1;
}

.sx-up,
.sx-down {
  opacity: 0.75;
}

.sx-up { fill: var(--pos); }
.sx-down { fill: var(--neg); }

/* the entries and the forecast */
.sx-data {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

@media (min-width: 1280px) {
  .sx-data {
    grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
  }
}

.sx-table {
  --twh: 520px;
}

.sx-selected {
  color: var(--blue-ink);
  font-weight: 600;
}

.sx-check {
  width: 32px;
}

.sx-check input {
  accent-color: var(--blue);
  cursor: pointer;
}

.sx-table tr.sx-row-on {
  --row-bg: color-mix(in srgb, var(--blue) 8%, var(--card));
}

.sx-notes {
  max-width: 160px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sx-row-tools {
  display: flex;
  justify-content: center;
  gap: 4px;
}

.sx-ic {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--mute);
  cursor: pointer;
}

.sx-ic:hover {
  background: var(--surface-3);
  color: var(--ink);
}

.sx-ic.dng:hover {
  background: var(--red-soft);
  color: var(--red-ink);
}

.sx-ic svg {
  width: 14px;
  height: 14px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 2;
}

/* the dialogs */
.sx-form {
  display: grid;
  gap: var(--s4);
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.sx-format {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

input.inp.sx-file {
  height: auto;
  padding: 8px 10px;
  cursor: pointer;
}
</style>
