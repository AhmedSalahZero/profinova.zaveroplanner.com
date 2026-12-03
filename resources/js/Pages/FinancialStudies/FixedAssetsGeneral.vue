<template>
  <Head :title="tx('Fixed Assets (General) — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="fixed_assets_general" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">{{ tx('Fixed Assets') }}</p>
          <span :class="statusBadgeClass">{{ statusLabel }}</span>
        </div>
        <h2>{{ tx('General Fixed Assets Projection') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <p v-if="assets.length > 0" class="small mute mt2 mb0">
          <bdi>{{ tx('Assets:') }} <b class="num">{{ assets.length }}</b></bdi> ·
          <bdi>{{ tx('Total CAPEX:') }} <b class="num">{{ fmt(totalCapex) }}</b></bdi>
        </p>
        <button type="button" class="btn btn-line sm mt2" @click="writeupOpen = true">
          <ZvIcon name="report" :size="15" /> {{ tx('Write-up') }}
        </button>
      </div>
    </div>

    <div class="fa-page">

        <!-- ── no general assets in company settings ── -->
        <div v-if="generalAssetSettings.length === 0" class="note">
          <strong>{{ tx('No General Fixed Assets Configured') }}</strong><br>
          {{ tx('Go to') }} <strong>{{ tx('Company Settings → Fixed Assets') }}</strong> {{ tx('and add general assets first (items not tagged as Employee or Branch assets).') }}
        </div>

        <div class="section-head">
          <p class="mute small mb0">{{ tx('Define each general fixed asset — depreciation, product allocation, and funding structure.') }}</p>
          <button type="button" class="btn sm" @click="addAsset">{{ tx('+ Add Asset') }}</button>
        </div>

        <!-- Empty state -->
        <div v-if="assets.length === 0" class="empty">
          <span class="empty-icon" aria-hidden="true">🏗️</span>
          <p class="mute small mb0">{{ tx('No assets yet. Click "Add Asset" to start planning.') }}</p>
        </div>

        <!-- ── Asset Cards ── -->
        <section v-for="(asset, idx) in assets" :key="asset._uid" class="card asset-card">
          <div class="section-head">
            <div class="row gap2">
              <p class="eyebrow mb0">{{ tx('Asset #{v}', { v: idx + 1 }) }}</p>
              <strong v-if="asset.asset_name">— {{ asset.asset_name }}</strong>
              <span v-if="asset.total > 0" class="badge b-amber num">{{ fmt(asset.total) }}</span>
            </div>
            <button type="button" class="xbtn" :title="tx('Remove asset')" :aria-label="tx('Remove asset')" @click="removeAsset(idx)">✕</button>
          </div>

          <!-- ROW 1: Core fields -->
          <div class="fa-grid">
            <label class="fld span2">
              <span class="fld-label">{{ tx('Asset Name') }}</span>
              <select v-model="asset.asset_name" @change="calcTotal(asset)" class="sel">
                <option value="">{{ tx('— Select Asset —') }}</option>
                <option v-for="a in generalAssetSettings" :key="a.id" :value="a.asset_name">{{ a.asset_name }}</option>
              </select>
            </label>
            <label class="fld">
              <span class="fld-label">{{ tx('Count') }}</span>
              <input type="number" min="0" step="1" v-model.number="asset.count" @input="calcTotal(asset)" class="inp" />
            </label>
            <label class="fld">
              <span class="fld-label">{{ tx('Unit Amount') }}</span>
              <input type="number" min="0" step="0.01" v-model.number="asset.unit_amount" @input="calcTotal(asset)" class="inp" />
            </label>
            <label class="fld">
              <span class="fld-label">{{ tx('Unit Amt. Inc. %') }}</span>
              <span class="cin">
                <input type="number" min="0" max="100" step="0.1" v-model.number="asset.unit_amount_increase_pct" class="inp" placeholder="0" />
                <span class="cin-suffix">%</span>
              </span>
            </label>
            <div class="fld">
              <span class="fld-label">{{ tx('Total') }}</span>
              <span class="calc-box amber num">{{ fmt(asset.total) }}</span>
            </div>
            <label class="fld">
              <span class="fld-label">{{ tx('Dep. Duration') }}</span>
              <select v-model.number="asset.depreciation_duration" class="sel">
                <option :value="0">{{ tx('No Depreciation') }}</option>
                <option v-for="y in 20" :key="y" :value="y">{{ tx('{y} Year{v}', { y: y, v: y > 1 ? 's' : '' }) }}</option>
              </select>
            </label>
            <label class="fld">
              <span class="fld-label">{{ tx('Start Date') }}</span>
              <input type="month" v-model="asset.start_date" class="inp" />
            </label>
            <label class="fld">
              <span class="fld-label">{{ tx('End Date') }}</span>
              <input type="month" v-model="asset.end_date" class="inp" />
            </label>
          </div>

          <!-- ROW 2: Dep split + Allocation + Replacement + Payment -->
          <div class="fa-grid">
            <label class="fld">
              <span class="fld-label">{{ tx('Admin Dep. %') }}</span>
              <span class="cin">
                <input type="number" min="0" max="100" step="0.1" v-model.number="asset.admin_dep_pct" @input="syncCosDep(asset)" class="inp" />
                <span class="cin-suffix">%</span>
              </span>
            </label>
            <div class="fld">
              <span class="fld-label">{{ tx('Cost of Service Dep. %') }}</span>
              <span class="calc-box num">{{ asset.cos_dep_pct.toFixed(1) }}<span class="cin-suffix">%</span></span>
            </div>
            <div class="fld">
              <span class="fld-label">{{ tx('CoS Dep. Allocation') }}</span>
              <button type="button" class="btn btn-line wide-btn" :class="{ 'is-set': asset.product_allocation && asset.product_allocation.length > 0 }"
                @click="openAllocModal(idx)">
                {{ asset.product_allocation && asset.product_allocation.length > 0
                  ? (asset.alloc_mode === 'revenue' ? tx('By Revenue % ✓') : tx('Manual ✓'))
                  : tx('Allocate') }}
              </button>
            </div>
            <label class="fld">
              <span class="fld-label">{{ tx('Replacement Cost %') }}</span>
              <span class="cin">
                <input type="number" min="0" max="100" step="0.1" v-model.number="asset.replacement_cost_pct" class="inp" />
                <span class="cin-suffix">%</span>
              </span>
            </label>
            <label class="fld">
              <span class="fld-label">{{ tx('Replacement Interval') }}</span>
              <select v-model="asset.replacement_interval" class="sel">
                <option value="1y">{{ tx('1 Year') }}</option>
                <option value="2y">{{ tx('2 Years') }}</option>
                <option value="3y">{{ tx('3 Years') }}</option>
                <option value="4y">{{ tx('4 Years') }}</option>
                <option value="5y">{{ tx('5 Years') }}</option>
              </select>
            </label>
            <div class="fld span2">
              <span class="fld-label">{{ tx('Payment Term') }}</span>
              <span class="cin">
                <select v-model="asset.payment_term" @change="onPaymentTermChange(asset, idx)" class="sel" :aria-label="tx('Payment Term')">
                  <option value="cash">{{ tx('Cash') }}</option>
                  <option value="installment">{{ tx('Installment') }}</option>
                  <option value="customize">{{ tx('Customize') }}</option>
                </select>
                <button v-if="asset.payment_term !== 'cash'" type="button" class="btn btn-line sm edit-btn" :class="{ 'is-set': hasPaymentConfig(asset) }"
                  :aria-label="tx('Edit payment terms')" :title="tx('Edit payment terms')" @click="openPaymentModal(idx)">✎</button>
              </span>
            </div>
          </div>

          <!-- ROW 3: Funding Structure -->
          <p class="eyebrow fa-sub">{{ tx('Funding Structure') }}</p>
          <div class="fa-grid">
            <label class="fld">
              <span class="fld-label">{{ tx('Equity Funding %') }}</span>
              <span class="cin">
                <input type="number" min="0" max="100" step="0.1" v-model.number="asset.equity_pct" @input="calcDebtPct(asset)" class="inp" />
                <span class="cin-suffix">%</span>
              </span>
            </label>
            <div class="fld">
              <span class="fld-label">{{ tx('Debt Funding %') }}</span>
              <span class="calc-box num">{{ asset.debt_pct.toFixed(1) }}<span class="cin-suffix">%</span></span>
            </div>
            <label class="fld">
              <span class="fld-label">{{ tx('Interest %') }}</span>
              <span class="cin">
                <input type="number" min="0" max="100" step="0.01" v-model.number="asset.interest_pct" :disabled="asset.debt_pct <= 0" class="inp" />
                <span class="cin-suffix">%</span>
              </span>
            </label>
            <label class="fld">
              <span class="fld-label">{{ tx('Grace Period (Months)') }}</span>
              <input type="number" min="0" step="1" v-model.number="asset.grace_months" :disabled="asset.debt_pct <= 0" class="inp" />
            </label>
            <label class="fld">
              <span class="fld-label">{{ tx('Tenor (Months)') }}</span>
              <input type="number" min="0" step="1" v-model.number="asset.tenor_months" :disabled="asset.debt_pct <= 0" class="inp" />
            </label>
          </div>
        </section>

        <!-- Grand Total Summary -->
        <section v-if="assets.length > 0" class="card">
          <p class="eyebrow">{{ tx('CAPEX Summary') }}</p>
          <div class="tiles mt3">
            <div class="tile"><span>{{ tx('Total Assets') }}</span><b class="num t-sm">{{ tx('{n} asset{v}', { n: assets.length, v: assets.length !== 1 ? 's' : '' }) }}</b></div>
            <div class="tile"><span>{{ tx('Total CAPEX') }}</span><b class="num t-sm">{{ fmt(totalCapex) }}</b></div>
            <div class="tile"><span>{{ tx('Equity Financed') }}</span><b class="num t-sm">{{ fmt(totalEquity) }}</b></div>
            <div class="tile"><span>{{ tx('Debt Financed') }}</span><b class="num t-sm">{{ fmt(totalDebt) }}</b></div>
          </div>
          <div class="sum-line">
            <span class="mute">{{ tx('Total Investment in General Fixed Assets') }}</span>
            <b class="num">{{ fmt(totalCapex) }}</b>
          </div>
        </section>

        <div class="toolbar">
          <button type="button" class="btn btn-line" :disabled="saving || calculating" @click="saveRows">
            {{ saving ? tx('Saving…') : tx('Save') }}
          </button>
          <button type="button" class="btn" :disabled="calculating || saving || assets.length === 0" @click="calculate">
            <ZvIcon name="calculator" :size="15" /> {{ calculating ? tx('Calculating…') : tx('Calculate') }}
          </button>
          <button type="button" class="btn" :disabled="saving || calculating" @click="saveAndNext">
            {{ tx('Save & Next ›') }} <span class="small">{{ tx('Per-Employee Assets') }}</span>
          </button>
        </div>

    </div>

    <!-- ══ DIALOG: CoS Dep Allocation ═══════════════════════════════════════ -->
    <ZvModal :open="allocModal.open" :title="tx('Allocate CoS Depreciation')"
      :subtitle="tx('Distribute the CoS Dep. {cosDep}% across revenue streams', { cosDep: allocModal.cosDep })" dismiss="backdrop" @close="allocModal.open = false">
      <div class="seg mb3" role="group" :aria-label="tx('Allocation')">
        <button type="button" class="btn sm" :class="{ 'btn-line': allocModal.mode !== 'revenue' }" :aria-pressed="allocModal.mode === 'revenue'" @click="setAllocMode('revenue')">{{ tx('By Revenue %') }}</button>
        <button type="button" class="btn sm" :class="{ 'btn-line': allocModal.mode !== 'manual' }" :aria-pressed="allocModal.mode === 'manual'" @click="setAllocMode('manual')">{{ tx('Manual') }}</button>
      </div>

      <p v-if="products.length === 0" class="mute tc">{{ tx('No revenue streams selected for this study.') }}</p>
      <div v-else class="tw nomax">
        <table class="alloc-table">
          <tbody>
            <tr v-for="(row, pi) in allocModal.rows" :key="pi">
              <td>{{ row.product_name }}</td>
              <td class="num">
                <span class="cin">
                  <input type="number" min="0" max="100" step="0.01" v-model.number="row.pct"
                    :readonly="allocModal.mode === 'revenue'" data-test="alloc-pct" class="inp pct-input" />
                  <span class="cin-suffix">%</span>
                </span>
              </td>
            </tr>
            <tr class="tot">
              <td>{{ tx('Total') }}</td>
              <td class="num">
                <span class="badge" :class="allocTotal === 100 ? 'b-green' : 'b-red'">{{ allocTotal.toFixed(2) }}%</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <template #footer>
        <button type="button" class="btn btn-line" @click="allocModal.open = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="allocTotal !== 100" @click="saveAlloc">{{ tx('Save Allocation') }}</button>
      </template>
    </ZvModal>

    <!-- ══ DIALOG: Payment Config ═══════════════════════════════════════════ -->
    <ZvModal :open="payModal.open" :title="tx('{v} Payment', { v: assets[payModal.assetIdx]?.payment_term === 'installment' ? 'Installment' : 'Custom' })"
      dismiss="backdrop" @close="payModal.open = false">
      <!-- Installment config -->
      <template v-if="assets[payModal.assetIdx]?.payment_term === 'installment'">
        <div class="pair-grid">
          <label class="fld">
            <span class="fld-label">{{ tx('Reservation %') }}</span>
            <input type="number" min="0" max="100" step="1" v-model.number="payModal.form.reservation_pct" @input="calcPayRemaining" data-test="reservation-pct" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('Contractual %') }}</span>
            <input type="number" min="0" max="100" step="1" v-model.number="payModal.form.contractual_pct" @input="calcPayRemaining" data-test="contractual-pct" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('After Months') }}</span>
            <input type="number" min="0" step="1" v-model.number="payModal.form.after_months" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('Grace Period (Months)') }}</span>
            <input type="number" min="0" step="1" v-model.number="payModal.form.grace_period" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('Installment Count') }}</span>
            <input type="number" min="1" step="1" v-model.number="payModal.form.count" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('Interval') }}</span>
            <select v-model="payModal.form.interval" class="sel">
              <option value="monthly">{{ tx('Monthly') }}</option>
              <option value="quarterly">{{ tx('Quarterly') }}</option>
              <option value="semi-annual">{{ tx('Semi-Annual') }}</option>
              <option value="annual">{{ tx('Annual') }}</option>
            </select>
          </label>
        </div>
        <p class="mt3 mb0">
          {{ tx('Remaining:') }} <span class="badge" :class="payModal.remaining < 0 ? 'b-red' : 'b-green'">{{ payModal.remaining.toFixed(1) }}%</span>
        </p>
      </template>

      <!-- Custom tranches -->
      <template v-else>
        <div v-for="(t, ti) in payModal.tranches" :key="ti" class="tranche-grid">
          <label class="fld">
            <span class="fld-label">{{ tx('Tranche {v} %', { v: ti + 1 }) }}</span>
            <input type="number" min="0" max="100" step="1" v-model.number="t.rate" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('Days') }}</span>
            <input type="number" min="0" step="1" v-model.number="t.days" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('Basis') }}</span>
            <select v-model="t.basis" class="sel">
              <option value="execution">{{ tx('Execution') }}</option>
              <option value="delivery">{{ tx('Delivery') }}</option>
            </select>
          </label>
        </div>
        <p class="mt2 mb0">
          {{ tx('Total:') }} <span class="badge" :class="customPayTotal === 100 ? 'b-green' : 'b-red'">{{ customPayTotal }}%</span>
        </p>
      </template>

      <template #footer>
        <button type="button" class="btn btn-line" @click="payModal.open = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" @click="savePayConfig">{{ tx('Save') }}</button>
      </template>
    </ZvModal>

    <!-- ══ WRITE-UP DRAWER ═══════════════════════════════════════════════════ -->
    <ZvDrawer :open="writeupOpen" :title="tx('Fixed Assets Write-up')" :eyebrow="tx('🏗️ Write-up')" :subtitle="tx('General Assets · {name}', { name: study.name })" @close="writeupOpen = false">
      <h4>{{ tx('Asset Summary') }}</h4>
      <div class="tw nomax mb3">
        <table class="writeup-table">
          <thead>
            <tr>
              <th>{{ tx('Asset') }}</th>
              <th class="num">{{ tx('Total Cost') }}</th>
              <th class="num">{{ tx('Funding') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(asset, i) in assets" :key="i">
              <td>{{ asset.asset_name || tx('(unnamed)') }}</td>
              <td class="num">{{ fmt(asset.total) }}</td>
              <td class="num small mute">{{ tx('{equity_pct}% Eq / {debt_pct}% Debt', { equity_pct: asset.equity_pct, debt_pct: asset.debt_pct }) }}</td>
            </tr>
            <tr v-if="assets.length > 0" class="tot">
              <td>{{ tx('TOTAL') }}</td>
              <td class="num">{{ fmt(totalCapex) }}</td>
              <td></td>
            </tr>
          </tbody>
        </table>
      </div>

      <h4>{{ tx('Narrative') }}</h4>
      <textarea v-model="writeupText" rows="8" class="pin writeup-notes"
        :placeholder="tx('Add commentary about the fixed assets plan, procurement timeline, and investment rationale…')"></textarea>

      <template #footer>
        <button type="button" class="btn btn-line" @click="writeupOpen = false">{{ tx('Close') }}</button>
        <button type="button" class="btn" :disabled="savingWriteup" @click="saveWriteup">
          {{ savingWriteup ? tx('Saving…') : tx('Save Write-up') }}
        </button>
      </template>
    </ZvDrawer>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, onBeforeUnmount } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { useZvToast } from '@/Utils/zvToast.js'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:              Object,
  study:                Object,
  products:             Array,
  fixedAssetsData:      Array,
  writeupText:          { type: String, default: '' },
  sectionStatuses:      { type: Object, default: () => ({}) },
  revenueStreams:       { type: Array, default: () => [] },
  generalAssetSettings: { type: Array, default: () => [] },
  departments:          { type: Array, default: () => [] },
})

// ── Status badge ──────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.fixed_assets_general
  if (s?.is_calculated && !s?.needs_recalculation) return 'badge b-green'
  if (s?.needs_recalculation) return 'badge b-amber'
  return s?.is_saved ? 'badge' : 'badge b-na'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.fixed_assets_general
  if (s?.is_calculated && !s?.needs_recalculation) return '● Calculated'
  if (s?.needs_recalculation) return '● Stale'
  if (s?.is_saved) return '● Saved'
  return '○ Not started'
})

// ── Helpers ───────────────────────────────────────────────────
function fmt(n) {
  if (!n && n !== 0) return '—'
  return Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 })
}

let _uid = 0
function newAsset() {
  return {
    _uid: ++_uid,
    asset_name: '',
    count: 1,
    unit_amount: 0,
    unit_amount_increase_pct: 0,
    total: 0,
    depreciation_duration: 5,
    start_date: props.study.start_date || '',
    end_date: '',
    admin_dep_pct: 0,
    cos_dep_pct: 100,
    product_allocation: [],
    alloc_mode: 'revenue',
    replacement_cost_pct: 0,
    replacement_interval: '5y',
    payment_term: 'cash',
    installment_config: null,
    custom_payment: null,
    equity_pct: 100,
    debt_pct: 0,
    interest_pct: 0,
    grace_months: 0,
    tenor_months: 0,
  }
}

// ── Assets reactive array ─────────────────────────────────────
const assets = reactive(
  (props.fixedAssetsData || []).map(a => ({ _uid: ++_uid, ...a }))
)

function addAsset() { assets.push(newAsset()) }
function removeAsset(idx) { assets.splice(idx, 1) }

function calcTotal(asset) {
  asset.total = (asset.count || 0) * (asset.unit_amount || 0)
}
function syncCosDep(asset) {
  asset.cos_dep_pct = Math.max(0, 100 - (asset.admin_dep_pct || 0))
}
function calcDebtPct(asset) {
  asset.debt_pct = Math.max(0, parseFloat((100 - (asset.equity_pct || 0)).toFixed(1)))
}
function onPaymentTermChange(asset, idx) {
  asset.installment_config = null
  asset.custom_payment = null
}
function hasPaymentConfig(asset) {
  return (asset.payment_term === 'installment' && asset.installment_config?.count)
      || (asset.payment_term === 'customize' && asset.custom_payment?.tranches?.some(t => t.rate > 0))
}

// ── Computed totals ───────────────────────────────────────────
const totalCapex  = computed(() => assets.reduce((s, a) => s + (a.total || 0), 0))
const totalEquity = computed(() => assets.reduce((s, a) => s + (a.total || 0) * (a.equity_pct || 0) / 100, 0))
const totalDebt   = computed(() => assets.reduce((s, a) => s + (a.total || 0) * (a.debt_pct || 0) / 100, 0))

// ── Allocation modal ──────────────────────────────────────────
const allocModal = reactive({ open: false, assetIdx: null, mode: 'revenue', cosDep: 100, rows: [] })
const allocTotal = computed(() => allocModal.rows.reduce((s, r) => s + (Number(r.pct) || 0), 0))

function applyRevenueMode() {
  const n = allocModal.rows.length
  if (!n) return
  const base = parseFloat((100 / n).toFixed(2))
  const rem  = parseFloat((100 - base * (n - 1)).toFixed(2))
  allocModal.rows.forEach((r, i) => { r.pct = i === n - 1 ? rem : base })
}
function setAllocMode(mode) {
  allocModal.mode = mode
  if (mode === 'revenue') applyRevenueMode()
}
function openAllocModal(idx) {
  allocModal.assetIdx = idx
  allocModal.cosDep   = assets[idx].cos_dep_pct ?? 100
  const existing      = assets[idx].product_allocation || []
  const savedMode     = assets[idx].alloc_mode || 'revenue'
  allocModal.rows = props.products.map(p => {
    const found = existing.find(e => e.product_name === (p.name || p))
    return { product_name: (p.name || p), pct: found ? found.pct : 0 }
  })
  allocModal.mode = savedMode
  if (existing.length === 0) applyRevenueMode()
  allocModal.open = true
}
function saveAlloc() {
  assets[allocModal.assetIdx].product_allocation = allocModal.rows.map(r => ({ ...r }))
  assets[allocModal.assetIdx].alloc_mode = allocModal.mode
  allocModal.open = false
}

// ── Payment modal ─────────────────────────────────────────────
const payModal = reactive({
  open: false, assetIdx: null, remaining: 100,
  form: { reservation_pct: 0, contractual_pct: 0, after_months: 0, grace_period: 0, count: 1, interval: 'monthly' },
  tranches: [],
})
const customPayTotal = computed(() => payModal.tranches.reduce((s, t) => s + (t.rate || 0), 0))

function calcPayRemaining() {
  payModal.remaining = parseFloat((100 - (payModal.form.reservation_pct || 0) - (payModal.form.contractual_pct || 0)).toFixed(2))
}
function openPaymentModal(idx) {
  payModal.assetIdx = idx
  const asset = assets[idx]
  if (asset.payment_term === 'installment') {
    const e = asset.installment_config || {}
    payModal.form = {
      reservation_pct: e.reservation_pct || 0,
      contractual_pct: e.contractual_pct || 0,
      after_months: e.after_months || 0,
      grace_period: e.grace_period || 0,
      count: e.count || 1,
      interval: e.interval || 'monthly',
    }
    calcPayRemaining()
  } else {
    const ex = asset.custom_payment?.tranches || []
    payModal.tranches = Array.from({ length: 5 }, (_, i) => ({
      rate: ex[i]?.rate || 0, days: ex[i]?.days || 0, basis: ex[i]?.basis || 'execution',
    }))
  }
  payModal.open = true
}
function savePayConfig() {
  const asset = assets[payModal.assetIdx]
  if (asset.payment_term === 'installment') {
    asset.installment_config = { ...payModal.form }
  } else {
    asset.custom_payment = { tranches: payModal.tranches.map(t => ({ ...t })) }
  }
  payModal.open = false
}

// ── Save / Calculate ──────────────────────────────────────────
const saving     = ref(false)
const calculating = ref(false)

// the layout's toast: shared by the whole app, so an answer that comes after the user left the page is dropped
const { showToast } = useZvToast()
let pageLeft = false
onBeforeUnmount(() => { pageLeft = true })
function showFlash(text, type = 'success') {
  if (pageLeft) return
  showToast({ message: text, type })
}

function csrfToken() {
  return document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN='))
    ?.split('=')[1]?.split(';')[0]
  ? decodeURIComponent(document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN=')).split('=')[1])
  : ''
}

async function apiFetch(url, options = {}) {
  return fetch(url, {
    credentials: 'include',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-XSRF-TOKEN': csrfToken(),
      ...options.headers,
    },
    ...options,
  })
}

async function saveRows() {
  saving.value = true
  try {
    const payload = assets.map(({ _uid, ...rest }) => rest)
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/general/save`,
      { method: 'POST', body: JSON.stringify({ fixed_assets_data: payload }) }
    )
    const json = await res.json()
    if (json.success) showFlash(tx('Saved successfully.'))
    else showFlash(json.message || tx('Save failed.'), 'error')
  } catch (e) { showFlash(tx('Save failed.'), 'error') }
  finally { saving.value = false }
}

async function calculate() {
  calculating.value = true
  try {
    const payload = assets.map(({ _uid, ...rest }) => rest)
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/general/calculate`,
      { method: 'POST', body: JSON.stringify({ fixed_assets_data: payload }) }
    )
    const json = await res.json()
    if (json.success) showFlash(tx('Calculated successfully.'))
    else showFlash(json.message || tx('Calculation failed.'), 'error')
  } catch (e) { showFlash(tx('Calculation failed.'), 'error') }
  finally { calculating.value = false }
}

async function saveAndNext() {
  saving.value = true
  let leaving = false   // the save worked and the next page is loading: every button stays locked until it has
  try {
    const payload = assets.map(({ _uid, ...rest }) => rest)
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/general/save`,
      { method: 'POST', body: JSON.stringify({ fixed_assets_data: payload }) }
    )
    const json = await res.json()
    if (json.success) {
      leaving = true
      router.visit(`/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/per-employee`, { onFinish: () => { saving.value = false } })
    } else showFlash(json.message || tx('Save failed.'), 'error')
  } catch (e) { showFlash(tx('Save failed.'), 'error') }
  finally { if (!leaving) saving.value = false }
}

// ── Write-up ──────────────────────────────────────────────────
const writeupOpen    = ref(false)
const writeupText    = ref(props.writeupText || '')
const savingWriteup  = ref(false)

async function saveWriteup() {
  savingWriteup.value = true
  try {
    await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/writeup`,
      { method: 'POST', body: JSON.stringify({ step: 'fixed_assets_general', text: writeupText.value }) }
    )
    writeupOpen.value = false
    showFlash(tx('Write-up saved.'))
  } catch (e) { showFlash(tx('Write-up save failed.'), 'error') }
  finally { savingWriteup.value = false }
}
</script>

<style scoped>
.fa-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.fa-page > .card,
.fa-page > .note,
.fa-page > .empty,
.fa-page > .section-head,
.fa-page > .toolbar {
  margin-bottom: 0;
}

.backlink {
  color: var(--sec-ink);
  font-size: 12.5px;
  font-weight: 600;
  text-decoration: none;
}

.backlink:hover {
  text-decoration: underline;
}

.section-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--s3);
  margin-bottom: var(--s3);
}

.section-head > div {
  min-width: 0;
}

.empty-icon {
  font-size: 40px;
  line-height: 1;
}

/* the fields of one asset in a grid; each later group under a line */
.fa-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: var(--s3);
  align-items: end;
}

.fa-grid + .fa-grid,
.fa-sub {
  margin-top: var(--s4);
  padding-top: var(--s4);
  border-top: 1px solid var(--line);
}

.fa-sub + .fa-grid {
  margin-top: var(--s2);
  padding-top: 0;
  border-top: 0;
}

.fa-grid .span2 {
  grid-column: span 2;
}

@media (max-width: 600px) {
  .fa-grid .span2 {
    grid-column: auto;
  }
}

.fld-label {
  font-size: 12px;
  font-weight: 600;
  color: var(--ink);
}

.fa-grid .inp,
.fa-grid .sel,
.pair-grid .inp,
.pair-grid .sel,
.tranche-grid .inp,
.tranche-grid .sel {
  width: 100%;
}

/* a figure the page works out from the row */
.calc-box {
  display: flex;
  align-items: center;
  justify-content: space-between;
  height: 34px;
  padding: 0 10px;
  border-radius: var(--r-sm);
  background: var(--surface-2);
  color: var(--ink);
  font-weight: 700;
}

.calc-box.amber {
  background: var(--amber-soft);
  color: var(--amber-ink);
}

.calc-box.green {
  background: var(--green-soft);
  color: var(--green-ink);
}

.btn.wide-btn {
  width: 100%;
}

/* a button whose settings are filled in */
.btn.is-set {
  border-color: var(--sec);
  background: var(--sec-soft);
  color: var(--sec-ink);
}

.btn.edit-btn {
  flex: none;
  width: 34px;
  height: 34px;
  padding: 0;
}

.alloc-table,
.writeup-table {
  min-width: 100%;
}

input.inp.pct-input {
  width: 96px;
  text-align: end;
}

.pair-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s3);
}

.tranche-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--s2);
  margin-bottom: var(--s2);
}

.sum-line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--s3);
  padding-top: var(--s3);
  border-top: 1px solid var(--line);
}

.sum-line b {
  color: var(--amber-ink);
  font-size: 20px;
}

.writeup-notes {
  min-height: 180px;
}
</style>
