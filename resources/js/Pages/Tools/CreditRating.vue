<template>
  <ZaveroLayout accent="blue" :title="tx('Portfolio Credit Rating')">

    <div class="pagehead">
      <div>
        <p class="eyebrow">{{ tx('Tools') }}</p>
        <h2>{{ tx('Portfolio Credit Rating') }}</h2>
        <p class="lead mb0">{{ tx('Assess your actual lending portfolio risk — independent of any study') }}</p>
      </div>
      <div v-if="savedSessions.length" class="actions">
        <button type="button" class="btn btn-line" :aria-expanded="String(showHistory)" @click="showHistory = !showHistory">{{ tx('History ({n})', { n: savedSessions.length }) }}</button>
      </div>
    </div>

    <!-- the saved sessions -->
    <section v-if="showHistory" class="card">
      <div class="row cr-head">
        <h3 class="mb0">{{ tx('Saved Sessions') }}</h3>
        <div v-if="compareMode" class="row gap2">
          <span class="mute small">{{ tx('Select 2 sessions to compare') }}</span>
          <button type="button" class="btn btn-line sm dng" @click="exitCompare">{{ tx('Cancel') }}</button>
        </div>
        <button v-else type="button" class="btn btn-line sm" :disabled="savedSessions.length < 2" :title="savedSessions.length < 2 ? tx('Save at least two sessions to compare') : null" @click="compareMode = true">{{ tx('Compare two sessions') }}</button>
      </div>
      <div class="cr-sessions">
        <div v-for="session in savedSessions" :key="session.id" class="cr-session" :class="{ on: compareSelected.includes(session.id) }" @click="compareMode ? toggleCompare(session.id) : loadSession(session)">
          <div class="row cr-head">
            <div>
              <p class="mb0"><strong>{{ session.session_name }}</strong></p>
              <p class="mute small mb0">{{ session.created_at }}</p>
              <p class="mute small mb0">{{ session.model_type === 'ifrs9' ? tx('IFRS 9 Staging') : tx('NPL Scorecard') }}</p>
            </div>
            <div class="cr-end">
              <span class="cr-grade cr-rated" :class="ratingColor(session.overall_rating)">{{ session.overall_rating }}</span>
              <p class="small mb0">{{ tx('{n}% ECL', { n: session.overall_ecl.toFixed(2) }) }}</p>
            </div>
          </div>
          <div class="row gap2 mt2">
            <button type="button" class="btn btn-line sm" @click.stop="loadSession(session)">{{ tx('Load & Edit') }}</button>
            <a :href="route('company.credit-rating.export', { company: company.id, session: session.id })" class="btn btn-line sm" @click.stop>{{ tx('Export XLSX') }}</a>
            <button type="button" class="btn btn-line sm dng cr-del" @click.stop="deleteSession(session.id)">{{ tx('Delete') }}</button>
          </div>
        </div>
      </div>
      <div v-if="compareMode && compareSelected.length === 2" class="cr-compare">
        <div class="cr-cmp">
          <h3>{{ tx('Side-by-Side Comparison') }}</h3>
          <div class="cr-cmp-grid">
            <div v-for="s in compareSessionObjects" :key="s.id" class="cr-cmp-col">
              <div class="cr-cmp-card">
                <p class="mb0"><strong>{{ s.session_name }}</strong></p>
                <p class="mute small mb0">{{ s.created_at }} · {{ s.model_type === 'ifrs9' ? tx('IFRS 9') : tx('NPL') }}</p>
                <div class="row gap2 mt2">
                  <span class="cr-big cr-rated" :class="ratingColor(s.overall_rating)">{{ s.overall_rating }}</span>
                  <div>
                    <p class="mute small mb0">{{ tx('Blended ECL') }}</p>
                    <p class="mb0"><strong>{{ s.overall_ecl.toFixed(2) }}%</strong></p>
                  </div>
                </div>
              </div>
              <div v-for="stream in s.streams" :key="stream.stream_key" class="row cr-cmp-row">
                <span>{{ stream.stream_label }}</span>
                <span><strong class="cr-rated" :class="ratingColor(stream.rating)">{{ stream.rating }}</strong> <span class="small">{{ stream.weighted_ecl.toFixed(2) }}%</span></span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- step 1: the model -->
    <section class="card">
      <h3>{{ tx('Step 1 — Select Rating Model') }}</h3>
      <div class="cr-models">
        <button type="button" class="cr-model" :class="{ on: modelType === 'ifrs9' }" :aria-pressed="String(modelType === 'ifrs9')" @click="modelType = 'ifrs9'">
          <strong>{{ tx('IFRS 9 Staging') }}</strong>
          <span class="small">{{ tx('Classify each stream\'s portfolio into Stage 1 / 2 / 3 buckets with individual ECL rates. Produces a precise blended ECL %.') }}</span>
          <span class="row gap2"><span class="badge b-green">{{ tx('Quantitative') }}</span><span class="badge">{{ tx('IFRS compliant') }}</span></span>
        </button>
        <button type="button" class="cr-model" :class="{ on: modelType === 'npl' }" :aria-pressed="String(modelType === 'npl')" @click="modelType = 'npl'">
          <strong>{{ tx('NPL Scorecard') }}</strong>
          <span class="small">{{ tx('Score your portfolio across 6 risk indicators. Weighted score maps to a rating grade and suggested ECL range.') }}</span>
          <span class="row gap2"><span class="badge cr-violet">{{ tx('Qualitative + Quantitative') }}</span><span class="badge b-amber">{{ tx('Advisory') }}</span></span>
        </button>
      </div>
    </section>

    <!-- step 2: the data per stream -->
    <section v-if="modelType" class="card">
      <h3>{{ tx('Step 2 — Enter Portfolio Data per Stream') }} <span class="mute small cr-count">{{ tx('({n} active streams)', { n: activeStreams.length }) }}</span></h3>

      <div v-for="stream in activeStreams" :key="stream.key" class="cr-stream">
        <button type="button" class="cr-acc" :class="{ open: openStreams.includes(stream.key) }" :aria-expanded="String(openStreams.includes(stream.key))" @click="toggleStream(stream.key)">
          <span class="row gap2"><strong>{{ tx(stream.label) }}</strong><span v-if="streamHasData(stream.key)" class="badge b-green">{{ tx('Data entered') }}</span></span>
          <span class="cr-chev" aria-hidden="true">⌄</span>
        </button>

        <!-- IFRS 9 -->
        <div v-if="openStreams.includes(stream.key) && modelType === 'ifrs9'" class="cr-panel">
          <div class="fld">
            <label class="fld-label" :for="`cr-${stream.key}-total`">{{ tx('Total Portfolio Balance (EGP)') }}</label>
            <input :id="`cr-${stream.key}-total`" v-model.number="inputs[stream.key].total_portfolio" type="number" class="inp" placeholder="0.00" />
          </div>
          <div class="cr-stages">
            <div v-for="stage in ifrs9Stages" :key="stage.key" class="cr-stage">
              <p class="cr-stage-title" :class="stage.color">{{ tx(stage.label) }}</p>
              <div class="fld">
                <label class="fld-label" :for="`cr-${stream.key}-${stage.key}-bal`">{{ tx('Balance (EGP)') }}</label>
                <input :id="`cr-${stream.key}-${stage.key}-bal`" v-model.number="inputs[stream.key][stage.key + '_balance']" type="number" class="inp" placeholder="0.00" />
              </div>
              <div class="fld mt2">
                <label class="fld-label" :for="`cr-${stream.key}-${stage.key}-ecl`">{{ tx('ECL Rate (%)') }}</label>
                <input :id="`cr-${stream.key}-${stage.key}-ecl`" v-model.number="inputs[stream.key][stage.key + '_ecl_rate']" type="number" step="0.01" class="inp" placeholder="0.00" />
              </div>
            </div>
          </div>
          <div v-if="inputs[stream.key].total_portfolio > 0" class="mt3">
            <p class="small mb0">{{ tx('Stage Distribution') }}</p>
            <div class="cr-dist" aria-hidden="true">
              <span class="tone-green" :style="{ width: stagePct(stream.key, 'stage1') + '%' }"></span>
              <span class="tone-amber" :style="{ width: stagePct(stream.key, 'stage2') + '%' }"></span>
              <span class="tone-red" :style="{ width: stagePct(stream.key, 'stage3') + '%' }"></span>
            </div>
            <div class="chart-leg mt1">
              <span><i class="sq cr-s1"></i>{{ tx('S1: {n}%', { n: stagePct(stream.key, 'stage1').toFixed(1) }) }}</span>
              <span><i class="sq cr-s2"></i>{{ tx('S2: {n}%', { n: stagePct(stream.key, 'stage2').toFixed(1) }) }}</span>
              <span><i class="sq cr-s3"></i>{{ tx('S3: {n}%', { n: stagePct(stream.key, 'stage3').toFixed(1) }) }}</span>
            </div>
          </div>
        </div>

        <!-- NPL scorecard -->
        <div v-if="openStreams.includes(stream.key) && modelType === 'npl'" class="cr-panel">
          <div class="fld">
            <label class="fld-label" :for="`cr-${stream.key}-npl-total`">{{ tx('Total Portfolio Balance (EGP) — for weighting only') }}</label>
            <input :id="`cr-${stream.key}-npl-total`" v-model.number="inputs[stream.key].total_portfolio" type="number" class="inp" placeholder="0.00" />
          </div>
          <div class="cr-inds">
            <div v-for="ind in nplIndicators" :key="ind.key" class="cr-stage">
              <div class="row cr-head">
                <div>
                  <label class="fld-label" :for="`cr-${stream.key}-${ind.key}`">{{ tx(ind.label) }}</label>
                  <p class="mute small mb0">{{ tx('Weight: {n}%', { n: (ind.weight * 100).toFixed(0) }) }}</p>
                </div>
                <span class="cr-score cr-rated" :class="scoreColor(inputs[stream.key][ind.key] || 1)">{{ inputs[stream.key][ind.key] || 1 }}</span>
              </div>
              <input :id="`cr-${stream.key}-${ind.key}`" v-model.number="inputs[stream.key][ind.key]" type="range" min="1" max="5" step="1" class="cr-range" />
              <div class="row cr-head mute small"><span>{{ ind.low }}</span><span>{{ ind.high }}</span></div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- run and save -->
    <div v-if="modelType && activeStreams.length" class="row gap2 cr-actions">
      <button type="button" class="btn" :disabled="calculating" @click="runCalculation">{{ calculating ? tx('Calculating...') : tx('Run Calculation') }}</button>
      <button type="button" class="btn btn-line" :disabled="!results || calculating" @click="showSaveModal = true">{{ tx('Save Session') }}</button>
    </div>

    <!-- the results -->
    <template v-if="results">
      <section class="card cr-overall cr-rated" :class="ratingBorder(results.overall_rating)">
        <div class="row cr-head">
          <div>
            <p class="mute small mb0">{{ tx('Overall Portfolio Rating') }}</p>
            <p class="cr-big">{{ results.overall_rating }}</p>
            <p class="small mb0">{{ tx('Blended ECL:') }} <strong>{{ results.overall_ecl.toFixed(2) }}%</strong></p>
            <p class="small mb0">{{ tx('Total Portfolio:') }} <strong>{{ tx('{formatNum} EGP', { formatNum: formatNum(results.total_portfolio) }) }}</strong></p>
          </div>
          <div class="cr-end">
            <p class="eyebrow">{{ tx('Model Used') }}</p>
            <span class="badge" :class="modelType === 'ifrs9' ? 'b-green' : 'cr-violet'">{{ modelType === 'ifrs9' ? tx('IFRS 9 Staging') : tx('NPL Scorecard') }}</span>
          </div>
        </div>
      </section>

      <div class="cr-results">
        <section v-for="stream in results.streams" :key="stream.stream_key" class="card">
          <div class="row cr-head">
            <strong>{{ stream.stream_label }}</strong>
            <span class="cr-grade cr-rated" :class="ratingColor(stream.rating)">{{ stream.rating }}</span>
          </div>
          <dl class="cr-facts small">
            <div><dt>{{ tx('Portfolio Balance') }}</dt><dd>{{ formatNum(stream.portfolio_balance) }}</dd></div>
            <div><dt>{{ tx('Weighted ECL') }}</dt><dd class="cr-rated" :class="ratingColor(stream.rating)"><strong>{{ stream.weighted_ecl.toFixed(2) }}%</strong></dd></div>
            <div><dt>{{ tx('ECL Range') }}</dt><dd>{{ stream.suggested_ecl_min }}% – {{ stream.suggested_ecl_max }}%</dd></div>
          </dl>
          <div v-if="modelType === 'ifrs9' && stream.inputs.total_portfolio > 0" class="cr-dist thin" aria-hidden="true">
            <span class="tone-green" :style="{ width: stagePct(stream.stream_key, 'stage1') + '%' }"></span>
            <span class="tone-amber" :style="{ width: stagePct(stream.stream_key, 'stage2') + '%' }"></span>
            <span class="tone-red" :style="{ width: stagePct(stream.stream_key, 'stage3') + '%' }"></span>
          </div>
          <div v-if="modelType === 'npl'" class="mt2">
            <div class="row cr-head mute small"><span>{{ tx('Risk Score') }}</span><span>{{ stream.weighted_score ? stream.weighted_score.toFixed(2) : '—' }} / 5.00</span></div>
            <div class="cr-scorebar" aria-hidden="true"><span :class="ratingBgColor(stream.rating)" :style="{ width: ((stream.weighted_score || 0) / 5 * 100) + '%' }"></span></div>
          </div>
        </section>
      </div>

      <section class="card">
        <p class="eyebrow">{{ tx('Rating Scale Reference') }}</p>
        <div class="cr-bands">
          <span v-for="band in ratingBands" :key="band.rating" class="cr-band"><strong class="cr-rated" :class="ratingColor(band.rating)">{{ band.rating }}</strong> {{ band.ecl_range }}</span>
        </div>
      </section>
    </template>

    <!-- save a session -->
    <ZvModal :open="showSaveModal" :title="tx('Save Session')" dismiss="none" @close="showSaveModal = false">
      <div class="fld">
        <label class="fld-label" for="cr-session-name">{{ tx('Session Name') }}</label>
        <input id="cr-session-name" v-model="sessionName" type="text" class="inp" :placeholder="tx('e.g. Q1 2025 Actual Review')" @keyup.enter="saveSession" />
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="showSaveModal = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="saving || !sessionName.trim()" @click="saveSession">{{ saving ? tx('Saving...') : tx('Save') }}</button>
      </template>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { tx } from '@/i18n/tx'

// ── Props ────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:      { type: Object, required: true },
  activeStreams: { type: Array,  default: () => [] },
  sessions:     { type: Array,  default: () => [] },
  eclToRating:  { type: Array,  default: () => [] },
  nplWeights:   { type: Object, default: () => ({}) },
})

// ── State ────────────────────────────────────────────────────────────────────
const modelType    = ref(null)
const openStreams   = ref([])
const results      = ref(null)
const calculating  = ref(false)
const saving       = ref(false)
const showSaveModal = ref(false)
const sessionName  = ref('')
const showHistory  = ref(false)
const compareMode  = ref(false)
const compareSelected = ref([])
const savedSessions = ref([...props.sessions])

// Reactive input store keyed by stream key
const inputs = reactive({})
props.activeStreams.forEach(s => {
  inputs[s.key] = { total_portfolio: null }
})

// ── Static config ─────────────────────────────────────────────────────────────
const ifrs9Stages = [
  { key: 'stage1', label: tx('Stage 1 — Performing (0–29 DPD)'),    color: 'tone-green' },
  { key: 'stage2', label: tx('Stage 2 — Watch List (30–89 DPD)'),   color: 'tone-amber' },
  { key: 'stage3', label: tx('Stage 3 — Non-Performing (90+ DPD)'), color: 'tone-red'   },
]

const nplIndicators = [
  { key: 'npl_ratio',            label: tx('NPL Ratio'),              weight: 0.30, low: tx('Low (<2%)'),        high: tx('High (>15%)')       },
  { key: 'days_past_due',        label: tx('Days Past Due Dist.'),    weight: 0.20, low: tx('Mostly current'),   high: tx('Mostly 90+ DPD')    },
  { key: 'collateral_coverage',  label: tx('Collateral Coverage'),    weight: 0.15, low: tx('Fully secured'),    high: 'Unsecured'         },
  { key: 'client_concentration', label: tx('Client Concentration'),   weight: 0.15, low: 'Diversified',      high: tx('Top 3 > 60%')       },
  { key: 'portfolio_vintage',    label: tx('Portfolio Vintage'),      weight: 0.10, low: '>3yr seasoned',    high: '<6mo new book'     },
  { key: 'sector_concentration', label: tx('Sector Concentration'),   weight: 0.10, low: 'Multi-sector',     high: tx('Single sector')     },
]

const ratingBands = [
  { rating: 'AAA', ecl_range: '0–1%'   },
  { rating: 'AA',  ecl_range: '1–2%'   },
  { rating: 'A',   ecl_range: '2–4%'   },
  { rating: 'BBB', ecl_range: '4–6%'   },
  { rating: 'BB',  ecl_range: '6–10%'  },
  { rating: 'B',   ecl_range: '10–15%' },
  { rating: 'CCC', ecl_range: '15–25%' },
  { rating: 'D',   ecl_range: '25%+'   },
]

// ── Helpers ───────────────────────────────────────────────────────────────────
const toggleStream = key => {
  openStreams.value.includes(key)
    ? (openStreams.value = openStreams.value.filter(k => k !== key))
    : openStreams.value.push(key)
}

const streamHasData = key => {
  const d = inputs[key]
  if (!d) return false
  if (modelType.value === 'ifrs9') return d.total_portfolio > 0
  return Object.values(d).some(v => v && v > 0)
}

const stagePct = (key, stage) => {
  const d = inputs[key]
  if (!d || !d.total_portfolio) return 0
  return Math.min(100, ((d[stage + '_balance'] || 0) / d.total_portfolio) * 100)
}

const formatNum = n => new Intl.NumberFormat('en-EG').format(Math.round(n || 0))

// the tone of a rating grade (a ZAVERO tone class): the A grades green, BBB blue, BB amber, B orange,
// CCC red and D a deeper red; the page decides where the tone shows (the text, a border, a bar)
const RATING_TONE = { AAA: 'tone-green', AA: 'tone-green', A: 'tone-green', BBB: 'tone-blue', BB: 'tone-amber', B: 'cr-orange', CCC: 'tone-red', D: 'cr-deep' }
const ratingColor = r => RATING_TONE[r] || ''
const ratingBorder = r => RATING_TONE[r] || ''
const ratingBgColor = r => RATING_TONE[r] || ''

// the tone of an indicator score: 1–2 green, 3 amber, 4 orange, 5 red
const scoreColor = score => {
  if (score <= 2) return 'tone-green'
  if (score <= 3) return 'tone-amber'
  if (score <= 4) return 'cr-orange'
  return 'tone-red'
}

// ── Calculation ───────────────────────────────────────────────────────────────
const buildPayload = () => ({
  model_type: modelType.value,
  streams: props.activeStreams.map(s => ({
    stream_key: s.key,
    inputs: { ...inputs[s.key] },
  })),
})

const runCalculation = async () => {
  calculating.value = true
  results.value = null
  try {
    const { data } = await axios.post(
      route('company.credit-rating.calculate', { company: props.company.id }),
      buildPayload()
    )
    results.value = data
  } catch (e) {
    console.error(tx('Calculate error:'), e.response?.data ?? e)
  } finally {
    calculating.value = false
  }
}

// ── Save ──────────────────────────────────────────────────────────────────────
const saveSession = async () => {
  if (!sessionName.value.trim()) return
  saving.value = true
  try {
    const { data } = await axios.post(
      route('company.credit-rating.save', { company: props.company.id }),
      { ...buildPayload(), session_name: sessionName.value.trim() }
    )
    savedSessions.value.unshift(data.session)
    showSaveModal.value = false
    sessionName.value = ''
    showHistory.value = true
  } catch (e) {
    console.error(tx('Save error:'), e.response?.data ?? e)
  } finally {
    saving.value = false
  }
}

// ── Load session ──────────────────────────────────────────────────────────────
const loadSession = session => {
  modelType.value = session.model_type
  session.streams.forEach(s => {
    if (inputs[s.stream_key]) {
      Object.assign(inputs[s.stream_key], s.inputs)
    }
  })
  showHistory.value = false
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

// ── Delete ────────────────────────────────────────────────────────────────────
const deleteSession = async id => {
  if (!confirm(tx('Delete this session?'))) return
  try {
    await axios.delete(
      route('company.credit-rating.destroy', { company: props.company.id, session: id })
    )
    savedSessions.value = savedSessions.value.filter(s => s.id !== id)
    // a deleted session leaves the comparison too, so another one can be chosen
    compareSelected.value = compareSelected.value.filter(i => i !== id)
    // fewer than two sessions cannot be compared; with none left there is no card to show, and no History button to close it
    if (savedSessions.value.length < 2) exitCompare()
    if (!savedSessions.value.length) showHistory.value = false
  } catch (e) {
    console.error(tx('Delete error:'), e.response?.data ?? e)
  }
}

// ── Compare ───────────────────────────────────────────────────────────────────
const toggleCompare = id => {
  if (compareSelected.value.includes(id)) {
    compareSelected.value = compareSelected.value.filter(i => i !== id)
  } else if (compareSelected.value.length < 2) {
    compareSelected.value.push(id)
  }
}

const exitCompare = () => {
  compareMode.value = false
  compareSelected.value = []
}

const compareSessionObjects = computed(() =>
  savedSessions.value.filter(s => compareSelected.value.includes(s.id))
)
</script>

<style scoped>
.cr-head {
  justify-content: space-between;
}

.cr-end {
  text-align: end;
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

/* a rating grade or score in its tone; B orange and D deep red are mixes of the tokens */
.cr-orange { --tone: color-mix(in srgb, var(--amber) 55%, var(--red)); }
.cr-deep { --tone: color-mix(in srgb, var(--red) 75%, var(--ink)); }
.cr-rated { color: color-mix(in srgb, var(--tone, var(--ink)) 78%, var(--ink)); }
.cr-violet { background: color-mix(in srgb, var(--k4) 14%, var(--card)); color: color-mix(in srgb, var(--k4) 72%, var(--ink)); }

.cr-grade {
  font-size: 22px;
  font-weight: 900;
}

.cr-big {
  margin: 2px 0;
  font-size: 44px;
  font-weight: 900;
  line-height: 1;
}

/* the saved sessions */
.cr-sessions {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
  gap: var(--s3);
  margin-top: var(--s3);
}

.cr-session {
  padding: 12px 14px;
  border: 1.5px solid var(--line-2);
  border-radius: var(--r-md);
  background: var(--surface-2);
  cursor: pointer;
}

.cr-session:hover,
.cr-session.on {
  border-color: var(--sec);
}

.cr-session.on {
  background: var(--sec-soft);
}

.cr-del {
  margin-inline-start: auto;
}

.cr-compare {
  margin-top: var(--s4);
  padding-top: var(--s4);
  border-top: 1px solid var(--line);
}

/* the two models */
.cr-models {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr));
  gap: var(--s3);
}

.cr-model {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 6px;
  padding: 16px;
  border: 2px solid var(--line-2);
  border-radius: var(--r-md);
  background: var(--card);
  color: var(--ink);
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.cr-model:hover,
.cr-model.on {
  border-color: var(--sec);
}

.cr-model.on {
  background: var(--sec-soft);
}

/* a stream: its fold-out button and its inputs */
.cr-count {
  margin-inline-start: 6px;
  font-weight: 500;
}

.cr-stream {
  margin-top: var(--s3);
}

.cr-acc {
  display: flex;
  align-items: center;
  justify-content: space-between;
  width: 100%;
  padding: 10px 14px;
  border: 1.5px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--ink);
  font: inherit;
  cursor: pointer;
}

.cr-acc.open {
  border-color: var(--sec);
  background: var(--sec-soft);
}

.cr-chev {
  transition: transform .15s;
}

.cr-acc.open .cr-chev {
  transform: rotate(180deg);
}

.cr-panel {
  margin-top: var(--s2);
  padding: 14px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

.cr-stages,
.cr-inds {
  display: grid;
  gap: var(--s3);
  margin-top: var(--s3);
}

.cr-stages {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
}

.cr-inds {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr));
}

.cr-stage {
  padding: 12px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
}

.cr-stage-title {
  margin: 0 0 var(--s2);
  color: color-mix(in srgb, var(--tone) 72%, var(--ink));
  font-size: 12px;
  font-weight: 700;
}

.cr-score {
  font-size: 18px;
  font-weight: 800;
}

.cr-range {
  width: 100%;
  accent-color: var(--blue);
}

/* the stage distribution and the score bars */
.cr-dist {
  display: flex;
  height: 12px;
  margin-top: 6px;
  overflow: hidden;
  border-radius: 99px;
  background: var(--surface-3);
}

.cr-dist.thin {
  height: 8px;
  margin-top: var(--s3);
}

.cr-dist > span {
  background: var(--tone);
}

.cr-s1 { color: var(--k3); }
.cr-s2 { color: var(--k2); }
.cr-s3 { color: var(--red); }

.cr-scorebar {
  height: 8px;
  margin-top: 4px;
  overflow: hidden;
  border-radius: 99px;
  background: var(--surface-3);
}

.cr-scorebar > span {
  display: block;
  height: 100%;
  border-radius: 99px;
  background: var(--tone, var(--faint));
}

.cr-actions {
  margin-bottom: var(--s4);
}

/* the results */
.cr-overall {
  border: 2px solid color-mix(in srgb, var(--tone, var(--line)) 60%, var(--line));
}

.cr-overall .cr-big {
  color: color-mix(in srgb, var(--tone, var(--ink)) 78%, var(--ink));
}

.cr-results {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
  gap: var(--s3);
  margin-bottom: var(--s4);
}

.cr-results .card {
  margin-bottom: 0;
}

.cr-facts {
  margin: var(--s2) 0 0;
}

.cr-facts > div {
  display: flex;
  justify-content: space-between;
  padding: 3px 0;
}

.cr-facts dt {
  color: var(--mute);
}

.cr-facts dd {
  margin: 0;
}

.cr-bands {
  display: flex;
  flex-wrap: wrap;
  gap: var(--s2);
}

.cr-band {
  padding: 5px 10px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
  font-size: 12px;
}

/* the side-by-side comparison */
.cr-cmp-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s4);
}

.cr-cmp-col {
  display: flex;
  flex-direction: column;
  gap: var(--s2);
}

.cr-cmp-card,
.cr-cmp-row {
  padding: 10px 12px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

.cr-cmp-row {
  justify-content: space-between;
}

.cr-compare .cr-big {
  font-size: 30px;
}
</style>
