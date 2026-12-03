<template>
  <Head :title="tx('Compare Series — Statistica')" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <Link :href="`/companies/${props.company.id}/statistica`" class="small sx-back">{{ tx('← Statistica') }}</Link>
        <h2><span aria-hidden="true">📊</span> {{ tx('Compare Series') }}</h2>
        <p class="lead mb0">{{ tx('Overlay multiple data series on the same chart') }}</p>
      </div>
    </div>

    <div class="sx-page">
      <!-- the series to compare, each in the colour it was saved with -->
      <section class="card">
        <h3 id="sx-pick-label">{{ tx('Select Series to Compare') }}</h3>
        <div class="sx-picks" role="group" aria-labelledby="sx-pick-label">
          <button v-for="s in allSeries" :key="s.id" type="button" class="btn btn-line sx-pick" :class="{ on: isSelected(s.id) }" :style="{ '--series': s.color }" :aria-pressed="String(isSelected(s.id))" @click="toggleSeries(s.id)">
            <i v-if="isSelected(s.id)" class="sx-dot" aria-hidden="true"></i>{{ s.name }} <span class="small mute">{{ s.unit }}</span>
          </button>
        </div>
        <p v-if="selectedSeriesIds.length === 0" class="mute small mb0 sx-hint"><em>{{ tx('Select 2 or more series to compare them on the chart.') }}</em></p>
        <p v-if="selectedSeriesIds.length >= 2 && hasDualAxis" class="note warn small mb0 sx-hint">{{ tx('⚠️ Series have different units — dual Y-axis is shown. The left axis corresponds to the first selected series.') }}</p>
      </section>

      <!-- the overlay chart -->
      <section v-if="selectedSeriesIds.length >= 1" class="card">
        <div class="row sx-head">
          <h3 class="mb0">{{ tx('Overlay Chart') }}</h3>
          <div class="seg" role="group" :aria-label="tx('Date range')">
            <button v-for="r in ranges" :key="r.key" type="button" class="btn sm" :class="{ 'btn-line': selectedRange !== r.key }" :aria-pressed="String(selectedRange === r.key)" @click="selectedRange = r.key">{{ tx(r.label) }}</button>
          </div>
        </div>

        <div class="sx-chart">
          <svg ref="compareSvgRef" width="100%" height="100%" :viewBox="`0 0 ${chartW} ${chartH}`" preserveAspectRatio="none" class="sx-chart-svg" role="img" :aria-label="tx('The chosen series over time')" @mousemove="onCompareMouseMove" @mouseleave="onCompareMouseLeave">
            <template v-for="(tick, i) in primaryYTicks" :key="i">
              <line :x1="chartPad.l" :x2="chartW - chartPad.r" :y1="tick.y" :y2="tick.y" class="sx-grid-line" />
              <text :x="chartPad.l - 6" :y="tick.y + 4" font-size="9" text-anchor="end" class="sx-axis sx-mono">{{ formatValue(tick.value) }}</text>
            </template>

            <g v-for="sd in chartSeriesData" :key="sd.id" class="sx-series" :style="{ '--series': sd.color }">
              <defs>
                <linearGradient :id="`cg-${sd.id}`" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" class="sx-stop" stop-opacity="0.15" />
                  <stop offset="100%" class="sx-stop" stop-opacity="0" />
                </linearGradient>
              </defs>
              <path :d="sd.areaPath" :fill="`url(#cg-${sd.id})`" />
              <path :d="sd.linePath" class="sx-line" />
            </g>

            <template v-for="(tick, i) in xTicks" :key="i">
              <text :x="tick.x" :y="chartH - 4" font-size="9" text-anchor="middle" class="sx-axis">{{ tx(tick.label) }}</text>
            </template>

            <template v-if="compareTooltip.visible">
              <line :x1="compareTooltip.x" :x2="compareTooltip.x" :y1="chartPad.t" :y2="chartH - chartPad.b" class="sx-cross" />
              <g v-for="pt in compareTooltip.points" :key="pt.id" :style="{ '--series': pt.color }">
                <circle v-if="pt.y !== null" :cx="compareTooltip.x" :cy="pt.y" r="4" class="sx-hover-dot" />
                <circle v-if="pt.y !== null" :cx="compareTooltip.x" :cy="pt.y" r="7" class="sx-hover-halo" />
              </g>
            </template>

            <rect :x="chartPad.l" :y="chartPad.t" :width="chartW - chartPad.l - chartPad.r" :height="chartH - chartPad.t - chartPad.b" class="sx-hit" />
          </svg>

          <Teleport to="body">
            <div v-if="compareTooltip.visible && compareSvgRef" class="sx-tip" :style="compareTooltipStyle">
              <p class="small mute sx-mono sx-tip-date">{{ new Date(compareTooltip.date + 'T00:00:00').toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) }}</p>
              <div v-for="pt in compareTooltip.points" :key="pt.id" class="sx-tip-row" :style="{ '--series': pt.color }">
                <span class="row gap2"><i class="sx-dot" aria-hidden="true"></i><span class="small mute sx-tip-name">{{ pt.name }}</span></span>
                <span class="small"><b class="num">{{ formatValue(pt.value) }}</b> <span class="mute">{{ pt.unit }}</span></span>
              </div>
            </div>
          </Teleport>
        </div>

        <div class="chart-leg sx-legend">
          <span v-for="sd in chartSeriesData" :key="sd.id" class="sx-leg" :style="{ '--series': sd.color }"><i aria-hidden="true"></i>{{ sd.name }} <span class="sx-leg-unit">({{ sd.unit }})</span></span>
        </div>
      </section>

      <!-- the summary of each chosen series -->
      <section v-if="selectedSeriesIds.length >= 2" class="card">
        <h3>{{ tx('Summary Statistics') }}</h3>
        <div class="tw nomax sx-stats">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Series') }}</th>
                <th class="num">{{ tx('Latest') }}</th>
                <th class="num">{{ tx('Min') }}</th>
                <th class="num">{{ tx('Max') }}</th>
                <th class="num">{{ tx('Avg') }}</th>
                <th class="num">{{ tx('Total Change') }}</th>
                <th class="num">{{ tx('Points') }}</th>
                <th class="tc">{{ tx('Detail') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="stat in seriesStats" :key="stat.id" :style="{ '--series': stat.color }">
                <td><span class="row gap2 sx-stat-name"><i class="sx-dot" aria-hidden="true"></i><strong>{{ stat.name }}</strong><span class="small mute">{{ stat.unit }}</span></span></td>
                <td class="num"><strong>{{ formatValue(stat.latest) }}</strong></td>
                <td class="num small mute">{{ formatValue(stat.min) }}</td>
                <td class="num small mute">{{ formatValue(stat.max) }}</td>
                <td class="num small mute">{{ formatValue(stat.avg) }}</td>
                <td class="num small" :class="stat.totalChangePct === null ? 'mute' : stat.totalChangePct >= 0 ? 'pos' : 'neg'">{{ stat.totalChangePct !== null ? (stat.totalChangePct >= 0 ? '+' : '') + stat.totalChangePct.toFixed(2) + '%' : '—' }}</td>
                <td class="num small mute">{{ stat.count }}</td>
                <td class="tc"><Link :href="`/companies/${props.company.id}/statistica/${stat.id}`" class="small">{{ tx('View →') }}</Link></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <div v-if="allSeries.length === 0" class="empty sx-empty">
        <p class="mute small mb0">{{ tx('No series available.') }} <Link :href="`/companies/${props.company.id}/statistica`">{{ tx('Create some series first.') }}</Link></p>
      </div>
    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { DEFAULT_SERIES_COLOUR } from '@/Utils/seriesColours.js'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:    Object,
  allSeries:  Array,
  seriesData: Array,
  selected:   Array,
})

const selectedSeriesIds = ref([...(props.selected ?? [])])

const chartW   = 800
const chartH   = 240
const chartPad = { l: 65, r: 20, t: 10, b: 20 }

// ── Tooltip state ─────────────────────────────────────────────────────────────
const compareTooltip  = reactive({ visible: false, x: 0, y: 0, date: '', points: [] })
const compareSvgRef   = ref(null)

const onCompareMouseMove = (e) => {
  if (!compareSvgRef.value || !activeSeriesData.value.length) return

  const svg    = compareSvgRef.value
  const rect   = svg.getBoundingClientRect()
  const mouseX = ((e.clientX - rect.left) / rect.width) * chartW

  // Collect all sorted dates
  const allDates = [...new Set(activeSeriesData.value.flatMap(sd =>
    Object.keys(filterByRange(sd.entries))
  ))].sort()
  if (allDates.length < 2) return

  const toX = (i) => chartPad.l + (i / (allDates.length - 1)) * (chartW - chartPad.l - chartPad.r)

  // Find nearest date index
  let nearest = 0
  let minDist = Infinity
  for (let i = 0; i < allDates.length; i++) {
    const d = Math.abs(toX(i) - mouseX)
    if (d < minDist) { minDist = d; nearest = i }
  }

  const hovDate = allDates[nearest]

  // Get Y scale
  const allVals = activeSeriesData.value.flatMap(sd =>
    Object.values(filterByRange(sd.entries)).map(Number)
  )
  const minVal = Math.min(...allVals)
  const maxVal = Math.max(...allVals)
  const range  = maxVal - minVal || 1
  const toY    = (v) => chartPad.t + ((maxVal - v) / range) * (chartH - chartPad.t - chartPad.b)

  // Collect each series' value at this date
  const points = activeSeriesData.value.map(sd => {
    const meta  = props.allSeries.find(a => a.id === sd.id)
    const filt  = filterByRange(sd.entries)
    const val   = filt[hovDate] !== undefined ? Number(filt[hovDate]) : null
    return {
      id:    sd.id,
      name:  meta?.name ?? 'Series',
      unit:  meta?.unit ?? '',
      color: meta?.color ?? DEFAULT_SERIES_COLOUR,
      value: val,
      y:     val !== null ? toY(val) : null,
    }
  }).filter(p => p.value !== null)

  // Use first available point's Y for crosshair dot
  const firstPt = points[0]

  compareTooltip.visible = true
  compareTooltip.x       = toX(nearest)
  compareTooltip.y       = firstPt?.y ?? chartH / 2
  compareTooltip.date    = hovDate
  compareTooltip.points  = points
}

const onCompareMouseLeave = () => { compareTooltip.visible = false }

const compareTooltipStyle = computed(() => {
  if (!compareTooltip.visible || !compareSvgRef.value) return {}
  const svg    = compareSvgRef.value
  const rect   = svg.getBoundingClientRect()
  const scaleX = rect.width / chartW
  const screenX = rect.left + compareTooltip.x * scaleX
  const screenY = rect.top  + compareTooltip.y * (rect.height / chartH)
  const offsetX = screenX > window.innerWidth - 220 ? -210 : 16
  return {
    left: `${screenX + offsetX}px`,
    top:  `${Math.max(screenY - 40, rect.top + 8)}px`,
  }
})

const ranges = [
  { key: '1m', label: tx('1M') }, { key: '3m', label: tx('3M') },
  { key: '6m', label: tx('6M') }, { key: '1y', label: tx('1Y') }, { key: 'all', label: tx('All') },
]
const selectedRange = ref('all')

const isSelected = (id) => selectedSeriesIds.value.includes(id)

const toggleSeries = (id) => {
  if (isSelected(id)) {
    selectedSeriesIds.value = selectedSeriesIds.value.filter(i => i !== id)
  } else {
    selectedSeriesIds.value = [...selectedSeriesIds.value, id]
  }
  // Reload page with new selection
  router.get(`/companies/${props.company.id}/statistica/compare`, {
    series: selectedSeriesIds.value.join(',')
  }, { preserveState: true, replace: true })
}

const activeSeriesData = computed(() =>
  props.seriesData.filter(sd => selectedSeriesIds.value.includes(sd.id))
)

const hasDualAxis = computed(() => {
  const units = new Set(activeSeriesData.value.map(sd => {
    const s = props.allSeries.find(a => a.id === sd.id)
    return s?.unit ?? ''
  }))
  return units.size > 1
})

// Filter entries by range
const filterByRange = (entries) => {
  if (selectedRange.value === 'all') return entries
  const days = { '1m': 30, '3m': 90, '6m': 180, '1y': 365 }[selectedRange.value] || 9999
  const cutoff = new Date(Date.now() - days * 86400000)
  const result = {}
  for (const [date, val] of Object.entries(entries)) {
    if (new Date(date) >= cutoff) result[date] = val
  }
  return result
}

const chartSeriesData = computed(() => {
  const allEntries = activeSeriesData.value.map(sd => {
    const filtered = filterByRange(sd.entries)
    return { ...sd, filteredEntries: filtered }
  })

  if (!allEntries.length) return []

  // Collect all dates across all series
  const allDates = [...new Set(allEntries.flatMap(sd => Object.keys(sd.filteredEntries)))].sort()
  if (allDates.length < 2) return []

  // Use first series for Y scale (primary axis)
  const primaryVals = allEntries.flatMap(sd => Object.values(sd.filteredEntries).map(Number))
  const minVal = Math.min(...primaryVals)
  const maxVal = Math.max(...primaryVals)
  const range  = maxVal - minVal || 1

  const toX = (i) => chartPad.l + (i / (allDates.length - 1)) * (chartW - chartPad.l - chartPad.r)
  const toY = (v) => chartPad.t + ((maxVal - v) / range) * (chartH - chartPad.t - chartPad.b)

  return allEntries.map(sd => {
    const meta = props.allSeries.find(a => a.id === sd.id)
    const pts  = allDates
      .filter(d => sd.filteredEntries[d] !== undefined)
      .map(d => ({ x: toX(allDates.indexOf(d)), y: toY(Number(sd.filteredEntries[d])) }))

    const linePath = pts.length >= 2 ? 'M' + pts.map(p => `${p.x},${p.y}`).join(' L') : ''
    const areaPath = pts.length >= 2
      ? linePath + ` L${pts[pts.length-1].x},${chartH - chartPad.b} L${pts[0].x},${chartH - chartPad.b} Z`
      : ''

    return {
      id: sd.id,
      name: meta?.name ?? 'Series',
      unit: meta?.unit ?? '',
      color: meta?.color ?? DEFAULT_SERIES_COLOUR,
      linePath,
      areaPath,
    }
  })
})

const primaryYTicks = computed(() => {
  const allVals = activeSeriesData.value.flatMap(sd =>
    Object.values(filterByRange(sd.entries)).map(Number)
  )
  if (!allVals.length) return []
  const minVal = Math.min(...allVals)
  const maxVal = Math.max(...allVals)
  const range  = maxVal - minVal || 1
  const toY = (v) => chartPad.t + ((maxVal - v) / range) * (chartH - chartPad.t - chartPad.b)
  return Array.from({ length: 5 }, (_, i) => {
    const v = minVal + (i / 4) * range
    return { value: v, y: toY(v) }
  })
})

const xTicks = computed(() => {
  const allDates = [...new Set(activeSeriesData.value.flatMap(sd =>
    Object.keys(filterByRange(sd.entries))
  ))].sort()
  if (!allDates.length) return []
  const step = Math.max(1, Math.floor(allDates.length / 6))
  const toX = (i) => chartPad.l + (i / (allDates.length - 1)) * (chartW - chartPad.l - chartPad.r)
  return allDates.filter((_, i) => i % step === 0).map(d => ({
    x: toX(allDates.indexOf(d)),
    label: new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { day: '2-digit', month: 'short' })
  }))
})

const seriesStats = computed(() =>
  activeSeriesData.value.map(sd => {
    const meta = props.allSeries.find(a => a.id === sd.id)
    const vals = Object.values(sd.entries).map(Number)
    if (!vals.length) return { id: sd.id, name: meta?.name, unit: meta?.unit, color: meta?.color, latest: null, min: null, max: null, avg: null, totalChangePct: null, count: 0 }
    const latest = vals[vals.length - 1]
    const first  = vals[0]
    const totalChangePct = first !== 0 ? Math.round((latest - first) / Math.abs(first) * 10000) / 100 : null
    return {
      id: sd.id,
      name: meta?.name ?? 'Series',
      unit: meta?.unit ?? '',
      color: meta?.color ?? DEFAULT_SERIES_COLOUR,
      latest,
      min: Math.min(...vals),
      max: Math.max(...vals),
      avg: vals.reduce((a, b) => a + b, 0) / vals.length,
      totalChangePct,
      count: vals.length,
    }
  })
)

const formatValue = (v) => {
  if (v === null || v === undefined) return '—'
  if (Math.abs(v) >= 1000) return Number(v).toLocaleString('en-US', { maximumFractionDigits: 2 })
  return Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 4 })
}
</script>

<style scoped>
.sx-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.sx-page .card {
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

.sx-dot {
  display: inline-block;
  flex-shrink: 0;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: var(--series, var(--blue));
}

/* a chosen series is framed and tinted in its own saved colour */
.sx-picks {
  display: flex;
  flex-wrap: wrap;
  gap: var(--s2);
}

.sx-pick {
  gap: 6px;
}

.sx-pick.on {
  border-color: var(--series, var(--blue));
  background: color-mix(in srgb, var(--series, var(--blue)) 12%, var(--card));
  color: color-mix(in srgb, var(--series, var(--blue)) 60%, var(--ink));
}

.sx-hint {
  margin-top: var(--s3);
}

.sx-head {
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--s3);
  margin-bottom: var(--s3);
}

.sx-chart {
  position: relative;
  height: 320px;
}

.sx-chart-svg {
  overflow: visible;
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

.sx-line {
  fill: none;
  stroke: var(--series, var(--blue));
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 1.5;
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
  opacity: 0.15;
}

.sx-hit {
  cursor: crosshair;
  fill: transparent;
}

.sx-tip {
  position: fixed;
  z-index: 50;
  min-width: 160px;
  padding: 10px 13px;
  border: 1px solid var(--line-2);
  border-radius: var(--r-md);
  background: var(--card);
  box-shadow: var(--shadow-pop);
  color: var(--ink);
  pointer-events: none;
}

.sx-tip-date {
  margin: 0 0 6px;
  padding-bottom: 6px;
  border-bottom: 1px solid var(--line);
}

.sx-tip-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--s4);
}

.sx-tip-row + .sx-tip-row {
  margin-top: 4px;
}

.sx-tip-name {
  max-width: 110px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sx-legend {
  margin-top: var(--s3);
  padding-top: var(--s3);
  border-top: 1px solid var(--line);
}

.sx-leg i {
  color: var(--series, var(--blue));
}

.sx-leg-unit {
  color: var(--mute);
}

.sx-stat-name {
  flex-wrap: nowrap;
  white-space: nowrap;
}

.sx-empty {
  max-width: none;
  align-items: center;
  text-align: center;
}
</style>
