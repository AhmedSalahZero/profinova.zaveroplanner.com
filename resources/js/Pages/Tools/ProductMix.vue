<script setup>
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { Head } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import { chartColours, cssColour, onThemeChange } from '@/Utils/zvChartColors.js'
import axios from 'axios'
import { tx } from '@/i18n/tx'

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

// each product keeps its own tone, chosen by its key (the colour the server sends is not used)
const PRODUCT_TONE = {
    leasing: 'blue', direct_factoring: 'violet', reverse_factoring: 'cyan',
    ijara: 'green', portfolio_mortgage: 'amber', microfinance: 'orange', consumer_finance: 'pink',
}
// there is no orange token: orange is the amber and red tokens mixed
const ORANGE = 'color-mix(in srgb, var(--amber) 55%, var(--red))'
const toneName = key => PRODUCT_TONE[key] ?? 'blue'
function productTone(key) {
    const name = toneName(key)
    return name === 'orange' ? 'pm-orange' : 'tone-' + name
}
// the colour of a product on the donut, read from the tokens of the theme the page shows now
function productColour(colours, key) {
    const name = toneName(key)
    return name === 'orange' ? cssColour(ORANGE) : colours.tone[name]
}
// the tones of the liquidity bands, from the shortest tenor to the longest
const BAND_TONES = ['tone-green', 'tone-blue', 'tone-amber', 'pm-orange', 'tone-violet', 'tone-red']

// ── Form state ─────────────────────────────────────────────────────────────────
const target       = ref(500000000)
const strategy     = ref('score')
const discountRate = ref(15)   // global PV discount rate (user's cost of money)

const liquidityBands = ref([
    { label: tx('< 6 months'),     max_tenor: 6,    multiplier: 1.00 },
    { label: tx('6–18 months'),    max_tenor: 18,   multiplier: 0.90 },
    { label: tx('18–36 months'),   max_tenor: 36,   multiplier: 0.80 },
    { label: tx('36–60 months'),   max_tenor: 60,   multiplier: 0.70 },
    { label: tx('60–84 months'),   max_tenor: 84,   multiplier: 0.60 },
    { label: tx('> 84 months'),    max_tenor: 9999, multiplier: 0.50 },
])

const productRows = ref(
    Object.entries(PRODUCT_DEFAULTS).map(([key, d]) => ({
        key,
        label:                       props.products[key]?.label ?? key,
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
            note: isEngineProduct(p.key) ? tx('(preview — engine run on Calculate)') : '',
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

// the tone class of the band a tenor falls in ('' past the sixth band)
function getBandTone(tenorMonths) {
    const bands = [...liquidityBands.value].sort((a, b) => a.max_tenor - b.max_tenor)
    for (let i = 0; i < bands.length; i++) {
        if (tenorMonths <= bands[i].max_tenor) return BAND_TONES[i] ?? ''
    }
    return BAND_TONES[bands.length - 1] ?? 'tone-red'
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
        error.value = e.response?.data?.error
            || e.response?.data?.message
            || Object.values(e.response?.data?.errors ?? {}).flat().join(' | ')
            || tx('Calculation failed. Please check inputs.')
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
    } catch (e) {
        // the answer of a file request is a Blob, also when it is the reason of a refusal
        const answer = await e.response?.data?.text?.().then(JSON.parse).catch(() => null)
        alert(answer?.message || tx('Export failed. Please calculate first.'))
    }
    finally { exporting.value = false }
}

// ── Reset ──────────────────────────────────────────────────────────────────────
function reset() {
    target.value       = 500000000
    strategy.value     = 'score'
    discountRate.value = 15
    liquidityBands.value = [
        { label: tx('< 6 months'),   max_tenor: 6,    multiplier: 1.00 },
        { label: tx('6–18 months'),  max_tenor: 18,   multiplier: 0.90 },
        { label: tx('18–36 months'), max_tenor: 36,   multiplier: 0.80 },
        { label: tx('36–60 months'), max_tenor: 60,   multiplier: 0.70 },
        { label: tx('60–84 months'), max_tenor: 84,   multiplier: 0.60 },
        { label: tx('> 84 months'),  max_tenor: 9999, multiplier: 0.50 },
    ]
    productRows.value = Object.entries(PRODUCT_DEFAULTS).map(([key, d]) => ({
        key, label: props.products[key]?.label ?? key,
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
    const c      = chartColours()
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
        ctx.fillStyle = productColour(c, row.key)
        ctx.fill()
        ctx.beginPath()
        ctx.arc(cx, cy, outerR, angle, angle + slice)
        ctx.arc(cx, cy, innerR, angle + slice, angle, true)
        ctx.closePath()
        ctx.strokeStyle = c.card
        ctx.lineWidth = 1.5
        ctx.stroke()
        angle += slice
    }
    ctx.beginPath(); ctx.arc(cx, cy, innerR, 0, 2*Math.PI)
    ctx.fillStyle = c.card; ctx.fill()
    ctx.fillStyle = c.ink; ctx.font = 'bold 12px Inter,sans-serif'
    ctx.textAlign = 'center'
    ctx.fillText('EGP ' + fmtM(total), cx, cy - 4)
    ctx.fillStyle = c.text; ctx.font = '9px Inter,sans-serif'
    ctx.fillText(tx('New Disbursement'), cx, cy + 13)
}

watch(activeTab, v => { if (v === 'allocation' && hasResult.value) nextTick(drawDonut) })

// the donut follows the light and the dark theme
let stopThemeWatch = () => {}
onMounted(() => { stopThemeWatch = onThemeChange(drawDonut) })
onBeforeUnmount(() => stopThemeWatch())
</script>

<template>
    <Head :title="tx('Best Product Mix')" />
    <ZaveroLayout accent="blue">
        <div class="pagehead">
            <div>
                <p class="eyebrow">{{ tx('Tools') }}</p>
                <h2>{{ tx('Best Product Mix Calculator') }}</h2>
                <p class="lead mb0">{{ tx('Engine-driven income projection — Leasing, Ijara & other amortising products run through LoanEngine') }}</p>
            </div>
            <div class="actions">
                <button type="button" class="btn btn-line" :title="tx('How this calculator works')" @click="showInfo = true; infoTab = 'formula'">{{ tx('How it works') }}</button>
                <button v-if="hasResult" type="button" class="btn btn-line" :disabled="exporting" @click="exportXlsx">{{ exporting ? tx('Exporting…') : tx('Export XLSX') }}</button>
                <button type="button" class="btn btn-line" @click="reset">{{ tx('Reset') }}</button>
            </div>
        </div>

        <div class="pm-grid">
            <!-- ══ the inputs ══ -->
            <div class="pm-inputs">

                <!-- the target, the strategy and the discount rate -->
                <section class="card">
                    <h3>{{ tx('Disbursement Target, Strategy & Discount Rate') }}</h3>
                    <div class="pm-fields">
                        <div class="fld">
                            <label class="fld-label" for="pm-target">{{ tx('Total Target Amount (EGP)') }}</label>
                            <input id="pm-target" v-model="target" type="number" min="1" step="1000000" :placeholder="tx('e.g. 500,000,000')" class="inp pm-strong" aria-describedby="pm-target-words" />
                            <p id="pm-target-words" class="mute small mb0">{{ fmt(target) }}<span v-if="totalCarryOn > 0"> {{ tx('· Carry-On: {fmtM} · Grand: {fmtM2}', { fmtM: fmtM(totalCarryOn), fmtM2: fmtM((parseFloat(target) || 0) + totalCarryOn) }) }}</span></p>
                        </div>

                        <div class="pm-rate">
                            <div class="fld">
                                <label class="fld-label" for="pm-discount">{{ tx('PV Discount Rate % (Cost of Money)') }}</label>
                                <input id="pm-discount" v-model="discountRate" type="number" min="0" max="100" step="0.5" class="inp pm-strong" />
                            </div>
                            <div class="pm-rate-value">
                                <b class="num">{{ fmtPct(discountRate) }}</b>
                                <span class="small">{{ tx('applied to years 2+') }}</span>
                            </div>
                            <p class="small mb0 pm-rate-note">
                                {{ tx('This is your company\'s cost of capital — the rate used to discount Year 2, 3, 4+ interest back to present value. Leasing, Ijara, Portfolio Mortgage, Consumer Finance, and Microfinance run through') }}
                                <strong>{{ tx('LoanEngine') }}</strong> {{ tx('to compute true amortising interest. Direct Factoring and Reverse Factoring use simple interest.') }}
                            </p>
                        </div>

                        <div class="fld">
                            <p id="pm-strategy-label" class="fld-label mb0">{{ tx('Optimization Strategy') }}</p>
                            <div class="pm-strategies" role="group" aria-labelledby="pm-strategy-label">
                                <button type="button" class="btn pm-strategy" :class="{ 'btn-line': strategy !== 'score' }" :aria-pressed="String(strategy === 'score')" @click="strategy = 'score'"><span aria-hidden="true">📈</span> <b>{{ tx('Max Score') }}</b> <span class="small">{{ tx('Option C') }}</span></button>
                                <button type="button" class="btn pm-strategy" :class="{ 'btn-line': strategy !== 'equal' }" :aria-pressed="String(strategy === 'equal')" @click="strategy = 'equal'"><span aria-hidden="true">⚖️</span> <b>{{ tx('Equal Split') }}</b> <span class="small">{{ tx('Then cap') }}</span></button>
                                <button type="button" class="btn pm-strategy" :class="{ 'btn-line': strategy !== 'manual' }" :aria-pressed="String(strategy === 'manual')" @click="strategy = 'manual'"><span aria-hidden="true">🎯</span> <b>{{ tx('By Weight') }}</b> <span class="small">{{ tx('Manual') }}</span></button>
                            </div>
                            <p class="mute small mb0">
                                <template v-if="strategy === 'score'">{{ tx('Fills highest Final Score products first, respecting each product\'s ceiling. Minimum floors guaranteed.') }}</template>
                                <template v-else-if="strategy === 'equal'">{{ tx('Splits target equally across enabled products, then enforces ceilings and floors.') }}</template>
                                <template v-else>{{ tx('Uses the Weight field — higher weight = larger share before ceiling enforcement.') }}</template>
                            </p>
                        </div>
                    </div>
                </section>

                <!-- the liquidity preference bands -->
                <section class="card">
                    <div class="row pm-head">
                        <h3 class="mb0">{{ tx('Liquidity Preference Bands') }}</h3>
                        <button type="button" class="btn btn-line sm" @click="showInfo = true; infoTab = 'formula'">{{ tx('How this works ›') }}</button>
                    </div>
                    <p class="mute small">{{ tx('Products with longer tenors get penalised by their multiplier.') }} <strong>{{ tx('1.0 = no penalty · 0.5 = 50% discount on score.') }}</strong></p>
                    <div class="pm-bands">
                        <div v-for="(band, idx) in liquidityBands" :key="idx" class="pm-band">
                            <div class="pm-band-name">
                                <span class="row gap2"><i class="pm-dot" :class="BAND_TONES[idx]" aria-hidden="true"></i><strong class="small" dir="auto">{{ tx(band.label) }}</strong></span>
                                <span class="pm-band-max mute small" dir="auto">{{ tx('≤ {v} months', { v: band.max_tenor >= 9000 ? '∞' : band.max_tenor }) }}</span>
                            </div>
                            <div class="fld">
                                <template v-if="band.max_tenor < 9000">
                                    <label class="fld-label" :for="'pm-band-tenor-' + idx">{{ tx('Max Tenor (m)') }}</label>
                                    <input :id="'pm-band-tenor-' + idx" v-model="band.max_tenor" type="number" min="1" step="1" class="inp" />
                                </template>
                                <template v-else>
                                    <span class="fld-label">{{ tx('Max Tenor (m)') }}</span>
                                    <span class="mute small">∞</span>
                                </template>
                            </div>
                            <div class="fld">
                                <label class="fld-label" :for="'pm-band-mult-' + idx">{{ tx('Multiplier') }}</label>
                                <input :id="'pm-band-mult-' + idx" v-model="band.multiplier" type="number" min="0" max="2" step="0.05" class="inp pm-mult" :class="BAND_TONES[idx]" />
                            </div>
                        </div>
                    </div>
                </section>

                <!-- the products -->
                <section class="card">
                    <div class="row pm-head">
                        <h3 class="mb0">{{ tx('Products') }}</h3>
                        <div class="row gap2">
                            <span class="badge">{{ tx('⚙ Engine') }}</span>
                            <span class="badge pm-simple">{{ tx('∫ Simple') }}</span>
                            <span class="badge">{{ tx('{enabledCount} active', { enabledCount: enabledCount }) }}</span>
                        </div>
                    </div>
                    <div class="pm-products">
                        <div v-for="p in productRows" :key="p.key" class="pm-product" :class="[productTone(p.key), { off: !p.enabled }]" :data-key="p.key">
                            <button type="button" class="pm-product-head" :aria-pressed="String(p.enabled)" :title="p.enabled ? tx('Switch off') : tx('Switch on')" @click="p.enabled = !p.enabled">
                                <span class="pm-product-name"><i class="pm-dot" aria-hidden="true"></i><strong>{{ tx(p.label) }}</strong><span class="badge pm-kind" :class="{ 'pm-simple': !isEngineProduct(p.key) }">{{ isEngineProduct(p.key) ? tx('⚙ Engine') : tx('∫ Simple') }}</span></span>
                                <span class="pm-product-state">
                                    <span v-if="p.enabled" class="badge pm-score num">{{ (liveScores.find(s => s?.key === p.key)?.score ?? '—') }}%</span>
                                    <span class="pm-switch" :class="{ on: p.enabled }" aria-hidden="true"></span>
                                </span>
                            </button>

                            <div v-if="p.enabled" class="pm-product-body">
                                <div class="pm-pair">
                                    <div class="fld pm-wide">
                                        <label class="fld-label" :for="'pm-' + p.key + '-carry'">{{ tx('Carry-On Portfolio (EGP)') }}</label>
                                        <input :id="'pm-' + p.key + '-carry'" v-model="p.carry_on" type="number" min="0" step="1000000" placeholder="0" class="inp" />
                                    </div>
                                    <div class="fld">
                                        <label class="fld-label" :for="'pm-' + p.key + '-remaining'">{{ tx('Remaining Tenor (m)') }}</label>
                                        <input :id="'pm-' + p.key + '-remaining'" v-model="p.carry_on_remaining_months" type="number" min="1" step="1" :placeholder="p.avg_tenor_months" class="inp" :disabled="!parseFloat(p.carry_on)" />
                                    </div>
                                </div>

                                <div v-if="isEngineProduct(p.key)" class="fld">
                                    <span class="fld-label">{{ tx('Installment Interval') }}</span>
                                    <div class="seg pm-intervals" role="group" :aria-label="tx('Installment interval for {label}', { label: p.label })">
                                        <button v-for="iv in allowedIntervals(p.key)" :key="iv" type="button" class="btn sm" :class="{ 'btn-line': p.installment_interval !== iv }" :aria-pressed="String(p.installment_interval === iv)" @click="p.installment_interval = iv">{{ INTERVAL_LABELS[iv] }}</button>
                                    </div>
                                </div>

                                <div class="pm-pair">
                                    <div class="fld">
                                        <label class="fld-label" :for="'pm-' + p.key + '-yield'">{{ tx('Yield % p.a.') }}</label>
                                        <input :id="'pm-' + p.key + '-yield'" v-model="p.yield_pct" type="number" step="0.25" min="0" class="inp pm-yield" />
                                    </div>
                                    <div class="fld">
                                        <label class="fld-label" :for="'pm-' + p.key + '-ecl'">{{ tx('ECL % p.a.') }}</label>
                                        <input :id="'pm-' + p.key + '-ecl'" v-model="p.ecl_pct" type="number" step="0.25" min="0" class="inp pm-ecl" />
                                    </div>
                                    <div class="fld">
                                        <label class="fld-label" :for="'pm-' + p.key + '-fcost'">{{ tx('Fund. Cost %') }}</label>
                                        <input :id="'pm-' + p.key + '-fcost'" v-model="p.funding_cost_pct" type="number" step="0.25" min="0" class="inp" />
                                    </div>
                                    <div class="fld">
                                        <label class="fld-label" :for="'pm-' + p.key + '-fratio'">{{ tx('Fund. Ratio %') }}</label>
                                        <input :id="'pm-' + p.key + '-fratio'" v-model="p.funding_ratio_pct" type="number" step="5" min="0" max="100" class="inp" />
                                    </div>
                                    <div class="fld">
                                        <label class="fld-label" :for="'pm-' + p.key + '-tenor'">{{ tx('Tenor (months)') }}</label>
                                        <input :id="'pm-' + p.key + '-tenor'" v-model="p.avg_tenor_months" type="number" step="1" min="1" class="inp" />
                                    </div>
                                    <div class="fld">
                                        <span class="fld-label">{{ tx('Liq. Band') }}</span>
                                        <span class="pm-band-tag" :class="getBandTone(parseFloat(p.avg_tenor_months) || 12)">{{ getTenorBandLabel(parseFloat(p.avg_tenor_months) || 12) }}</span>
                                    </div>
                                    <div class="fld">
                                        <label class="fld-label" :for="'pm-' + p.key + '-min'">{{ tx('Min %') }}</label>
                                        <input :id="'pm-' + p.key + '-min'" v-model="p.min_pct" type="number" step="1" min="0" max="100" class="inp" />
                                    </div>
                                    <div class="fld">
                                        <label class="fld-label" :for="'pm-' + p.key + '-max'">{{ tx('Max %') }}</label>
                                        <input :id="'pm-' + p.key + '-max'" v-model="p.max_pct" type="number" step="1" min="0" max="100" class="inp" :class="{ 'pm-capped': parseFloat(p.max_pct) < 100 }" />
                                    </div>
                                </div>

                                <div v-if="strategy === 'manual'" class="fld">
                                    <label class="fld-label" :for="'pm-' + p.key + '-weight'">{{ tx('Weight / Priority') }}</label>
                                    <input :id="'pm-' + p.key + '-weight'" v-model="p.weight" type="number" min="0.1" step="0.1" class="inp" />
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- the constraint health, live -->
                <section class="card pm-health">
                    <div class="row pm-head">
                        <h3 class="mb0">{{ tx('Constraint Health') }}</h3>
                        <div class="row gap2">
                            <span v-if="liveConstraintSummary.impossible" class="badge b-red">{{ tx('✕ Cannot allocate') }}</span>
                            <span v-else-if="liveConstraintSummary.tightFloors" class="badge b-amber">{{ tx('⚠ Tight floors') }}</span>
                            <span v-if="liveConstraintSummary.ceilingTight" class="badge b-red">{{ tx('⚠ Ceilings < 100%') }}</span>
                            <span v-if="!liveConstraintSummary.impossible && !liveConstraintSummary.tightFloors && !liveConstraintSummary.ceilingTight" class="badge b-green">{{ tx('✓ Ready') }}</span>
                        </div>
                    </div>
                    <div class="pm-meter-block">
                        <div class="row pm-meter-head">
                            <span class="fld-label">{{ tx('Min Floors') }}</span>
                            <b class="small" :class="liveConstraintSummary.impossible ? 'neg' : liveConstraintSummary.tightFloors ? 't-amber' : 'pm-blue'">{{ tx('{totalMin}% locked · {freeToScore}% free for scoring', { totalMin: liveConstraintSummary.totalMin, freeToScore: liveConstraintSummary.freeToScore }) }}</b>
                        </div>
                        <div class="pm-meter"><span :class="liveConstraintSummary.impossible ? 'tone-red' : liveConstraintSummary.tightFloors ? 'tone-amber' : 'tone-blue'" :style="{ width: Math.min(liveConstraintSummary.totalMin, 100) + '%' }"></span></div>
                        <div v-if="liveConstraintSummary.hasFloors" class="row pm-amounts">
                            <span class="mute small">{{ tx('EGP {fmt} guaranteed to floors', { fmt: fmt(liveConstraintSummary.minAmt) }) }}</span>
                            <span class="mute small">{{ tx('EGP {fmt} distributed by score', { fmt: fmt(liveConstraintSummary.freeAmt) }) }}</span>
                        </div>
                        <p v-if="liveConstraintSummary.impossible" class="small neg mb0">{{ tx('✕ Floors total {totalMin}% — reduce some minimum % values before calculating.', { totalMin: liveConstraintSummary.totalMin }) }}</p>
                    </div>
                    <div class="pm-meter-block">
                        <div class="row pm-meter-head">
                            <span class="fld-label">{{ tx('Max Ceilings Total') }}</span>
                            <b class="small" :class="liveConstraintSummary.ceilingTight ? 'neg' : 'pos'">{{ liveConstraintSummary.totalMax }}%<span v-if="liveConstraintSummary.ceilingTight">{{ ' ' }}{{ tx('— target cannot be fully absorbed') }}</span><span v-else>{{ ' ' }}{{ tx('— target can be fully absorbed') }}</span></b>
                        </div>
                        <div class="pm-meter"><span :class="liveConstraintSummary.ceilingTight ? 'tone-red' : 'tone-green'" :style="{ width: Math.min(liveConstraintSummary.totalMax, 100) + '%' }"></span></div>
                    </div>
                </section>

                <button type="button" class="btn pm-calc" :disabled="loading || !target || enabledCount === 0" @click="calculate">{{ loading ? tx('Running LoanEngine…') : tx('Calculate Optimal Mix') }}<span v-if="!loading" aria-hidden="true"> ›</span></button>
                <p v-if="error" class="note bad mb0">{{ error }}</p>
            </div>

            <!-- ══ the results ══ -->
            <div class="pm-results">
                <div v-if="!hasResult && !loading" class="empty pm-empty">
                    <strong>{{ tx('No Results Yet') }}</strong>
                    <p class="mute small mb0">{{ tx('Configure your target, set the PV discount rate, choose installment intervals for Leasing and Ijara, then click') }} <strong>{{ tx('Calculate Optimal Mix') }}</strong>.</p>
                    <p class="mute small mb0">{{ tx('Engine products compute true amortising income via LoanEngine — no simple-rate approximation.') }}</p>
                    <button type="button" class="btn btn-line sm" @click="showInfo = true; infoTab = 'formula'">{{ tx('Learn how the engine works ›') }}</button>
                </div>

                <section v-if="loading" class="card pm-loading" role="status">
                    <p class="mute mb0">{{ tx('Running LoanEngine schedules…') }}</p>
                </section>

                <template v-if="hasResult">
                    <div class="tiles pm-tiles">
                        <div class="tile">
                            <span>{{ tx('New Disbursement') }}</span>
                            <b>{{ fmtM(result.summary.total_allocated) }}</b>
                            <span>{{ tx('EGP {fmt}', { fmt: fmt(result.summary.total_allocated) }) }}</span>
                        </div>
                        <div class="tile pm-k4">
                            <span>{{ tx('Grand Portfolio') }}</span>
                            <b>{{ fmtM(result.summary.grand_portfolio) }}</b>
                            <span>{{ tx('Carry-On: {fmtM}', { fmtM: fmtM(result.summary.total_carry_on) }) }}</span>
                        </div>
                        <div class="tile pm-k2">
                            <span>{{ tx('Gross Income / Year (PV)') }}</span>
                            <b>{{ fmtM(result.summary.total_income_year) }}</b>
                            <span>{{ tx('Avg Score: {fmtPct}', { fmtPct: fmtPct(result.summary.weighted_avg_score) }) }}</span>
                        </div>
                        <div class="tile" :class="result.summary.net_income_year >= 0 ? 'ok' : 'bad'">
                            <span>{{ tx('Net Income / Year (PV)') }}</span>
                            <b>{{ fmtM(result.summary.net_income_year) }}</b>
                            <span>{{ tx('ECL+Funding: {fmtM}', { fmtM: fmtM(result.summary.total_ecl_cost + result.summary.total_funding_cost) }) }}</span>
                        </div>
                    </div>

                    <p class="note info small mb0 pm-pv">{{ tx('Income is') }} <strong>{{ tx('PV of full-life LoanEngine interest') }}</strong> {{ tx('discounted at') }} <strong class="num">{{ fmtPct(result.summary.discount_rate) }}</strong> {{ tx('p.a. — then annualised by dividing by tenor years. Carry-on uses remaining tenor entered per product.') }}</p>

                    <div v-if="warnings.length > 0" class="pm-warnings">
                        <div v-for="(w, idx) in warnings" :key="idx" class="note small" :class="w.type === 'ceiling' ? 'bad' : 'warn'">
                            <strong>{{ w.type === 'ceiling' ? tx('Ceiling Constraint') : tx('Floor Constraint') }}</strong>
                            <span>{{ tx(w.message) }}</span>
                        </div>
                    </div>

                    <section v-if="result.constraint_summary" class="card">
                        <dl class="pm-cs">
                            <div>
                                <dt>{{ tx('Min Floors') }}</dt>
                                <dd class="num" :class="result.constraint_summary.total_min_pct > 70 ? 't-amber' : 'pm-blue'">{{ result.constraint_summary.total_min_pct }}%</dd>
                                <dd class="small mute">{{ tx('EGP {fmt}', { fmt: fmt(result.constraint_summary.total_min_amt) }) }}</dd>
                            </div>
                            <div>
                                <dt>{{ tx('Free to Score') }}</dt>
                                <dd class="num" :class="result.constraint_summary.free_to_score_pct < 30 ? 't-amber' : 'pos'">{{ result.constraint_summary.free_to_score_pct }}%</dd>
                                <dd class="small mute">{{ tx('EGP {fmt}', { fmt: fmt(result.summary.target * result.constraint_summary.free_to_score_pct / 100) }) }}</dd>
                            </div>
                            <div>
                                <dt>{{ tx('Max Ceilings') }}</dt>
                                <dd class="num" :class="result.constraint_summary.total_max_pct < 100 ? 'neg' : 'pos'">{{ result.constraint_summary.total_max_pct }}%</dd>
                                <dd class="small" :class="result.constraint_summary.total_max_pct < 100 ? 'neg' : 'mute'">{{ result.constraint_summary.total_max_pct < 100 ? tx('Cannot absorb full target') : tx('Full target absorbable') }}</dd>
                            </div>
                        </dl>
                    </section>

                    <section class="card">
                        <div class="pm-tabbar">
                            <nav class="subtabs" :aria-label="tx('Results')">
                                <button type="button" :class="{ on: activeTab === 'allocation' }" :aria-pressed="String(activeTab === 'allocation')" @click="activeTab = 'allocation'">{{ tx('Allocation') }}</button>
                                <button type="button" :class="{ on: activeTab === 'yield' }" :aria-pressed="String(activeTab === 'yield')" @click="activeTab = 'yield'">{{ tx('Yield Comparison') }}</button>
                                <button type="button" :class="{ on: activeTab === 'sensitivity' }" :aria-pressed="String(activeTab === 'sensitivity')" @click="activeTab = 'sensitivity'">{{ tx('Sensitivity') }}</button>
                            </nav>
                            <button type="button" class="btn btn-line sm" @click="showInfo = true; infoTab = hasResult ? 'live' : 'formula'">{{ tx('How it works') }}</button>
                        </div>

                        <!-- the allocation -->
                        <div v-if="activeTab === 'allocation'">
                            <div class="pm-alloc">
                                <canvas ref="canvasRef" class="pm-donut" width="220" height="220" role="img" :aria-label="tx('New disbursement by product')"></canvas>
                                <ul class="pm-legend">
                                    <li v-for="row in result.rows" :key="row.key" :class="productTone(row.key)">
                                        <div class="row pm-legend-head">
                                            <span class="row gap2"><i class="pm-dot" aria-hidden="true"></i><span class="pm-legend-name">{{ tx(row.label) }}</span></span>
                                            <b class="num pm-tone-text">{{ fmtPct(row.pct_of_new) }}</b>
                                        </div>
                                        <div class="pm-bar"><span :style="{ width: Math.min(row.pct_of_new, 100) + '%' }"></span></div>
                                        <div class="row pm-legend-foot">
                                            <span class="mute small">{{ tx('EGP {fmt}', { fmt: fmt(row.new_disbursement) }) }}</span>
                                            <span class="mute small">{{ tx('Score:') }} <strong>{{ fmtPct(row.final_score) }}</strong></span>
                                        </div>
                                    </li>
                                </ul>
                            </div>

                            <div class="tw nomax pm-alloc-table">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>{{ tx('Product') }}</th>
                                            <th class="num">{{ tx('New Disb.') }}</th>
                                            <th class="num">{{ tx('Total Port.') }}</th>
                                            <th class="num">{{ tx('% of New') }}</th>
                                            <th class="num">{{ tx('Net Spread') }}</th>
                                            <th class="num">{{ tx('Liq.×') }}</th>
                                            <th class="num">{{ tx('Score') }}</th>
                                            <th class="num">{{ tx('Net Inc./Yr') }}</th>
                                            <th class="num">{{ tx('Ceiling') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="row in result.rows" :key="row.key" :class="productTone(row.key)">
                                            <td class="name-cell"><span class="pm-prod"><i class="pm-dot" aria-hidden="true"></i><strong>{{ tx(row.label) }}</strong><span class="badge pm-kind" :class="{ 'pm-simple': !row.is_engine }" :title="row.is_engine ? tx('Engine') : tx('Simple')">{{ row.is_engine ? '⚙' : '∫' }}</span></span></td>
                                            <td class="num pm-blue pm-strong">{{ fmt(row.new_disbursement) }}</td>
                                            <td class="num pm-violet">{{ fmt(row.total_portfolio) }}</td>
                                            <td class="num pm-tone-text pm-strong">{{ fmtPct(row.pct_of_new) }}</td>
                                            <td class="num t-amber">{{ fmtPct(row.net_spread) }}</td>
                                            <td class="num mute">×{{ row.liquidity_multiplier }}</td>
                                            <td class="num pos pm-strong">{{ fmtPct(row.final_score) }}</td>
                                            <td class="num pm-strong" :class="row.net_income >= 0 ? 'pos' : 'neg'">{{ fmt(row.net_income) }}</td>
                                            <td class="num"><span v-if="row.max_pct < 100" class="badge b-amber">≤{{ row.max_pct }}%</span><span v-else class="mute">—</span></td>
                                        </tr>
                                    </tbody>
                                    <tfoot>
                                        <tr class="tot">
                                            <td>{{ tx('TOTAL') }}</td>
                                            <td class="num pm-blue">{{ fmt(result.summary.total_allocated) }}</td>
                                            <td class="num pm-violet">{{ fmt(result.summary.grand_portfolio) }}</td>
                                            <td class="num pm-blue">100.00%</td>
                                            <td></td>
                                            <td></td>
                                            <td class="num pos">{{ fmtPct(result.summary.weighted_avg_score) }}</td>
                                            <td class="num" :class="result.summary.net_income_year >= 0 ? 'pos' : 'neg'">{{ fmt(result.summary.net_income_year) }}</td>
                                            <td></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        <!-- the yield comparison -->
                        <div v-if="activeTab === 'yield'">
                            <p class="mute small">{{ tx('For engine products:') }} <strong>{{ tx('Effective Yield') }}</strong> {{ tx('= PV(LoanEngine interest) ÷ Principal ÷ (Tenor ÷ 12). Vs. the simple rate you entered. Difference shows how much a flat-rate estimate overstates the true return.') }}</p>
                            <div class="tw nomax pm-yield-table">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>{{ tx('Product') }}</th>
                                            <th>{{ tx('Method') }}</th>
                                            <th>{{ tx('Interval') }}</th>
                                            <th class="num">{{ tx('Tenor (m)') }}</th>
                                            <th class="num">{{ tx('Rate Yield %') }}</th>
                                            <th class="num">{{ tx('Eff. Yield % p.a.') }}</th>
                                            <th class="num">{{ tx('Δ vs Rate') }}</th>
                                            <th class="num">{{ tx('Full-Life Income') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="row in result.rows" :key="row.key" :class="productTone(row.key)">
                                            <td class="name-cell"><span class="pm-prod"><i class="pm-dot" aria-hidden="true"></i><strong>{{ tx(row.label) }}</strong></span></td>
                                            <td><span class="badge" :class="{ 'pm-simple': !row.is_engine }">{{ row.is_engine ? tx('⚙ Engine') : tx('∫ Simple') }}</span></td>
                                            <td class="mute">{{ row.installment_interval ? row.installment_interval.replace('_', '-') : '—' }}</td>
                                            <td class="num mute">{{ tx('{avg_tenor_months}m', { avg_tenor_months: row.avg_tenor_months }) }}</td>
                                            <td class="num t-amber">{{ fmtPct(row.yield_pct) }}</td>
                                            <td class="num pm-strong" :class="row.effective_yield_pct < row.yield_pct ? 'neg' : 'pos'">{{ fmtPct(row.effective_yield_pct) }}</td>
                                            <td class="num"><span class="pm-strong" :class="(row.effective_yield_pct - row.yield_pct) >= 0 ? 'pos' : 'neg'">{{ ((row.effective_yield_pct - row.yield_pct) >= 0 ? '+' : '') }}{{ fmtPct(row.effective_yield_pct - row.yield_pct) }}</span></td>
                                            <td class="num pm-cyan">{{ fmt(row.yield_income_life) }}</td>
                                        </tr>
                                    </tbody>
                                    <tfoot>
                                        <tr class="tot">
                                            <td colspan="7">{{ tx('TOTAL Full-Life Income (PV)') }}</td>
                                            <td class="num pm-cyan">{{ fmt(result.rows.reduce((s, r) => s + r.yield_income_life, 0)) }}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            <p class="note small mb0 pm-after-table"><span aria-hidden="true">📌</span> {{ tx('Full-Life Income = PV of all interest over the entire contract life. Annual figures in Allocation tab = Full-Life ÷ Tenor Years. For short tenors (Direct Factoring 3m, Reverse Factoring 2m) simple interest is used — the difference vs LoanEngine is negligible.') }}</p>
                        </div>

                        <!-- the sensitivity -->
                        <div v-if="activeTab === 'sensitivity'">
                            <p class="mute small">{{ tx('How annualised PV income and net income change if the disbursement target moves ±30%, keeping the same strategy and product constraints.') }}</p>
                            <div class="tw nomax pm-sens-table">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>{{ tx('Scenario') }}</th>
                                            <th class="num">{{ tx('Target') }}</th>
                                            <th class="num">{{ tx('Gross Income') }}</th>
                                            <th class="num">{{ tx('ECL Cost') }}</th>
                                            <th class="num">{{ tx('Funding Cost') }}</th>
                                            <th class="num">{{ tx('Net Income') }}</th>
                                            <th class="num">{{ tx('vs Base') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="s in result.sensitivity" :key="s.delta_pct" :class="{ 'pm-base': s.delta_pct === 0 }">
                                            <td><span class="pm-strong" :class="s.delta_pct === 0 ? 'pm-blue' : (s.delta_pct > 0 ? 'pos' : 'neg')">{{ s.delta_pct === 0 ? tx('▶ Base') : (s.delta_pct > 0 ? '▲ +' : '▼ ') + s.delta_pct + '%' }}</span></td>
                                            <td class="num">{{ fmt(s.target) }}</td>
                                            <td class="num t-amber">{{ fmt(s.gross_income) }}</td>
                                            <td class="num neg">{{ fmt(s.ecl_cost) }}</td>
                                            <td class="num neg">{{ fmt(s.funding_cost) }}</td>
                                            <td class="num pm-strong" :class="s.net_income >= 0 ? 'pos' : 'neg'">{{ fmt(s.net_income) }}</td>
                                            <td class="num"><span v-if="s.vs_base === null" class="mute">—</span><span v-else class="pm-strong" :class="s.vs_base >= 0 ? 'pos' : 'neg'">{{ s.vs_base >= 0 ? '+' : '' }}{{ fmt(s.vs_base) }}</span></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                </template>
            </div>
        </div>

        <!-- ══ how the calculator works ══ -->
        <ZvDrawer :open="showInfo" :title="tx('How This Calculator Works')" @close="showInfo = false">
            <nav class="subtabs pm-info-tabs" :aria-label="tx('How it works')">
                <button type="button" :class="{ on: infoTab === 'formula' }" :aria-pressed="String(infoTab === 'formula')" @click="infoTab = 'formula'">{{ tx('The Formula') }}</button>
                <button type="button" :class="{ on: infoTab === 'engine' }" :aria-pressed="String(infoTab === 'engine')" @click="infoTab = 'engine'">{{ tx('Engine Logic') }}</button>
                <button type="button" :class="{ on: infoTab === 'live' }" :aria-pressed="String(infoTab === 'live')" :disabled="!hasResult" @click="infoTab = 'live'">{{ tx('My Numbers') }}</button>
            </nav>

            <!-- the formula -->
            <div v-if="infoTab === 'formula'" class="pm-info">
                <div class="pm-formula">
                    <p class="eyebrow">{{ tx('Scoring Formula (Option C)') }}</p>
                    <div class="pm-mono">
                        {{ tx('Final Score =') }}<br>
                        {{ tx('( Effective Yield% p.a.') }}<br>
                        {{ tx('− ECL% p.a.') }}<br>
                        {{ tx('− Funding Cost% × Funding Ratio%') }}<br>
                        &nbsp;&nbsp;)<br>
                        {{ tx('× Liquidity Multiplier(Tenor)') }}<br><br>
                        <span class="small">{{ tx('Effective Yield% = PV(Engine Interest) / Principal / (Tenor/12)') }}</span>
                    </div>
                </div>

                <ol class="pm-steps">
                    <li>
                        <span class="pm-step-num tone-violet" aria-hidden="true">1</span>
                        <div>
                            <p class="small mb0"><strong>{{ tx('Yield % p.a. → LoanEngine') }}</strong></p>
                            <p class="small mute mb0">{{ tx('For Leasing, Ijara, Portfolio Mortgage, Consumer Finance, and Microfinance: the yield % is the') }} <em>{{ tx('client interest rate') }}</em> {{ tx('fed into LoanEngine. It generates a full amortisation schedule and we sum the actual interest row by row.') }}</p>
                        </div>
                    </li>
                    <li>
                        <span class="pm-step-num tone-blue" aria-hidden="true">2</span>
                        <div>
                            <p class="small mb0"><strong>{{ tx('PV Discounting (Years 2+)') }}</strong></p>
                            <p class="small mute mb0">{{ tx('Year 1 interest is taken at face value. Year 2 interest is discounted by (1 + DR)¹, Year 3 by (1 + DR)², etc. This reflects that money received in year 3 on a 5-year Leasing deal is worth less than money received next year — using') }} <em>{{ tx('your') }}</em> {{ tx('cost of capital as the discount rate.') }}</p>
                        </div>
                    </li>
                    <li>
                        <span class="pm-step-num tone-amber" aria-hidden="true">3</span>
                        <div>
                            <p class="small mb0"><strong>{{ tx('Effective Annual Yield') }}</strong></p>
                            <p class="small mute mb0">{{ tx('PV(total interest) ÷ Principal ÷ (Tenor ÷ 12). This is comparable across products of different tenors. A 60-month Leasing at 22% might have an effective yield of ~13–14% once discounting is applied — making it directly comparable to a 3-month Direct Factoring deal.') }}</p>
                        </div>
                    </li>
                    <li>
                        <span class="pm-step-num tone-green" aria-hidden="true">4</span>
                        <div>
                            <p class="small mb0"><strong>{{ tx('Simple Products (DF / RF)') }}</strong></p>
                            <p class="small mute mb0">{{ tx('Direct Factoring (lump discount at maturity) and Reverse Factoring (daily ODA interest) have tenors < 6 months and no amortisation. Simple interest is used: Principal × Rate × (Tenor ÷ 12). No discounting is material at such short tenors.') }}</p>
                        </div>
                    </li>
                    <li>
                        <span class="pm-step-num tone-violet" aria-hidden="true">5</span>
                        <div>
                            <p class="small mb0"><strong>{{ tx('× Liquidity Multiplier') }}</strong></p>
                            <p class="small mute mb0">{{ tx('Applied on top of the effective yield spread — reflecting capital velocity preference. Same bands as before, fully user-editable.') }}</p>
                            <ul class="pm-band-mults">
                                <li v-for="(band, i) in liquidityBands" :key="i">
                                    <span class="small" dir="auto">{{ tx(band.label) }}</span>
                                    <b class="small num pm-tone-text" :class="BAND_TONES[i]">× {{ band.multiplier }}</b>
                                </li>
                            </ul>
                        </div>
                    </li>
                </ol>
            </div>

            <!-- the engine logic -->
            <div v-if="infoTab === 'engine'" class="pm-info">
                <div>
                    <p class="small mb0 pm-info-title"><strong>{{ tx('⚙ Engine Products') }}</strong></p>
                    <div class="tw nomax">
                        <table>
                            <thead>
                                <tr>
                                    <th>{{ tx('Product') }}</th>
                                    <th>{{ tx('Allowed Intervals') }}</th>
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
                                    <td>{{ prod }}</td>
                                    <td class="mute">{{ intervals }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="note ok small">
                    <strong>{{ tx('∫ Simple Products') }}</strong>
                    <span><strong>{{ tx('Direct Factoring, Reverse Factoring') }}</strong> {{ tx('— short-tenor products where simple interest is a faithful approximation. No LoanEngine call. No discounting needed.') }}</span>
                </div>
                <div>
                    <p class="small mb0 pm-info-title"><strong>{{ tx('Income Calculation (Engine Products)') }}</strong></p>
                    <div class="pm-mono">
                        {{ tx('New Disb. Income = LoanEngine(principal=1M,') }}<br>
                        {{ tx('rate=yield_pct, tenor=avg_tenor_months,') }}<br>
                        {{ tx('interval=selected)') }}<br>
                        {{ tx('→ sum interest year by year') }}<br>
                        {{ tx('→ discount years 2+ at discount_rate') }}<br>
                        {{ tx('→ PV_income_per_1M') }}<br><br>
                        {{ tx('Eff.Yield = PV_income_per_1M / 1M / (tenor/12)') }}<br><br>
                        {{ tx('ECL Cost = Portfolio × ECL% × (tenor/12)') }}<br>
                        {{ tx('Funding = New × ratio% × cost% × (tenor/12)') }}<br>
                        {{ tx('Net Inc. = (Income − ECL − Funding) / (tenor/12)') }}
                    </div>
                    <p class="small mute mb0">{{ tx('Carry-on income uses the') }} <em>{{ tx('remaining tenor') }}</em> {{ tx('you enter per product — the engine runs again with that shorter horizon.') }}</p>
                </div>
                <div class="note bad small">
                    <strong>{{ tx('⚠️ Assumptions') }}</strong>
                    <ul class="pm-assumptions">
                        <li>{{ tx('Schedule type is always') }} <strong>{{ tx('normal (fixed installment)') }}</strong> {{ tx('— step-up, grace, etc. are not modelled here') }}</li>
                        <li>{{ tx('No CBE corridor changes — uses the flat client rate throughout') }}</li>
                        <li>{{ tx('Full deployment assumed on Day 1 — no origination phasing') }}</li>
                        <li>{{ tx('Carry-on income uses remaining tenor entered — if left blank, avg_tenor_months is used as default') }}</li>
                        <li>{{ tx('All income figures are annual equivalents (PV total ÷ tenor years)') }}</li>
                    </ul>
                </div>
            </div>

            <!-- my numbers -->
            <div v-if="infoTab === 'live' && hasResult" class="pm-info">
                <p class="small mute mb0">{{ tx('Live breakdown from your last calculation. Shows rate yield vs effective yield side by side.') }}</p>
                <div v-for="row in result.rows" :key="row.key" class="pm-live" :class="productTone(row.key)">
                    <div class="row pm-live-head">
                        <span class="row gap2">
                            <i class="pm-dot" aria-hidden="true"></i>
                            <strong class="small">{{ tx(row.label) }}</strong>
                            <span class="small mute">{{ tx('{avg_tenor_months}m · {v}', { avg_tenor_months: row.avg_tenor_months, v: row.installment_interval?.replace('_', '-') }) }}</span>
                            <span class="badge pm-kind" :class="{ 'pm-simple': !row.is_engine }">{{ row.is_engine ? tx('⚙ Engine') : tx('∫ Simple') }}</span>
                        </span>
                        <b class="num pm-tone-text">{{ fmtPct(row.final_score) }}</b>
                    </div>
                    <dl class="pm-lines">
                        <div><dt>{{ tx('Rate Yield % p.a.') }}</dt><dd class="num t-amber">{{ fmtPct(row.yield_pct) }}</dd></div>
                        <div><dt>{{ tx('Eff. Yield % p.a. (PV engine)') }}</dt><dd class="num pm-strong" :class="row.effective_yield_pct < row.yield_pct ? 'neg' : 'pos'">{{ fmtPct(row.effective_yield_pct) }}</dd></div>
                        <div><dt>{{ tx('− ECL %') }}</dt><dd class="num neg">− {{ fmtPct(row.ecl_pct) }}</dd></div>
                        <div><dt>{{ tx('− Funding Drag ({funding_cost_pct}% × {funding_ratio_pct}%)', { funding_cost_pct: row.funding_cost_pct, funding_ratio_pct: row.funding_ratio_pct }) }}</dt><dd class="num neg">− {{ fmtPct(row.funding_drag) }}</dd></div>
                        <div class="pm-sum"><dt>{{ tx('= Net Spread') }}</dt><dd class="num pos pm-strong">{{ fmtPct(row.net_spread) }}</dd></div>
                        <div><dt>{{ tx('× Liquidity Multiplier') }}</dt><dd class="num pm-violet">× {{ row.liquidity_multiplier }}</dd></div>
                        <div class="pm-sum"><dt>{{ tx('= Final Score') }}</dt><dd class="num pm-tone-text pm-strong">{{ fmtPct(row.final_score) }}</dd></div>
                    </dl>
                    <div class="pm-live-foot">
                        <span class="small">{{ tx('Allocated:') }} <b class="num pm-blue">{{ fmtPct(row.pct_of_new) }}</b></span>
                        <span class="small">{{ tx('Net Inc./Yr:') }} <b class="num" :class="row.net_income >= 0 ? 'pos' : 'neg'">{{ fmtM(row.net_income) }}</b></span>
                        <span class="small pm-live-life">{{ tx('Full-Life Income (PV):') }} <b class="num pm-cyan">{{ fmt(row.yield_income_life) }}</b></span>
                    </div>
                </div>
            </div>

            <p v-if="infoTab === 'live' && !hasResult" class="mute">{{ tx('Run a calculation first to see live numbers.') }}</p>
        </ZvDrawer>
    </ZaveroLayout>
</template>

<style scoped>
/* the two columns: the inputs and the results */
.pm-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: var(--s4);
}

@media (min-width: 1200px) {
    .pm-grid {
        grid-template-columns: minmax(340px, 5fr) minmax(0, 7fr);
    }
}

.pm-inputs,
.pm-results {
    display: flex;
    flex-direction: column;
    gap: var(--s3);
    min-width: 0;
}

.pm-inputs .card,
.pm-results .card,
.pm-results .tiles {
    margin-bottom: 0;
}

.pm-fields {
    display: grid;
    gap: var(--s3);
}

.fld-label {
    color: var(--ink);
    font-size: 12px;
    font-weight: 600;
}

.pm-head {
    justify-content: space-between;
    flex-wrap: wrap;
    gap: var(--s2);
    margin-bottom: var(--s3);
}

.pm-strong { font-weight: 700; }
.pm-blue { color: var(--blue-ink); }
.pm-violet { color: color-mix(in srgb, var(--k4) 70%, var(--ink)); }
.pm-cyan { color: color-mix(in srgb, var(--k6) 70%, var(--ink)); }
.pm-tone-text { color: color-mix(in srgb, var(--tone, var(--ink)) 70%, var(--ink)); }
/* there is no orange token: orange is amber and red mixed */
.pm-orange { --tone: color-mix(in srgb, var(--amber) 55%, var(--red)); }

.pm-dot {
    display: inline-block;
    flex-shrink: 0;
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: var(--tone, var(--faint));
}

/* the discount rate */
.pm-rate {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: var(--s2) var(--s3);
    padding: 12px 14px;
    border: 1px solid color-mix(in srgb, var(--k4) 25%, var(--line));
    border-radius: var(--r-sm);
    background: color-mix(in srgb, var(--k4) 6%, var(--card));
}

.pm-rate-value {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    justify-content: center;
}

.pm-rate-value b {
    color: var(--blue-ink);
    font-size: 22px;
}

.pm-rate-note {
    grid-column: 1 / -1;
    color: var(--ink);
}

/* the strategy */
.pm-strategies {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: var(--s2);
}

.pm-strategy {
    flex-direction: column;
    height: auto;
    padding: 8px 6px;
    white-space: normal;
    line-height: 1.3;
}

/* the liquidity bands */
.pm-bands {
    display: grid;
    gap: var(--s2);
}

.pm-band {
    display: grid;
    grid-template-columns: minmax(0, 5fr) minmax(0, 3fr) minmax(0, 4fr);
    align-items: end;
    gap: var(--s2);
    padding: 8px 12px;
    border: 1px solid var(--line);
    border-radius: var(--r-sm);
    background: var(--surface-2);
}

.pm-band-name {
    display: flex;
    flex-direction: column;
    gap: 2px;
    align-self: center;
}

.pm-band-max {
    padding-inline-start: 17px;
}

input.inp.pm-mult {
    color: color-mix(in srgb, var(--tone, var(--ink)) 70%, var(--ink));
    font-weight: 700;
    text-align: center;
}

/* the products */
.pm-products {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 360px), 1fr));
    gap: var(--s3);
}

.pm-product {
    overflow: hidden;
    border: 1px solid color-mix(in srgb, var(--tone, var(--line)) 35%, var(--line));
    border-radius: var(--r-md);
    background: var(--card);
}

.pm-product.off {
    border-color: var(--line);
    opacity: 0.6;
}

.pm-product-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--s2);
    width: 100%;
    padding: 8px 10px;
    border: 0;
    background: color-mix(in srgb, var(--tone, var(--line)) 10%, var(--card));
    color: var(--ink);
    font: inherit;
    text-align: start;
    cursor: pointer;
}

.pm-product.off .pm-product-head {
    background: var(--surface-2);
}

.pm-product-head:focus-visible {
    outline: 2px solid var(--blue);
    outline-offset: -2px;
}

.pm-product-name,
.pm-product-state {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
}

.pm-product-name strong {
    overflow: hidden;
    font-size: 13px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.pm-kind {
    height: 18px;
    padding: 0 6px;
    font-size: 10px;
}

.pm-simple {
    background: color-mix(in srgb, var(--k4) 14%, var(--card));
    color: color-mix(in srgb, var(--k4) 70%, var(--ink));
}

.pm-score {
    height: 20px;
    padding: 0 7px;
    background: color-mix(in srgb, var(--tone, var(--blue)) 16%, var(--card));
    color: color-mix(in srgb, var(--tone, var(--blue)) 70%, var(--ink));
}

/* a switch that shows whether the product is on */
.pm-switch {
    position: relative;
    flex-shrink: 0;
    width: 28px;
    height: 16px;
    border-radius: 999px;
    background: var(--line-2);
}

.pm-switch::after {
    position: absolute;
    top: 2px;
    inset-inline-start: 2px;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: var(--card);
    content: "";
    transition: inset-inline-start 0.15s;
}

.pm-switch.on {
    background: var(--blue);
}

.pm-switch.on::after {
    inset-inline-start: 14px;
}

.pm-product-body {
    display: grid;
    gap: var(--s2);
    padding: 10px;
}

/* the product fields, four to a row on a wide card, the boxes lined up at the bottom */
.pm-pair {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 92px), 1fr));
    align-items: end;
    gap: var(--s2);
}

/* an amount of many digits needs two columns */
.pm-wide {
    grid-column: span 2;
}

.pm-product-body .fld-label {
    font-size: 11px;
}

.pm-intervals {
    display: flex;
}

.pm-intervals .btn {
    flex: 1;
}

input.inp.pm-yield { color: var(--amber-ink); }
input.inp.pm-ecl { color: var(--red-ink); }
input.inp.pm-capped {
    border-color: color-mix(in srgb, var(--amber) 55%, var(--line));
    color: var(--amber-ink);
}

.pm-band-tag {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 34px;
    padding: 0 6px;
    border: 1px solid color-mix(in srgb, var(--tone, var(--line)) 35%, var(--line));
    border-radius: var(--r-sm);
    background: color-mix(in srgb, var(--tone, var(--line)) 8%, var(--card));
    color: color-mix(in srgb, var(--tone, var(--ink)) 70%, var(--ink));
    font-size: 11px;
    font-weight: 700;
}

/* the constraint health */
.pm-meter-block + .pm-meter-block {
    margin-top: var(--s3);
}

.pm-meter-head {
    justify-content: space-between;
    flex-wrap: wrap;
    gap: var(--s2);
    margin-bottom: 4px;
}

.pm-meter,
.pm-bar {
    overflow: hidden;
    height: 6px;
    border-radius: 999px;
    background: var(--surface-3);
}

.pm-meter > span,
.pm-bar > span {
    display: block;
    height: 100%;
    border-radius: 999px;
    background: var(--tone, var(--blue));
    transition: width 0.3s;
}

.pm-amounts {
    justify-content: space-between;
    flex-wrap: wrap;
    gap: var(--s2);
    margin-top: 4px;
}

.pm-calc {
    width: 100%;
    justify-content: center;
}

/* the results */
.pm-empty {
    max-width: none;
}

.pm-loading {
    padding: var(--s6) var(--s4);
    text-align: center;
}

.pm-tiles {
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 140px), 1fr));
}

.pm-tiles > .tile > b {
    font-size: 22px;
}

.tiles > .tile.pm-k4 { --tc: var(--k4); }
.tiles > .tile.pm-k2 { --tc: var(--k2); }
.tiles > .tile.ok { --tc: var(--k3); }
.tiles > .tile.bad { --tc: var(--red); }
.tiles > .tile.bad > b { color: var(--red-ink); }

.pm-warnings {
    display: grid;
    gap: var(--s2);
}

.pm-warnings .note,
.pm-info .note {
    display: flex;
    flex-direction: column;
    gap: 2px;
    margin: 0;
}

.pm-cs {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: var(--s3);
    margin: 0;
    text-align: center;
}

.pm-cs dt {
    color: var(--mute);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.pm-cs dd {
    margin: 2px 0 0;
}

.pm-cs dd.num {
    font-size: 17px;
    font-weight: 700;
}

.pm-tabbar {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: var(--s2);
}

.pm-tabbar .subtabs {
    min-width: 0;
}

/* the allocation: the donut and its legend */
.pm-alloc {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: var(--s5);
    margin-bottom: var(--s4);
}

.pm-donut {
    flex-shrink: 0;
    max-width: 100%;
    margin-inline: auto;
}

.pm-legend {
    display: grid;
    flex: 1 1 260px;
    gap: var(--s2);
    margin: 0;
    padding: 0;
    list-style: none;
}

.pm-legend-head,
.pm-legend-foot {
    justify-content: space-between;
    gap: var(--s2);
}

.pm-legend-head {
    margin-bottom: 3px;
}

.pm-legend-name {
    font-size: 13px;
    font-weight: 600;
}

.pm-legend-foot {
    margin-top: 2px;
}

/* the tables: a product keeps its dot, name and badge on one line */
.pm-prod {
    display: flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
}

/* the total rows keep the colours of their figures */
.pm-results .tw tr.tot td.pos { color: var(--pos); }
.pm-results .tw tr.tot td.neg { color: var(--neg); }
.pm-results .tw tr.tot td.pm-blue { color: var(--blue-ink); }
.pm-results .tw tr.tot td.pm-violet { color: color-mix(in srgb, var(--k4) 70%, var(--ink)); }
.pm-results .tw tr.tot td.pm-cyan { color: color-mix(in srgb, var(--k6) 70%, var(--ink)); }

.pm-sens-table tr.pm-base {
    --row-bg: color-mix(in srgb, var(--blue) 7%, var(--card));
}

.pm-after-table {
    margin-top: var(--s3);
}

/* the drawer */
.pm-info-tabs button:disabled {
    cursor: not-allowed;
    opacity: 0.45;
}

.pm-info {
    display: grid;
    gap: var(--s4);
}

.pm-info-title {
    margin-bottom: var(--s2);
}

.pm-formula {
    padding: 14px;
    border: 1px solid color-mix(in srgb, var(--blue) 25%, var(--line));
    border-radius: var(--r-md);
    background: color-mix(in srgb, var(--blue) 6%, var(--card));
}

.pm-mono {
    margin-bottom: var(--s2);
    padding: 10px 12px;
    border: 1px solid var(--line);
    border-radius: var(--r-sm);
    background: var(--card);
    color: var(--ink);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 12.5px;
    line-height: 1.9;
    direction: ltr;
    text-align: left;
}

.pm-steps {
    display: grid;
    gap: var(--s2);
    margin: 0;
    padding: 0;
    list-style: none;
}

.pm-steps > li {
    display: flex;
    align-items: flex-start;
    gap: var(--s3);
    padding: 12px;
    border: 1px solid var(--line);
    border-radius: var(--r-sm);
    background: var(--surface-2);
}

.pm-step-num {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    border: 1px solid color-mix(in srgb, var(--tone) 40%, var(--line));
    border-radius: 50%;
    background: color-mix(in srgb, var(--tone) 14%, var(--card));
    color: color-mix(in srgb, var(--tone) 70%, var(--ink));
    font-size: 11px;
    font-weight: 800;
}

.pm-band-mults {
    display: grid;
    gap: 4px;
    margin: var(--s2) 0 0;
    padding: 8px 10px;
    border: 1px solid var(--line);
    border-radius: var(--r-sm);
    background: var(--card);
    list-style: none;
}

.pm-band-mults li {
    display: flex;
    justify-content: space-between;
    gap: var(--s2);
}

.pm-assumptions {
    display: grid;
    gap: 4px;
    margin: 4px 0 0;
    padding-inline-start: 18px;
}

.pm-live {
    overflow: hidden;
    border: 1px solid color-mix(in srgb, var(--tone, var(--line)) 30%, var(--line));
    border-radius: var(--r-md);
}

.pm-live-head {
    justify-content: space-between;
    flex-wrap: wrap;
    gap: var(--s2);
    padding: 8px 12px;
    background: color-mix(in srgb, var(--tone, var(--line)) 9%, var(--card));
}

.pm-lines {
    display: grid;
    gap: 5px;
    margin: 0;
    padding: 10px 12px;
}

.pm-lines > div {
    display: flex;
    justify-content: space-between;
    gap: var(--s2);
    font-size: 12.5px;
}

.pm-lines dt {
    color: var(--mute);
}

.pm-lines dd {
    margin: 0;
}

.pm-lines > .pm-sum {
    padding-top: 4px;
    border-top: 1px solid var(--line);
}

.pm-lines > .pm-sum dt {
    color: var(--ink);
    font-weight: 600;
}

.pm-live-foot {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 4px var(--s3);
    margin: 0 12px 12px;
    padding: 8px 10px;
    border: 1px solid color-mix(in srgb, var(--blue) 18%, var(--line));
    border-radius: var(--r-sm);
    background: color-mix(in srgb, var(--blue) 5%, var(--card));
}

.pm-live-life {
    grid-column: 1 / -1;
}
</style>
