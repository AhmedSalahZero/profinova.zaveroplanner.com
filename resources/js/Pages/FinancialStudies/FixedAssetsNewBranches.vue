<template>
  <Head :title="tx('Fixed Assets (New Branches) — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="fixed_assets_new_branches" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">{{ tx('Fixed Assets') }}</p>
          <span :class="statusBadgeClass">{{ statusLabel }}</span>
        </div>
        <h2>{{ tx('Fixed Assets — New Branches') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <p v-if="assets.length > 0" class="small mute mt2 mb0">
          <bdi>{{ tx('Assets:') }} <b class="num">{{ assets.length }}</b></bdi> ·
          <bdi>{{ tx('Branches:') }} <b class="num">{{ newBranchMonths.length }}</b></bdi>
        </p>
        <button type="button" class="btn btn-line sm mt2" @click="writeupOpen = true">
          <ZvIcon name="report" :size="15" /> {{ tx('Write-up') }}
        </button>
      </div>
    </div>

    <div class="fa-page">

        <!-- NO NEW BRANCHES — locked -->
        <div v-if="!hasNewBranches" class="empty">
          <span class="empty-icon" aria-hidden="true">🏪</span>
          <h3 class="mb0">{{ tx('No New Branches Planned') }}</h3>
          <p class="mute small mb0">
            {{ tx('This section is only active when new branches are configured in the') }} <strong>{{ tx('Microfinance Branches') }}</strong> {{ tx('projection page. Set up new branch opening dates there first, then come back here to define the assets purchased for each branch.') }}
          </p>
          <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/new-branches`" class="btn sm">
            {{ tx('Go to Microfinance New Branches →') }}
          </Link>
        </div>

        <!-- no branch assets in company settings -->
        <div v-if="hasNewBranches && branchAssetSettings.length === 0" class="note">
          <strong>{{ tx('No Branch Fixed Assets Configured') }}</strong><br>
          {{ tx('Go to') }} <strong>{{ tx('Company Settings → Fixed Assets') }}</strong> {{ tx('and tag assets as') }} <strong>{{ tx('Branch Assets') }}</strong> {{ tx('first.') }}
        </div>

        <!-- how the assets are bought -->
        <div v-if="hasNewBranches" class="note info">
          <strong>{{ tx('Logic:') }}</strong> {{ tx('Branch assets are purchased at the') }} <strong>{{ tx('branch opening date') }}</strong> {{ tx('as configured in the Microfinance Branches plan. Each asset defined here will be acquired once per new branch, on the branch\'s start date. New branch opening months detected:') }} <strong>{{ newBranchMonths.join(', ') || tx('none') }}</strong>
        </div>

        <template v-if="hasNewBranches">
          <div class="section-head">
            <p class="mute small mb0">{{ tx('Define assets purchased for each new branch at its opening date.') }}</p>
            <button type="button" class="btn sm" @click="addAsset">{{ tx('+ Add Asset') }}</button>
          </div>

          <!-- Empty state -->
          <div v-if="assets.length === 0" class="empty">
            <span class="empty-icon" aria-hidden="true">🏪</span>
            <p class="mute small mb0">{{ tx('No branch assets yet. Click "Add Asset" to begin.') }}</p>
          </div>

          <!-- ── Asset Cards ── -->
          <section v-for="(asset, idx) in assets" :key="asset._uid" class="card asset-card">
            <div class="section-head">
              <div class="row gap2">
                <p class="eyebrow mb0">{{ tx('Asset #{v}', { v: idx + 1 }) }}</p>
                <strong v-if="asset.asset_name">— {{ asset.asset_name }}</strong>
                <span v-if="asset.unit_amount > 0" class="badge b-green num">{{ tx('{fmt} / branch', { fmt: fmt(asset.unit_amount) }) }}</span>
              </div>
              <button type="button" class="xbtn" :title="tx('Remove asset')" :aria-label="tx('Remove asset')" @click="removeAsset(idx)">✕</button>
            </div>

            <!-- ROW 1: Core fields — no start/end date (uses branch opening date) -->
            <div class="fa-grid">
              <label class="fld span2">
                <span class="fld-label">{{ tx('Asset Name') }}</span>
                <select v-model="asset.asset_name" class="sel">
                  <option value="">{{ tx('— Select Asset —') }}</option>
                  <option v-for="a in branchAssetSettings" :key="a.id" :value="a.asset_name">{{ a.asset_name }}</option>
                </select>
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('Count / Branch') }}</span>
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
                <span class="fld-label">{{ tx('Total / Branch') }}</span>
                <span class="calc-box green num">{{ fmt(asset.total) }}</span>
              </div>
              <label class="fld">
                <span class="fld-label">{{ tx('Dep. Duration') }}</span>
                <select v-model.number="asset.depreciation_duration" class="sel">
                  <option :value="0">{{ tx('No Depreciation') }}</option>
                  <option v-for="y in 20" :key="y" :value="y">{{ tx('{y} Year{v}', { y: y, v: y > 1 ? 's' : '' }) }}</option>
                </select>
              </label>
              <div class="fld span2">
                <span class="fld-label">{{ tx('Payment') }}</span>
                <span class="cin">
                  <select v-model="asset.payment_term" @change="onPaymentTermChange(asset)" class="sel" :aria-label="tx('Payment')">
                    <option value="cash">{{ tx('Cash') }}</option>
                    <option value="installment">{{ tx('Installment') }}</option>
                    <option value="customize">{{ tx('Customize') }}</option>
                  </select>
                  <button v-if="asset.payment_term !== 'cash'" type="button" class="btn btn-line sm edit-btn" :class="{ 'is-set': hasPaymentConfig(asset) }"
                    :aria-label="tx('Edit payment terms')" :title="tx('Edit payment terms')" @click="openPaymentModal(idx)">✎</button>
                </span>
              </div>
            </div>

            <!-- ROW 2: Dep split + Allocation -->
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
            </div>
          </section>

          <!-- Summary: new branch months + total CAPEX -->
          <section v-if="assets.length > 0" class="card">
            <p class="eyebrow">{{ tx('Branch CAPEX Summary') }}</p>
            <div class="tiles mt3">
              <div class="tile"><span>{{ tx('Asset Types') }}</span><b class="num t-sm">{{ assets.length }}</b></div>
              <div class="tile"><span>{{ tx('New Branch Openings') }}</span><b class="num t-sm">{{ newBranchMonths.length }}</b></div>
              <div class="tile"><span>{{ tx('CAPEX / Branch') }}</span><b class="num t-sm">{{ fmt(capexPerBranch) }}</b></div>
              <div class="tile"><span>{{ tx('Total CAPEX (all branches)') }}</span><b class="num t-sm">{{ fmt(totalCapex) }}</b></div>
            </div>
            <div class="sum-line">
              <span class="mute">{{ tx('Total Investment — New Branch Fixed Assets') }}</span>
              <b class="num">{{ fmt(totalCapex) }}</b>
            </div>
          </section>
        </template>

        <div class="toolbar">
          <button type="button" class="btn btn-line" :disabled="saving || calculating || !hasNewBranches" @click="saveRows">
            {{ saving ? tx('Saving…') : tx('Save') }}
          </button>
          <button type="button" class="btn" :disabled="calculating || saving || assets.length === 0 || !hasNewBranches" @click="calculate">
            <ZvIcon name="calculator" :size="15" /> {{ calculating ? tx('Calculating…') : tx('Calculate') }}
          </button>
          <button type="button" class="btn" :disabled="saving || calculating" @click="saveAndNext">
            {{ tx('Save & Next ›') }} <span class="small">{{ tx('Opening Balance') }}</span>
          </button>
        </div>

    </div>

    <!-- ══ DIALOG: CoS Dep Allocation ═══════════════════════════════════════ -->
    <ZvModal :open="allocModal.open" :title="tx('Allocate CoS Depreciation')"
      :subtitle="tx('Distribute CoS Dep. {cosDep}% across revenue streams', { cosDep: allocModal.cosDep })" dismiss="backdrop" @close="allocModal.open = false">
      <div class="seg mb3" role="group" :aria-label="tx('Allocation')">
        <button type="button" class="btn sm" :class="{ 'btn-line': allocModal.mode !== 'revenue' }" :aria-pressed="allocModal.mode === 'revenue'" @click="setAllocMode('revenue')">{{ tx('By Revenue %') }}</button>
        <button type="button" class="btn sm" :class="{ 'btn-line': allocModal.mode !== 'manual' }" :aria-pressed="allocModal.mode === 'manual'" @click="setAllocMode('manual')">{{ tx('Manual') }}</button>
      </div>

      <p v-if="products.length === 0" class="mute tc">{{ tx('No revenue streams selected.') }}</p>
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

    <!-- ══ DIALOG: Payment Terms ═════════════════════════════════════════════ -->
    <ZvModal :open="payModal.open" :title="tx('{v} Payment', { v: assets[payModal.assetIdx]?.payment_term === 'installment' ? 'Installment' : 'Custom' })"
      dismiss="backdrop" @close="payModal.open = false">
      <!-- Installment config -->
      <template v-if="assets[payModal.assetIdx]?.payment_term === 'installment'">
        <div class="pair-grid">
          <label class="fld">
            <span class="fld-label">{{ tx('Reservation %') }}</span>
            <input type="number" min="0" max="100" step="1" v-model.number="payModal.form.reservation_pct" @input="calcPayRemaining" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('Contractual %') }}</span>
            <input type="number" min="0" max="100" step="1" v-model.number="payModal.form.contractual_pct" @input="calcPayRemaining" class="inp" />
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
            <input type="number" min="0" max="100" step="1" v-model.number="t.rate" :data-test="`tranche-rate-${ti}`" class="inp" />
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
    <ZvDrawer :open="writeupOpen" :title="tx('New Branch Assets Write-up')" :eyebrow="tx('🏪 Write-up')" :subtitle="study.name" @close="writeupOpen = false">
      <h4>{{ tx('New Branch Opening Dates') }}</h4>
      <div v-if="newBranchMonths.length > 0" class="row gap2 mb3 month-badges">
        <span v-for="m in newBranchMonths" :key="m" class="badge b-green">{{ m }}</span>
      </div>
      <p v-else class="mute small">{{ tx('No branch opening dates found.') }}</p>

      <h4>{{ tx('Asset Summary (per branch)') }}</h4>
      <div class="tw nomax mb3">
        <table class="writeup-table">
          <thead>
            <tr>
              <th>{{ tx('Asset') }}</th>
              <th class="num">{{ tx('Count') }}</th>
              <th class="num">{{ tx('Total / Branch') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(asset, i) in assets" :key="i">
              <td>{{ asset.asset_name || tx('(unnamed)') }}</td>
              <td class="num">{{ asset.count }}</td>
              <td class="num">{{ fmt(asset.total) }}</td>
            </tr>
            <tr v-if="assets.length > 0" class="tot">
              <td colspan="2" class="wide-cell">{{ tx('CAPEX / Branch') }}</td>
              <td class="num">{{ fmt(capexPerBranch) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <h4>{{ tx('Narrative') }}</h4>
      <textarea v-model="writeupText" rows="6" class="pin writeup-notes"
        :placeholder="tx('Describe the branch asset standard kit, procurement timeline, and investment rationale per branch…')"></textarea>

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
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { useZvToast } from '@/Utils/zvToast.js'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:             Object,
  study:               Object,
  products:            Array,
  sectionStatuses:     { type: Object, default: () => ({}) },
  revenueStreams:      { type: Array, default: () => [] },
  branchAssetSettings: { type: Array, default: () => [] },
  newBranchMonths:     { type: Array, default: () => [] },  // array of 'YYYY-MM' strings
  savedAssets:         { type: Array, default: () => [] },
  writeupText:         { type: String, default: '' },
})

// ── Whether there are new branches ────────────────────────────
const hasNewBranches = computed(() => props.newBranchMonths && props.newBranchMonths.length > 0)

// ── Status badge ──────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.fixed_assets_new_branches
  if (s?.is_calculated && !s?.needs_recalculation) return 'badge b-green'
  if (s?.needs_recalculation) return 'badge b-amber'
  return s?.is_saved ? 'badge' : 'badge b-na'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.fixed_assets_new_branches
  if (s?.is_calculated && !s?.needs_recalculation) return '● Calculated'
  if (s?.needs_recalculation) return '● Stale'
  if (s?.is_saved) return '● Saved'
  return '○ Not started'
})

function fmt(n) {
  if (!n && n !== 0) return '—'
  return Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 })
}

// ── Assets ────────────────────────────────────────────────────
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
    admin_dep_pct: 0,
    cos_dep_pct: 100,
    product_allocation: [],
    alloc_mode: 'revenue',
    replacement_cost_pct: 0,
    replacement_interval: '5y',
    payment_term: 'cash',
    installment_config: null,
    custom_payment: null,
  }
}

const assets = reactive(
  (props.savedAssets || []).map(a => ({ _uid: ++_uid, ...a }))
)

function addAsset() { assets.push(newAsset()) }
function removeAsset(idx) { assets.splice(idx, 1) }

function calcTotal(asset) {
  asset.total = (asset.count || 0) * (asset.unit_amount || 0)
}
function syncCosDep(asset) {
  asset.cos_dep_pct = Math.max(0, 100 - (asset.admin_dep_pct || 0))
}
function onPaymentTermChange(asset) {
  asset.installment_config = null
  asset.custom_payment = null
}
function hasPaymentConfig(asset) {
  return (asset.payment_term === 'installment' && asset.installment_config?.count)
      || (asset.payment_term === 'customize' && asset.custom_payment?.tranches?.some(t => t.rate > 0))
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
      after_months:    e.after_months    || 0,
      grace_period:    e.grace_period    || 0,
      count:           e.count           || 1,
      interval:        e.interval        || 'monthly',
    }
    calcPayRemaining()
  } else {
    const ex = asset.custom_payment?.tranches || []
    payModal.tranches = Array.from({ length: 5 }, (_, i) => ({
      rate:  ex[i]?.rate  || 0,
      days:  ex[i]?.days  || 0,
      basis: ex[i]?.basis || 'execution',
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

// ── Totals ────────────────────────────────────────────────────
const capexPerBranch = computed(() => assets.reduce((s, a) => s + (a.total || 0), 0))
const totalCapex     = computed(() => capexPerBranch.value * (props.newBranchMonths?.length || 0))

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
  allocModal.cosDep = assets[idx].cos_dep_pct ?? 100
  const existing = assets[idx].product_allocation || []
  const savedMode = assets[idx].alloc_mode || 'revenue'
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

// ── Save / Calculate ──────────────────────────────────────────
const saving      = ref(false)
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
  const c = document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN='))
  return c ? decodeURIComponent(c.split('=')[1]) : ''
}
async function apiFetch(url, options = {}) {
  return fetch(url, {
    credentials: 'include',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': csrfToken(), ...options.headers },
    ...options,
  })
}

async function saveRows() {
  saving.value = true
  try {
    const payload = assets.map(({ _uid, ...rest }) => rest)
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/new-branches/save`,
      { method: 'POST', body: JSON.stringify({ assets_data: payload }) }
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
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/new-branches/calculate`,
      { method: 'POST', body: JSON.stringify({ assets_data: payload }) }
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
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/new-branches/save`,
      { method: 'POST', body: JSON.stringify({ assets_data: payload }) }
    )
    const json = await res.json()
    if (json.success) {
      leaving = true
      router.visit(`/companies/${props.company.id}/financial-studies/${props.study.id}/opening-balance`, { onFinish: () => { saving.value = false } })
    } else showFlash(json.message || tx('Save failed.'), 'error')
  } catch (e) { showFlash(tx('Save failed.'), 'error') }
  finally { if (!leaving) saving.value = false }
}

// ── Write-up ──────────────────────────────────────────────────
const writeupOpen   = ref(false)
const writeupText   = ref(props.writeupText || '')
const savingWriteup = ref(false)

async function saveWriteup() {
  savingWriteup.value = true
  try {
    await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/writeup`,
      { method: 'POST', body: JSON.stringify({ step: 'fixed_assets_new_branches', text: writeupText.value }) }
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

/* a cell across the row: its text is not cut (the ZAVERO table cuts a first cell at 150px) */
.writeup-table td.wide-cell {
  max-width: none;
}
</style>
