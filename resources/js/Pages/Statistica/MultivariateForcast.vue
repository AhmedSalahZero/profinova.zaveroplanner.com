<template>
    <AuthenticatedLayout :title="'Multivariate Forecast — ' + company.name">
        <div class="min-h-screen bg-[#0B1120] text-slate-100 px-6 py-8">

            <!-- ── Header ──────────────────────────────────────────────── -->
            <div class="mb-8 flex items-center gap-4">
                <Link
                    :href="route('company.statistica.index', { company: company.id })"
                    class="text-slate-400 hover:text-blue-400 transition-colors text-sm flex items-center gap-1"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                    </svg>
                    Statistica
                </Link>
                <span class="text-slate-600">/</span>
                <h1 class="text-xl font-semibold text-slate-100">Multivariate Forecast</h1>
            </div>

            <!-- ── Explainer card ──────────────────────────────────────── -->
            <div class="mb-6 rounded-xl border border-blue-500/20 bg-blue-500/5 px-5 py-4 text-sm text-slate-300 leading-relaxed">
                <span class="font-semibold text-blue-400">How it works:</span>
                Select a <span class="text-white font-medium">target series</span> (the one you want to forecast)
                and one or more <span class="text-white font-medium">predictor series</span>
                (series whose movements historically influence the target).
                The engine fits an OLS regression on the overlapping historical data, then applies
                those coefficients to each predictor's own Holt-Winters forecast to adjust the target's projection.
            </div>

            <!-- ── Selection panel ────────────────────────────────────── -->
            <div class="mb-6 rounded-xl border border-slate-700/60 bg-[#0f1a2e] p-6">
                <h2 class="text-sm font-semibold text-slate-300 uppercase tracking-widest mb-5">Configure Forecast</h2>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

                    <!-- Target series -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-400 uppercase tracking-widest mb-2">
                            Target Series <span class="text-red-400">*</span>
                        </label>
                        <p class="text-xs text-slate-500 mb-3">The series you want to forecast</p>
                        <div class="space-y-1 max-h-56 overflow-y-auto pr-1 custom-scroll">
                            <label
                                v-for="s in allSeries"
                                :key="'t-' + s.id"
                                class="flex items-center gap-3 px-3 py-2 rounded-lg cursor-pointer transition-colors"
                                :class="selectedTarget === s.id
                                    ? 'bg-blue-600/20 border border-blue-500/40'
                                    : 'hover:bg-slate-700/30 border border-transparent'"
                            >
                                <input
                                    type="radio"
                                    :value="s.id"
                                    v-model="selectedTarget"
                                    class="accent-blue-500"
                                />
                                <span
                                    class="inline-block w-2.5 h-2.5 rounded-full flex-shrink-0"
                                    :style="{ background: s.color }"
                                />
                                <span class="text-sm text-slate-200 flex-1">{{ s.name }}</span>
                                <span class="text-xs text-slate-500">{{ s.unit }}</span>
                            </label>
                        </div>
                    </div>

                    <!-- Predictor series -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-400 uppercase tracking-widest mb-2">
                            Predictor Series <span class="text-red-400">*</span>
                        </label>
                        <p class="text-xs text-slate-500 mb-3">Series whose movements influence the target</p>
                        <div class="space-y-1 max-h-56 overflow-y-auto pr-1 custom-scroll">
                            <label
                                v-for="s in predictorCandidates"
                                :key="'p-' + s.id"
                                class="flex items-center gap-3 px-3 py-2 rounded-lg cursor-pointer transition-colors"
                                :class="selectedPredictors.includes(s.id)
                                    ? 'bg-indigo-600/20 border border-indigo-500/40'
                                    : 'hover:bg-slate-700/30 border border-transparent'"
                            >
                                <input
                                    type="checkbox"
                                    :value="s.id"
                                    v-model="selectedPredictors"
                                    class="accent-indigo-500"
                                />
                                <span
                                    class="inline-block w-2.5 h-2.5 rounded-full flex-shrink-0"
                                    :style="{ background: s.color }"
                                />
                                <span class="text-sm text-slate-200 flex-1">{{ s.name }}</span>
                                <span class="text-xs text-slate-500">{{ s.unit }}</span>
                            </label>
                            <p v-if="predictorCandidates.length === 0" class="text-xs text-slate-500 px-3 py-2">
                                Select a target series first
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Run button -->
                <div class="mt-6 flex items-center gap-4">
                    <button
                        @click="runForecast"
                        :disabled="!canRun"
                        class="px-6 py-2.5 rounded-lg text-sm font-semibold transition-all
                               bg-[#1e3a5f] border border-[#6366f1] text-[#a5b4fc]
                               hover:bg-[#254a7a] disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        Run Forecast ›
                    </button>
                    <span v-if="!canRun && selectedTarget" class="text-xs text-slate-500">
                        Select at least one predictor series
                    </span>
                </div>
            </div>

            <!-- ── Error block ─────────────────────────────────────────── -->
            <div
                v-if="error"
                class="mb-6 rounded-xl border border-red-500/30 bg-red-500/10 px-5 py-4 flex items-start gap-3"
            >
                <svg class="w-5 h-5 text-red-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                </svg>
                <p class="text-sm text-red-300">{{ error }}</p>
            </div>

            <!-- ── Results ─────────────────────────────────────────────── -->
            <template v-if="result">

                <!-- Stat cards -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                    <div class="rounded-xl border border-slate-700/50 bg-[#0f1a2e] px-5 py-4">
                        <p class="text-xs text-slate-500 uppercase tracking-widest mb-1">Target Series</p>
                        <p class="text-base font-semibold text-slate-100 truncate">{{ result.target.name }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-700/50 bg-[#0f1a2e] px-5 py-4">
                        <p class="text-xs text-slate-500 uppercase tracking-widest mb-1">R² (Fit Quality)</p>
                        <p class="text-2xl font-bold" :class="rSquaredColor">{{ (result.r_squared * 100).toFixed(1) }}%</p>
                        <p class="text-xs text-slate-500 mt-1">{{ rSquaredLabel }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-700/50 bg-[#0f1a2e] px-5 py-4">
                        <p class="text-xs text-slate-500 uppercase tracking-widest mb-1">Overlap Points</p>
                        <p class="text-2xl font-bold text-slate-100">{{ result.overlap_count }}</p>
                        <p class="text-xs text-slate-500 mt-1">shared historical dates</p>
                    </div>
                    <div class="rounded-xl border border-slate-700/50 bg-[#0f1a2e] px-5 py-4">
                        <p class="text-xs text-slate-500 uppercase tracking-widest mb-1">Predictors Used</p>
                        <p class="text-2xl font-bold text-slate-100">{{ result.predictors.length }}</p>
                        <p class="text-xs text-slate-500 mt-1">series</p>
                    </div>
                </div>

                <!-- Regression coefficients -->
                <div class="mb-6 rounded-xl border border-slate-700/50 bg-[#0f1a2e] px-6 py-5">
                    <h3 class="text-sm font-semibold text-slate-300 uppercase tracking-widest mb-4">Regression Coefficients</h3>
                    <div class="flex flex-wrap gap-3">
                        <div
                            v-for="c in result.coefficients"
                            :key="c.series_id"
                            class="rounded-lg border border-slate-700/50 bg-[#0B1120] px-4 py-3 flex items-center gap-3"
                        >
                            <span
                                class="inline-block w-2.5 h-2.5 rounded-full flex-shrink-0"
                                :style="{ background: predictorColor(c.series_id) }"
                            />
                            <div>
                                <p class="text-xs text-slate-400">{{ c.series_name }}</p>
                                <p class="text-sm font-mono font-semibold"
                                   :class="c.coefficient >= 0 ? 'text-emerald-400' : 'text-red-400'">
                                    {{ c.coefficient >= 0 ? '+' : '' }}{{ c.coefficient.toFixed(6) }}
                                </p>
                            </div>
                        </div>
                    </div>
                    <p class="mt-3 text-xs text-slate-500">
                        A coefficient of +0.5 means: for every 1-unit increase in that predictor (historically),
                        the target moved +0.5 units. Applied to each predictor's future forecast delta.
                    </p>
                </div>

                <!-- Main chart -->
                <div class="mb-6 rounded-xl border border-slate-700/50 bg-[#0f1a2e] px-6 py-5">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-sm font-semibold text-slate-300 uppercase tracking-widest">
                            {{ result.target.name }} — Adjusted Forecast
                        </h3>
                        <div class="flex items-center gap-5 text-xs text-slate-400">
                            <span class="flex items-center gap-1.5">
                                <span class="inline-block w-5 h-0.5 bg-slate-400"></span> Historical
                            </span>
                            <span class="flex items-center gap-1.5">
                                <span class="inline-block w-5 border-t border-dashed border-blue-400"></span> Baseline (HW only)
                            </span>
                            <span class="flex items-center gap-1.5">
                                <span class="inline-block w-5 h-0.5 bg-blue-400"></span> Adjusted Forecast
                            </span>
                            <span class="flex items-center gap-1.5">
                                <span class="inline-block w-5 h-2 bg-blue-400/20 rounded"></span> Confidence Band
                            </span>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <svg ref="mainChart" class="w-full" :height="chartHeight" :viewBox="`0 0 ${chartWidth} ${chartHeight}`" preserveAspectRatio="none">
                            <!-- Confidence band -->
                            <path :d="confidenceBandPath" fill="#3b82f6" fill-opacity="0.12"/>
                            <!-- Historical line -->
                            <polyline :points="historicalPoints" fill="none" stroke="#94a3b8" stroke-width="1.5"/>
                            <!-- Baseline dashed -->
                            <polyline :points="baselinePoints" fill="none" stroke="#3b82f6" stroke-width="1.5" stroke-dasharray="5,4" stroke-opacity="0.5"/>
                            <!-- Adjusted forecast line -->
                            <polyline :points="forecastPoints" fill="none" stroke="#3b82f6" stroke-width="2"/>
                            <!-- Divider line -->
                            <line v-if="dividerX !== null" :x1="dividerX" y1="20" :x2="dividerX" :y2="chartHeight - 30"
                                  stroke="#475569" stroke-width="1" stroke-dasharray="3,3"/>
                            <!-- Y-axis labels -->
                            <text v-for="(tick, i) in yTicks" :key="'y'+i"
                                  :x="chartPad.left - 6" :y="yScale(tick) + 4"
                                  text-anchor="end" font-size="10" fill="#64748b">{{ formatTick(tick) }}</text>
                            <!-- X-axis labels -->
                            <text v-for="(label, i) in xLabels" :key="'x'+i"
                                  :x="label.x" :y="chartHeight - 6"
                                  text-anchor="middle" font-size="10" fill="#64748b">{{ label.text }}</text>
                        </svg>
                    </div>
                </div>

                <!-- Forecast table -->
                <div class="mb-6 rounded-xl border border-slate-700/50 bg-[#0f1a2e] overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-700/50 flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-slate-300 uppercase tracking-widest">
                            Forecast Values — {{ result.target.name }}
                        </h3>
                        <span class="text-xs text-slate-500">{{ result.target.unit }}</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-slate-700/50">
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">Date</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold text-slate-400 uppercase tracking-wider">Baseline (HW)</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold text-blue-400 uppercase tracking-wider">Adjusted Forecast</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold text-slate-400 uppercase tracking-wider">Upper Band</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold text-slate-400 uppercase tracking-wider">Lower Band</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold text-slate-400 uppercase tracking-wider">Δ vs Baseline</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(row, i) in result.target.forecast"
                                    :key="i"
                                    class="border-b border-slate-700/30 hover:bg-slate-700/20 transition-colors"
                                >
                                    <td class="px-4 py-2.5 text-slate-300 font-mono text-xs">{{ row.date }}</td>
                                    <td class="px-4 py-2.5 text-right text-slate-400 font-mono">{{ fmt(row.baseline) }}</td>
                                    <td class="px-4 py-2.5 text-right text-blue-300 font-mono font-semibold">{{ fmt(row.value) }}</td>
                                    <td class="px-4 py-2.5 text-right text-slate-500 font-mono text-xs">{{ fmt(row.upper) }}</td>
                                    <td class="px-4 py-2.5 text-right text-slate-500 font-mono text-xs">{{ fmt(row.lower) }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono text-xs"
                                        :class="(row.value - row.baseline) >= 0 ? 'text-emerald-400' : 'text-red-400'">
                                        {{ (row.value - row.baseline) >= 0 ? '+' : '' }}{{ fmt(row.value - row.baseline) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Predictor forecasts (mini tables) -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div
                        v-for="p in result.predictors"
                        :key="'pred-' + p.id"
                        class="rounded-xl border border-slate-700/50 bg-[#0f1a2e] overflow-hidden"
                    >
                        <div class="px-5 py-3 border-b border-slate-700/50 flex items-center gap-2">
                            <span class="inline-block w-2.5 h-2.5 rounded-full" :style="{ background: p.color }"/>
                            <span class="text-sm font-semibold text-slate-200">{{ p.name }}</span>
                            <span class="ml-auto text-xs text-slate-500">{{ p.unit }} · predictor forecast</span>
                        </div>
                        <div class="overflow-x-auto max-h-52 overflow-y-auto custom-scroll">
                            <table class="w-full text-xs">
                                <thead class="sticky top-0 bg-[#0f1a2e]">
                                    <tr class="border-b border-slate-700/40">
                                        <th class="px-4 py-2 text-left text-slate-400 font-semibold uppercase tracking-wider">Date</th>
                                        <th class="px-4 py-2 text-right text-slate-400 font-semibold uppercase tracking-wider">Forecast</th>
                                        <th class="px-4 py-2 text-right text-slate-400 font-semibold uppercase tracking-wider">Upper</th>
                                        <th class="px-4 py-2 text-right text-slate-400 font-semibold uppercase tracking-wider">Lower</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="(row, i) in p.forecast"
                                        :key="i"
                                        class="border-b border-slate-700/20 hover:bg-slate-700/20"
                                    >
                                        <td class="px-4 py-2 text-slate-400 font-mono">{{ row.date }}</td>
                                        <td class="px-4 py-2 text-right font-mono" :style="{ color: p.color }">{{ fmt(row.value) }}</td>
                                        <td class="px-4 py-2 text-right text-slate-500 font-mono">{{ fmt(row.upper) }}</td>
                                        <td class="px-4 py-2 text-right text-slate-500 font-mono">{{ fmt(row.lower) }}</td>
                                    </tr>
                                    <tr v-if="!p.forecast || p.forecast.length === 0">
                                        <td colspan="4" class="px-4 py-3 text-center text-slate-500">
                                            Not enough data to forecast this predictor
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </template>

        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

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

function predictorColor(id) {
    const p = props.result?.predictors?.find(x => x.id === id)
    return p?.color ?? '#6366f1'
}

// ── R² display ────────────────────────────────────────────────────────────
const rSquaredColor = computed(() => {
    const r = props.result?.r_squared ?? 0
    if (r >= 0.75) return 'text-emerald-400'
    if (r >= 0.50) return 'text-yellow-400'
    return 'text-red-400'
})
const rSquaredLabel = computed(() => {
    const r = props.result?.r_squared ?? 0
    if (r >= 0.75) return 'Strong fit'
    if (r >= 0.50) return 'Moderate fit'
    if (r >= 0.25) return 'Weak fit'
    return 'Poor fit'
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
.custom-scroll::-webkit-scrollbar-thumb { background: #334155; border-radius: 2px; }
</style>