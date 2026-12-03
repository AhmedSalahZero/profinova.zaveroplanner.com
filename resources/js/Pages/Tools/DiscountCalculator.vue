<script setup>
import { ref, computed, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import axios from 'axios'
import { tx } from '@/i18n/tx'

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
            || tx('Calculation failed. Please check your inputs.')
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
        alert(tx('Export failed. Please calculate first.'))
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
    <Head :title="tx('Discount Calculator')" />

    <ZaveroLayout accent="blue">

        <div class="pagehead">
            <div>
                <p class="eyebrow">{{ tx('Tools') }}</p>
                <h2>{{ tx('Discount Calculator') }}</h2>
                <p class="lead mb0">{{ tx('Invoice discounting — net disbursement, deferred revenue & bank funding') }}</p>
            </div>
            <div class="actions">
                <button v-if="hasResult" type="button" class="btn btn-line" :disabled="exporting" @click="exportXlsx">{{ exporting ? tx('Exporting…') : tx('Export XLSX') }}</button>
                <button type="button" class="btn btn-line" @click="reset">{{ tx('Reset') }}</button>
            </div>
        </div>

        <div class="dc-grid">

            <!-- ══ the inputs ══ -->
            <div class="dc-inputs">

                <section class="card">
                    <h3>{{ tx('Invoice Parameters') }}</h3>
                    <div class="dc-fields">
                        <div class="fld">
                            <label class="fld-label" for="dc-face">{{ tx('Face Value (Invoice Amount)') }}</label>
                            <input id="dc-face" v-model="form.face_value" type="number" class="inp" />
                        </div>
                        <div class="fld">
                            <label class="fld-label" for="dc-tenor">{{ tx('Tenor (Days)') }}</label>
                            <input id="dc-tenor" v-model="form.tenor_days" type="number" min="1" max="3650" class="inp" aria-describedby="dc-tenor-months" />
                            <p id="dc-tenor-months" class="mute small mb0">{{ tx('≈ {ceil} month(s)', { ceil: Math.ceil(form.tenor_days / 30) }) }}</p>
                        </div>
                        <div class="fld">
                            <label class="fld-label" for="dc-date">{{ tx('Disbursement Date') }}</label>
                            <input id="dc-date" v-model="form.disbursement_date" type="date" class="inp" />
                        </div>
                    </div>
                </section>

                <section class="card">
                    <h3>{{ tx('Rate Structure') }}</h3>
                    <div class="dc-fields">
                        <div class="fld">
                            <label class="fld-label" for="dc-cbe">{{ tx('CBE Corridor Rate (%)') }}</label>
                            <input id="dc-cbe" v-model="form.cbe_rate" type="number" step="0.25" min="0" class="inp" />
                        </div>
                        <div class="fld">
                            <label class="fld-label" for="dc-spread">{{ tx('Spread / Margin (%)') }}</label>
                            <input id="dc-spread" v-model="form.spread_rate" type="number" step="0.25" min="0" class="inp" />
                        </div>
                        <div class="row dc-rate">
                            <span class="small mute">{{ tx('Client Rate (CBE + Spread)') }}</span>
                            <b class="num">{{ liveClientRate }}%</b>
                        </div>
                    </div>
                </section>

                <section class="card">
                    <h3>{{ tx('Funding Structure') }}</h3>
                    <div class="dc-fields">
                        <div class="fld">
                            <span id="dc-mode-label" class="fld-label">{{ tx('Funding Mode') }}</span>
                            <div class="seg dc-modes" role="group" aria-labelledby="dc-mode-label">
                                <button v-for="m in [{v:'bridge',l:'Bridge'},{v:'overdraft',l:'Overdraft'},{v:'self',l:'Self'}]" :key="m.v" type="button" class="btn sm" :class="{ 'btn-line': form.funding_mode !== m.v }" :aria-pressed="String(form.funding_mode === m.v)" @click="form.funding_mode = m.v">{{ m.l }}</button>
                            </div>
                            <p class="mute small mb0">
                                <template v-if="form.funding_mode === 'bridge'">{{ tx('Variable amortising bank loan matching invoice tenor.') }}</template>
                                <template v-else-if="form.funding_mode === 'overdraft'">{{ tx('Revolving credit: interest on full balance each month.') }}</template>
                                <template v-else>{{ tx('No bank funding — 100% equity financed.') }}</template>
                            </p>
                        </div>
                        <template v-if="form.funding_mode !== 'self'">
                            <div class="fld">
                                <label class="fld-label" for="dc-loans">{{ tx('Bank Funding % (of Net Disbursement)') }}</label>
                                <input id="dc-loans" v-model="form.loans_pct" type="number" step="1" min="0" max="100" class="inp" />
                            </div>
                            <div class="fld">
                                <label class="fld-label" for="dc-margin">{{ tx('Bank Margin (% above CBE)') }}</label>
                                <input id="dc-margin" v-model="form.bank_margin" type="number" step="0.25" min="0" class="inp" />
                            </div>
                        </template>
                    </div>
                </section>

                <button type="button" class="btn dc-calc" :disabled="loading || !form.face_value" @click="calculate">{{ loading ? tx('Calculating…') : tx('Calculate') }}<span v-if="!loading" aria-hidden="true"> ›</span></button>

                <p v-if="error" class="note bad mb0">{{ error }}</p>

            </div>

            <!-- ══ the results ══ -->
            <div class="dc-results">

                <!-- the live preview, before a calculation -->
                <section v-if="!hasResult && liveNetDisb" class="card dc-preview">
                    <h3>{{ tx('Live Preview') }}</h3>
                    <div class="tiles dc-tiles">
                        <div class="tile">
                            <span>{{ tx('Net Disbursement') }}</span>
                            <b>{{ fmt(liveNetDisb) }}</b>
                        </div>
                        <div class="tile">
                            <span>{{ tx('Discount Fee') }}</span>
                            <b>{{ fmt(liveDiscountFee) }}</b>
                        </div>
                        <div class="tile dc-k4">
                            <span>{{ tx('Client Rate') }}</span>
                            <b>{{ liveClientRate }}%</b>
                        </div>
                    </div>
                    <p class="mute small mb0 tc">{{ tx('Click') }} <strong>{{ tx('Calculate') }}</strong> {{ tx('for full deferred revenue schedule & bank funding breakdown') }}</p>
                </section>

                <template v-if="hasResult">

                    <div class="tiles dc-tiles">
                        <div class="tile">
                            <span>{{ tx('Net Disbursement') }}</span>
                            <b>{{ fmt(result.invoice.net_disbursement) }}</b>
                            <span>{{ tx('{fmt} face value', { fmt: fmt(result.invoice.face_value) }) }}</span>
                        </div>
                        <div class="tile">
                            <span>{{ tx('Discount Fee') }}</span>
                            <b>{{ fmt(result.invoice.discount_fee) }}</b>
                            <span>{{ tx('{fmt}/month amort.', { fmt: fmt(result.invoice.monthly_amort) }) }}</span>
                        </div>
                        <div class="tile dc-k4">
                            <span>{{ tx('Client Rate') }}</span>
                            <b>{{ fmtPct(result.invoice.client_rate_pct) }}</b>
                            <span>{{ tx('Eff. Annual: {fmtPct}', { fmtPct: fmtPct(result.invoice.effective_annual) }) }}</span>
                        </div>
                        <div class="tile" :class="result.funding.net_income >= 0 ? 'ok' : 'bad'">
                            <span>{{ tx('Net Income (Spread)') }}</span>
                            <b>{{ fmt(result.funding.net_income) }}</b>
                            <span>{{ tx('Bank cost: {fmt}', { fmt: fmt(result.funding.total_bank_interest) }) }}</span>
                        </div>
                    </div>

                    <section class="card">
                        <h3>{{ tx('Invoice Details') }}</h3>
                        <dl class="dc-details">
                            <div><dt>{{ tx('Disbursement Date') }}</dt><dd class="num">{{ result.invoice.disbursement_date }}</dd></div>
                            <div><dt>{{ tx('Maturity Date') }}</dt><dd class="num">{{ result.invoice.maturity_date }}</dd></div>
                            <div><dt>{{ tx('Tenor (Days)') }}</dt><dd class="num">{{ tx('{tenor_days} days', { tenor_days: result.invoice.tenor_days }) }}</dd></div>
                            <div><dt>{{ tx('Term (Months)') }}</dt><dd class="num">{{ result.invoice.term_months }}</dd></div>
                            <div><dt>{{ tx('CBE Rate') }}</dt><dd class="num">{{ fmtPct(result.invoice.cbe_rate_pct) }}</dd></div>
                            <div><dt>{{ tx('Spread') }}</dt><dd class="num">{{ fmtPct(result.invoice.spread_rate_pct) }}</dd></div>
                            <div><dt>{{ tx('Face Value') }}</dt><dd class="num dc-strong">{{ fmt(result.invoice.face_value) }}</dd></div>
                            <div><dt>{{ tx('Net Disbursed') }}</dt><dd class="num dc-blue">{{ fmt(result.invoice.net_disbursement) }}</dd></div>
                            <div><dt>{{ tx('Discount Fee') }}</dt><dd class="num t-amber">{{ fmt(result.invoice.discount_fee) }}</dd></div>
                        </dl>

                        <div v-if="result.funding.mode !== 'self'" class="dc-funding">
                            <div><span class="small mute">{{ tx('Funding Mode') }}</span><b class="dc-mode" :class="result.funding.mode === 'bridge' ? 'pos' : 'dc-orange'">{{ result.funding.mode }}</b></div>
                            <div><span class="small mute">{{ tx('Bank Principal') }}</span><b class="num">{{ fmt(result.funding.bank_principal) }}</b></div>
                            <div><span class="small mute">{{ tx('Bank Rate') }}</span><b class="num">{{ fmtPct(result.funding.bank_rate_pct) }}</b></div>
                            <div><span class="small mute">{{ tx('Total Bank Interest') }}</span><b class="num neg">{{ fmt(result.funding.total_bank_interest) }}</b></div>
                        </div>
                    </section>

                    <!-- the schedules -->
                    <section class="card dc-sched">
                        <nav class="subtabs" :aria-label="tx('Schedules')">
                            <button type="button" :class="{ on: activeTab === 'deferred' }" :aria-pressed="String(activeTab === 'deferred')" @click="activeTab = 'deferred'">{{ tx('Deferred Revenue Schedule') }}</button>
                            <button v-if="showBankTab" type="button" :class="{ on: activeTab === 'bank' }" :aria-pressed="String(activeTab === 'bank')" @click="activeTab = 'bank'">{{ result.funding.mode === 'bridge' ? tx('Bridge Schedule') : tx('Overdraft Schedule') }}</button>
                        </nav>

                        <div v-if="activeTab === 'deferred'" class="tw nomax dc-deferred">
                            <table>
                                <thead>
                                    <tr>
                                        <th class="tc">{{ tx('Period') }}</th>
                                        <th>{{ tx('Month') }}</th>
                                        <th class="tc">{{ tx('Days') }}</th>
                                        <th class="num">{{ tx('Fee Recognised') }}</th>
                                        <th class="num">{{ tx('Deferred Balance') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in result.deferred_schedule" :key="row.period">
                                        <td class="tc">{{ row.period }}</td>
                                        <td>{{ row.month }}</td>
                                        <td class="tc">{{ row.days }}</td>
                                        <td class="num t-amber">{{ fmt(row.recognised) }}</td>
                                        <td class="num" :class="row.deferred_balance > 0 ? 'dc-blue' : 'pos'">{{ fmt(row.deferred_balance) }}</td>
                                    </tr>
                                </tbody>
                                <tfoot>
                                    <tr class="tot">
                                        <td colspan="3" class="right">{{ tx('Total Recognised') }}</td>
                                        <td class="num t-amber">{{ fmt(result.deferred_schedule.reduce((s,r) => s + r.recognised, 0)) }}</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <div v-if="activeTab === 'bank' && result.funding.mode === 'bridge'" class="tw nomax dc-bridge">
                            <table>
                                <thead>
                                    <tr>
                                        <th class="tc">{{ tx('Period') }}</th>
                                        <th>{{ tx('Date') }}</th>
                                        <th class="tc">{{ tx('Days') }}</th>
                                        <th class="num">{{ tx('Opening Bal') }}</th>
                                        <th class="num">{{ tx('Interest') }}</th>
                                        <th class="num">{{ tx('Installment') }}</th>
                                        <th class="num">{{ tx('Principal') }}</th>
                                        <th class="num">{{ tx('Closing Bal') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(row, idx) in result.funding.bridge_schedule" :key="idx" :class="row.row_type === 'disbursement' ? 'dc-disb' : ''">
                                        <td class="tc">{{ row.period ?? '—' }}</td>
                                        <td class="small">{{ row.date ?? row.period_end ?? '—' }}</td>
                                        <td class="tc">{{ row.days ?? row.days_in_period ?? '—' }}</td>
                                        <td class="num">{{ fmt(row.opening_balance ?? 0) }}</td>
                                        <td class="num neg">{{ fmt(row.interest ?? 0) }}</td>
                                        <td class="num">{{ fmt(row.installment ?? 0) }}</td>
                                        <td class="num t-amber">{{ fmt(row.principal ?? 0) }}</td>
                                        <td class="num dc-blue">{{ fmt(row.closing_balance ?? 0) }}</td>
                                    </tr>
                                </tbody>
                                <tfoot>
                                    <tr class="tot">
                                        <td colspan="4" class="right">{{ tx('Total Bank Interest') }}</td>
                                        <td class="num neg">{{ fmt(result.funding.total_bank_interest) }}</td>
                                        <td colspan="3"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <div v-if="activeTab === 'bank' && result.funding.mode === 'overdraft'" class="tw nomax dc-overdraft">
                            <table>
                                <thead>
                                    <tr>
                                        <th class="tc">{{ tx('Period') }}</th>
                                        <th>{{ tx('Month') }}</th>
                                        <th class="num">{{ tx('Balance') }}</th>
                                        <th class="tc">{{ tx('Days') }}</th>
                                        <th class="num">{{ tx('Monthly Interest') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in result.funding.overdraft_schedule" :key="row.period">
                                        <td class="tc">{{ row.period }}</td>
                                        <td>{{ row.month }}</td>
                                        <td class="num">{{ fmt(row.balance) }}</td>
                                        <td class="tc">{{ row.days }}</td>
                                        <td class="num neg dc-strong">{{ fmt(row.interest) }}</td>
                                    </tr>
                                </tbody>
                                <tfoot>
                                    <tr class="tot">
                                        <td colspan="4" class="right">{{ tx('Total Overdraft Interest') }}</td>
                                        <td class="num neg">{{ fmt(result.funding.total_bank_interest) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </section>

                </template>

                <!-- nothing typed yet -->
                <div v-if="!hasResult && !liveNetDisb" class="empty">
                    <strong>{{ tx('Enter invoice details to begin') }}</strong>
                    <p class="mute small mb0">{{ tx('Fill in the face value, tenor, rates and funding structure on the left, then click Calculate.') }}</p>
                </div>

            </div>
        </div>
    </ZaveroLayout>
</template>

<style scoped>
/* the two columns: the inputs and the results */
.dc-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: var(--s4);
}

@media (min-width: 1200px) {
    .dc-grid {
        grid-template-columns: minmax(280px, 1fr) minmax(0, 2fr);
    }
}

.dc-inputs,
.dc-results {
    display: flex;
    flex-direction: column;
    gap: var(--s3);
    min-width: 0;
}

.dc-inputs .card,
.dc-results .card,
.dc-results .tiles {
    margin-bottom: 0;
}

.dc-fields {
    display: grid;
    gap: var(--s3);
}

.fld-label {
    color: var(--ink);
    font-size: 12px;
    font-weight: 600;
}

/* the client rate, worked out as it is typed */
.dc-rate {
    justify-content: space-between;
    padding: 9px 12px;
    border: 1px solid color-mix(in srgb, var(--blue) 25%, var(--line));
    border-radius: var(--r-sm);
    background: color-mix(in srgb, var(--blue) 7%, var(--card));
}

.dc-rate b {
    color: var(--blue-ink);
}

.dc-modes {
    display: flex;
}

.dc-modes .btn {
    flex: 1;
}

.dc-calc {
    width: 100%;
    justify-content: center;
}

/* the tiles: the client rate in violet, the net income in its state */
.dc-tiles {
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr));
}

.dc-preview .dc-tiles {
    margin-bottom: var(--s3);
}

.dc-tiles > .tile > b {
    font-size: 21px;
}

.tiles > .tile.dc-k4 { --tc: var(--k4); }
.tiles > .tile.ok { --tc: var(--k3); }
.tiles > .tile.bad { --tc: var(--red); }
.tiles > .tile.bad > b { color: var(--red-ink); }

/* the invoice details */
.dc-details {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr));
    gap: var(--s3) var(--s5);
    margin: 0;
}

.dc-details div {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.dc-details dt {
    color: var(--mute);
    font-size: 12px;
}

.dc-details dd {
    margin: 0;
    font-weight: 600;
}

.dc-funding {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr));
    gap: var(--s3);
    margin-top: var(--s4);
    padding: 12px 14px;
    border: 1px solid var(--line);
    border-radius: var(--r-sm);
    background: color-mix(in srgb, var(--blue) 6%, var(--card));
}

.dc-funding div {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.dc-mode {
    text-transform: uppercase;
}

.dc-blue { color: var(--blue-ink); }
.dc-orange { color: color-mix(in srgb, color-mix(in srgb, var(--amber) 55%, var(--red)) 80%, var(--ink)); }
.dc-strong { font-weight: 700; }

/* the schedules: the total rows keep the colours of their figures */
.dc-sched .tw tr.tot td.t-amber { color: var(--amber-ink); }
.dc-sched .tw tr.tot td.neg { color: var(--neg); }

/* the bank disbursement row */
.dc-bridge tr.dc-disb {
    --row-bg: color-mix(in srgb, var(--green-soft) 70%, var(--card));
}

.dc-bridge tr.dc-disb td {
    font-style: italic;
}
</style>
