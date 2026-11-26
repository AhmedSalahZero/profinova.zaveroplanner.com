<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import { Head } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import axios from 'axios'

// ── Props ──────────────────────────────────────────────────────────────────────
const props = defineProps({
    products: { type: Object, default: () => ({}) },
})

// ── Products that run through LoanEngine (with their allowed intervals) ────────
const ENGINE_PRODUCTS = {
    leasing:            ['monthly', 'quarterly', 'semi_annual'],
    ijara:              ['monthly', 'quarterly'],
    portfolio_mortgage: ['monthly'],
    consumer_finance:   ['monthly'],
    microfinance:       ['monthly'],
}
const INTERVAL_LABELS = {
    monthly:     'Monthly',
    quarterly:   'Quarterly',
    semi_annual: 'Semi-Annual',
}

function isEngineProduct(key) { return key in ENGINE_PRODUCTS }
function allowedIntervals(key) { return ENGINE_PRODUCTS[key] ?? ['monthly'] }

// ── Product defaults ───────────────────────────────────────────────────────────
const PRODUCT_DEFAULTS = {
    leasing:            { yield_pct: 22, ecl_pct: 2.0, funding_cost_pct: 15, funding_ratio_pct: 70, avg_tenor_months: 60,  min_pct: 0, max_pct: 40,  installment_interval: 'monthly'  },
    direct_factoring:   { yield_pct: 24, ecl_pct: 1.5, funding_cost_pct: 16, funding_ratio_pct: 80, avg_tenor_months: 3,   min_pct: 0, max_pct: 30,  installment_interval: 'monthly'  },
    reverse_factoring:  { yield_pct: 20, ecl_pct: 1.0, funding_cost_pct: 15, funding_ratio_pct: 75, avg_tenor_months: 2,   min_pct: 0, max_pct: 35,  installment_interval: 'monthly'  },
    ijara:              { yield_pct: 21, ecl_pct: 2.0, funding_cost_pct: 14, funding_ratio_pct: 65, avg_tenor_months: 36,  min_pct: 0, max_pct: 40,  installment_interval: 'monthly'  },
    portfolio_mortgage: { yield_pct: 18, ecl_pct: 1.5, funding_cost_pct: 13, funding_ratio_pct: 60, avg_tenor_months: 120, min_pct: 0, max_pct: 30,  installment_interval: 'monthly'  },
    microfinance:       { yield_pct: 30, ecl_pct: 5.0, funding_cost_pct: 17, funding_ratio_pct: 50, avg_tenor_months: 18,  min_pct: 5, max_pct: 100, installment_interval: 'monthly'  },
    consumer_finance:   { yield_pct: 28, ecl_pct: 3.0, funding_cost_pct: 16, funding_ratio_pct: 55, avg_tenor_months: 24,  min_pct: 0, max_pct: 35,  installment_interval: 'monthly'  },
}

const PRODUCT_COLORS = {
    leasing: '#3B82F6', direct_factoring: '#8B5CF6', reverse_factoring: '#06B6D4',
    ijara: '#10B981', portfolio_mortgage: '#F59E0B', microfinance: '#F97316', consumer_finance: '#EC4899',
}

// ── Form state ─────────────────────────────────────────────────────────────────
const target       = ref(500000000)
const strategy     = ref('score')
const discountRate = ref(15)   // global PV discount rate (user's cost of money)

const liquidityBands = ref([
    { label: '< 6 months',     max_tenor: 6,    multiplier: 1.00 },
    { label: '6–18 months',    max_tenor: 18,   multiplier: 0.90 },
    { label: '18–36 months',   max_tenor: 36,   multiplier: 0.80 },
    { label: '36–60 months',   max_tenor: 60,   multiplier: 0.70 },
    { label: '60–84 months',   max_tenor: 84,   multiplier: 0.60 },
    { label: '> 84 months',    max_tenor: 9999, multiplier: 0.50 },
])

const productRows = ref(
    Object.entries(PRODUCT_DEFAULTS).map(([key, d]) => ({
        key,
        label:                       props.products[key]?.label ?? key,
        color:                       PRODUCT_COLORS[key],
        enabled:                     true,
        carry_on:                    '',
        carry_on_remaining_months:   '',
        installment_interval:        d.installment_interval,
        yield_pct:                   d.yield_pct,
        ecl_pct:                     d.ecl_pct,
        funding_cost_pct:            d.funding_cost_pct,
        funding_ratio_pct:           d.funding_ratio_pct,
        avg_tenor_months:            d.avg_tenor_months,
        min_pct:                     d.min_pct,
        max_pct:                     d.max_pct,
        weight:                      1,
    }))
)

// ── Result / UI state ──────────────────────────────────────────────────────────
const result    = ref(null)
const loading   = ref(false)
const exporting = ref(false)
const error     = ref(null)
const activeTab = ref('allocation')
const showInfo  = ref(false)
const infoTab   = ref('formula')
const canvasRef = ref(null)
const warnings  = ref([])

// ── Computed ───────────────────────────────────────────────────────────────────
const hasResult    = computed(() => result.value !== null)
const enabledCount = computed(() => productRows.value.filter(p => p.enabled).length)
const totalCarryOn = computed(() => productRows.value.reduce((s, p) => s + (parseFloat(p.carry_on) || 0), 0))

const liveConstraintSummary = computed(() => {
    const enabled = productRows.value.filter(p => p.enabled)
    const totalMin = enabled.reduce((s, p) => s + (parseFloat(p.min_pct) || 0), 0)
    const totalMax = enabled.reduce((s, p) => s + (parseFloat(p.max_pct) || 100), 0)
    const freeToScore = Math.max(0, 100 - totalMin)
    const tgt = parseFloat(target.value) || 0
    return {
        totalMin:    Math.round(totalMin * 10) / 10,
        totalMax:    Math.round(totalMax * 10) / 10,
        freeToScore: Math.round(freeToScore * 10) / 10,
        freeAmt:     Math.round(tgt * freeToScore / 100),
        minAmt:      Math.round(tgt * totalMin / 100),
        canAbsorb:   totalMax >= 100,
        hasFloors:   totalMin > 0,
        tightFloors: totalMin > 0 && freeToScore < 30,
        impossible:  totalMin > 100,
        ceilingTight: totalMax < 100,
    }
})

// Live score preview (client-side, uses simple formula for instant feedback)
const liveScores = computed(() => {
    return productRows.value.map(p => {
        if (!p.enabled) return null
        const fundingDrag = (parseFloat(p.funding_cost_pct) || 0) * (parseFloat(p.funding_ratio_pct) || 0) / 100
        const netSpread   = (parseFloat(p.yield_pct) || 0) - (parseFloat(p.ecl_pct) || 0) - fundingDrag
        const tenor       = parseFloat(p.avg_tenor_months) || 12
        const mult        = getLiquidityMultiplierJS(tenor)
        return {
            key: p.key,
            netSpread: netSpread.toFixed(2),
            multiplier: mult,
            score: (netSpread * mult).toFixed(2),
            note: isEngineProduct(p.key) ? '(preview — engine run on Calculate)' : '',
        }
    })
})

function getLiquidityMultiplierJS(tenorMonths) {
    const bands = [...liquidityBands.value].sort((a, b) => a.max_tenor - b.max_tenor)
    for (const band of bands) {
        if (tenorMonths <= band.max_tenor) return parseFloat(band.multiplier)
    }
    return parseFloat(bands[bands.length - 1]?.multiplier ?? 1)
}

function getTenorBandLabel(tenorMonths) {
    const bands = [...liquidityBands.value].sort((a, b) => a.max_tenor - b.max_tenor)
    for (let i = 0; i < bands.length; i++) {
        if (tenorMonths <= bands[i].max_tenor) return `Band ${i+1} (×${parseFloat(bands[i].multiplier).toFixed(2)})`
    }
    return `Band ${bands.length} (×${parseFloat(bands[bands.length-1]?.multiplier ?? 1).toFixed(2)})`
}

function getBandColor(tenorMonths) {
    const bands = [...liquidityBands.value].sort((a, b) => a.max_tenor - b.max_tenor)
    const colors = ['#10B981','#3B82F6','#F59E0B','#F97316','#8B5CF6','#EF4444']
    for (let i = 0; i < bands.length; i++) {
        if (tenorMonths <= bands[i].max_tenor) return colors[i] ?? '#7fa8c9'
    }
    return colors[bands.length - 1] ?? '#EF4444'
}

// ── Format helpers ─────────────────────────────────────────────────────────────
function fmt(val, dec = 0) {
    if (val === null || val === undefined || isNaN(val)) return '—'
    return Number(val).toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec })
}
function fmtM(val) {
    if (val === null || val === undefined || isNaN(val)) return '—'
    const m = val / 1_000_000
    if (Math.abs(m) >= 1000) return fmt(val / 1_000_000_000, 2) + 'B'
    return fmt(m, 1) + 'M'
}
function fmtPct(val, dec = 2) {
    if (val === null || val === undefined) return '—'
    return Number(val).toFixed(dec) + '%'
}

// ── Calculate ──────────────────────────────────────────────────────────────────
async function calculate() {
    error.value  = null
    result.value = null
    loading.value = true
    try {
        const { data } = await axios.post(route('product-mix.calculate'), buildPayload())
        result.value    = data
        warnings.value  = data.warnings ?? []
        activeTab.value = 'allocation'
        await nextTick()
        drawDonut()
    } catch (e) {
        error.value = e.response?.data?.message
            || Object.values(e.response?.data?.errors ?? {}).flat().join(' | ')
            || 'Calculation failed. Please check inputs.'
    } finally {
        loading.value = false
    }
}

function buildPayload() {
    return {
        target:        parseFloat(target.value) || 0,
        strategy:      strategy.value,
        discount_rate: parseFloat(discountRate.value) || 0,
        liquidity_bands: liquidityBands.value.map(b => ({
            max_tenor:  parseFloat(b.max_tenor)  || 999,
            multiplier: parseFloat(b.multiplier) || 1,
        })),
        products: productRows.value.map(p => ({
            key:                          p.key,
            enabled:                      p.enabled,
            carry_on:                     parseFloat(p.carry_on)                     || 0,
            carry_on_remaining_months:    parseFloat(p.carry_on_remaining_months)    || parseFloat(p.avg_tenor_months) || 12,
            installment_interval:         p.installment_interval || 'monthly',
            min_pct:                      parseFloat(p.min_pct)                      || 0,
            max_pct:                      parseFloat(p.max_pct)                      || 100,
            yield_pct:                    parseFloat(p.yield_pct)                    || 0,
            ecl_pct:                      parseFloat(p.ecl_pct)                      || 0,
            funding_cost_pct:             parseFloat(p.funding_cost_pct)             || 0,
            funding_ratio_pct:            parseFloat(p.funding_ratio_pct)            || 0,
            avg_tenor_months:             parseFloat(p.avg_tenor_months)             || 12,
            weight:                       parseFloat(p.weight)                       || 1,
        })),
    }
}

// ── Export ─────────────────────────────────────────────────────────────────────
async function exportXlsx() {
    exporting.value = true
    try {
        const response = await axios.post(route('product-mix.export'), buildPayload(), { responseType: 'blob' })
        const url  = URL.createObjectURL(new Blob([response.data]))
        const link = document.createElement('a')
        link.href  = url
        link.download = 'ProductMix_' + new Date().toISOString().slice(0, 10) + '.xlsx'
        link.click()
        URL.revokeObjectURL(url)
    } catch { alert('Export failed. Please calculate first.') }
    finally { exporting.value = false }
}

// ── Reset ──────────────────────────────────────────────────────────────────────
function reset() {
    target.value       = 500000000
    strategy.value     = 'score'
    discountRate.value = 15
    liquidityBands.value = [
        { label: '< 6 months',   max_tenor: 6,    multiplier: 1.00 },
        { label: '6–18 months',  max_tenor: 18,   multiplier: 0.90 },
        { label: '18–36 months', max_tenor: 36,   multiplier: 0.80 },
        { label: '36–60 months', max_tenor: 60,   multiplier: 0.70 },
        { label: '60–84 months', max_tenor: 84,   multiplier: 0.60 },
        { label: '> 84 months',  max_tenor: 9999, multiplier: 0.50 },
    ]
    productRows.value = Object.entries(PRODUCT_DEFAULTS).map(([key, d]) => ({
        key, label: props.products[key]?.label ?? key, color: PRODUCT_COLORS[key],
        enabled: true, carry_on: '', carry_on_remaining_months: '',
        installment_interval: d.installment_interval,
        yield_pct: d.yield_pct, ecl_pct: d.ecl_pct,
        funding_cost_pct: d.funding_cost_pct, funding_ratio_pct: d.funding_ratio_pct,
        avg_tenor_months: d.avg_tenor_months, min_pct: d.min_pct, max_pct: d.max_pct, weight: 1,
    }))
    result.value  = null
    error.value   = null
    warnings.value = []
}

// ── Donut chart ────────────────────────────────────────────────────────────────
function drawDonut() {
    if (!result.value || !canvasRef.value) return
    const canvas = canvasRef.value
    const ctx    = canvas.getContext('2d')
    const rows   = result.value.rows.filter(r => r.new_disbursement > 0)
    const total  = rows.reduce((s, r) => s + r.new_disbursement, 0)
    const W = canvas.width = 220, H = canvas.height = 220
    const cx = W/2, cy = H/2, outerR = 95, innerR = 58
    ctx.clearRect(0, 0, W, H)
    let angle = -Math.PI / 2
    for (const row of rows) {
        const slice = (row.new_disbursement / total) * 2 * Math.PI
        ctx.beginPath()
        ctx.arc(cx, cy, outerR, angle, angle + slice)
        ctx.arc(cx, cy, innerR, angle + slice, angle, true)
        ctx.closePath()
        ctx.fillStyle = row.color
        ctx.fill()
        ctx.beginPath()
        ctx.arc(cx, cy, outerR, angle, angle + slice)
        ctx.arc(cx, cy, innerR, angle + slice, angle, true)
        ctx.closePath()
        ctx.strokeStyle = '#1e2d45'
        ctx.lineWidth = 1.5
        ctx.stroke()
        angle += slice
    }
    ctx.beginPath(); ctx.arc(cx, cy, innerR, 0, 2*Math.PI)
    ctx.fillStyle = '#1e2d45'; ctx.fill()
    ctx.fillStyle = '#E2E8F0'; ctx.font = 'bold 12px Inter,sans-serif'
    ctx.textAlign = 'center'
    ctx.fillText('EGP ' + fmtM(total), cx, cy - 4)
    ctx.fillStyle = '#7fa8c9'; ctx.font = '9px Inter,sans-serif'
    ctx.fillText('New Disbursement', cx, cy + 13)
}

watch(activeTab, v => { if (v === 'allocation' && hasResult.value) nextTick(drawDonut) })
</script>

<template>
    <Head title="Best Product Mix — FinVero" />
    <ZaveroLayout legacy>
    <div class="min-h-screen py-8 px-4 md:px-6" style="background-color: var(--bg);">

        <!-- ══ PAGE HEADER ════════════════════════════════════════════════════ -->
        <div class="max-w-screen-2xl mx-auto mb-6">
            <div class="flex items-center justify-between flex-wrap gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0"
                         style="background: linear-gradient(135deg,var(--blue-soft),var(--blue-soft)); border:1px solid #3B82F6;">
                        <svg class="w-5 h-5 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h1 class="text-xl font-bold" style="color:var(--fv-text);">Best Product Mix Calculator</h1>
                            <button @click="showInfo=true; infoTab='formula'"
                                    class="w-6 h-6 rounded-full flex items-center justify-center transition-all"
                                    style="background:rgba(59,130,246,0.12); border:1px solid rgba(59,130,246,0.3); color:var(--blue-ink);"
                                    title="How this calculator works">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </button>
                        </div>
                        <p class="text-xs mt-0.5" style="color:var(--fv-muted);">
                            Engine-driven income projection — Leasing, Ijara &amp; other amortising products run through LoanEngine
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <button v-if="hasResult" @click="exportXlsx" :disabled="exporting"
                        class="fv-btn-secondary flex items-center gap-2 text-sm px-4 py-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                        </svg>
                        {{ exporting ? 'Exporting…' : 'Export XLSX' }}
                    </button>
                    <button @click="reset" class="fv-btn-ghost flex items-center gap-2 text-sm px-4 py-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        Reset
                    </button>
                </div>
            </div>
        </div>

        <!-- ══ MAIN GRID ══════════════════════════════════════════════════════ -->
        <div class="max-w-screen-2xl mx-auto grid grid-cols-1 xl:grid-cols-12 gap-5">

            <!-- ── LEFT: Inputs (5 cols) ──────────────────────────────────── -->
            <div class="xl:col-span-5 space-y-4">

                <!-- Target, Strategy & Discount Rate -->
                <div class="fv-card">
                    <div class="fv-card-header">
                        <span class="fv-dot bg-blue-500"></span>
                        Disbursement Target, Strategy &amp; Discount Rate
                    </div>
                    <div class="fv-card-body space-y-3">
                        <!-- Target -->
                        <div>
                            <label class="fv-label">Total Target Amount (EGP)</label>
                            <input v-model="target" type="number" min="1" step="1000000"
                                placeholder="e.g. 500,000,000"
                                class="fv-input font-semibold" style="color:var(--blue-ink);" />
                            <p class="text-xs mt-1" style="color:var(--fv-muted);">
                                {{ fmt(target) }}
                                <span v-if="totalCarryOn>0">
                                    &nbsp;·&nbsp;Carry-On: {{ fmtM(totalCarryOn) }}
                                    &nbsp;·&nbsp;Grand: {{ fmtM((parseFloat(target)||0)+totalCarryOn) }}
                                </span>
                            </p>
                        </div>

                        <!-- Discount Rate -->
                        <div class="rounded-xl px-3 py-3" style="background:rgba(99,102,241,0.08); border:1px solid rgba(99,102,241,0.25);">
                            <div class="flex items-start gap-3">
                                <div class="flex-1">
                                    <label class="fv-label" style="color:var(--blue-ink);">PV Discount Rate % (Cost of Money)</label>
                                    <input v-model="discountRate" type="number" min="0" max="100" step="0.5"
                                           class="fv-input font-semibold" style="color:var(--k4); border-color:rgba(99,102,241,0.4);" />
                                </div>
                                <div class="text-right pt-4 flex-shrink-0">
                                    <div class="text-2xl font-bold" style="color:var(--blue-ink);">{{ fmtPct(discountRate) }}</div>
                                    <div class="text-[10px]" style="color:var(--blue-ink);">applied to years 2+</div>
                                </div>
                            </div>
                            <p class="text-[11px] mt-2" style="color:var(--blue-ink);">
                                This is your company's cost of capital — the rate used to discount Year 2, 3, 4+ interest back to present value.
                                Leasing, Ijara, Portfolio Mortgage, Consumer Finance, and Microfinance run through
                                <strong style="color:var(--k4);">LoanEngine</strong> to compute true amortising interest.
                                Direct Factoring and Reverse Factoring use simple interest.
                            </p>
                        </div>

                        <!-- Strategy -->
                        <div>
                            <label class="fv-label mb-1 block">Optimization Strategy</label>
                            <div class="grid grid-cols-3 gap-2">
                                <button @click="strategy='score'" :class="['fv-mode-btn', strategy==='score' ? 'fv-mode-active' : '']">
                                    <span class="text-sm">📈</span>
                                    <span class="text-xs font-bold mt-0.5">Max Score</span>
                                    <span class="text-[10px] mt-0.5" style="color:var(--fv-muted);">Option C</span>
                                </button>
                                <button @click="strategy='equal'" :class="['fv-mode-btn', strategy==='equal' ? 'fv-mode-active' : '']">
                                    <span class="text-sm">⚖️</span>
                                    <span class="text-xs font-bold mt-0.5">Equal Split</span>
                                    <span class="text-[10px] mt-0.5" style="color:var(--fv-muted);">Then cap</span>
                                </button>
                                <button @click="strategy='manual'" :class="['fv-mode-btn', strategy==='manual' ? 'fv-mode-active' : '']">
                                    <span class="text-sm">🎯</span>
                                    <span class="text-xs font-bold mt-0.5">By Weight</span>
                                    <span class="text-[10px] mt-0.5" style="color:var(--fv-muted);">Manual</span>
                                </button>
                            </div>
                            <p class="text-xs mt-2 px-0.5" style="color:var(--fv-muted);">
                                <template v-if="strategy==='score'">Fills highest Final Score products first, respecting each product's ceiling. Minimum floors guaranteed.</template>
                                <template v-else-if="strategy==='equal'">Splits target equally across enabled products, then enforces ceilings and floors.</template>
                                <template v-else>Uses the Weight field — higher weight = larger share before ceiling enforcement.</template>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Liquidity Preference Bands -->
                <div class="fv-card">
                    <div class="fv-card-header justify-between">
                        <div class="flex items-center gap-2">
                            <span class="fv-dot bg-indigo-400"></span>
                            Liquidity Preference Bands
                        </div>
                        <button @click="showInfo=true; infoTab='formula'" class="text-xs" style="color:var(--blue-ink);">
                            How this works ›
                        </button>
                    </div>
                    <div class="fv-card-body">
                        <p class="text-xs mb-3" style="color:var(--fv-muted);">
                            Products with longer tenors get penalised by their multiplier. <strong style="color:var(--blue-ink);">1.0 = no penalty · 0.5 = 50% discount on score.</strong>
                        </p>
                        <div class="space-y-2">
                            <div v-for="(band, idx) in liquidityBands" :key="idx"
                                 class="grid grid-cols-12 items-center gap-2 px-3 py-2 rounded-lg"
                                 style="background:color-mix(in srgb, var(--bg) 40%, transparent); border:1px solid var(--fv-border);">
                                <div class="col-span-5">
                                    <div class="flex items-center gap-1.5">
                                        <div class="w-2 h-2 rounded-full flex-shrink-0"
                                             :style="'background:'+['#10B981','#3B82F6','#F59E0B','#F97316','#8B5CF6','#EF4444'][idx]"></div>
                                        <span class="text-xs font-semibold" style="color:var(--fv-text);">{{ band.label }}</span>
                                    </div>
                                    <p class="text-[10px] mt-0.5 pl-3.5" style="color:var(--fv-muted);">
                                        ≤ {{ band.max_tenor >= 9000 ? '∞' : band.max_tenor }} months
                                    </p>
                                </div>
                                <div class="col-span-3">
                                    <label class="fv-label-xs">Max Tenor (m)</label>
                                    <input v-if="band.max_tenor < 9000"
                                           v-model="band.max_tenor" type="number" min="1" step="1"
                                           class="fv-input-xs" />
                                    <span v-else class="text-xs pl-1" style="color:var(--fv-muted);">∞</span>
                                </div>
                                <div class="col-span-4">
                                    <label class="fv-label-xs">Multiplier</label>
                                    <input v-model="band.multiplier" type="number" min="0" max="2" step="0.05"
                                           class="fv-input-xs text-center font-bold"
                                           :style="'color:'+['#10B981','#3B82F6','#F59E0B','#F97316','#8B5CF6','#EF4444'][idx]" />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Product Cards -->
                <div class="fv-card">
                    <div class="fv-card-header justify-between">
                        <div class="flex items-center gap-2">
                            <span class="fv-dot bg-purple-400"></span>
                            Products
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-[10px] px-1.5 py-0.5 rounded"
                                  style="background:rgba(59,130,246,0.12); color:var(--blue-ink); border:1px solid rgba(59,130,246,0.2);">
                                ⚙ Engine
                            </span>
                            <span class="text-[10px] px-1.5 py-0.5 rounded"
                                  style="background:rgba(99,102,241,0.12); color:var(--blue-ink); border:1px solid rgba(99,102,241,0.2);">
                                ∫ Simple
                            </span>
                            <span class="text-xs px-2 py-0.5 rounded-full"
                                  style="background:rgba(99,102,241,0.15); color:var(--blue-ink);">
                                {{ enabledCount }} active
                            </span>
                        </div>
                    </div>
                    <div class="fv-card-body">
                        <div class="grid grid-cols-2 gap-3">
                            <div v-for="p in productRows" :key="p.key"
                                 class="rounded-xl overflow-hidden transition-all"
                                 :style="p.enabled
                                    ? 'border:1px solid '+p.color+'44; background:color-mix(in srgb, var(--bg) 50%, transparent);'
                                    : 'border:1px solid var(--fv-border); background:color-mix(in srgb, var(--bg) 20%, transparent); opacity:0.45;'">

                                <!-- Product header -->
                                <div class="flex items-center justify-between px-2.5 py-1.5 cursor-pointer select-none"
                                     :style="'background:'+p.color+'18;'"
                                     @click="p.enabled=!p.enabled">
                                    <div class="flex items-center gap-1.5 min-w-0">
                                        <div class="w-2 h-2 rounded-full flex-shrink-0" :style="'background:'+p.color"></div>
                                        <span class="text-xs font-bold truncate" style="color:var(--fv-text);">{{ p.label }}</span>
                                        <!-- Engine badge -->
                                        <span v-if="isEngineProduct(p.key)"
                                              class="text-[9px] px-1 rounded flex-shrink-0"
                                              style="background:rgba(59,130,246,0.18); color:var(--blue-ink); border:1px solid rgba(59,130,246,0.2);">⚙ Engine</span>
                                        <span v-else
                                              class="text-[9px] px-1 rounded flex-shrink-0"
                                              style="background:rgba(99,102,241,0.15); color:var(--blue-ink); border:1px solid rgba(99,102,241,0.2);">∫ Simple</span>
                                    </div>
                                    <!-- Score badge + toggle -->
                                    <div v-if="p.enabled" class="flex items-center gap-1.5 flex-shrink-0">
                                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded"
                                              :style="'background:'+p.color+'22; color:'+p.color">
                                            {{ (liveScores.find(s=>s?.key===p.key)?.score ?? '—') }}%
                                        </span>
                                        <div class="w-7 h-3.5 rounded-full flex-shrink-0 relative" style="background:#3B82F6;">
                                            <div class="absolute top-0.5 right-0.5 w-2.5 h-2.5 rounded-full bg-white shadow"></div>
                                        </div>
                                    </div>
                                    <div v-else class="w-7 h-3.5 rounded-full flex-shrink-0 relative" style="background:#2d4163;">
                                        <div class="absolute top-0.5 left-0.5 w-2.5 h-2.5 rounded-full bg-white shadow opacity-50"></div>
                                    </div>
                                </div>

                                <!-- Inputs -->
                                <div v-if="p.enabled" class="px-2.5 pb-2.5 pt-2 space-y-1.5">

                                    <!-- Carry-on -->
                                    <div class="grid grid-cols-2 gap-1.5">
                                        <div>
                                            <label class="fv-label-xs">Carry-On Portfolio (EGP)</label>
                                            <input v-model="p.carry_on" type="number" min="0" step="1000000"
                                                   placeholder="0" class="fv-input-xs" />
                                        </div>
                                        <div>
                                            <label class="fv-label-xs">Remaining Tenor (m)</label>
                                            <input v-model="p.carry_on_remaining_months" type="number" min="1" step="1"
                                                   :placeholder="p.avg_tenor_months"
                                                   class="fv-input-xs"
                                                   :disabled="!parseFloat(p.carry_on)"
                                                   :style="!parseFloat(p.carry_on) ? 'opacity:0.35;cursor:not-allowed' : ''" />
                                        </div>
                                    </div>

                                    <!-- Installment interval (engine products only) -->
                                    <div v-if="isEngineProduct(p.key)">
                                        <label class="fv-label-xs" style="color:var(--blue-ink);">Installment Interval</label>
                                        <div class="flex gap-1.5">
                                            <button
                                                v-for="iv in allowedIntervals(p.key)" :key="iv"
                                                @click="p.installment_interval = iv"
                                                class="flex-1 text-[10px] font-bold py-1 rounded transition-all"
                                                :style="p.installment_interval === iv
                                                    ? 'background:rgba(59,130,246,0.25); color:var(--blue-ink); border:1px solid #3B82F6;'
                                                    : 'background:color-mix(in srgb, var(--bg) 60%, transparent); color:var(--mute); border:1px solid var(--fv-border);'">
                                                {{ INTERVAL_LABELS[iv] }}
                                            </button>
                                        </div>
                                    </div>

                                    <!-- 2-col fields -->
                                    <div class="grid grid-cols-2 gap-1.5">
                                        <div>
                                            <label class="fv-label-xs">Yield % p.a.</label>
                                            <input v-model="p.yield_pct" type="number" step="0.25" min="0" class="fv-input-xs text-amber-300" />
                                        </div>
                                        <div>
                                            <label class="fv-label-xs">ECL % p.a.</label>
                                            <input v-model="p.ecl_pct" type="number" step="0.25" min="0" class="fv-input-xs text-rose-300" />
                                        </div>
                                        <div>
                                            <label class="fv-label-xs">Fund. Cost %</label>
                                            <input v-model="p.funding_cost_pct" type="number" step="0.25" min="0" class="fv-input-xs" />
                                        </div>
                                        <div>
                                            <label class="fv-label-xs">Fund. Ratio %</label>
                                            <input v-model="p.funding_ratio_pct" type="number" step="5" min="0" max="100" class="fv-input-xs" />
                                        </div>
                                        <div>
                                            <label class="fv-label-xs">Tenor (months)</label>
                                            <input v-model="p.avg_tenor_months" type="number" step="1" min="1" class="fv-input-xs" />
                                        </div>
                                        <div>
                                            <label class="fv-label-xs">Liq. Band</label>
                                            <div class="fv-input-xs text-center text-[10px] font-bold cursor-default"
                                                 :style="{ color: getBandColor(parseFloat(p.avg_tenor_months)||12), paddingTop: '0.3rem', paddingBottom: '0.3rem' }">
                                                {{ getTenorBandLabel(parseFloat(p.avg_tenor_months)||12) }}
                                            </div>
                                        </div>
                                        <div>
                                            <label class="fv-label-xs">Min %</label>
                                            <input v-model="p.min_pct" type="number" step="1" min="0" max="100" class="fv-input-xs" />
                                        </div>
                                        <div>
                                            <label class="fv-label-xs">Max %</label>
                                            <input v-model="p.max_pct" type="number" step="1" min="0" max="100"
                                                   class="fv-input-xs"
                                                   :style="parseFloat(p.max_pct)<100 ? 'color:var(--amber-ink);border-color:rgba(251,191,36,0.4)' : ''" />
                                        </div>
                                    </div>

                                    <!-- Weight (manual strategy only) -->
                                    <div v-if="strategy==='manual'">
                                        <label class="fv-label-xs" style="color:var(--blue-ink);">Weight / Priority</label>
                                        <input v-model="p.weight" type="number" min="0.1" step="0.1"
                                               class="fv-input-xs" style="border-color:rgba(165,180,252,0.4); color:var(--blue-ink);" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Constraint summary bar -->
                <div class="rounded-xl overflow-hidden" style="border:1px solid var(--fv-border); background:color-mix(in srgb, var(--bg) 50%, transparent);">
                    <div class="flex items-center justify-between px-3 py-2" style="border-bottom:1px solid var(--fv-border); background:color-mix(in srgb, var(--bg) 30%, transparent);">
                        <span class="text-xs font-bold uppercase tracking-wider" style="color:var(--fv-muted);">Constraint Health</span>
                        <div class="flex items-center gap-2">
                            <span v-if="liveConstraintSummary.impossible"
                                  class="text-[10px] font-bold px-2 py-0.5 rounded-full animate-pulse"
                                  style="background:rgba(239,68,68,0.2); color:var(--red-ink); border:1px solid rgba(239,68,68,0.4);">
                                ✕ Cannot allocate
                            </span>
                            <span v-else-if="liveConstraintSummary.tightFloors"
                                  class="text-[10px] font-bold px-2 py-0.5 rounded-full"
                                  style="background:rgba(245,158,11,0.15); color:var(--amber-ink); border:1px solid rgba(245,158,11,0.35);">
                                ⚠ Tight floors
                            </span>
                            <span v-if="liveConstraintSummary.ceilingTight"
                                  class="text-[10px] font-bold px-2 py-0.5 rounded-full"
                                  style="background:rgba(239,68,68,0.12); color:var(--red-ink); border:1px solid rgba(239,68,68,0.3);">
                                ⚠ Ceilings &lt; 100%
                            </span>
                            <span v-if="!liveConstraintSummary.impossible && !liveConstraintSummary.tightFloors && !liveConstraintSummary.ceilingTight"
                                  class="text-[10px] font-bold px-2 py-0.5 rounded-full"
                                  style="background:rgba(16,185,129,0.12); color:var(--green-ink); border:1px solid rgba(16,185,129,0.3);">
                                ✓ Ready
                            </span>
                        </div>
                    </div>
                    <div class="px-3 py-2.5 space-y-2.5">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-[10px] font-semibold uppercase tracking-wide" style="color:var(--fv-muted);">Min Floors</span>
                                <span class="text-[10px] font-bold"
                                      :style="liveConstraintSummary.impossible ? 'color:var(--red-ink)' : liveConstraintSummary.tightFloors ? 'color:var(--amber-ink)' : 'color:var(--blue-ink)'">
                                    {{ liveConstraintSummary.totalMin }}% locked · {{ liveConstraintSummary.freeToScore }}% free for scoring
                                </span>
                            </div>
                            <div class="w-full rounded-full overflow-hidden" style="height:6px; background:rgba(45,65,99,0.5);">
                                <div class="h-full rounded-full transition-all duration-300 float-left"
                                     :style="'width:'+Math.min(liveConstraintSummary.totalMin,100)+'%; background:'+(liveConstraintSummary.impossible ? '#EF4444' : liveConstraintSummary.tightFloors ? '#F59E0B' : '#3B82F6')+';'"></div>
                            </div>
                            <div v-if="liveConstraintSummary.hasFloors" class="flex justify-between mt-0.5">
                                <span class="text-[10px]" style="color:var(--fv-muted);">EGP {{ fmt(liveConstraintSummary.minAmt) }} guaranteed to floors</span>
                                <span class="text-[10px]" style="color:var(--fv-muted);">EGP {{ fmt(liveConstraintSummary.freeAmt) }} distributed by score</span>
                            </div>
                            <p v-if="liveConstraintSummary.impossible" class="text-[10px] mt-1 font-semibold" style="color:var(--red-ink);">
                                ✕ Floors total {{ liveConstraintSummary.totalMin }}% — reduce some minimum % values before calculating.
                            </p>
                        </div>
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-[10px] font-semibold uppercase tracking-wide" style="color:var(--fv-muted);">Max Ceilings Total</span>
                                <span class="text-[10px] font-bold"
                                      :style="liveConstraintSummary.ceilingTight ? 'color:var(--red-ink)' : 'color:var(--green-ink)'">
                                    {{ liveConstraintSummary.totalMax }}%
                                    <span v-if="liveConstraintSummary.ceilingTight"> — target cannot be fully absorbed</span>
                                    <span v-else> — target can be fully absorbed</span>
                                </span>
                            </div>
                            <div class="w-full rounded-full overflow-hidden" style="height:6px; background:rgba(45,65,99,0.5);">
                                <div class="h-full rounded-full transition-all duration-300"
                                     :style="'width:'+Math.min(liveConstraintSummary.totalMax,100)+'%; background:'+(liveConstraintSummary.ceilingTight ? '#EF4444' : '#10B981')+';'"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Calculate -->
                <button @click="calculate" :disabled="loading||!target||enabledCount===0"
                    class="w-full fv-btn-primary flex items-center justify-center gap-2 py-3 text-sm font-semibold">
                    <svg v-if="loading" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
                    </svg>
                    {{ loading ? 'Running LoanEngine…' : 'Calculate Optimal Mix' }}
                    <span v-if="!loading" class="opacity-60">›</span>
                </button>

                <div v-if="error" class="rounded-lg px-4 py-3 text-sm"
                     style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:var(--red-ink);">
                    {{ error }}
                </div>
            </div>

            <!-- ── RIGHT: Results (7 cols) ─────────────────────────────────── -->
            <div class="xl:col-span-7 space-y-5">

                <!-- Empty state -->
                <div v-if="!hasResult && !loading"
                     class="fv-card flex flex-col items-center justify-center py-24"
                     style="border-style:dashed; border-color:rgba(59,130,246,0.2);">
                    <div class="w-16 h-16 rounded-full flex items-center justify-center mb-4"
                         style="background:rgba(59,130,246,0.07); border:1px solid rgba(59,130,246,0.2);">
                        <svg class="w-8 h-8 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
                        </svg>
                    </div>
                    <p class="text-sm font-semibold mb-1" style="color:var(--fv-text);">No Results Yet</p>
                    <p class="text-xs text-center max-w-sm" style="color:var(--fv-muted);">
                        Configure your target, set the PV discount rate, choose installment intervals for Leasing and Ijara, then click
                        <strong style="color:var(--blue-ink);">Calculate Optimal Mix</strong>.
                        <br><br>Engine products compute true amortising income via LoanEngine — no simple-rate approximation.
                        <br><br>
                        <button @click="showInfo=true; infoTab='formula'" class="underline" style="color:var(--blue-ink);">
                            Learn how the engine works ›
                        </button>
                    </p>
                </div>

                <!-- Loading -->
                <div v-if="loading" class="fv-card flex flex-col items-center justify-center py-24">
                    <svg class="w-10 h-10 animate-spin text-blue-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    <p class="text-sm" style="color:var(--fv-muted);">Running LoanEngine schedules…</p>
                </div>

                <!-- ── RESULTS ─────────────────────────────────────────────── -->
                <template v-if="hasResult">

                    <!-- KPI row -->
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                        <div class="fv-kpi-card border-blue-500/30">
                            <span class="fv-kpi-label">New Disbursement</span>
                            <span class="fv-kpi-value text-blue-300">{{ fmtM(result.summary.total_allocated) }}</span>
                            <span class="fv-kpi-sub">EGP {{ fmt(result.summary.total_allocated) }}</span>
                        </div>
                        <div class="fv-kpi-card border-indigo-500/30">
                            <span class="fv-kpi-label">Grand Portfolio</span>
                            <span class="fv-kpi-value text-indigo-300">{{ fmtM(result.summary.grand_portfolio) }}</span>
                            <span class="fv-kpi-sub">Carry-On: {{ fmtM(result.summary.total_carry_on) }}</span>
                        </div>
                        <div class="fv-kpi-card border-amber-500/30">
                            <span class="fv-kpi-label">Gross Income / Year (PV)</span>
                            <span class="fv-kpi-value text-amber-300">{{ fmtM(result.summary.total_income_year) }}</span>
                            <span class="fv-kpi-sub">Avg Score: {{ fmtPct(result.summary.weighted_avg_score) }}</span>
                        </div>
                        <div class="fv-kpi-card" :class="result.summary.net_income_year>=0 ? 'border-emerald-500/30':'border-rose-500/30'">
                            <span class="fv-kpi-label">Net Income / Year (PV)</span>
                            <span class="fv-kpi-value" :class="result.summary.net_income_year>=0 ? 'text-emerald-300':'text-rose-400'">
                                {{ fmtM(result.summary.net_income_year) }}
                            </span>
                            <span class="fv-kpi-sub">ECL+Funding: {{ fmtM(result.summary.total_ecl_cost + result.summary.total_funding_cost) }}</span>
                        </div>
                    </div>

                    <!-- Discount rate reminder strip -->
                    <div class="rounded-lg px-3 py-2 flex items-center gap-2 text-xs"
                         style="background:rgba(99,102,241,0.07); border:1px solid rgba(99,102,241,0.2);">
                        <svg class="w-3.5 h-3.5 flex-shrink-0" style="color:var(--blue-ink);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span style="color:var(--blue-ink);">
                            Income is <strong style="color:var(--k4);">PV of full-life LoanEngine interest</strong> discounted at
                            <strong style="color:var(--blue-ink);">{{ fmtPct(result.summary.discount_rate) }}</strong> p.a. —
                            then annualised by dividing by tenor years. Carry-on uses remaining tenor entered per product.
                        </span>
                    </div>

                    <!-- Server warnings -->
                    <div v-if="warnings.length > 0" class="space-y-2">
                        <div v-for="(w, idx) in warnings" :key="idx"
                             class="flex items-start gap-3 px-4 py-3 rounded-xl text-xs"
                             :style="w.type === 'ceiling'
                                ? 'background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.25); color:var(--red-ink);'
                                : 'background:rgba(245,158,11,0.08); border:1px solid rgba(245,158,11,0.25); color:var(--amber-ink);'">
                            <svg class="w-4 h-4 flex-shrink-0 mt-0.5"
                                 :style="w.type === 'ceiling' ? 'color:var(--red-ink)' : 'color:var(--amber-ink)'"
                                 fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                            </svg>
                            <div>
                                <span class="font-bold block mb-0.5"
                                      :style="w.type === 'ceiling' ? 'color:var(--red-ink)' : 'color:var(--amber-ink)'">
                                    {{ w.type === 'ceiling' ? 'Ceiling Constraint' : 'Floor Constraint' }}
                                </span>
                                {{ w.message }}
                            </div>
                        </div>
                    </div>

                    <!-- Constraint summary strip -->
                    <div v-if="result.constraint_summary"
                         class="rounded-xl px-4 py-3 grid grid-cols-3 gap-4 text-center"
                         style="background:color-mix(in srgb, var(--bg) 50%, transparent); border:1px solid var(--fv-border);">
                        <div>
                            <p class="text-[10px] uppercase tracking-wider mb-0.5" style="color:var(--fv-muted);">Min Floors</p>
                            <p class="text-sm font-bold" :style="result.constraint_summary.total_min_pct > 70 ? 'color:var(--amber-ink)' : 'color:var(--blue-ink)'">
                                {{ result.constraint_summary.total_min_pct }}%
                            </p>
                            <p class="text-[10px]" style="color:var(--fv-muted);">EGP {{ fmt(result.constraint_summary.total_min_amt) }}</p>
                        </div>
                        <div>
                            <p class="text-[10px] uppercase tracking-wider mb-0.5" style="color:var(--fv-muted);">Free to Score</p>
                            <p class="text-sm font-bold" :style="result.constraint_summary.free_to_score_pct < 30 ? 'color:var(--amber-ink)' : 'color:var(--green-ink)'">
                                {{ result.constraint_summary.free_to_score_pct }}%
                            </p>
                            <p class="text-[10px]" style="color:var(--fv-muted);">
                                EGP {{ fmt(result.summary.target * result.constraint_summary.free_to_score_pct / 100) }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[10px] uppercase tracking-wider mb-0.5" style="color:var(--fv-muted);">Max Ceilings</p>
                            <p class="text-sm font-bold" :style="result.constraint_summary.total_max_pct < 100 ? 'color:var(--red-ink)' : 'color:var(--green-ink)'">
                                {{ result.constraint_summary.total_max_pct }}%
                            </p>
                            <p class="text-[10px]" :style="result.constraint_summary.total_max_pct < 100 ? 'color:var(--red-ink)' : 'color:var(--fv-muted)'">
                                {{ result.constraint_summary.total_max_pct < 100 ? 'Cannot absorb full target' : 'Full target absorbable' }}
                            </p>
                        </div>
                    </div>

                    <!-- Tabs -->
                    <div class="fv-card">
                        <div class="fv-card-header gap-0 p-0 border-b" style="border-color:var(--fv-border);">
                            <button @click="activeTab='allocation'" :class="['fv-tab', activeTab==='allocation'?'fv-tab-active':'']">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
                                </svg>
                                Allocation
                            </button>
                            <button @click="activeTab='yield'" :class="['fv-tab', activeTab==='yield'?'fv-tab-active':'']">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                                </svg>
                                Yield Comparison
                            </button>
                            <button @click="activeTab='sensitivity'" :class="['fv-tab', activeTab==='sensitivity'?'fv-tab-active':'']">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 12l3-3 3 3 4-4M3 4h18"/>
                                </svg>
                                Sensitivity
                            </button>
                            <button @click="showInfo=true; infoTab=hasResult?'live':'formula'"
                                    class="ml-auto mr-3 flex items-center gap-1 text-xs px-2 py-1 rounded-md"
                                    style="color:var(--blue-ink); background:rgba(59,130,246,0.08); border:1px solid rgba(59,130,246,0.2);">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                How it works
                            </button>
                        </div>

                        <!-- ── Allocation tab ─────────────────────────────── -->
                        <div v-if="activeTab==='allocation'" class="fv-card-body">
                            <div class="flex flex-col md:flex-row items-start gap-5 mb-5">
                                <div class="flex-shrink-0 mx-auto md:mx-0">
                                    <canvas ref="canvasRef" width="220" height="220"></canvas>
                                </div>
                                <div class="flex-1 w-full space-y-2 pt-1">
                                    <div v-for="row in result.rows" :key="row.key" class="flex items-center gap-2">
                                        <div class="w-2.5 h-2.5 rounded-sm flex-shrink-0" :style="'background:'+row.color"></div>
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center justify-between mb-0.5">
                                                <span class="text-xs font-semibold truncate" style="color:var(--fv-text);">{{ row.label }}</span>
                                                <span class="text-xs font-bold ml-2 flex-shrink-0" :style="'color:'+row.color">
                                                    {{ fmtPct(row.pct_of_new) }}
                                                </span>
                                            </div>
                                            <div class="w-full rounded-full overflow-hidden" style="height:4px; background:rgba(45,65,99,0.4);">
                                                <div class="h-full rounded-full"
                                                     :style="'width:'+Math.min(row.pct_of_new,100)+'%; background:'+row.color+'; transition:width 0.6s;'"></div>
                                            </div>
                                            <div class="flex justify-between mt-0.5">
                                                <span class="text-[10px]" style="color:var(--fv-muted);">EGP {{ fmt(row.new_disbursement) }}</span>
                                                <span class="text-[10px]" style="color:var(--fv-muted);">Score: <strong style="color:var(--fv-text);">{{ fmtPct(row.final_score) }}</strong></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Detail table -->
                            <div class="overflow-x-auto rounded-lg" style="border:1px solid var(--fv-border);">
                                <table class="fv-table w-full">
                                    <thead>
                                        <tr>
                                            <th class="text-left">Product</th>
                                            <th class="text-right">New Disb.</th>
                                            <th class="text-right">Total Port.</th>
                                            <th class="text-right">% of New</th>
                                            <th class="text-right">Net Spread</th>
                                            <th class="text-right">Liq.×</th>
                                            <th class="text-right">Score</th>
                                            <th class="text-right">Net Inc./Yr</th>
                                            <th class="text-right">Ceiling</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="row in result.rows" :key="row.key">
                                            <td>
                                                <div class="flex items-center gap-1.5">
                                                    <div class="w-2 h-2 rounded-full" :style="'background:'+row.color"></div>
                                                    <span class="font-semibold">{{ row.label }}</span>
                                                    <span class="text-[9px] px-1 rounded"
                                                          :style="row.is_engine
                                                            ? 'background:rgba(59,130,246,0.15); color:var(--blue-ink);'
                                                            : 'background:rgba(99,102,241,0.12); color:var(--blue-ink);'">
                                                        {{ row.is_engine ? '⚙' : '∫' }}
                                                    </span>
                                                </div>
                                            </td>
                                            <td class="text-right font-semibold text-blue-300">{{ fmt(row.new_disbursement) }}</td>
                                            <td class="text-right text-indigo-300">{{ fmt(row.total_portfolio) }}</td>
                                            <td class="text-right font-bold" :style="'color:'+row.color">{{ fmtPct(row.pct_of_new) }}</td>
                                            <td class="text-right text-amber-300">{{ fmtPct(row.net_spread) }}</td>
                                            <td class="text-right" style="color:var(--fv-muted);">×{{ row.liquidity_multiplier }}</td>
                                            <td class="text-right font-bold text-emerald-300">{{ fmtPct(row.final_score) }}</td>
                                            <td class="text-right font-semibold" :class="row.net_income>=0?'text-teal-300':'text-rose-400'">
                                                {{ fmt(row.net_income) }}
                                            </td>
                                            <td class="text-right">
                                                <span v-if="row.max_pct<100" class="px-1.5 py-0.5 rounded text-[10px]"
                                                      style="background:rgba(251,191,36,0.1); color:var(--amber-ink);">≤{{ row.max_pct }}%</span>
                                                <span v-else style="color:var(--fv-muted);">—</span>
                                            </td>
                                        </tr>
                                    </tbody>
                                    <tfoot>
                                        <tr style="background:rgba(59,130,246,0.06); border-top:2px solid rgba(59,130,246,0.2);">
                                            <td class="font-bold text-xs" style="color:var(--fv-muted);">TOTAL</td>
                                            <td class="text-right font-bold text-blue-300">{{ fmt(result.summary.total_allocated) }}</td>
                                            <td class="text-right font-bold text-indigo-300">{{ fmt(result.summary.grand_portfolio) }}</td>
                                            <td class="text-right font-bold text-blue-300">100.00%</td>
                                            <td></td><td></td>
                                            <td class="text-right font-bold text-emerald-300">{{ fmtPct(result.summary.weighted_avg_score) }}</td>
                                            <td class="text-right font-bold text-teal-300">{{ fmt(result.summary.net_income_year) }}</td>
                                            <td></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        <!-- ── Yield Comparison tab ───────────────────────── -->
                        <div v-if="activeTab==='yield'" class="fv-card-body">
                            <p class="text-xs mb-4" style="color:var(--fv-muted);">
                                For engine products: <strong style="color:var(--k4);">Effective Yield</strong> = PV(LoanEngine interest) ÷ Principal ÷ (Tenor ÷ 12).
                                Vs. the simple rate you entered. Difference shows how much a flat-rate estimate overstates the true return.
                            </p>
                            <div class="overflow-x-auto rounded-lg" style="border:1px solid var(--fv-border);">
                                <table class="fv-table w-full">
                                    <thead>
                                        <tr>
                                            <th class="text-left">Product</th>
                                            <th class="text-right">Method</th>
                                            <th class="text-right">Interval</th>
                                            <th class="text-right">Tenor (m)</th>
                                            <th class="text-right">Rate Yield %</th>
                                            <th class="text-right">Eff. Yield % p.a.</th>
                                            <th class="text-right">Δ vs Rate</th>
                                            <th class="text-right">Full-Life Income</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="row in result.rows" :key="row.key">
                                            <td>
                                                <div class="flex items-center gap-1.5">
                                                    <div class="w-2 h-2 rounded-full" :style="'background:'+row.color"></div>
                                                    <span class="font-semibold">{{ row.label }}</span>
                                                </div>
                                            </td>
                                            <td class="text-right">
                                                <span class="text-[10px] px-1.5 py-0.5 rounded font-bold"
                                                      :style="row.is_engine
                                                        ? 'background:rgba(59,130,246,0.15); color:var(--blue-ink);'
                                                        : 'background:rgba(99,102,241,0.12); color:var(--blue-ink);'">
                                                    {{ row.is_engine ? '⚙ Engine' : '∫ Simple' }}
                                                </span>
                                            </td>
                                            <td class="text-right" style="color:var(--fv-muted);">
                                                {{ row.installment_interval ? row.installment_interval.replace('_', '-') : '—' }}
                                            </td>
                                            <td class="text-right" style="color:var(--fv-muted);">{{ row.avg_tenor_months }}m</td>
                                            <td class="text-right text-amber-300 font-semibold">{{ fmtPct(row.yield_pct) }}</td>
                                            <td class="text-right font-bold"
                                                :style="row.effective_yield_pct < row.yield_pct ? 'color:var(--red-ink)' : 'color:var(--green-ink)'">
                                                {{ fmtPct(row.effective_yield_pct) }}
                                            </td>
                                            <td class="text-right text-xs">
                                                <span :class="(row.effective_yield_pct - row.yield_pct) >= 0 ? 'text-emerald-400' : 'text-rose-400'"
                                                      class="font-semibold">
                                                    {{ ((row.effective_yield_pct - row.yield_pct) >= 0 ? '+' : '') }}{{ fmtPct(row.effective_yield_pct - row.yield_pct) }}
                                                </span>
                                            </td>
                                            <td class="text-right font-semibold text-teal-300">
                                                {{ fmt(row.yield_income_life) }}
                                            </td>
                                        </tr>
                                    </tbody>
                                    <tfoot>
                                        <tr style="background:rgba(59,130,246,0.06); border-top:2px solid rgba(59,130,246,0.2);">
                                            <td colspan="7" class="font-bold text-xs" style="color:var(--fv-muted);">TOTAL Full-Life Income (PV)</td>
                                            <td class="text-right font-bold text-teal-300">
                                                {{ fmt(result.rows.reduce((s,r) => s + r.yield_income_life, 0)) }}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            <div class="mt-3 rounded-lg px-3 py-2 text-xs" style="background:rgba(245,158,11,0.07); border:1px solid rgba(245,158,11,0.2);">
                                <span style="color:var(--amber-ink);">📌</span>
                                <span style="color:var(--blue-ink);"> Full-Life Income = PV of all interest over the entire contract life. Annual figures in Allocation tab = Full-Life ÷ Tenor Years.
                                For short tenors (Direct Factoring 3m, Reverse Factoring 2m) simple interest is used — the difference vs LoanEngine is negligible.</span>
                            </div>
                        </div>

                        <!-- ── Sensitivity tab ────────────────────────────── -->
                        <div v-if="activeTab==='sensitivity'" class="fv-card-body">
                            <p class="text-xs mb-4" style="color:var(--fv-muted);">
                                How annualised PV income and net income change if the disbursement target moves ±30%, keeping the same strategy and product constraints.
                            </p>
                            <div class="overflow-x-auto rounded-lg" style="border:1px solid var(--fv-border);">
                                <table class="fv-table w-full">
                                    <thead>
                                        <tr>
                                            <th class="text-left">Scenario</th>
                                            <th class="text-right">Target</th>
                                            <th class="text-right">Gross Income</th>
                                            <th class="text-right">ECL Cost</th>
                                            <th class="text-right">Funding Cost</th>
                                            <th class="text-right">Net Income</th>
                                            <th class="text-right">vs Base</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="s in result.sensitivity" :key="s.delta_pct"
                                            :style="s.delta_pct===0 ? 'background:rgba(59,130,246,0.06);' : ''">
                                            <td>
                                                <span :class="s.delta_pct===0 ? 'text-blue-300 font-bold' : (s.delta_pct>0 ? 'text-emerald-400' : 'text-rose-400')" class="font-semibold">
                                                    {{ s.delta_pct===0 ? '▶ Base' : (s.delta_pct>0?'▲ +':'▼ ')+s.delta_pct+'%' }}
                                                </span>
                                            </td>
                                            <td class="text-right" style="color:var(--fv-text);">{{ fmt(s.target) }}</td>
                                            <td class="text-right text-amber-300">{{ fmt(s.gross_income) }}</td>
                                            <td class="text-right text-rose-300">{{ fmt(s.ecl_cost) }}</td>
                                            <td class="text-right text-rose-300">{{ fmt(s.funding_cost) }}</td>
                                            <td class="text-right font-semibold" :class="s.net_income>=0?'text-teal-300':'text-rose-400'">
                                                {{ fmt(s.net_income) }}
                                            </td>
                                            <td class="text-right">
                                                <span v-if="s.vs_base===null" style="color:var(--fv-muted);">—</span>
                                                <span v-else class="font-semibold" :class="s.vs_base>=0?'text-emerald-400':'text-rose-400'">
                                                    {{ s.vs_base>=0?'+':'' }}{{ fmt(s.vs_base) }}
                                                </span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- ══ INFO SLIDE-OVER ════════════════════════════════════════════════ -->
        <transition name="fade">
            <div v-if="showInfo" class="fixed inset-0" style="background:rgba(0,0,0,0.55); z-index:9998;"
                 @click="showInfo=false"></div>
        </transition>
        <transition name="slide-right">
            <div v-if="showInfo"
                 class="fixed top-0 right-0 h-full overflow-y-auto"
                 style="width:min(500px,100vw); background:var(--surface-2); border-left:1px solid var(--line); z-index:9999; box-shadow:-8px 0 32px rgba(0,0,0,0.5);">
                <!-- Header -->
                <div class="flex items-center justify-between px-5 py-4 sticky top-0"
                     style="background:var(--blue-soft); border-bottom:1px solid var(--line); z-index:1;">
                    <span class="text-sm font-bold" style="color:var(--ink);">How This Calculator Works</span>
                    <button @click="showInfo=false" class="w-7 h-7 rounded-lg flex items-center justify-center transition-all"
                            style="background:rgba(45,65,99,0.5); color:var(--blue-ink); border:1px solid var(--line);">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
                <!-- Tabs -->
                <div class="flex border-b" style="border-color:var(--line);">
                    <button @click="infoTab='formula'" :class="['fv-tab flex-1 justify-center', infoTab==='formula'?'fv-tab-active':'']">The Formula</button>
                    <button @click="infoTab='engine'"  :class="['fv-tab flex-1 justify-center', infoTab==='engine' ?'fv-tab-active':'']">Engine Logic</button>
                    <button @click="infoTab='live'"    :class="['fv-tab flex-1 justify-center', infoTab==='live'   ?'fv-tab-active':'']" :disabled="!hasResult">
                        <span :style="!hasResult?'opacity:0.4':''">My Numbers</span>
                    </button>
                </div>

                <!-- ── Formula tab ──────────────────────────────────────── -->
                <div v-if="infoTab==='formula'" class="p-5 space-y-5">
                    <div class="rounded-xl p-4" style="background:var(--blue-soft); border:1px solid rgba(59,130,246,0.3);">
                        <p class="text-xs font-bold uppercase tracking-wider mb-3" style="color:var(--blue-ink);">Scoring Formula (Option C)</p>
                        <div class="rounded-lg p-3 text-sm font-mono" style="background:var(--card); color:var(--blue-ink); border:1px solid var(--line); line-height:1.9;">
                            Final Score =<br>
                            &nbsp;&nbsp;( Effective Yield% p.a.<br>
                            &nbsp;&nbsp;&nbsp;&nbsp;− ECL% p.a.<br>
                            &nbsp;&nbsp;&nbsp;&nbsp;− Funding Cost% × Funding Ratio%<br>
                            &nbsp;&nbsp;)<br>
                            &nbsp;&nbsp;× Liquidity Multiplier(Tenor)<br><br>
                            <span style="color:var(--blue-ink); font-size:0.72rem;">Effective Yield% = PV(Engine Interest) / Principal / (Tenor/12)</span>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <div class="info-step">
                            <div class="info-step-num" style="background:rgba(99,102,241,0.15); color:var(--k4); border-color:rgba(99,102,241,0.3);">1</div>
                            <div>
                                <p class="text-xs font-bold" style="color:var(--ink);">Yield % p.a. → LoanEngine</p>
                                <p class="text-xs mt-0.5" style="color:var(--blue-ink);">For Leasing, Ijara, Portfolio Mortgage, Consumer Finance, and Microfinance: the yield % is the <em>client interest rate</em> fed into LoanEngine. It generates a full amortisation schedule and we sum the actual interest row by row.</p>
                            </div>
                        </div>
                        <div class="info-step">
                            <div class="info-step-num" style="background:rgba(165,180,252,0.12); color:var(--blue-ink); border-color:rgba(165,180,252,0.3);">2</div>
                            <div>
                                <p class="text-xs font-bold" style="color:var(--ink);">PV Discounting (Years 2+)</p>
                                <p class="text-xs mt-0.5" style="color:var(--blue-ink);">Year 1 interest is taken at face value. Year 2 interest is discounted by (1 + DR)¹, Year 3 by (1 + DR)², etc. This reflects that money received in year 3 on a 5-year Leasing deal is worth less than money received next year — using <em>your</em> cost of capital as the discount rate.</p>
                            </div>
                        </div>
                        <div class="info-step">
                            <div class="info-step-num" style="background:rgba(245,158,11,0.12); color:var(--amber-ink); border-color:rgba(245,158,11,0.3);">3</div>
                            <div>
                                <p class="text-xs font-bold" style="color:var(--ink);">Effective Annual Yield</p>
                                <p class="text-xs mt-0.5" style="color:var(--blue-ink);">PV(total interest) ÷ Principal ÷ (Tenor ÷ 12). This is comparable across products of different tenors. A 60-month Leasing at 22% might have an effective yield of ~13–14% once discounting is applied — making it directly comparable to a 3-month Direct Factoring deal.</p>
                            </div>
                        </div>
                        <div class="info-step">
                            <div class="info-step-num" style="background:rgba(16,185,129,0.12); color:var(--green-ink); border-color:rgba(16,185,129,0.3);">4</div>
                            <div>
                                <p class="text-xs font-bold" style="color:var(--ink);">Simple Products (DF / RF)</p>
                                <p class="text-xs mt-0.5" style="color:var(--blue-ink);">Direct Factoring (lump discount at maturity) and Reverse Factoring (daily ODA interest) have tenors &lt; 6 months and no amortisation. Simple interest is used: Principal × Rate × (Tenor ÷ 12). No discounting is material at such short tenors.</p>
                            </div>
                        </div>
                        <div class="info-step">
                            <div class="info-step-num" style="background:rgba(99,102,241,0.15); color:var(--blue-ink); border-color:rgba(99,102,241,0.3);">5</div>
                            <div>
                                <p class="text-xs font-bold" style="color:var(--ink);">× Liquidity Multiplier</p>
                                <p class="text-xs mt-0.5" style="color:var(--blue-ink);">Applied on top of the effective yield spread — reflecting capital velocity preference. Same bands as before, fully user-editable.</p>
                                <div class="mt-1.5 px-2 py-1.5 rounded text-xs space-y-1" style="background:color-mix(in srgb, var(--bg) 60%, transparent); border:1px solid var(--line);">
                                    <div v-for="(band, i) in liquidityBands" :key="i" class="flex justify-between">
                                        <span style="color:var(--blue-ink);">{{ band.label }}</span>
                                        <span class="font-bold" :style="'color:'+['#10B981','#3B82F6','#F59E0B','#F97316','#8B5CF6','#EF4444'][i]">× {{ band.multiplier }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ── Engine tab ───────────────────────────────────────── -->
                <div v-if="infoTab==='engine'" class="p-5 space-y-5">
                    <div class="rounded-lg p-3" style="background:var(--blue-soft); border:1px solid rgba(59,130,246,0.2);">
                        <p class="text-xs font-bold mb-2" style="color:var(--blue-ink);">⚙ Engine Products</p>
                        <table class="fv-table w-full">
                            <thead>
                                <tr>
                                    <th class="text-left">Product</th>
                                    <th class="text-left">Allowed Intervals</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(intervals, prod) in {
                                    'Leasing': 'Monthly / Quarterly / Semi-Annual',
                                    'Ijara':   'Monthly / Quarterly',
                                    'Portfolio Mortgage': 'Monthly',
                                    'Consumer Finance':   'Monthly',
                                    'Microfinance':       'Monthly',
                                }" :key="prod">
                                    <td style="color:var(--ink);">{{ prod }}</td>
                                    <td style="color:var(--blue-ink);">{{ intervals }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="rounded-lg p-3 space-y-2" style="background:var(--blue-soft); border:1px solid rgba(16,185,129,0.2);">
                        <p class="text-xs font-bold mb-1" style="color:var(--green-ink);">∫ Simple Products</p>
                        <p class="text-xs" style="color:var(--blue-ink);"><strong style="color:var(--ink);">Direct Factoring, Reverse Factoring</strong> — short-tenor products where simple interest is a faithful approximation. No LoanEngine call. No discounting needed.</p>
                    </div>
                    <div class="rounded-lg p-3 space-y-2" style="background:var(--blue-soft); border:1px solid var(--line);">
                        <p class="text-xs font-bold mb-1" style="color:var(--blue-ink);">Income Calculation (Engine Products)</p>
                        <div class="font-mono text-xs px-2 py-1.5 rounded" style="background:var(--card); color:var(--blue-ink); border:1px solid var(--line);">
                            New Disb. Income = LoanEngine(principal=1M,<br>
                            &nbsp;&nbsp;rate=yield_pct, tenor=avg_tenor_months,<br>
                            &nbsp;&nbsp;interval=selected)<br>
                            → sum interest year by year<br>
                            → discount years 2+ at discount_rate<br>
                            → PV_income_per_1M<br><br>
                            Eff.Yield = PV_income_per_1M / 1M / (tenor/12)<br><br>
                            ECL Cost  = Portfolio × ECL% × (tenor/12)<br>
                            Funding   = New × ratio% × cost% × (tenor/12)<br>
                            Net Inc.  = (Income − ECL − Funding) / (tenor/12)
                        </div>
                        <p class="text-xs" style="color:var(--blue-ink);">Carry-on income uses the <em>remaining tenor</em> you enter per product — the engine runs again with that shorter horizon.</p>
                    </div>
                    <div class="rounded-lg p-3" style="background:rgba(239,68,68,0.07); border:1px solid rgba(239,68,68,0.2);">
                        <p class="text-xs font-bold mb-2" style="color:var(--red-ink);">⚠️ Assumptions</p>
                        <ul class="text-xs space-y-1.5" style="color:var(--blue-ink);">
                            <li>• Schedule type is always <strong style="color:var(--ink);">normal (fixed installment)</strong> — step-up, grace, etc. are not modelled here</li>
                            <li>• No CBE corridor changes — uses the flat client rate throughout</li>
                            <li>• Full deployment assumed on Day 1 — no origination phasing</li>
                            <li>• Carry-on income uses remaining tenor entered — if left blank, avg_tenor_months is used as default</li>
                            <li>• All income figures are annual equivalents (PV total ÷ tenor years)</li>
                        </ul>
                    </div>
                </div>

                <!-- ── Live numbers tab ─────────────────────────────────── -->
                <div v-if="infoTab==='live' && hasResult" class="p-5 space-y-4">
                    <p class="text-xs" style="color:var(--blue-ink);">
                        Live breakdown from your last calculation. Shows rate yield vs effective yield side by side.
                    </p>
                    <div v-for="row in result.rows" :key="row.key"
                         class="rounded-xl overflow-hidden"
                         :style="'border:1px solid '+row.color+'33;'">
                        <div class="flex items-center justify-between px-3 py-2"
                             :style="'background:'+row.color+'14;'">
                            <div class="flex items-center gap-2">
                                <div class="w-2 h-2 rounded-full" :style="'background:'+row.color"></div>
                                <span class="text-xs font-bold" style="color:var(--fv-text);">{{ row.label }}</span>
                                <span class="text-[10px]" style="color:var(--fv-muted);">{{ row.avg_tenor_months }}m · {{ row.installment_interval?.replace('_','-') }}</span>
                                <span class="text-[9px] px-1 rounded"
                                      :style="row.is_engine ? 'background:rgba(59,130,246,0.18); color:var(--blue-ink);' : 'background:rgba(99,102,241,0.15); color:var(--blue-ink);'">
                                    {{ row.is_engine ? '⚙ Engine' : '∫ Simple' }}
                                </span>
                            </div>
                            <span class="text-sm font-bold" :style="'color:'+row.color">{{ fmtPct(row.final_score) }}</span>
                        </div>
                        <div class="px-3 py-2.5 space-y-1.5" style="background:color-mix(in srgb, var(--bg) 50%, transparent);">
                            <div class="flex justify-between text-xs">
                                <span style="color:var(--blue-ink);">Rate Yield % p.a.</span>
                                <span class="font-semibold text-amber-300">{{ fmtPct(row.yield_pct) }}</span>
                            </div>
                            <div class="flex justify-between text-xs">
                                <span style="color:var(--blue-ink);">Eff. Yield % p.a. (PV engine)</span>
                                <span class="font-bold" :style="row.effective_yield_pct < row.yield_pct ? 'color:var(--red-ink)' : 'color:var(--green-ink)'">
                                    {{ fmtPct(row.effective_yield_pct) }}
                                </span>
                            </div>
                            <div class="flex justify-between text-xs">
                                <span style="color:var(--blue-ink);">− ECL %</span>
                                <span class="font-semibold text-rose-300">− {{ fmtPct(row.ecl_pct) }}</span>
                            </div>
                            <div class="flex justify-between text-xs">
                                <span style="color:var(--blue-ink);">− Funding Drag ({{ row.funding_cost_pct }}% × {{ row.funding_ratio_pct }}%)</span>
                                <span class="font-semibold text-rose-300">− {{ fmtPct(row.funding_drag) }}</span>
                            </div>
                            <div class="flex justify-between text-xs pt-1" style="border-top:1px solid color-mix(in srgb, var(--line) 50%, transparent);">
                                <span style="color:var(--ink); font-weight:600;">= Net Spread</span>
                                <span class="font-bold text-emerald-300">{{ fmtPct(row.net_spread) }}</span>
                            </div>
                            <div class="flex justify-between text-xs">
                                <span style="color:var(--blue-ink);">× Liquidity Multiplier</span>
                                <span class="font-semibold text-indigo-300">× {{ row.liquidity_multiplier }}</span>
                            </div>
                            <div class="flex justify-between text-xs pt-1" style="border-top:1px solid color-mix(in srgb, var(--line) 50%, transparent);">
                                <span class="font-bold" style="color:var(--blue-ink);">= Final Score</span>
                                <span class="font-bold" :style="'color:'+row.color">{{ fmtPct(row.final_score) }}</span>
                            </div>
                            <div class="mt-2 px-2 py-1.5 rounded text-xs grid grid-cols-2 gap-x-3"
                                 style="background:rgba(59,130,246,0.06); border:1px solid rgba(59,130,246,0.15);">
                                <div>
                                    <span style="color:var(--blue-ink);">Allocated:</span>
                                    <span class="font-bold text-blue-300 ml-1">{{ fmtPct(row.pct_of_new) }}</span>
                                </div>
                                <div>
                                    <span style="color:var(--blue-ink);">Net Inc./Yr:</span>
                                    <span class="font-bold ml-1" :class="row.net_income>=0?'text-teal-300':'text-rose-400'">
                                        {{ fmtM(row.net_income) }}
                                    </span>
                                </div>
                                <div class="col-span-2 mt-1 pt-1" style="border-top:1px solid color-mix(in srgb, var(--line) 40%, transparent);">
                                    <span style="color:var(--blue-ink);">Full-Life Income (PV):</span>
                                    <span class="font-bold text-teal-300 ml-1">{{ fmt(row.yield_income_life) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="infoTab==='live' && !hasResult" class="p-8 flex flex-col items-center justify-center">
                    <p class="text-sm" style="color:var(--fv-muted);">Run a calculation first to see live numbers.</p>
                </div>
            </div>
        </transition>

    </div>
    </ZaveroLayout>
</template>

<style scoped>
.fv-card { border-radius:0.875rem; background-color:var(--card); border:1px solid var(--line); overflow:hidden; }
.fv-card-header { display:flex; align-items:center; gap:0.5rem; padding:0.65rem 1rem; font-size:0.75rem; font-weight:700; color:var(--fv-text); letter-spacing:0.04em; text-transform:uppercase; border-bottom:1px solid var(--fv-border); background:color-mix(in srgb, var(--bg) 30%, transparent); }
.fv-card-body { padding:0.875rem; }
.fv-dot { display:inline-block; width:0.4rem; height:0.4rem; border-radius:50%; flex-shrink:0; }
.fv-label { display:block; font-size:0.7rem; font-weight:600; color:var(--fv-muted); text-transform:uppercase; letter-spacing:0.04em; margin-bottom:0.3rem; }
.fv-label-xs { display:block; font-size:0.6rem; font-weight:600; color:var(--mute); text-transform:uppercase; letter-spacing:0.03em; margin-bottom:0.2rem; }
.fv-input { width:100%; padding:0.45rem 0.65rem; background:var(--fv-input,var(--field)); border:1px solid var(--fv-border); border-radius:0.45rem; color:var(--fv-text); font-size:0.8rem; outline:none; transition:border-color 0.15s; }
.fv-input:focus { border-color:#3B82F6; }
.fv-input-xs { width:100%; padding:0.25rem 0.4rem; background:var(--fv-input,var(--field)); border:1px solid var(--fv-border); border-radius:0.35rem; color:var(--fv-text); font-size:0.7rem; outline:none; transition:border-color 0.15s; }
.fv-input-xs:focus { border-color:#3B82F6; }
.fv-mode-btn { display:flex; flex-direction:column; align-items:center; gap:0.1rem; padding:0.5rem 0.25rem; border-radius:0.5rem; border:1px solid var(--fv-border); background:var(--card); color:var(--fv-muted); cursor:pointer; transition:all 0.15s; }
.fv-mode-btn:hover { border-color:#3B82F6; color:var(--blue-ink); }
.fv-mode-active { background:rgba(59,130,246,0.15) !important; border-color:#3B82F6 !important; color:var(--blue-ink) !important; }
.fv-btn-primary { background:var(--card); border:1px solid #6366f1; color:var(--blue-ink); border-radius:0.6rem; cursor:pointer; transition:all 0.15s; }
.fv-btn-primary:hover:not(:disabled) { background:#1e4080; border-color:#818cf8; color:var(--blue-ink); }
.fv-btn-primary:disabled { opacity:0.5; cursor:not-allowed; }
.fv-btn-secondary { background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.3); color:var(--green-ink); border-radius:0.6rem; cursor:pointer; transition:all 0.15s; }
.fv-btn-secondary:hover:not(:disabled) { background:rgba(16,185,129,0.2); }
.fv-btn-secondary:disabled { opacity:0.5; cursor:not-allowed; }
.fv-btn-ghost { background:transparent; border:1px solid var(--fv-border); color:var(--fv-muted); border-radius:0.6rem; cursor:pointer; transition:all 0.15s; }
.fv-btn-ghost:hover { border-color:#7fa8c9; color:var(--fv-text); }
.fv-kpi-card { border-radius:0.75rem; padding:0.8rem 1rem; background:var(--fv-card); border:1px solid var(--fv-border); display:flex; flex-direction:column; gap:0.2rem; }
.fv-kpi-label { font-size:0.65rem; font-weight:600; color:var(--fv-muted); text-transform:uppercase; letter-spacing:0.04em; }
.fv-kpi-value { font-size:1.2rem; font-weight:700; color:var(--fv-text); line-height:1.2; }
.fv-kpi-sub   { font-size:0.65rem; color:var(--fv-muted); }
.fv-tab { display:inline-flex; align-items:center; gap:0.4rem; padding:0.6rem 1rem; font-size:0.73rem; font-weight:600; color:var(--fv-muted); background:transparent; border:none; border-bottom:2px solid transparent; cursor:pointer; transition:all 0.15s; }
.fv-tab:hover { color:var(--fv-text); }
.fv-tab-active { color:var(--blue-ink) !important; border-bottom-color:#3B82F6 !important; }
.fv-table { font-size:0.72rem; border-collapse:collapse; width:100%; }
.fv-table th { padding:0.45rem 0.7rem; font-size:0.65rem; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; color:var(--fv-muted); background:color-mix(in srgb, var(--bg) 50%, transparent); border-bottom:1px solid var(--fv-border); white-space:nowrap; }
.fv-table td { padding:0.45rem 0.7rem; color:var(--fv-text); border-bottom:1px solid color-mix(in srgb, var(--line) 30%, transparent); white-space:nowrap; }
.fv-table tbody tr:hover td { background:rgba(59,130,246,0.04); }
.fv-table tfoot td { padding:0.5rem 0.7rem; font-size:0.72rem; }
.info-step { display:flex; gap:0.75rem; align-items:flex-start; padding:0.75rem; border-radius:0.5rem; background:color-mix(in srgb, var(--bg) 50%, transparent); border:1px solid var(--fv-border); }
.info-step-num { width:1.5rem; height:1.5rem; border-radius:50%; flex-shrink:0; display:flex; align-items:center; justify-content:center; font-size:0.7rem; font-weight:800; border:1px solid; }
.fade-enter-active, .fade-leave-active { transition:opacity 0.2s; }
.fade-enter-from, .fade-leave-to { opacity:0; }
.slide-right-enter-active, .slide-right-leave-active { transition:transform 0.25s cubic-bezier(0.4,0,0.2,1); }
.slide-right-enter-from, .slide-right-leave-to { transform:translateX(100%); }
@keyframes spin { to { transform:rotate(360deg); } }
.animate-spin { animation:spin 1s linear infinite; }
</style>