<template>
    <ZaveroLayout accent="blue" :title="tx('Multivariate Forecast — {name}', { name: company.name })">
        <div class="pagehead">
            <div>
                <Link :href="route('company.statistica.index', { company: company.id })" class="small sx-back">{{ tx('← Statistica') }}</Link>
                <h2 class="mb0">{{ tx('Multivariate Forecast') }}</h2>
            </div>
        </div>

        <div class="sx-page">
            <p class="note info small mb0"><strong>{{ tx('How it works:') }}</strong> {{ tx('Select a') }} <strong>{{ tx('target series') }}</strong> {{ tx('(the one you want to forecast) and one or more') }} <strong>{{ tx('predictor series') }}</strong> {{ tx('(series whose movements historically influence the target). The engine fits an OLS regression on the overlapping historical data, then applies those coefficients to each predictor\'s own Holt-Winters forecast to adjust the target\'s projection.') }}</p>

            <!-- the series to use -->
            <section class="card">
                <h3>{{ tx('Configure Forecast') }}</h3>
                <div class="sx-config">
                    <div class="fld">
                        <p id="sx-target-label" class="fld-label mb0">{{ tx('Target Series') }} <span class="neg">*</span></p>
                        <p class="mute small mb0">{{ tx('The series you want to forecast') }}</p>
                        <div class="sx-choices" role="radiogroup" aria-labelledby="sx-target-label">
                            <label v-for="s in allSeries" :key="'t-' + s.id" class="sx-choice" :class="{ on: selectedTarget === s.id }" :style="{ '--series': s.color }">
                                <input v-model="selectedTarget" type="radio" :value="s.id" />
                                <i class="sx-dot" aria-hidden="true"></i>
                                <span class="sx-choice-name">{{ s.name }}</span>
                                <span class="small mute">{{ s.unit }}</span>
                            </label>
                        </div>
                    </div>

                    <div class="fld">
                        <p id="sx-predictors-label" class="fld-label mb0">{{ tx('Predictor Series') }} <span class="neg">*</span></p>
                        <p class="mute small mb0">{{ tx('Series whose movements influence the target') }}</p>
                        <div class="sx-choices" role="group" aria-labelledby="sx-predictors-label">
                            <label v-for="s in predictorCandidates" :key="'p-' + s.id" class="sx-choice sx-pred" :class="{ on: selectedPredictors.includes(s.id) }" :style="{ '--series': s.color }">
                                <input v-model="selectedPredictors" type="checkbox" :value="s.id" />
                                <i class="sx-dot" aria-hidden="true"></i>
                                <span class="sx-choice-name">{{ s.name }}</span>
                                <span class="small mute">{{ s.unit }}</span>
                            </label>
                            <p v-if="predictorCandidates.length === 0" class="mute small mb0">{{ tx('Select a target series first') }}</p>
                        </div>
                    </div>
                </div>

                <div class="row gap3 sx-run">
                    <button type="button" class="btn" :disabled="!canRun" @click="runForecast">{{ tx('Run Forecast') }}<span aria-hidden="true"> ›</span></button>
                    <span v-if="!canRun && selectedTarget" class="mute small">{{ tx('Select at least one predictor series') }}</span>
                </div>
            </section>

            <p v-if="error" class="note bad mb0">{{ error }}</p>

            <template v-if="result">
                <div class="tiles sx-tiles">
                    <div class="tile">
                        <span>{{ tx('Target Series') }}</span>
                        <b class="t-sm">{{ result.target.name }}</b>
                    </div>
                    <div class="tile">
                        <span>{{ tx('R² (Fit Quality)') }}</span>
                        <b class="num" :class="rSquaredColor">{{ (result.r_squared * 100).toFixed(1) }}%</b>
                        <span>{{ rSquaredLabel }}</span>
                    </div>
                    <div class="tile">
                        <span>{{ tx('Overlap Points') }}</span>
                        <b class="num">{{ result.overlap_count }}</b>
                        <span>{{ tx('shared historical dates') }}</span>
                    </div>
                    <div class="tile">
                        <span>{{ tx('Predictors Used') }}</span>
                        <b class="num">{{ result.predictors.length }}</b>
                        <span>{{ tx('series') }}</span>
                    </div>
                </div>

                <!-- the regression coefficients -->
                <section class="card">
                    <h3>{{ tx('Regression Coefficients') }}</h3>
                    <div class="sx-coefs">
                        <div v-for="c in result.coefficients" :key="c.series_id" class="sx-coef" :style="{ '--series': predictorColor(c.series_id) }">
                            <i class="sx-dot" aria-hidden="true"></i>
                            <div>
                                <p class="small mute mb0">{{ c.series_name }}</p>
                                <p class="mb0"><b class="num sx-mono" :class="c.coefficient >= 0 ? 'pos' : 'neg'">{{ c.coefficient >= 0 ? '+' : '' }}{{ c.coefficient.toFixed(6) }}</b></p>
                            </div>
                        </div>
                    </div>
                    <p class="mute small mb0 sx-after">{{ tx('A coefficient of +0.5 means: for every 1-unit increase in that predictor (historically), the target moved +0.5 units. Applied to each predictor\'s future forecast delta.') }}</p>
                </section>

                <!-- the chart -->
                <section class="card">
                    <div class="row sx-head">
                        <h3 class="mb0">{{ tx('{name} — Adjusted Forecast', { name: result.target.name }) }}</h3>
                        <div class="chart-leg">
                            <span class="mv-leg-hist"><i aria-hidden="true"></i>{{ tx('Historical') }}</span>
                            <span class="mv-leg-base"><i aria-hidden="true"></i>{{ tx('Baseline (HW only)') }}</span>
                            <span class="mv-leg-fc"><i aria-hidden="true"></i>{{ tx('Adjusted Forecast') }}</span>
                            <span class="mv-leg-band"><i aria-hidden="true"></i>{{ tx('Confidence Band') }}</span>
                        </div>
                    </div>
                    <div class="sx-scroll">
                        <svg ref="mainChart" class="sx-chart-svg" :height="chartHeight" :viewBox="`0 0 ${chartWidth} ${chartHeight}`" preserveAspectRatio="none" role="img" :aria-label="tx('{name} history and adjusted forecast', { name: result.target.name })">
                            <path :d="confidenceBandPath" class="mv-band" />
                            <polyline :points="historicalPoints" class="mv-hist" />
                            <polyline :points="baselinePoints" class="mv-base" />
                            <polyline :points="forecastPoints" class="mv-fc" />
                            <line v-if="dividerX !== null" :x1="dividerX" y1="20" :x2="dividerX" :y2="chartHeight - 30" class="mv-div" />
                            <text v-for="(tick, i) in yTicks" :key="'y' + i" :x="chartPad.left - 6" :y="yScale(tick) + 4" text-anchor="end" font-size="10" class="sx-axis">{{ formatTick(tick) }}</text>
                            <text v-for="(label, i) in xLabels" :key="'x' + i" :x="label.x" :y="chartHeight - 6" text-anchor="middle" font-size="10" class="sx-axis">{{ tx(label.text) }}</text>
                        </svg>
                    </div>
                </section>

                <!-- the forecast values -->
                <section class="card">
                    <div class="row sx-head">
                        <h3 class="mb0">{{ tx('Forecast Values — {name}', { name: result.target.name }) }}</h3>
                        <span class="small mute">{{ result.target.unit }}</span>
                    </div>
                    <div class="tw nomax mv-table">
                        <table>
                            <thead>
                                <tr>
                                    <th>{{ tx('Date') }}</th>
                                    <th class="num">{{ tx('Baseline (HW)') }}</th>
                                    <th class="num">{{ tx('Adjusted Forecast') }}</th>
                                    <th class="num">{{ tx('Upper Band') }}</th>
                                    <th class="num">{{ tx('Lower Band') }}</th>
                                    <th class="num">{{ tx('Δ vs Baseline') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, i) in result.target.forecast" :key="i">
                                    <td class="small sx-mono">{{ row.date }}</td>
                                    <td class="num mute">{{ fmt(row.baseline) }}</td>
                                    <td class="num sx-blue"><strong>{{ fmt(row.value) }}</strong></td>
                                    <td class="num small mute">{{ fmt(row.upper) }}</td>
                                    <td class="num small mute">{{ fmt(row.lower) }}</td>
                                    <td class="num small" :class="(row.value - row.baseline) >= 0 ? 'pos' : 'neg'">{{ (row.value - row.baseline) >= 0 ? '+' : '' }}{{ fmt(row.value - row.baseline) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- each predictor's own forecast -->
                <div class="sx-preds">
                    <section v-for="p in result.predictors" :key="'pred-' + p.id" class="card" :style="{ '--series': p.color }">
                        <div class="row gap2 sx-pred-head">
                            <i class="sx-dot" aria-hidden="true"></i>
                            <strong>{{ p.name }}</strong>
                            <span class="small mute sx-pred-unit">{{ tx('{unit} · predictor forecast', { unit: p.unit }) }}</span>
                        </div>
                        <div class="tw sx-pred-table">
                            <table>
                                <thead>
                                    <tr>
                                        <th>{{ tx('Date') }}</th>
                                        <th class="num">{{ tx('Forecast') }}</th>
                                        <th class="num">{{ tx('Upper') }}</th>
                                        <th class="num">{{ tx('Lower') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(row, i) in p.forecast" :key="i">
                                        <td class="small mute sx-mono">{{ row.date }}</td>
                                        <td class="num small sx-series-text">{{ fmt(row.value) }}</td>
                                        <td class="num small mute">{{ fmt(row.upper) }}</td>
                                        <td class="num small mute">{{ fmt(row.lower) }}</td>
                                    </tr>
                                    <tr v-if="!p.forecast || p.forecast.length === 0">
                                        <td colspan="4" class="tc small mute">{{ tx('Not enough data to forecast this predictor') }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </template>
        </div>
    </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
    company:      { type: Object, required: true },
    allSeries:    { type: Array,  default: () => [] },
    targetId:     { type: Number, default: null },
    predictorIds: { type: Array,  default: () => [] },
    result:       { type: Object, default: null },
    error:        { type: String, default: null },
})

// ── Local selection state (initialised from server props) ────────────────
const selectedTarget     = ref(props.targetId ?? null)
const selectedPredictors = ref([...props.predictorIds])

// ── Derived ──────────────────────────────────────────────────────────────
const predictorCandidates = computed(() =>
    props.allSeries.filter(s => s.id !== selectedTarget.value)
)

const canRun = computed(() =>
    selectedTarget.value !== null && selectedPredictors.value.length > 0
)

// ── Navigation ───────────────────────────────────────────────────────────
function runForecast() {
    if (!canRun.value) return
    router.get(
        route('company.statistica.multivariate-forecast', { company: props.company.id }),
        {
            target:     selectedTarget.value,
            predictors: selectedPredictors.value.join(','),
        },
        { preserveState: false, preserveScroll: false }
    )
}

// ── Helpers ───────────────────────────────────────────────────────────────
function fmt(v) {
    if (v === null || v === undefined) return '—'
    return Number(v).toLocaleString('en-US', { minimumFractionDigits: 4, maximumFractionDigits: 4 })
}

// the colour a predictor series was saved with; null when it is not known (its dot then takes the violet token)
function predictorColor(id) {
    const p = props.result?.predictors?.find(x => x.id === id)
    return p?.color ?? null
}

// ── R² display ────────────────────────────────────────────────────────────
const rSquaredColor = computed(() => {
    const r = props.result?.r_squared ?? 0
    if (r >= 0.75) return 'pos'
    if (r >= 0.50) return 't-amber'
    return 'neg'
})
const rSquaredLabel = computed(() => {
    const r = props.result?.r_squared ?? 0
    if (r >= 0.75) return tx('Strong fit')
    if (r >= 0.50) return tx('Moderate fit')
    if (r >= 0.25) return tx('Weak fit')
    return tx('Poor fit')
})

// ── SVG chart calculations ────────────────────────────────────────────────
const chartWidth  = 900
const chartHeight = 300
const chartPad    = { top: 20, right: 20, bottom: 30, left: 60 }

const allChartPoints = computed(() => {
    if (!props.result) return []
    const hist = (props.result.target.historical ?? []).map(e => ({ date: e.date, value: e.value, type: 'hist' }))
    const fore = (props.result.target.forecast ?? []).map(e => ({ date: e.date, value: e.value, baseline: e.baseline, upper: e.upper, lower: e.lower, type: 'fore' }))
    return [...hist, ...fore]
})

const allValues = computed(() => {
    if (!props.result) return [0, 1]
    const hist = props.result.target.historical.map(e => e.value)
    const fore = props.result.target.forecast.flatMap(e => [e.value, e.upper, e.lower, e.baseline])
    return [...hist, ...fore].filter(v => v !== null && v !== undefined)
})

const minVal = computed(() => Math.min(...allValues.value))
const maxVal = computed(() => Math.max(...allValues.value))
const valRange = computed(() => Math.max(maxVal.value - minVal.value, 0.001))

function yScale(v) {
    const h = chartHeight - chartPad.top - chartPad.bottom
    return chartPad.top + h * (1 - (v - minVal.value) / valRange.value)
}

function xScale(i, total) {
    const w = chartWidth - chartPad.left - chartPad.right
    return chartPad.left + (i / Math.max(total - 1, 1)) * w
}

const historicalPoints = computed(() => {
    if (!props.result) return ''
    const hist = props.result.target.historical
    return hist.map((e, i) => `${xScale(i, allChartPoints.value.length)},${yScale(e.value)}`).join(' ')
})

const forecastPoints = computed(() => {
    if (!props.result) return ''
    const hist = props.result.target.historical
    const fore = props.result.target.forecast
    const offset = hist.length - 1
    // Start from last historical point for continuity
    const startX = xScale(offset, allChartPoints.value.length)
    const startY = yScale(hist[hist.length - 1]?.value ?? 0)
    const rest = fore.map((e, i) => `${xScale(offset + 1 + i, allChartPoints.value.length)},${yScale(e.value)}`).join(' ')
    return `${startX},${startY} ${rest}`
})

const baselinePoints = computed(() => {
    if (!props.result) return ''
    const hist = props.result.target.historical
    const fore = props.result.target.forecast
    const offset = hist.length - 1
    const startX = xScale(offset, allChartPoints.value.length)
    const startY = yScale(hist[hist.length - 1]?.value ?? 0)
    const rest = fore.map((e, i) => `${xScale(offset + 1 + i, allChartPoints.value.length)},${yScale(e.baseline)}`).join(' ')
    return `${startX},${startY} ${rest}`
})

const confidenceBandPath = computed(() => {
    if (!props.result) return ''
    const hist = props.result.target.historical
    const fore = props.result.target.forecast
    const total = allChartPoints.value.length
    const offset = hist.length

    if (fore.length === 0) return ''

    const upperPts = fore.map((e, i) => [xScale(offset + i, total), yScale(e.upper)])
    const lowerPts = fore.map((e, i) => [xScale(offset + i, total), yScale(e.lower)])

    const upper = upperPts.map(([x, y]) => `${x},${y}`).join(' L ')
    const lower = lowerPts.slice().reverse().map(([x, y]) => `${x},${y}`).join(' L ')

    return `M ${upper} L ${lower} Z`
})

const dividerX = computed(() => {
    if (!props.result) return null
    const hist = props.result.target.historical
    const total = allChartPoints.value.length
    return xScale(hist.length - 1, total)
})

const yTicks = computed(() => {
    const min = minVal.value
    const max = maxVal.value
    const range = valRange.value
    const step = Math.pow(10, Math.floor(Math.log10(range))) * (range / Math.pow(10, Math.floor(Math.log10(range))) > 5 ? 2 : 1)
    const ticks = []
    let t = Math.ceil(min / step) * step
    while (t <= max + step * 0.01) {
        ticks.push(Math.round(t * 10000) / 10000)
        t += step
    }
    return ticks.slice(0, 7)
})

function formatTick(v) {
    if (Math.abs(v) >= 1000) return (v / 1000).toFixed(1) + 'k'
    if (Math.abs(v) < 1) return v.toFixed(3)
    return v.toFixed(2)
}

const xLabels = computed(() => {
    if (!props.result) return []
    const total = allChartPoints.value.length
    if (total === 0) return []
    const step = Math.max(1, Math.floor(total / 8))
    const labels = []
    for (let i = 0; i < total; i += step) {
        const pt = allChartPoints.value[i]
        if (!pt) continue
        labels.push({ x: xScale(i, total), text: (pt.date ?? '').slice(0, 7) })
    }
    return labels
})
</script>

<style scoped>
.custom-scroll::-webkit-scrollbar { width: 4px; }
.custom-scroll::-webkit-scrollbar-track { background: transparent; }
.custom-scroll::-webkit-scrollbar-thumb { background: var(--surface-3); border-radius: 2px; }
</style>

<style scoped>
.sx-page {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: var(--s4);
}

.sx-page .card,
.sx-page .tiles {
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

.fld-label {
    color: var(--ink);
    font-size: 12px;
    font-weight: 600;
}

.sx-dot {
    display: inline-block;
    flex-shrink: 0;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: var(--series, var(--k4));
}

.sx-config {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr));
    gap: var(--s5);
}

.sx-choices {
    display: grid;
    gap: 4px;
    max-height: 224px;
    margin-top: var(--s2);
    overflow-y: auto;
    scrollbar-width: thin;
}

.sx-choice {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 7px 12px;
    border: 1px solid transparent;
    border-radius: var(--r-sm);
    cursor: pointer;
}

.sx-choice:hover {
    background: var(--surface-2);
}

.sx-choice input {
    accent-color: var(--blue);
}

.sx-choice.on {
    border-color: color-mix(in srgb, var(--blue) 40%, var(--line));
    background: color-mix(in srgb, var(--blue) 9%, var(--card));
}

.sx-pred input {
    accent-color: var(--k4);
}

.sx-pred.on {
    border-color: color-mix(in srgb, var(--k4) 40%, var(--line));
    background: color-mix(in srgb, var(--k4) 9%, var(--card));
}

.sx-choice-name {
    flex: 1;
    font-size: 13.5px;
}

.sx-run {
    margin-top: var(--s4);
}

.sx-tiles {
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
}

/* the fit quality keeps its own colour over the tile's */
.tiles > .tile > b.pos { color: var(--pos); }
.tiles > .tile > b.t-amber { color: var(--amber-ink); }
.tiles > .tile > b.neg { color: var(--neg); }

.sx-coefs {
    display: flex;
    flex-wrap: wrap;
    gap: var(--s3);
}

.sx-coef {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 14px;
    border: 1px solid var(--line);
    border-radius: var(--r-sm);
    background: var(--surface-2);
}

.sx-mono {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
}

.sx-after {
    margin-top: var(--s3);
}

.sx-head {
    justify-content: space-between;
    flex-wrap: wrap;
    gap: var(--s3);
    margin-bottom: var(--s3);
}

.sx-scroll {
    overflow-x: auto;
}

.sx-chart-svg {
    display: block;
    width: 100%;
}

.sx-axis {
    fill: var(--mute);
    font-family: inherit;
}

/* the chart in the tokens: history in grey, the forecasts in blue */
.mv-band {
    fill: var(--blue);
    fill-opacity: 0.12;
}

.mv-hist,
.mv-base,
.mv-fc {
    fill: none;
    stroke-width: 1.5;
}

.mv-hist { stroke: var(--mute); }

.mv-base {
    stroke: var(--blue);
    stroke-dasharray: 5 4;
    stroke-opacity: 0.5;
}

.mv-fc {
    stroke: var(--blue);
    stroke-width: 2;
}

.mv-div {
    stroke: var(--line-2);
    stroke-dasharray: 3 3;
    stroke-width: 1;
}

.mv-leg-hist i { color: var(--mute); }
.mv-leg-base i { border-top-style: dashed; color: var(--blue); opacity: 0.6; }
.mv-leg-fc i { color: var(--blue); }
.mv-leg-band i {
    height: 10px;
    border: 0;
    background: color-mix(in srgb, var(--blue) 20%, var(--card));
}

.sx-blue {
    color: var(--blue-ink);
}

/* each predictor in the colour it was saved with */
.sx-preds {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr));
    gap: var(--s4);
}

.sx-pred-head {
    margin-bottom: var(--s3);
}

.sx-pred-unit {
    margin-inline-start: auto;
}

.sx-pred-table {
    --twh: 220px;
}

.sx-series-text {
    color: color-mix(in srgb, var(--series, var(--k4)) 65%, var(--ink));
    font-weight: 600;
}
</style>
