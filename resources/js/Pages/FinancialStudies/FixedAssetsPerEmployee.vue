<template>
  <Head :title="`Fixed Assets (Per Employee) — ${study.name}`" />
  <ZaveroLayout accent="violet">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="fixed_assets_per_employee" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">← Back to Studies</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">Fixed Assets</p>
          <span :class="statusBadgeClass">{{ statusLabel }}</span>
        </div>
        <h2>Fixed Assets Per Employee</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <p v-if="assets.length > 0" class="small mute mt2 mb0">Assets: <b class="num">{{ assets.length }}</b></p>
        <button type="button" class="btn btn-line sm mt2" @click="writeupOpen = true">
          <ZvIcon name="report" :size="15" /> Write-up
        </button>
      </div>
    </div>

    <div class="fa-page">

        <!-- no employee assets in company settings -->
        <div v-if="employeeAssetSettings.length === 0" class="note">
          <strong>No Employee Fixed Assets Configured</strong><br>
          Go to <strong>Company Settings → Fixed Assets</strong> and tag assets as <strong>Employee Assets</strong> first.
        </div>

        <!-- how the assets are bought -->
        <div class="note info">
          <strong>Logic:</strong> Employee assets are purchased when a new hire joins. The purchase date equals the hiring start date from the <strong>Manpower Projection</strong> or <strong>Microfinance Branches</strong> plan — not a fixed date you enter here. Define the asset, which departments/titles receive it, cost, and depreciation.
        </div>

        <div class="section-head">
          <p class="mute small mb0">Define per-employee assets — purchased at each new employee's start date.</p>
          <button type="button" class="btn sm" @click="addAsset">+ Add Asset</button>
        </div>

        <!-- Empty state -->
        <div v-if="assets.length === 0" class="empty">
          <span class="empty-icon" aria-hidden="true">👤</span>
          <p class="mute small mb0">No employee assets yet. Click "Add Asset" to begin.</p>
        </div>

        <!-- ── Asset Cards ── -->
        <section v-for="(asset, idx) in assets" :key="asset._uid" class="card asset-card">
          <div class="section-head">
            <div class="row gap2">
              <p class="eyebrow mb0">Asset #{{ idx + 1 }}</p>
              <strong v-if="asset.asset_name">— {{ asset.asset_name }}</strong>
              <span v-if="asset.unit_amount > 0" class="badge num">{{ fmt(asset.unit_amount) }} / employee</span>
            </div>
            <button type="button" class="xbtn" title="Remove asset" aria-label="Remove asset" @click="removeAsset(idx)">✕</button>
          </div>

          <!-- ROW 1: Core fields — no start/end date -->
          <div class="fa-grid">
            <label class="fld span2">
              <span class="fld-label">Asset Name</span>
              <select v-model="asset.asset_name" class="sel">
                <option value="">— Select Asset —</option>
                <option v-for="a in employeeAssetSettings" :key="a.id" :value="a.asset_name">{{ a.asset_name }}</option>
              </select>
            </label>
            <label class="fld">
              <span class="fld-label">Unit Amount / Employee</span>
              <input type="number" min="0" step="0.01" v-model.number="asset.unit_amount" class="inp" />
            </label>
            <label class="fld">
              <span class="fld-label">Unit Amt. Inc. %</span>
              <span class="cin">
                <input type="number" min="0" max="100" step="0.1" v-model.number="asset.unit_amount_increase_pct" class="inp" placeholder="0" />
                <span class="cin-suffix">%</span>
              </span>
            </label>
            <label class="fld">
              <span class="fld-label">Dep. Duration</span>
              <select v-model.number="asset.depreciation_duration" class="sel">
                <option :value="0">No Depreciation</option>
                <option v-for="y in 20" :key="y" :value="y">{{ y }} Year{{ y > 1 ? 's' : '' }}</option>
              </select>
            </label>
            <!-- Replacement Cost % (phase 6: the % of the asset's gross bought again every interval, as Vero) -->
            <label class="fld">
              <span class="fld-label">Replacement Cost %</span>
              <span class="cin">
                <input type="number" min="0" max="100" step="0.1" v-model.number="asset.replacement_cost_pct" data-test="replacement-cost" class="inp" />
                <span class="cin-suffix">%</span>
              </span>
            </label>
            <label class="fld">
              <span class="fld-label">Replacement Interval</span>
              <select v-model="asset.replacement_interval" data-test="replacement-interval" class="sel">
                <option value="1y">1 Year</option>
                <option value="2y">2 Years</option>
                <option value="3y">3 Years</option>
                <option value="4y">4 Years</option>
                <option value="5y">5 Years</option>
              </select>
            </label>
            <label class="fld">
              <span class="fld-label">Admin Dep. %</span>
              <span class="cin">
                <input type="number" min="0" max="100" step="0.1" v-model.number="asset.admin_dep_pct" @input="syncCosDep(asset)" class="inp" />
                <span class="cin-suffix">%</span>
              </span>
            </label>
            <div class="fld">
              <span class="fld-label">Cost of Service Dep. %</span>
              <span class="calc-box num">{{ asset.cos_dep_pct.toFixed(1) }}<span class="cin-suffix">%</span></span>
            </div>
            <div class="fld">
              <span class="fld-label">CoS Dep. Allocation</span>
              <button type="button" class="btn btn-line wide-btn" :class="{ 'is-set': asset.product_allocation && asset.product_allocation.length > 0 }"
                @click="openAllocModal(idx)">
                {{ asset.product_allocation && asset.product_allocation.length > 0
                  ? (asset.alloc_mode === 'revenue' ? 'By Revenue % ✓' : 'Manual ✓')
                  : 'Allocate' }}
              </button>
            </div>
          </div>

          <!-- ROW 2: Department & Title selectors (multi-select chips) -->
          <div class="fa-grid pair-cols">
            <div class="fld" data-dropdown>
              <span class="fld-label">
                Apply to Departments
                <span class="unit">(leave empty = all departments)</span>
              </span>
              <div class="ms-box" @click.stop="toggleDeptDropdown(idx, $event)">
                <span v-for="deptId in asset.applied_departments" :key="deptId" class="chip chip-dept">
                  {{ getDeptName(deptId) }}
                  <button type="button" aria-label="Remove department" @click.stop="removeDept(asset, deptId)">×</button>
                </span>
                <span v-if="asset.applied_departments.length === 0" class="mute">All departments</span>
                <ZvIcon name="chevronDown" :size="16" class="ms-chev" />
              </div>
              <!-- Dept list — teleported to body so no card cuts it off -->
              <Teleport to="body">
                <div v-if="deptDropdownOpen === idx" data-dropdown class="ms-panel fixed-panel" :style="deptDropdownStyle">
                  <p v-if="departments.length === 0" class="ms-empty mute small">No departments configured</p>
                  <button v-for="dept in departments" :key="dept.id" type="button" class="ms-opt"
                    :class="{ on: asset.applied_departments.includes(dept.id) }" @click.stop="toggleDept(asset, dept.id)">
                    <span class="ms-tick" aria-hidden="true">✓</span>
                    {{ dept.name }}
                  </button>
                </div>
              </Teleport>
            </div>

            <div class="fld" data-dropdown>
              <span class="fld-label">
                Apply to Job Titles
                <span class="unit">(leave empty = all titles)</span>
              </span>
              <div class="ms-box" @click.stop="toggleTitleDropdown(idx, $event)">
                <span v-for="titleId in asset.applied_titles" :key="titleId" class="chip chip-title">
                  {{ getTitleName(titleId) }}
                  <button type="button" aria-label="Remove job title" @click.stop="removeTitle(asset, titleId)">×</button>
                </span>
                <span v-if="asset.applied_titles.length === 0" class="mute">All titles</span>
                <ZvIcon name="chevronDown" :size="16" class="ms-chev" />
              </div>
              <!-- Title list — teleported to body so no card cuts it off -->
              <Teleport to="body">
                <div v-if="titleDropdownOpen === idx" data-dropdown class="ms-panel fixed-panel" :style="titleDropdownStyle">
                  <p v-if="filteredTitles(asset).length === 0" class="ms-empty mute small">
                    {{ asset.applied_departments.length > 0 ? 'No titles in selected departments' : 'No titles configured' }}
                  </p>
                  <button v-for="title in filteredTitles(asset)" :key="title.id" type="button" class="ms-opt"
                    :class="{ on: asset.applied_titles.includes(title.id) }" @click.stop="toggleTitle(asset, title.id)">
                    <span class="ms-tick" aria-hidden="true">✓</span>
                    <span>{{ title.title_name }}</span>
                    <span class="ms-note mute small">{{ getDeptName(title.manpower_department_id) }}</span>
                  </button>
                </div>
              </Teleport>
            </div>
          </div>
        </section>

        <div class="toolbar">
          <button type="button" class="btn btn-line" :disabled="saving || calculating" @click="saveRows">
            {{ saving ? 'Saving…' : 'Save' }}
          </button>
          <button type="button" class="btn" :disabled="calculating || saving || assets.length === 0" @click="calculate">
            <ZvIcon name="calculator" :size="15" /> {{ calculating ? 'Calculating…' : 'Calculate' }}
          </button>
          <button type="button" class="btn" :disabled="saving || calculating" @click="saveAndNext">
            Save &amp; Next › <span class="small">Branch Assets</span>
          </button>
        </div>

    </div>

    <!-- ══ DIALOG: CoS Dep Allocation ═══════════════════════════════════════ -->
    <ZvModal :open="allocModal.open" title="Allocate CoS Depreciation"
      :subtitle="`Distribute CoS Dep. ${allocModal.cosDep}% across revenue streams`" dismiss="backdrop" @close="allocModal.open = false">
      <div class="seg mb3" role="group" aria-label="Allocation">
        <button type="button" class="btn sm" :class="{ 'btn-line': allocModal.mode !== 'revenue' }" :aria-pressed="allocModal.mode === 'revenue'" @click="setAllocMode('revenue')">By Revenue %</button>
        <button type="button" class="btn sm" :class="{ 'btn-line': allocModal.mode !== 'manual' }" :aria-pressed="allocModal.mode === 'manual'" @click="setAllocMode('manual')">Manual</button>
      </div>

      <p v-if="products.length === 0" class="mute tc">No revenue streams selected.</p>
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
              <td>Total</td>
              <td class="num">
                <span class="badge" :class="allocTotal === 100 ? 'b-green' : 'b-red'">{{ allocTotal.toFixed(2) }}%</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <template #footer>
        <button type="button" class="btn btn-line" @click="allocModal.open = false">Cancel</button>
        <button type="button" class="btn" :disabled="allocTotal !== 100" @click="saveAlloc">Save Allocation</button>
      </template>
    </ZvModal>

    <!-- ══ WRITE-UP DRAWER ═══════════════════════════════════════════════════ -->
    <ZvDrawer :open="writeupOpen" title="Per-Employee Assets Write-up" eyebrow="👤 Write-up" :subtitle="study.name" @close="writeupOpen = false">
      <h4>Asset Summary</h4>
      <div class="tw nomax mb3">
        <table class="writeup-table">
          <thead>
            <tr>
              <th>Asset</th>
              <th class="num">Cost / Employee</th>
              <th class="num">Dep. Years</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(asset, i) in assets" :key="i">
              <td>{{ asset.asset_name || '(unnamed)' }}</td>
              <td class="num">{{ fmt(asset.unit_amount) }}</td>
              <td class="num">{{ asset.depreciation_duration || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <h4>Narrative</h4>
      <textarea v-model="writeupText" rows="8" class="pin writeup-notes"
        placeholder="Describe the employee asset policy, coverage by department/title, and procurement approach…"></textarea>

      <template #footer>
        <button type="button" class="btn btn-line" @click="writeupOpen = false">Close</button>
        <button type="button" class="btn" :disabled="savingWriteup" @click="saveWriteup">
          {{ savingWriteup ? 'Saving…' : 'Save Write-up' }}
        </button>
      </template>
    </ZvDrawer>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted, onBeforeUnmount } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { useZvToast } from '@/Utils/zvToast.js'

const props = defineProps({
  company:               Object,
  study:                 Object,
  products:              Array,
  sectionStatuses:       { type: Object, default: () => ({}) },
  revenueStreams:        { type: Array, default: () => [] },
  employeeAssetSettings: { type: Array, default: () => [] },
  departments:           { type: Array, default: () => [] },
  allTitles:             { type: Array, default: () => [] },
  savedAssets:           { type: Array, default: () => [] },
  writeupText:           { type: String, default: '' },
})

// ── Status badge ──────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.fixed_assets_per_employee
  if (s?.is_calculated && !s?.needs_recalculation) return 'badge b-green'
  if (s?.needs_recalculation) return 'badge b-amber'
  return s?.is_saved ? 'badge' : 'badge b-na'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.fixed_assets_per_employee
  if (s?.is_calculated && !s?.needs_recalculation) return '● Calculated'
  if (s?.needs_recalculation) return '● Stale'
  if (s?.is_saved) return '● Saved'
  return '○ Not started'
})

function fmt(n) {
  if (!n && n !== 0) return '—'
  return Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 })
}

// ── Lookup helpers ────────────────────────────────────────────
function getDeptName(id) {
  return props.departments.find(d => d.id === id)?.name || `Dept ${id}`
}
function getTitleName(id) {
  return props.allTitles.find(t => t.id === id)?.title_name || `Title ${id}`
}
function filteredTitles(asset) {
  if (asset.applied_departments.length === 0) return props.allTitles
  return props.allTitles.filter(t => asset.applied_departments.includes(t.manpower_department_id))
}

// ── Dropdown state ────────────────────────────────────────────
const deptDropdownOpen  = ref(null)
const titleDropdownOpen = ref(null)
const deptDropdownStyle  = ref({})
const titleDropdownStyle = ref({})

function calcDropdownStyle(rect) {
  const dropdownH = 192 // max-h-48 = 12rem = 192px
  const viewH = window.innerHeight
  const spaceBelow = viewH - rect.bottom
  const spaceAbove = rect.top
  const openUpward = spaceBelow < dropdownH + 8 && spaceAbove > spaceBelow
  return {
    left:   rect.left + 'px',
    width:  rect.width + 'px',
    ...(openUpward
      ? { bottom: (viewH - rect.top + 4) + 'px', top: 'auto' }
      : { top: (rect.bottom + 4) + 'px', bottom: 'auto' }
    ),
  }
}

function toggleDeptDropdown(idx, event) {
  titleDropdownOpen.value = null
  if (deptDropdownOpen.value === idx) {
    deptDropdownOpen.value = null
    return
  }
  const rect = event.currentTarget.getBoundingClientRect()
  deptDropdownStyle.value = calcDropdownStyle(rect)
  deptDropdownOpen.value = idx
}
function toggleTitleDropdown(idx, event) {
  deptDropdownOpen.value = null
  if (titleDropdownOpen.value === idx) {
    titleDropdownOpen.value = null
    return
  }
  const rect = event.currentTarget.getBoundingClientRect()
  titleDropdownStyle.value = calcDropdownStyle(rect)
  titleDropdownOpen.value = idx
}

// Close dropdowns on outside click, while the page is open
function closeDropdownsOutside(e) {
  if (!e.target.closest('[data-dropdown]')) {
    deptDropdownOpen.value = null
    titleDropdownOpen.value = null
  }
}
onMounted(() => window.addEventListener('click', closeDropdownsOutside))
onUnmounted(() => window.removeEventListener('click', closeDropdownsOutside))

function toggleDept(asset, deptId) {
  const i = asset.applied_departments.indexOf(deptId)
  if (i === -1) {
    asset.applied_departments.push(deptId)
  } else {
    asset.applied_departments.splice(i, 1)
    // Remove titles that belong to this dept
    asset.applied_titles = asset.applied_titles.filter(tid => {
      const title = props.allTitles.find(t => t.id === tid)
      return title && title.manpower_department_id !== deptId
    })
  }
}
function removeDept(asset, deptId) {
  toggleDept(asset, deptId)
}
function toggleTitle(asset, titleId) {
  const i = asset.applied_titles.indexOf(titleId)
  if (i === -1) asset.applied_titles.push(titleId)
  else asset.applied_titles.splice(i, 1)
}
function removeTitle(asset, titleId) {
  toggleTitle(asset, titleId)
}

// ── Assets ────────────────────────────────────────────────────
let _uid = 0
function newAsset() {
  return {
    _uid: ++_uid,
    asset_name: '',
    unit_amount: 0,
    unit_amount_increase_pct: 0,
    depreciation_duration: 3,
    admin_dep_pct: 0,
    cos_dep_pct: 100,
    product_allocation: [],
    alloc_mode: 'revenue',
    applied_departments: [],
    applied_titles: [],
    replacement_cost_pct: 0,
    replacement_interval: '5y',
  }
}

const assets = reactive(
  (props.savedAssets || []).map(a => ({ _uid: ++_uid, replacement_cost_pct: 0, replacement_interval: '5y', ...a, applied_departments: a.applied_departments || [], applied_titles: a.applied_titles || [] }))
)

function addAsset() { assets.push(newAsset()) }
function removeAsset(idx) { assets.splice(idx, 1) }

function syncCosDep(asset) {
  asset.cos_dep_pct = Math.max(0, 100 - (asset.admin_dep_pct || 0))
}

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
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/per-employee/save`,
      { method: 'POST', body: JSON.stringify({ assets_data: payload }) }
    )
    const json = await res.json()
    if (json.success) showFlash('Saved successfully.')
    else showFlash(json.message || 'Save failed.', 'error')
  } catch (e) { showFlash('Save failed.', 'error') }
  finally { saving.value = false }
}

async function calculate() {
  calculating.value = true
  try {
    const payload = assets.map(({ _uid, ...rest }) => rest)
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/per-employee/calculate`,
      { method: 'POST', body: JSON.stringify({ assets_data: payload }) }
    )
    const json = await res.json()
    if (json.success) showFlash('Calculated successfully.')
    else showFlash(json.message || 'Calculation failed.', 'error')
  } catch (e) { showFlash('Calculation failed.', 'error') }
  finally { calculating.value = false }
}

async function saveAndNext() {
  saving.value = true
  let leaving = false   // the save worked and the next page is loading: every button stays locked until it has
  try {
    const payload = assets.map(({ _uid, ...rest }) => rest)
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/per-employee/save`,
      { method: 'POST', body: JSON.stringify({ assets_data: payload }) }
    )
    const json = await res.json()
    if (json.success) {
      leaving = true
      router.visit(`/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/new-branches`, { onFinish: () => { saving.value = false } })
    } else showFlash(json.message || 'Save failed.', 'error')
  } catch (e) { showFlash('Save failed.', 'error') }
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
      { method: 'POST', body: JSON.stringify({ step: 'fixed_assets_per_employee', text: writeupText.value }) }
    )
    writeupOpen.value = false
    showFlash('Write-up saved.')
  } catch (e) { showFlash('Write-up save failed.', 'error') }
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

/* the multi-choice lists: chips in a box, the choices in a panel under it */
.pair-cols {
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  align-items: start;
}

.unit {
  margin-inline-start: 4px;
  color: var(--mute);
  font-weight: 500;
}

.ms-box {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px;
  min-height: 34px;
  padding: 3px 8px;
  border: 1.5px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--field);
  cursor: pointer;
}

.ms-box:hover {
  border-color: var(--faint);
}

.ms-box .chip {
  margin: 0;
}

.ms-chev {
  margin-inline-start: auto;
  color: var(--mute);
}

.chip-dept {
  background: color-mix(in srgb, var(--k4) 15%, var(--card));
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
}

.chip-title {
  background: color-mix(in srgb, var(--k6) 15%, var(--card));
  color: color-mix(in srgb, var(--k6) 72%, var(--ink));
}

/* the lists are teleported to body (no card cuts them off); a scoped rule still reaches them */
.ms-panel.fixed-panel {
  position: fixed;
  z-index: 95;
  min-width: 220px;
  max-height: 192px;
  overflow-y: auto;
  padding: 4px 0;
  border: 1px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--card);
  box-shadow: var(--shadow-pop);
}

.fixed-panel .ms-opt {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 7px 12px;
  border: 0;
  background: transparent;
  color: var(--mute);
  font: inherit;
  font-size: 13px;
  text-align: start;
  cursor: pointer;
}

.fixed-panel .ms-opt:hover {
  background: var(--surface-3);
  color: var(--ink);
}

.fixed-panel .ms-opt.on {
  color: var(--sec-ink);
  font-weight: 600;
}

.fixed-panel .ms-tick {
  color: var(--faint);
}

.fixed-panel .ms-opt.on .ms-tick {
  color: var(--green-ink);
}

.fixed-panel .ms-note {
  margin-inline-start: auto;
}

.fixed-panel .ms-empty {
  margin: 0;
  padding: 7px 12px;
}
</style>
