<template>
  <ZaveroLayout accent="blue" :title="tx('Customer Credit Rating — {name}', { name: company.name })">

    <div class="pagehead">
      <div>
        <p class="eyebrow">{{ tx('Tools') }}</p>
        <h2>{{ tx('Customer Credit Rating') }}</h2>
        <p class="lead mb0">{{ tx('Assess customer creditworthiness before lending') }}</p>
      </div>
    </div>

    <nav class="subtabs" :aria-label="tx('Customer credit rating')">
      <button type="button" :class="{ on: activeTab === 'assess' }" :aria-pressed="String(activeTab === 'assess')" @click="activeTab = 'assess'">{{ tx('New Assessment') }}</button>
      <button type="button" :class="{ on: activeTab === 'history' }" :aria-pressed="String(activeTab === 'history')" @click="activeTab = 'history'">{{ tx('History') }} <span v-if="localSessions.length" class="badge cc-count">{{ localSessions.length }}</span></button>
      <button type="button" :class="{ on: activeTab === 'compare' }" :aria-pressed="String(activeTab === 'compare')" @click="activeTab = 'compare'">{{ tx('Compare') }}</button>
    </nav>

    <!-- ── the new assessment ── -->
    <template v-if="activeTab === 'assess'">

      <!-- step 1: the product -->
      <section class="card">
        <h3>{{ tx('Step 1 — Select Product') }}</h3>
        <div class="row gap2 cc-products">
          <button v-for="pt in productTypes" :key="pt" type="button" class="btn sm" :class="{ 'btn-line': selectedProduct !== pt }" :aria-pressed="String(selectedProduct === pt)" @click="selectProduct(pt)">{{ formatProductLabel(pt) }}</button>
        </div>
      </section>

      <template v-if="selectedProduct">

        <!-- step 2: the scorecard -->
        <section class="card">
          <h3>{{ tx('Step 2 — Scorecard') }}</h3>
          <p class="mute small">{{ tx('Score each criterion from 1 (Very Poor) to 5 (Excellent)') }}</p>

          <p class="cc-label">{{ tx('Universal Criteria') }}</p>
          <div class="cc-crits">
            <div v-for="c in universalCriteria" :key="c.key" class="cc-crit">
              <div>
                <p class="cc-crit-label mb0">{{ tx(c.label) }}</p>
                <p class="mute small mb0">{{ tx(c.description) }}</p>
              </div>
              <div class="row gap2 cc-crit-end">
                <span class="badge cc-weight">{{ fmt(getWeight(c.key)) }}%</span>
                <div class="cc-scores">
                  <button v-for="s in [1,2,3,4,5]" :key="s" type="button" class="cc-score" :class="scoreFor(c.key) === s ? scoreClass(s) : ''" :aria-pressed="String(scoreFor(c.key) === s)" :aria-label="tx('{label} score {s}', { label: c.label, s: s })" @click="setScore(c.key, s)">{{ s }}</button>
                </div>
              </div>
              <textarea v-model="criterionNotes[c.key]" class="inp cc-note" rows="1" :placeholder="tx('Optional notes…')" :aria-label="tx('{label} notes', { label: c.label })"></textarea>
            </div>
          </div>

          <p class="cc-label">{{ tx('{formatProductLabel} — Specific Criteria', { formatProductLabel: formatProductLabel(selectedProduct) }) }}</p>
          <div class="cc-crits">
            <div v-for="c in currentProductCriteria" :key="c.key" class="cc-crit">
              <div>
                <p class="cc-crit-label mb0">{{ tx(c.label) }}</p>
                <p class="mute small mb0">{{ tx(c.description) }}</p>
              </div>
              <div class="row gap2 cc-crit-end">
                <span class="badge cc-weight">{{ fmt(getWeight(c.key)) }}%</span>
                <div class="cc-scores">
                  <button v-for="s in [1,2,3,4,5]" :key="s" type="button" class="cc-score" :class="scoreFor(c.key) === s ? scoreClass(s) : ''" :aria-pressed="String(scoreFor(c.key) === s)" :aria-label="tx('{label} score {s}', { label: c.label, s: s })" @click="setScore(c.key, s)">{{ s }}</button>
                </div>
              </div>
              <textarea v-model="criterionNotes[c.key]" class="inp cc-note" rows="1" :placeholder="tx('Optional notes…')" :aria-label="tx('{label} notes', { label: c.label })"></textarea>
            </div>
          </div>

          <p class="cc-total small mb0" :class="weightTotalOk ? 'pos' : 't-amber'"><span aria-hidden="true">{{ weightTotalOk ? '✓' : '⚠' }}</span> {{ tx('Total weight: {fmt}% {v}', { fmt: fmt(totalWeight), v: weightTotalOk ? '(balanced)' : '— weights should sum to 100%' }) }}</p>
        </section>

        <!-- step 3: the KPI policy check -->
        <section class="card cc-kpis-card">
          <h3>{{ tx('Step 3 — KPI Policy Check') }}</h3>
          <p class="mute small">{{ tx('Enter actual values — thresholds from Company Settings (overridable)') }}</p>
          <p v-if="overriddenCount > 0" class="note">{{ tx('{overriddenCount} threshold(s) overridden from company defaults in this session', { overriddenCount: overriddenCount }) }}</p>

          <div class="tw nomax cc-kpis">
            <table>
              <thead>
                <tr>
                  <th>{{ tx('KPI') }}</th>
                  <th>{{ tx('Operator') }}</th>
                  <th>{{ tx('Threshold') }}</th>
                  <th>{{ tx('Actual Value') }}</th>
                  <th>{{ tx('Result') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="kpi in sessionKpis" :key="kpi.kpi_key">
                  <td class="name-cell">{{ kpi.kpi_label }} <span v-if="kpi.unit" class="mute small">({{ kpi.unit }})</span></td>
                  <td><span class="num">{{ kpi.threshold_operator === 'gte' ? '≥' : '≤' }}</span></td>
                  <td>
                    <div class="row cc-thr">
                      <input v-model.number="kpi.threshold_value" type="number" step="0.01" class="inp" :aria-label="tx('{kpi_label} threshold', { kpi_label: kpi.kpi_label })" @input="markOverridden(kpi)" />
                      <span v-if="kpi.threshold_overridden" class="cc-mark" :title="tx('Overridden from default')">*</span>
                    </div>
                  </td>
                  <td><input v-model.number="kpi.actual_value" type="number" step="0.01" class="inp" placeholder="—" :aria-label="tx('{kpi_label} actual value', { kpi_label: kpi.kpi_label })" /></td>
                  <td>
                    <span v-if="kpi.actual_value !== null && kpi.actual_value !== ''" :class="kpiPassClass(kpi)">{{ kpiPassed(kpi) ? tx('✅ Pass') : tx('❌ Fail') }}</span>
                    <span v-else class="mute">—</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- step 4: run and save -->
        <section class="card cc-actions">
          <div class="row gap2">
            <button type="button" class="btn" :disabled="calculating" @click="runCalculation">{{ calculating ? tx('Calculating…') : tx('Run Assessment') }}</button>
            <template v-if="result">
              <input v-model="sessionName" type="text" class="inp cc-name" :placeholder="tx('Session name to save…')" :aria-label="tx('Session name')" />
              <button type="button" class="btn" :disabled="saving || !sessionName.trim()" @click="saveSession">{{ saving ? tx('Saving…') : tx('Save') }}</button>
            </template>
          </div>
        </section>

        <div v-if="error" class="note bad row cc-error">{{ error }} <button type="button" class="cc-x" :aria-label="tx('Dismiss')" @click="error = null">✕</button></div>

        <!-- step 5: the result -->
        <section v-if="result" class="card cc-results">
          <div class="row cc-results-head">
            <h3 class="mb0">{{ tx('Assessment Results') }}</h3>
            <div class="row gap2">
              <button type="button" class="btn btn-line sm" @click="printResults">{{ tx('Print') }}</button>
              <span v-if="!lastSavedSession" class="btn btn-line sm cc-off" aria-disabled="true" :title="tx('Save the session first to export Excel')">{{ tx('Export Excel') }}</span>
              <a v-else :href="route('company.customer-credit.export', { company: company.id, sessionId: parseInt(lastSavedSession.id) })" class="btn btn-line sm">{{ tx('Export Excel') }}</a>
            </div>
          </div>

          <div class="tiles cc-tiles">
            <div class="tile">
              <span>{{ tx('Credit Score') }}</span>
              <b>{{ fmt(result.overall_score) }}</b>
              <span><span class="num">/ 100</span></span>
            </div>
            <div class="tile cc-grade" :class="gradeColor(result.overall_grade)">
              <span>{{ tx('Grade') }}</span>
              <b>{{ result.overall_grade }}</b>
            </div>
            <div class="tile cc-rec">
              <span>{{ tx('Recommendation') }}</span>
              <b class="t-sm">{{ result.recommendation }}</b>
            </div>
            <div class="tile" :class="result.red_flags_count > 0 ? 'warn' : 'ok'">
              <span>{{ tx('Policy Flags') }}</span>
              <b>{{ tx('{red_flags_count} KPI{v}', { red_flags_count: result.red_flags_count, v: result.red_flags_count !== 1 ? 's' : '' }) }}</b>
              <span>{{ result.red_flags_count > 0 ? tx('below threshold') : tx('all clear') }}</span>
            </div>
          </div>

          <!-- the grade scale and where the score falls on it -->
          <div class="cc-scale">
            <!-- each number is as wide as its band, so it starts where its score is on the bar -->
            <div class="cc-axis small mute">
              <span v-for="band in scaleBands" :key="band.grade" :style="{ width: band.width + '%' }">{{ band.min }}</span>
              <span class="cc-axis-end">100</span>
            </div>
            <div class="cc-bar">
              <div v-for="band in scaleBands" :key="band.grade" class="cc-band" :class="gradeColor(band.grade)" :style="{ width: band.width + '%' }"><span>{{ band.grade }}</span></div>
              <div class="cc-needle" :style="{ '--at': result.overall_score + '%' }"></div>
            </div>
          </div>

          <!-- the KPI policy flags (informational) -->
          <template v-if="result.red_flags_count > 0">
            <div class="row gap2 cc-flags-head">
              <strong class="t-amber">{{ tx('{red_flags_count} KPI threshold{v} not met', { red_flags_count: result.red_flags_count, v: result.red_flags_count > 1 ? 's' : '' }) }}</strong>
              <span class="badge b-amber">{{ tx('Policy check — informational only') }}</span>
            </div>
            <div v-for="kpi in failedKpis" :key="kpi.kpi_key" class="row cc-flag">
              <strong>{{ kpiLabel(kpi.kpi_key) }}</strong>
              <span class="small mute">{{ tx('Required') }} <span class="num">{{ kpi.threshold_operator === 'gte' ? '≥' : '≤' }}</span> <b class="t-amber">{{ fmt(kpi.threshold_value) }}</b> {{ tx('· Actual:') }} <b class="cc-ink">{{ fmt(kpi.actual_value) }}</b></span>
            </div>
          </template>
        </section>

      </template>
    </template>

    <!-- ── the saved sessions ── -->
    <template v-if="activeTab === 'history'">
      <div v-if="!localSessions.length" class="empty">{{ tx('No saved sessions yet. Run and save an assessment to see it here.') }}</div>
      <div v-else class="cc-sessions">
        <section v-for="s in localSessions" :key="s.id" class="card cc-session">
          <div class="row cc-session-main">
            <div>
              <p class="mb0"><strong>{{ s.session_name }}</strong></p>
              <p class="mute small mb0 cc-sub">{{ formatProductLabel(s.product_type) }} · {{ s.created_at }}</p>
            </div>
            <div class="row cc-stats">
              <div class="cc-stat">
                <span class="mute small">{{ tx('Score') }}</span>
                <strong class="num">{{ fmt(s.overall_score) }}</strong>
              </div>
              <div class="cc-stat">
                <span class="mute small">{{ tx('Grade') }}</span>
                <strong class="cc-rated" :class="gradeColor(s.overall_grade)">{{ s.overall_grade }}</strong>
              </div>
              <div class="cc-stat">
                <span class="mute small">{{ tx('Red Flags') }}</span>
                <strong :class="s.red_flags_count > 0 ? 'neg' : 'pos'">{{ s.red_flags_count }}</strong>
              </div>
            </div>
          </div>
          <div class="row gap2 cc-session-actions">
            <button type="button" class="btn btn-line sm" @click="reloadSession(s)">{{ tx('Load & Edit') }}</button>
            <a :href="route('company.customer-credit.export', { company: company.id, sessionId: parseInt(s.id) })" class="btn btn-line sm">{{ tx('Export Excel') }}</a>
            <button type="button" class="btn btn-line sm dng" @click="confirmDelete(s)">{{ tx('Delete') }}</button>
          </div>
        </section>
      </div>
    </template>

    <!-- ── two sessions side by side ── -->
    <template v-if="activeTab === 'compare'">
      <section class="card">
        <h3>{{ tx('Select Two Sessions to Compare') }}</h3>
        <div class="cc-picks">
          <div class="fld">
            <label class="fld-label" for="cc-compare-a">{{ tx('Session A') }}</label>
            <select id="cc-compare-a" v-model="compareA" class="sel">
              <option value="">{{ tx('— Session A —') }}</option>
              <option v-for="s in localSessions" :key="s.id" :value="s.id">{{ s.session_name }}</option>
            </select>
          </div>
          <div class="fld">
            <label class="fld-label" for="cc-compare-b">{{ tx('Session B') }}</label>
            <select id="cc-compare-b" v-model="compareB" class="sel">
              <option value="">{{ tx('— Session B —') }}</option>
              <option v-for="s in localSessions" :key="s.id" :value="s.id">{{ s.session_name }}</option>
            </select>
          </div>
        </div>
      </section>

      <div v-if="sessionA && sessionB" class="tw nomax cc-compare">
        <table>
          <thead>
            <tr>
              <th></th>
              <th>{{ sessionA.session_name }}</th>
              <th>{{ sessionB.session_name }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="field in compareFields" :key="field.key">
              <td class="name-cell cc-field">{{ tx(field.label) }}</td>
              <td :class="compareValueClass(field, sessionA, sessionB)"><span class="num">{{ field.format(sessionA) }}</span></td>
              <td :class="compareValueClass(field, sessionB, sessionA)"><span class="num">{{ field.format(sessionB) }}</span></td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-else class="empty">{{ tx('Select two sessions above to compare them side by side.') }}</div>
    </template>

    <!-- the delete question -->
    <ZvModal :open="!!deleteTarget" :title="tx('Delete Session?')" @close="deleteTarget = null">
      <p class="mb0">{{ tx('"{session_name}" will be permanently deleted.', { session_name: deleteTarget?.session_name }) }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="deleteTarget = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-red" @click="deleteSession">{{ tx('Delete') }}</button>
      </template>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import axios from 'axios'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:           { type: Object,  required: true },
  productTypes:      { type: Array,   default: () => [] },
  universalCriteria: { type: Array,   default: () => [] },
  productCriteria:   { type: Object,  default: () => ({}) },
  weightsByProduct:  { type: Object,  default: () => ({}) },
  kpiDefaults:       { type: Array,   default: () => [] },
  sessions:          { type: Array,   default: () => [] },
  gradeScale:        { type: Array,   default: () => [] },
})

// ── State ──────────────────────────────────────────────────────────
const activeTab       = ref('assess')
const selectedProduct = ref(props.productTypes[0] ?? null)
const criterionScores = ref({})   // key → 1-5
const criterionNotes  = ref({})   // key → string
const sessionKpis     = ref([])
const sessionName     = ref('')
const result          = ref(null)
const error           = ref(null)
const lastSavedSession = ref(null)
const calculating     = ref(false)
const saving          = ref(false)
const deleteTarget    = ref(null)
const compareA        = ref('')
const compareB        = ref('')
const localSessions   = ref([...props.sessions])

// ── Derived ────────────────────────────────────────────────────────
const currentProductCriteria = computed(() =>
  props.productCriteria[selectedProduct.value] ?? []
)

const allCriteria = computed(() => [
  ...props.universalCriteria.map(c => ({ ...c, layer: 'universal' })),
  ...currentProductCriteria.value.map(c => ({ ...c, layer: 'product' })),
])

const totalWeight = computed(() =>
  allCriteria.value.reduce((sum, c) => sum + getWeight(c.key), 0)
)
const weightTotalOk = computed(() => Math.abs(totalWeight.value - 100) < 0.5)

const overriddenCount = computed(() =>
  sessionKpis.value.filter(k => k.threshold_overridden).length
)

const failedKpis = computed(() =>
  result.value?.kpi_results?.filter(k => k.passed === false) ?? []
)

const sessionA = computed(() =>
  localSessions.value.find(s => s.id === compareA.value) ?? null
)
const sessionB = computed(() =>
  localSessions.value.find(s => s.id === compareB.value) ?? null
)

// the grade bands from the lowest score to the highest, like the axis; each reaches the next one
const scaleBands = computed(() => {
  const bands = [...props.gradeScale].sort((a, b) => a.min - b.min)
  return bands.map((band, i) => ({ ...band, width: (bands[i + 1]?.min ?? 100) - band.min }))
})

// ── Product selection ──────────────────────────────────────────────
function selectProduct(pt) {
  selectedProduct.value  = pt
  criterionScores.value  = {}
  criterionNotes.value   = {}
  result.value           = null
  error.value            = null
  lastSavedSession.value = null
  sessionName.value      = ''
  initKpis()
}

function initKpis() {
  sessionKpis.value = props.kpiDefaults.map(k => ({
    ...k,
    actual_value:        null,
    threshold_overridden: false,
  }))
}

// Init on load
initKpis()

watch(selectedProduct, () => initKpis())

// ── Scoring helpers ────────────────────────────────────────────────
function setScore(key, val) {
  criterionScores.value = { ...criterionScores.value, [key]: val }
}
function scoreFor(key) { return criterionScores.value[key] ?? 0 }

function getWeight(key) {
  const weights = props.weightsByProduct[selectedProduct.value] ?? {}
  const all     = allCriteria.value
  const defW    = all.length > 0 ? 100 / all.length : 10
  return weights[key] ?? defW
}

// a chosen score in the tone of its level
function scoreClass(s) {
  if (s >= 4) return 'tone-green'
  if (s === 3) return 'tone-amber'
  return 'tone-red'
}

function markOverridden(kpi) {
  const original = props.kpiDefaults.find(k => k.kpi_key === kpi.kpi_key)
  kpi.threshold_overridden = original
    ? Math.abs(kpi.threshold_value - original.threshold_value) > 0.0001
    : true
}

function kpiPassed(kpi) {
  if (kpi.actual_value === null || kpi.actual_value === '') return null
  return kpi.threshold_operator === 'gte'
    ? kpi.actual_value >= kpi.threshold_value
    : kpi.actual_value <= kpi.threshold_value
}
function kpiPassClass(kpi) {
  const p = kpiPassed(kpi)
  if (p === null) return 'mute'
  return p ? 'pos' : 'neg'
}

function kpiLabel(key) {
  return sessionKpis.value.find(k => k.kpi_key === key)?.kpi_label
      ?? props.kpiDefaults.find(k => k.kpi_key === key)?.kpi_label
      ?? key
}

// ── Build payload ──────────────────────────────────────────────────
function buildCriteriaPayload() {
  return allCriteria.value.map(c => ({
    key:   c.key,
    layer: c.layer,
    weight: getWeight(c.key),
    score: criterionScores.value[c.key] ?? 3,
    notes: criterionNotes.value[c.key] ?? '',
  }))
}

function buildKpiPayload() {
  return sessionKpis.value.map(k => ({
    kpi_key:              k.kpi_key,
    threshold_value:      k.threshold_value,
    threshold_operator:   k.threshold_operator,
    actual_value:         k.actual_value !== '' ? k.actual_value : null,
    threshold_overridden: k.threshold_overridden,
  }))
}

// ── Run calculation ────────────────────────────────────────────────
async function runCalculation() {
  calculating.value = true
  result.value      = null
  error.value       = null
  try {
    const { data } = await axios.post(
      route('company.customer-credit.calculate', { company: props.company.id }),
      {
        product_type: selectedProduct.value,
        criteria:     buildCriteriaPayload(),
        kpi_checks:   buildKpiPayload(),
      }
    )
    result.value = data
  } catch (e) {
    error.value = e.response?.data?.message
      || Object.values(e.response?.data?.errors ?? {}).flat().join(' | ')
      || tx('Calculation failed. Please check inputs.')
  } finally {
    calculating.value = false
  }
}

// ── Save session ───────────────────────────────────────────────────
async function saveSession() {
  if (!sessionName.value.trim()) return
  saving.value = true
  error.value  = null
  try {
    const { data } = await axios.post(
      route('company.customer-credit.save', { company: props.company.id }),
      {
        session_name:  sessionName.value.trim(),
        product_type:  selectedProduct.value,
        criteria:      buildCriteriaPayload(),
        kpi_checks:    buildKpiPayload(),
      }
    )
    if (data.success) {
      localSessions.value.unshift(data.session)
      lastSavedSession.value = data.session
      sessionName.value = ''
      activeTab.value   = 'history'
    }
  } catch (e) {
    error.value = e.response?.data?.message
      || Object.values(e.response?.data?.errors ?? {}).flat().join(' | ')
      || tx('Save failed. Please try again.')
  } finally {
    saving.value = false
  }
}

// ── Reload session ─────────────────────────────────────────────────
function reloadSession(s) {
  selectedProduct.value = s.product_type

  // Restore scores and notes
  const scores = {}
  const notes  = {}
  for (const cs of s.criteria_scores) {
    scores[cs.criterion_key] = cs.score
    notes[cs.criterion_key]  = cs.notes ?? ''
  }
  criterionScores.value = scores
  criterionNotes.value  = notes

  // Restore KPIs
  sessionKpis.value = props.kpiDefaults.map(k => {
    const saved = s.kpi_checks.find(c => c.kpi_key === k.kpi_key)
    return saved ? {
      ...k,
      threshold_value:      saved.threshold_value,
      actual_value:         saved.actual_value,
      threshold_overridden: saved.threshold_overridden,
    } : { ...k, actual_value: null, threshold_overridden: false }
  })

  // Restore result display
  result.value = {
    overall_score:   s.overall_score,
    overall_grade:   s.overall_grade,
    recommendation:  s.recommendation,
    red_flags_count: s.red_flags_count,
    kpi_results:     s.kpi_checks,
  }

  sessionName.value = s.session_name
  activeTab.value   = 'assess'
}

// ── Delete session ─────────────────────────────────────────────────
function confirmDelete(s) { deleteTarget.value = s }

async function deleteSession() {
  const s = deleteTarget.value
  if (!s) return
  try {
    await axios.delete(
      route('company.customer-credit.destroy', {
        company: props.company.id,
        sessionId: parseInt(s.id),
      })
    )
    localSessions.value = localSessions.value.filter(x => x.id !== s.id)
    deleteTarget.value = null
  } catch (e) {
    error.value = tx('Delete failed. Please try again.')
    deleteTarget.value = null
  }
}

// ── Compare helpers ────────────────────────────────────────────────
const compareFields = [
  { key: 'product_type',    label: tx('Product'),       format: s => formatProductLabel(s.product_type) },
  { key: 'overall_score',   label: tx('Score'),         format: s => fmt(s.overall_score) + ' / 100' },
  { key: 'overall_grade',   label: tx('Grade'),         format: s => s.overall_grade },
  { key: 'recommendation',  label: tx('Recommendation'),format: s => s.recommendation },
  { key: 'red_flags_count', label: tx('Red Flags'),     format: s => s.red_flags_count + ' KPI(s)' },
  { key: 'created_at',      label: tx('Date'),          format: s => s.created_at },
]

// the better score and the fewer red flags in green
function compareValueClass(field, a, b) {
  if (field.key === 'overall_score') {
    return a.overall_score > b.overall_score ? 'pos' : ''
  }
  if (field.key === 'red_flags_count') {
    return a.red_flags_count < b.red_flags_count ? 'pos' : ''
  }
  return ''
}

// ── Display helpers ────────────────────────────────────────────────
// a grade in its tone: greens for the approvals, amber to red for the conditions and rejections
const GRADE_TONE = {
  AAA: 'tone-green', AA: 'tone-green', A: 'cc-lime',
  BBB: 'tone-amber', BB: 'cc-orange', B: 'tone-red', D: 'cc-deep',
}
function gradeColor(grade) {
  return GRADE_TONE[grade] ?? ''
}

function formatProductLabel(pt) {
  const map = {
    leasing:           'Leasing',
    ijara_mortgage:    tx('Ijara Mortgage'),
    direct_factoring:  tx('Direct Factoring'),
    reverse_factoring: tx('Reverse Factoring'),
    portfolio_mortgage:tx('Portfolio Mortgage'),
    micro_finance:     'Microfinance',
    consumer_finance:  tx('Consumer Finance'),
    sukuk:             'Sukuk',
    securitization:    'Securitization',
  }
  return map[pt] ?? pt
}

// ── Print results ──────────────────────────────────────────────────
function printResults() {
  window.print()
}

function fmt(v) { return v !== null && v !== undefined ? Number(v).toFixed(1) : '—' }
</script>

<style scoped>
.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.cc-count {
  margin-inline-start: 4px;
}

/* the product choice */
.cc-products {
  flex-wrap: wrap;
}

/* the scorecard */
.cc-label {
  margin: var(--s4) 0 var(--s2);
  color: var(--mute);
  font-size: 11px;
  font-weight: 700;
  letter-spacing: .08em;
  text-transform: uppercase;
}

.cc-crits {
  display: flex;
  flex-direction: column;
  gap: var(--s3);
}

.cc-crit {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: var(--s2) var(--s3);
  padding: 12px 14px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

.cc-crit-label {
  font-weight: 600;
}

.cc-crit-end {
  flex-wrap: wrap;
  justify-content: flex-end;
}

.cc-weight {
  white-space: nowrap;
}

.cc-scores {
  display: flex;
  gap: 4px;
}

.cc-score {
  width: 32px;
  height: 32px;
  border: 1.5px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--mute);
  font-weight: 700;
  cursor: pointer;
}

.cc-score:hover {
  border-color: var(--sec);
  color: var(--sec-ink);
}

/* a chosen score in the tone of its level */
.cc-score[class*="tone-"] {
  border-color: var(--tone);
  background: color-mix(in srgb, var(--tone) 16%, var(--card));
  color: color-mix(in srgb, var(--tone) 70%, var(--ink));
}

.cc-note {
  grid-column: 1 / -1;
  height: auto;
  min-height: 34px;
  padding-block: 6px;
  resize: vertical;
}

.cc-total {
  margin-top: var(--s4);
  font-weight: 600;
}

/* the KPI policy check */
.cc-kpis .inp {
  width: 100%;
  min-width: 90px;
}

.cc-thr {
  gap: 4px;
  flex-wrap: nowrap;
}

.cc-mark {
  color: var(--amber-ink);
  font-weight: 700;
}

/* run and save */
.cc-actions .row {
  flex-wrap: wrap;
}

.cc-name {
  width: min(100%, 240px);
}

.cc-error {
  justify-content: space-between;
  margin-bottom: var(--s4);
}

.cc-x {
  border: 0;
  background: none;
  color: inherit;
  cursor: pointer;
  opacity: .7;
}

.cc-x:hover {
  opacity: 1;
}

/* the result */
.cc-results-head {
  flex-wrap: wrap;
  justify-content: space-between;
  gap: var(--s2);
  margin-bottom: var(--s4);
}

.cc-off {
  opacity: .5;
  cursor: not-allowed;
}

.cc-tiles {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
}

.tiles > .tile.cc-grade { --tc: var(--tone, var(--k1)); }
.tiles > .tile.cc-rec { --tc: var(--k4); }
.tiles > .tile.ok { --tc: var(--k3); }
.tiles > .tile.warn { --tc: var(--k2); }
.tiles > .tile.warn > b { color: var(--amber-ink); }

.cc-scale {
  margin-top: var(--s2);
}

.cc-axis {
  position: relative;
  display: flex;
  margin-bottom: 4px;
}

.cc-axis > span {
  text-align: start;
}

.cc-axis > .cc-axis-end {
  position: absolute;
  inset-inline-end: 0;
}

.cc-bar {
  position: relative;
  display: flex;
  height: 28px;
  border: 1px solid var(--line-2);
  border-radius: var(--r-sm);
}

.cc-band {
  display: flex;
  align-items: center;
  justify-content: center;
  border-inline-end: 1px solid color-mix(in srgb, var(--tone, var(--line)) 45%, var(--line));
  background: color-mix(in srgb, var(--tone, var(--line)) 22%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--ink)) 70%, var(--ink));
  font-size: 10px;
  font-weight: 700;
}

/* the needle stands at the score from the start side, so it follows an Arabic page too */
.cc-needle {
  position: absolute;
  top: -5px;
  bottom: -5px;
  inset-inline-start: var(--at);
  width: 3px;
  margin-inline-start: -1.5px;
  border-radius: 2px;
  background: var(--ink);
  pointer-events: none;
}

.cc-flags-head {
  margin: var(--s4) 0 var(--s2);
  flex-wrap: wrap;
}

.cc-flag {
  flex-wrap: wrap;
  justify-content: space-between;
  gap: var(--s2);
  margin-top: 4px;
  padding: 7px 12px;
  border: 1px solid color-mix(in srgb, var(--amber) 30%, var(--line));
  border-radius: var(--r-sm);
  background: color-mix(in srgb, var(--amber) 8%, var(--card));
}

.cc-ink {
  color: var(--ink);
}

/* a grade in its tone; A lime, BB orange and D deep red are mixes of the tokens */
.cc-lime { --tone: color-mix(in srgb, var(--k3) 55%, var(--amber)); }
.cc-orange { --tone: color-mix(in srgb, var(--amber) 55%, var(--red)); }
.cc-deep { --tone: color-mix(in srgb, var(--red) 75%, var(--ink)); }
.cc-rated { color: color-mix(in srgb, var(--tone, var(--ink)) 75%, var(--ink)); }

/* the saved sessions */
.cc-sessions {
  display: flex;
  flex-direction: column;
  gap: var(--s3);
}

.cc-session {
  margin-bottom: 0;
}

.cc-session-main {
  flex-wrap: wrap;
  justify-content: space-between;
  gap: var(--s3);
}

.cc-stats {
  gap: var(--s5);
}

.cc-stat {
  display: flex;
  flex-direction: column;
  align-items: center;
}

.cc-stat strong {
  font-size: 17px;
}

.cc-session-actions {
  flex-wrap: wrap;
  justify-content: flex-end;
  margin-top: var(--s3);
  padding-top: var(--s3);
  border-top: 1px solid var(--line);
}

/* the comparison */
.cc-picks {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr));
  gap: var(--s3);
}

.cc-field {
  color: var(--mute);
  font-weight: 600;
}

.cc-compare td:not(.cc-field) {
  text-align: center;
}

/* print the result only */
@media print {
  .subtabs,
  .card:not(.cc-results, .cc-session),
  .cc-error {
    display: none;
  }
}
</style>
