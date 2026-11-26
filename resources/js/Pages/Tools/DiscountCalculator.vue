<script setup>
import { ref, computed, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import axios from 'axios'

// ── Form state ────────────────────────────────────────────────────────────────
const form = ref({
    face_value:        '',
    tenor_days:        90,
    cbe_rate:          27.25,
    spread_rate:       3,
    disbursement_date: new Date().toISOString().slice(0, 10),
    funding_mode:      'bridge',
    loans_pct:         80,
    bank_margin:       2,
})

// ── Result state ──────────────────────────────────────────────────────────────
const result    = ref(null)
const loading   = ref(false)
const exporting = ref(false)
const error     = ref(null)

// Active tab for the bottom panel
const activeTab = ref('deferred') // 'deferred' | 'bank'

// ── Computed helpers ──────────────────────────────────────────────────────────
const hasResult      = computed(() => result.value !== null)
const showBankTab    = computed(() => form.value.funding_mode !== 'self')
const hasBankSched   = computed(() => {
    if (!hasResult.value) return false
    const f = result.value.funding
    return (f.mode === 'bridge'    && f.bridge_schedule?.length > 0) ||
           (f.mode === 'overdraft' && f.overdraft_schedule?.length > 0)
})

// Live preview of net disbursement (before full calculate)
const liveNetDisb = computed(() => {
    const fv    = parseFloat(form.value.face_value)
    const tenor = parseInt(form.value.tenor_days)
    const rate  = (parseFloat(form.value.cbe_rate) + parseFloat(form.value.spread_rate)) / 100
    if (!fv || fv <= 0 || !tenor || !rate) return null
    return fv / (1 + rate * tenor / 360)
})
const liveDiscountFee = computed(() => {
    if (!liveNetDisb.value) return null
    return parseFloat(form.value.face_value) - liveNetDisb.value
})
const liveClientRate = computed(() => {
    return (parseFloat(form.value.cbe_rate || 0) + parseFloat(form.value.spread_rate || 0)).toFixed(4)
})

// ── Format helpers ────────────────────────────────────────────────────────────
function fmt(val, decimals = 0) {
    if (val === null || val === undefined || isNaN(val)) return '—'
    return Number(val).toLocaleString('en-US', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    })
}
function fmtPct(val) {
    if (val === null || val === undefined) return '—'
    return Number(val).toFixed(4) + '%'
}

// ── Calculate ─────────────────────────────────────────────────────────────────
async function calculate() {
    error.value  = null
    result.value = null
    loading.value = true
    try {
        const { data } = await axios.post(route('discount-calculator.calculate'), {
            ...form.value,
        })
        result.value = data
        // Auto-show bank tab if we have bank data
        if (hasBankSched.value && showBankTab.value) {
            activeTab.value = 'bank'
        } else {
            activeTab.value = 'deferred'
        }
    } catch (e) {
        error.value = e.response?.data?.message
            || Object.values(e.response?.data?.errors ?? {}).flat().join(' | ')
            || 'Calculation failed. Please check your inputs.'
    } finally {
        loading.value = false
    }
}

// ── Export ────────────────────────────────────────────────────────────────────
async function exportXlsx() {
    exporting.value = true
    try {
        const response = await axios.post(
            route('discount-calculator.export'),
            { ...form.value },
            { responseType: 'blob' }
        )
        const url  = URL.createObjectURL(new Blob([response.data]))
        const link = document.createElement('a')
        link.href  = url
        link.download = 'DiscountCalculator_' + new Date().toISOString().slice(0,10) + '.xlsx'
        link.click()
        URL.revokeObjectURL(url)
    } catch (e) {
        alert('Export failed. Please calculate first.')
    } finally {
        exporting.value = false
    }
}

// ── Reset ─────────────────────────────────────────────────────────────────────
function reset() {
    form.value = {
        face_value: '', tenor_days: 90, cbe_rate: 27.25, spread_rate: 3,
        disbursement_date: new Date().toISOString().slice(0, 10),
        funding_mode: 'bridge', loans_pct: 80, bank_margin: 2,
    }
    result.value = null
    error.value  = null
}
</script>

<template>
    <Head title="Discount Calculator — FinVero" />

    <ZaveroLayout legacy>
        <div class="min-h-screen py-8 px-4 md:px-8" style="background-color: var(--bg);">

            <!-- ══ PAGE HEADER ══════════════════════════════════════════════ -->
            <div class="max-w-7xl mx-auto mb-8">
                <div class="flex items-center justify-between flex-wrap gap-4">
                    <div class="flex items-center gap-3">
                        <!-- Icon -->
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0"
                             style="background: linear-gradient(135deg, var(--blue-soft) 0%, var(--blue-soft) 100%); border: 1px solid var(--line);">
                            <svg class="w-5 h-5 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M7 7h.01M17 17h.01M6.5 17.5l11-11M12 3a9 9 0 100 18A9 9 0 0012 3z"/>
                            </svg>
                        </div>
                        <div>
                            <h1 class="text-xl font-bold" style="color: var(--fv-text);">Discount Calculator</h1>
                            <p class="text-xs mt-0.5" style="color: var(--fv-muted);">
                                Invoice discounting — net disbursement, deferred revenue & bank funding
                            </p>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center gap-2">
                        <button v-if="hasResult" @click="exportXlsx" :disabled="exporting"
                            class="fv-btn-secondary flex items-center gap-2 text-sm px-4 py-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                            </svg>
                            {{ exporting ? 'Exporting…' : 'Export XLSX' }}
                        </button>
                        <button @click="reset" class="fv-btn-ghost flex items-center gap-2 text-sm px-4 py-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            Reset
                        </button>
                    </div>
                </div>
            </div>

            <!-- ══ MAIN GRID ════════════════════════════════════════════════ -->
            <div class="max-w-7xl mx-auto grid grid-cols-1 xl:grid-cols-3 gap-6">

                <!-- ── LEFT COLUMN: Inputs ─────────────────────────────── -->
                <div class="xl:col-span-1 space-y-4">

                    <!-- Invoice Parameters -->
                    <div class="fv-card">
                        <div class="fv-card-header">
                            <span class="fv-section-dot bg-blue-500"></span>
                            Invoice Parameters
                        </div>
                        <div class="fv-card-body space-y-4">

                            <!-- Face Value -->
                            <div>
                                <label class="fv-label">Face Value (Invoice Amount)</label>
                                <input v-model="form.face_value" type="number" class="fv-input" />
                            </div>

                            <!-- Tenor -->
                            <div>
                                <label class="fv-label">Tenor (Days)</label>
                                <input v-model="form.tenor_days" type="number" min="1" max="3650"
                                    class="fv-input" />
                                <p class="text-xs mt-1" style="color: var(--fv-text-muted);">
                                    ≈ {{ Math.ceil(form.tenor_days / 30) }} month(s)
                                </p>
                            </div>

                            <!-- Disbursement Date -->
                            <div>
                                <label class="fv-label">Disbursement Date</label>
                                <input v-model="form.disbursement_date" type="date"
                                    class="fv-input" />
                            </div>

                        </div>
                    </div>

                    <!-- Rate Structure -->
                    <div class="fv-card">
                        <div class="fv-card-header">
                            <span class="fv-section-dot bg-indigo-400"></span>
                            Rate Structure
                        </div>
                        <div class="fv-card-body space-y-4">

                            <!-- CBE Rate -->
                            <div>
                                <label class="fv-label">CBE Corridor Rate (%)</label>
                                <input v-model="form.cbe_rate" type="number" step="0.25" min="0"
                                    class="fv-input" />
                            </div>

                            <!-- Spread -->
                            <div>
                                <label class="fv-label">Spread / Margin (%)</label>
                                <input v-model="form.spread_rate" type="number" step="0.25" min="0"
                                    class="fv-input" />
                            </div>

                            <!-- Live client rate pill -->
                            <div class="flex items-center justify-between rounded-lg px-3 py-2.5"
                                 style="background: rgba(59,130,246,0.08); border: 1px solid rgba(59,130,246,0.2);">
                                <span class="text-xs font-medium" style="color: var(--fv-muted);">Client Rate (CBE + Spread)</span>
                                <span class="text-sm font-bold" style="color: var(--blue-ink);">{{ liveClientRate }}%</span>
                            </div>

                        </div>
                    </div>

                    <!-- Funding Structure -->
                    <div class="fv-card">
                        <div class="fv-card-header">
                            <span class="fv-section-dot bg-emerald-400"></span>
                            Funding Structure
                        </div>
                        <div class="fv-card-body space-y-4">

                            <!-- Funding Mode -->
                            <div>
                                <label class="fv-label">Funding Mode</label>
                                <div class="grid grid-cols-3 gap-2 mt-1">
                                    <button v-for="m in [{v:'bridge',l:'Bridge'},{v:'overdraft',l:'Overdraft'},{v:'self',l:'Self'}]"
                                        :key="m.v"
                                        @click="form.funding_mode = m.v"
                                        :class="['fv-mode-btn', form.funding_mode === m.v ? 'fv-mode-active' : '']">
                                        {{ m.l }}
                                    </button>
                                </div>
                                <p class="text-xs mt-2" style="color: var(--fv-muted);">
                                    <template v-if="form.funding_mode === 'bridge'">Variable amortising bank loan matching invoice tenor.</template>
                                    <template v-else-if="form.funding_mode === 'overdraft'">Revolving credit: interest on full balance each month.</template>
                                    <template v-else>No bank funding — 100% equity financed.</template>
                                </p>
                            </div>

                            <template v-if="form.funding_mode !== 'self'">
                                <!-- Loans % -->
                                <div>
                                    <label class="fv-label">Bank Funding % (of Net Disbursement)</label>
                                    <input v-model="form.loans_pct" type="number" step="1" min="0" max="100"
                                        class="fv-input" />
                                </div>

                                <!-- Bank Margin -->
                                <div>
                                    <label class="fv-label">Bank Margin (% above CBE)</label>
                                    <input v-model="form.bank_margin" type="number" step="0.25" min="0"
                                        class="fv-input" />
                                </div>
                            </template>

                        </div>
                    </div>

                    <!-- Calculate button -->
                    <button @click="calculate" :disabled="loading || !form.face_value"
                        class="w-full fv-btn-primary flex items-center justify-center gap-2 py-3 text-sm font-normal">
                        <svg v-if="loading" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 11h.01M12 11h.01M15 11h.01M4 19h16a2 2 0 002-2V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                        </svg>
                        {{ loading ? 'Calculating…' : 'Calculate' }}
                        <span v-if="!loading" class="ml-1 opacity-60">›</span>
                    </button>

                    <!-- Error -->
                    <div v-if="error" class="rounded-lg px-4 py-3 text-sm"
                         style="background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.3); color: var(--red-ink);">
                        {{ error }}
                    </div>

                </div>

                <!-- ── RIGHT COLUMNS: Results ───────────────────────────── -->
                <div class="xl:col-span-2 space-y-6">

                    <!-- Live Preview (before calculate) -->
                    <div v-if="!hasResult && liveNetDisb"
                         class="fv-card border-dashed"
                         style="border-color: rgba(59,130,246,0.3);">
                        <div class="fv-card-header" style="color: var(--blue-ink);">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                            </svg>
                            Live Preview
                        </div>
                        <div class="fv-card-body">
                            <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                                <div class="fv-stat-cell">
                                    <span class="fv-stat-label">Net Disbursement</span>
                                    <span class="fv-stat-value text-blue-300">{{ fmt(liveNetDisb) }}</span>
                                </div>
                                <div class="fv-stat-cell">
                                    <span class="fv-stat-label">Discount Fee</span>
                                    <span class="fv-stat-value text-amber-300">{{ fmt(liveDiscountFee) }}</span>
                                </div>
                                <div class="fv-stat-cell">
                                    <span class="fv-stat-label">Client Rate</span>
                                    <span class="fv-stat-value text-indigo-300">{{ liveClientRate }}%</span>
                                </div>
                            </div>
                            <p class="text-xs mt-3 text-center" style="color: var(--fv-muted);">
                                Click <strong>Calculate</strong> for full deferred revenue schedule & bank funding breakdown
                            </p>
                        </div>
                    </div>

                    <!-- ── RESULTS ─────────────────────────────────────── -->
                    <template v-if="hasResult">

                        <!-- Summary KPI Cards -->
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <div class="fv-kpi-card ">
                                <span class="fv-kpi-label">Net Disbursement</span>
                                <span class="fv-kpi-value ">{{ fmt(result.invoice.net_disbursement) }}</span>
                                <span class="fv-kpi-sub">{{ fmt(result.invoice.face_value) }} face value</span>
                            </div>
                            <div class="fv-kpi-card border-amber-500/30">
                                <span class="fv-kpi-label">Discount Fee</span>
                                <span class="fv-kpi-value text-amber-300">{{ fmt(result.invoice.discount_fee) }}</span>
                                <span class="fv-kpi-sub">{{ fmt(result.invoice.monthly_amort) }}/month amort.</span>
                            </div>
                            <div class="fv-kpi-card border-indigo-500/30">
                                <span class="fv-kpi-label">Client Rate</span>
                                <span class="fv-kpi-value ">{{ fmtPct(result.invoice.client_rate_pct) }}</span>
                                <span class="fv-kpi-sub">Eff. Annual: {{ fmtPct(result.invoice.effective_annual) }}</span>
                            </div>
                            <div class="fv-kpi-card"
                                 :class="result.funding.net_income >= 0 ? 'border-emerald-500/30' : 'border-rose-500/30'">
                                <span class="fv-kpi-label">Net Income (Spread)</span>
                                <span class="fv-kpi-value"
                                      :class="result.funding.net_income >= 0 ? 'text-emerald-300' : 'text-rose-400'">
                                    {{ fmt(result.funding.net_income) }}
                                </span>
                                <span class="fv-kpi-sub">
                                    Bank cost: {{ fmt(result.funding.total_bank_interest) }}
                                </span>
                            </div>
                        </div>

                        <!-- Invoice Details Card -->
                        <div class="fv-card">
                            <div class="fv-card-header">
                                <span class="fv-section-dot bg-blue-400"></span>
                                Invoice Details
                            </div>
                            <div class="fv-card-body">
                                <div class="grid grid-cols-2 md:grid-cols-3 gap-x-8 gap-y-3">
                                    <div class="fv-detail-row">
                                        <span class="fv-detail-label">Disbursement Date</span>
                                        <span class="fv-detail-value">{{ result.invoice.disbursement_date }}</span>
                                    </div>
                                    <div class="fv-detail-row">
                                        <span class="fv-detail-label">Maturity Date</span>
                                        <span class="fv-detail-value">{{ result.invoice.maturity_date }}</span>
                                    </div>
                                    <div class="fv-detail-row">
                                        <span class="fv-detail-label">Tenor (Days)</span>
                                        <span class="fv-detail-value">{{ result.invoice.tenor_days }} days</span>
                                    </div>
                                    <div class="fv-detail-row">
                                        <span class="fv-detail-label">Term (Months)</span>
                                        <span class="fv-detail-value">{{ result.invoice.term_months }}</span>
                                    </div>
                                    <div class="fv-detail-row">
                                        <span class="fv-detail-label">CBE Rate</span>
                                        <span class="fv-detail-value">{{ fmtPct(result.invoice.cbe_rate_pct) }}</span>
                                    </div>
                                    <div class="fv-detail-row">
                                        <span class="fv-detail-label">Spread</span>
                                        <span class="fv-detail-value">{{ fmtPct(result.invoice.spread_rate_pct) }}</span>
                                    </div>
                                    <div class="fv-detail-row">
                                        <span class="fv-detail-label">Face Value</span>
                                        <span class="fv-detail-value font-normal" style="color: var(--fv-text);">{{ fmt(result.invoice.face_value) }}</span>
                                    </div>
                                    <div class="fv-detail-row">
                                        <span class="fv-detail-label">Net Disbursed</span>
                                        <span class="fv-detail-value font-normal text-blue-300">{{ fmt(result.invoice.net_disbursement) }}</span>
                                    </div>
                                    <div class="fv-detail-row">
                                        <span class="fv-detail-label">Discount Fee</span>
                                        <span class="fv-detail-value font-normal text-amber-300">{{ fmt(result.invoice.discount_fee) }}</span>
                                    </div>
                                </div>

                                <!-- Funding summary bar -->
                                <div v-if="result.funding.mode !== 'self'"
                                     class="mt-4 rounded-lg px-4 py-3 grid grid-cols-2 md:grid-cols-4 gap-4"
                                     style="background: color-mix(in srgb, var(--blue-soft) 60%, transparent); border: 1px solid var(--fv-border);">
                                    <div>
                                        <p class="text-xs mb-1" style="color: var(--fv-muted);">Funding Mode</p>
                                        <p class="text-sm font-bold uppercase"
                                           :class="result.funding.mode === 'bridge' ? 'text-emerald-400' : 'text-orange-400'">
                                            {{ result.funding.mode }}
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-xs mb-1" style="color: var(--fv-muted);">Bank Principal</p>
                                        <p class="text-sm font-normal" style="color: var(--fv-text);">{{ fmt(result.funding.bank_principal) }}</p>
                                    </div>
                                    <div>
                                        <p class="text-xs mb-1" style="color: var(--fv-muted);">Bank Rate</p>
                                        <p class="text-sm font-normal" style="color: var(--fv-text);">{{ fmtPct(result.funding.bank_rate_pct) }}</p>
                                    </div>
                                    <div>
                                        <p class="text-xs mb-1" style="color: var(--fv-muted);">Total Bank Interest</p>
                                        <p class="text-sm font-normal text-rose-400">{{ fmt(result.funding.total_bank_interest) }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Tabs: Deferred Revenue | Bank Schedule -->
                        <div class="fv-card">
                            <div class="fv-card-header gap-0 p-0 border-b" style="border-color: var(--fv-border);">
                                <button @click="activeTab = 'deferred'"
                                    :class="['fv-tab', activeTab === 'deferred' ? 'fv-tab-active' : '']">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                                    </svg>
                                    Deferred Revenue Schedule
                                </button>
                                <button v-if="showBankTab" @click="activeTab = 'bank'"
                                    :class="['fv-tab', activeTab === 'bank' ? 'fv-tab-active' : '']">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                            d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                                    </svg>
                                    {{ result.funding.mode === 'bridge' ? 'Bridge Schedule' : 'Overdraft Schedule' }}
                                </button>
                            </div>

                            <!-- Deferred Revenue Table -->
                            <div v-if="activeTab === 'deferred'" class="overflow-x-auto">
                                <table class="fv-table w-full">
                                    <thead>
                                        <tr>
                                            <th>Period</th>
                                            <th>Month</th>
                                            <th>Days</th>
                                            <th class="text-right">Fee Recognised</th>
                                            <th class="text-right">Deferred Balance</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="row in result.deferred_schedule" :key="row.period">
                                            <td class="text-center">{{ row.period }}</td>
                                            <td>{{ row.month }}</td>
                                            <td class="text-center">{{ row.days }}</td>
                                            <td class="text-right text-amber-300 font-medium">{{ fmt(row.recognised) }}</td>
                                            <td class="text-right" :class="row.deferred_balance > 0 ? 'text-blue-300' : 'text-emerald-400'">
                                                {{ fmt(row.deferred_balance) }}
                                            </td>
                                        </tr>
                                    </tbody>
                                    <tfoot>
                                        <tr style="background: rgba(59,130,246,0.08); border-top: 2px solid rgba(59,130,246,0.2);">
                                            <td colspan="3" class="text-right font-bold text-xs pr-4" style="color: var(--fv-muted);">Total Recognised</td>
                                            <td class="text-right font-bold text-amber-300">
                                                {{ fmt(result.deferred_schedule.reduce((s,r) => s + r.recognised, 0)) }}
                                            </td>
                                            <td></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>

                            <!-- Bank Bridge Schedule -->
                            <div v-if="activeTab === 'bank' && result.funding.mode === 'bridge'" class="overflow-x-auto">
                                <table class="fv-table w-full">
                                    <thead>
                                        <tr>
                                            <th>Period</th>
                                            <th>Date</th>
                                            <th>Days</th>
                                            <th class="text-right">Opening Bal</th>
                                            <th class="text-right">Interest</th>
                                            <th class="text-right">Installment</th>
                                            <th class="text-right">Principal</th>
                                            <th class="text-right">Closing Bal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(row, idx) in result.funding.bridge_schedule" :key="idx"
                                            :class="row.row_type === 'disbursement' ? 'fv-row-disb' : ''">
                                            <td class="text-center">{{ row.period ?? '—' }}</td>
                                            <td class="text-xs">{{ row.date ?? row.period_end ?? '—' }}</td>
                                            <td class="text-center">{{ row.days ?? row.days_in_period ?? '—' }}</td>
                                            <td class="text-right">{{ fmt(row.opening_balance ?? 0) }}</td>
                                            <td class="text-right text-rose-300">{{ fmt(row.interest ?? 0) }}</td>
                                            <td class="text-right">{{ fmt(row.installment ?? 0) }}</td>
                                            <td class="text-right text-amber-300">{{ fmt(row.principal ?? 0) }}</td>
                                            <td class="text-right text-blue-300">{{ fmt(row.closing_balance ?? 0) }}</td>
                                        </tr>
                                    </tbody>
                                    <tfoot>
                                        <tr style="background: rgba(16,185,129,0.06); border-top: 2px solid rgba(16,185,129,0.2);">
                                            <td colspan="4" class="text-right font-bold text-xs pr-4" style="color: var(--fv-muted);">Total Bank Interest</td>
                                            <td class="text-right font-bold text-rose-300">
                                                {{ fmt(result.funding.total_bank_interest) }}
                                            </td>
                                            <td colspan="3"></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>

                            <!-- Overdraft Schedule -->
                            <div v-if="activeTab === 'bank' && result.funding.mode === 'overdraft'" class="overflow-x-auto">
                                <table class="fv-table w-full">
                                    <thead>
                                        <tr>
                                            <th>Period</th>
                                            <th>Month</th>
                                            <th class="text-right">Balance</th>
                                            <th>Days</th>
                                            <th class="text-right">Monthly Interest</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="row in result.funding.overdraft_schedule" :key="row.period">
                                            <td class="text-center">{{ row.period }}</td>
                                            <td>{{ row.month }}</td>
                                            <td class="text-right">{{ fmt(row.balance) }}</td>
                                            <td class="text-center">{{ row.days }}</td>
                                            <td class="text-right text-rose-300 font-medium">{{ fmt(row.interest) }}</td>
                                        </tr>
                                    </tbody>
                                    <tfoot>
                                        <tr style="background: rgba(239,68,68,0.06); border-top: 2px solid rgba(239,68,68,0.2);">
                                            <td colspan="4" class="text-right font-bold text-xs pr-4" style="color: var(--fv-muted);">Total Overdraft Interest</td>
                                            <td class="text-right font-bold text-rose-300">
                                                {{ fmt(result.funding.total_bank_interest) }}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>

                        </div><!-- /tabs card -->

                    </template><!-- /hasResult -->

                    <!-- Empty state -->
                    <div v-if="!hasResult && !liveNetDisb"
                         class="fv-card flex flex-col items-center justify-center py-16 text-center">
                        <div class="w-16 h-16 rounded-2xl flex items-center justify-center mb-4"
                             style="background: rgba(59,130,246,0.08); border: 1px solid rgba(59,130,246,0.15);">
                            <svg class="w-8 h-8 text-blue-500 opacity-60" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                    d="M7 7h.01M17 17h.01M6.5 17.5l11-11M12 3a9 9 0 100 18A9 9 0 0012 3z"/>
                            </svg>
                        </div>
                        <p class="text-sm font-medium mb-1" style="color: var(--fv-text);">Enter invoice details to begin</p>
                        <p class="text-xs max-w-xs" style="color: var(--fv-muted);">
                            Fill in the face value, tenor, rates and funding structure on the left, then click Calculate.
                        </p>
                    </div>

                </div><!-- /right column -->
            </div><!-- /grid -->
        </div>
    </ZaveroLayout>
</template>

<style scoped>
/* ── Cards ─────────────────────────────────────────────────────────────── */
.fv-card {
    border-radius: 0.75rem;
    background-color: var(--fv-card, var(--blue-soft));
    border: 1px solid var(--line);
    overflow: hidden;
}
.fv-card-header {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.75rem 1rem;
    font-size: 0.8125rem;
    font-weight: 700;
    letter-spacing: 0.01em;
    color: var(--fv-text, var(--ink));
    border-bottom: 1px solid var(--fv-border, var(--line));
    background-color: color-mix(in srgb, var(--bg) 30%, transparent);
}
.fv-card-body {
    padding: 1rem;
}
.fv-section-dot {
    width: 6px; height: 6px; border-radius: 9999px; flex-shrink: 0;
}

/* ── Inputs ─────────────────────────────────────────────────────────────── */
.fv-label {
    display: block;
    font-size: 0.75rem;
    font-weight: 600;
    margin-bottom: 0.35rem;
    color: var(--ink);
}
.fv-input {
    width: 100%;
    background-color: var(--field);
    border: 1px solid  #4e7fd4;
    border-radius: 0.5rem;
    padding: 0.5rem 0.75rem;
    font-size: 0.875rem;
    color: var(--ink);
    outline: none;
    transition: border-color 0.15s;
}
.fv-input:focus { border-color: #3B82F6; }
.fv-input[type="date"]::-webkit-calendar-picker-indicator { filter: invert(0.6); }

/* ── Funding mode toggle ────────────────────────────────────────────────── */
.fv-mode-btn {
    padding: 0.4rem 0;
    font-size: 0.75rem;
    font-weight: 600;
    border-radius: 0.4rem;
    border: 1px solid var(--fv-border, var(--line));
    background: var(--fv-input, var(--field));
    color: var(--fv-muted, var(--blue-ink));
    cursor: pointer;
    transition: all 0.15s;
}
.fv-mode-btn:hover { border-color: #3B82F6; color: var(--blue-ink); }
.fv-mode-active {
    background: rgba(59,130,246,0.15) !important;
    border-color: #3B82F6 !important;
    color: var(--blue-ink) !important;
}

/* ── Buttons ────────────────────────────────────────────────────────────── */
.fv-btn-primary {
    background-color: var(--card);
    border: 1px solid #6366f1;
    color: color-mix(in srgb, var(--cyan) 72%, var(--ink));
    border-radius: 0.6rem;
    cursor: pointer;
    transition: all 0.15s;
}
.fv-btn-primary:hover:not(:disabled) { background-color: #1e4080; border-color: #818cf8; color: var(--blue-ink); }
.fv-btn-primary:disabled { opacity: 0.5; cursor: not-allowed; }

.fv-btn-secondary {
    background-color: rgba(16,185,129,0.1);
    border: 1px solid rgba(16,185,129,0.3);
    color: var(--green-ink);
    border-radius: 0.6rem;
    cursor: pointer;
    transition: all 0.15s;
}
.fv-btn-secondary:hover:not(:disabled) { background-color: rgba(16,185,129,0.2); }
.fv-btn-secondary:disabled { opacity: 0.5; cursor: not-allowed; }

.fv-btn-ghost {
    background: transparent;
    border: 1px solid var(--fv-border, var(--line));
    color: var(--fv-muted, var(--blue-ink));
    border-radius: 0.6rem;
    cursor: pointer;
    transition: all 0.15s;
}
.fv-btn-ghost:hover { border-color: #7fa8c9; color: var(--fv-text); }

/* ── KPI Cards ──────────────────────────────────────────────────────────── */
.fv-kpi-card {
    border-radius: 0.75rem;
    padding: 0.875rem 1rem;
    background-color: var(--card);
    border: 1px solid var(--line);
    display: flex; flex-direction: column; gap: 0.25rem;
}
.fv-kpi-label {
    font-size: 0.7rem;
    font-weight: 400;
    color: var(--green-ink);
    text-transform: uppercase;
    letter-spacing: 0.04em;
}
.fv-kpi-value {
    font-size: 1.125rem;
    font-weight: 400;
    color: var(--ink);
    line-height: 1.2;
}
.fv-kpi-sub {
    font-size: 0.68rem;
    color:  var(--blue-ink);
}

/* ── Stat cells ─────────────────────────────────────────────────────────── */
.fv-stat-cell {
    display: flex; flex-direction: column; gap: 0.2rem;
    padding: 0.75rem; border-radius: 0.5rem;
    background: color-mix(in srgb, var(--bg) 50%, transparent); border: 1px solid var(--fv-border);
}
.fv-stat-label {
    font-size: 0.68rem; font-weight: 600;
    color: var(--fv-muted); text-transform: uppercase; letter-spacing: 0.04em;
}
.fv-stat-value {
    font-size: 1rem; font-weight: 700; color: var(--fv-text);
}

/* ── Detail rows ────────────────────────────────────────────────────────── */
.fv-detail-row {
    display: flex; flex-direction: column; gap: 0.2rem;
}
.fv-detail-label {
    font-size: 0.7rem; color: var(--fv-muted); font-weight: 500;
}
.fv-detail-value {
    font-size: 0.8125rem; color: var(--fv-text); font-weight: 500;
}

/* ── Tabs ───────────────────────────────────────────────────────────────── */
.fv-tab {
    display: inline-flex; align-items: center; gap: 0.4rem;
    padding: 0.625rem 1rem;
    font-size: 0.75rem; font-weight: 600;
    color: var(--fv-muted); background: transparent; border: none;
    border-bottom: 2px solid transparent;
    cursor: pointer; transition: all 0.15s;
}
.fv-tab:hover { color: var(--fv-text); }
.fv-tab-active {
    color: var(--blue-ink) !important;
    border-bottom-color: #3B82F6 !important;
}

/* ── Table ──────────────────────────────────────────────────────────────── */
.fv-table {
    font-size: 0.75rem;
    border-collapse: collapse;
    width: 100%;
}
.fv-table th {
    padding: 0.5rem 0.75rem;
    text-align: left;
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--fv-muted);
    background-color: color-mix(in srgb, var(--bg) 50%, transparent);
    border-bottom: 1px solid var(--fv-border, var(--line));
    white-space: nowrap;
}
.fv-table td {
    padding: 0.45rem 0.75rem;
    color: var(--fv-text, var(--ink));
    border-bottom: 1px solid color-mix(in srgb, var(--line) 30%, transparent);
    white-space: nowrap;
}
.fv-table tbody tr:hover td {
    background-color: rgba(59,130,246,0.04);
}
.fv-table tfoot td {
    padding: 0.5rem 0.75rem;
    font-size: 0.75rem;
}
.fv-row-disb td {
    background-color: rgba(16,185,129,0.06) !important;
    color: var(--green-ink) !important;
    font-style: italic;
}
</style>