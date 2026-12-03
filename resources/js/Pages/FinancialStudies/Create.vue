<template>
  <Head :title="study?.id ? tx('Edit Study — {name}', { name: form.name }) : tx('New Financial Study — {name}', { name: company.name })" />
  <ZaveroLayout accent="green">
    <template #subnav>
      <StudyBar v-if="study?.id" :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="setup" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <h2 class="mt2">{{ study?.id ? tx('Edit Study Setup') : tx('New Study — Setup & Revenue Streams') }}</h2>
        <p class="lead mb0">{{ company.name }}</p>
      </div>
    </div>

    <form class="cr-page" @submit.prevent>

        <!-- ══ SECTION 1 — STUDY INFO ══ -->
        <section class="card">
          <p class="eyebrow">{{ tx('Study Info') }}</p>
          <div class="cr-grid mt2">
            <label class="fld span2">
              <span class="fld-label">{{ tx('Study Name') }} <span class="c-neg">*</span></span>
              <input v-model="form.name" type="text" :placeholder="tx('e.g. 5-Year Leasing Plan 2026–2030')" class="inp" :class="inputClass(errors.name)" />
              <small v-if="errors.name" class="c-neg">{{ errors.name }}</small>
            </label>
            <label class="fld">
              <span class="fld-label">{{ tx('Study Currency') }} <span class="c-neg">*</span></span>
              <select v-model="form.study_currency" class="sel" :class="inputClass(errors.study_currency)">
                <option v-for="(label, code) in currencies" :key="code" :value="code">{{ label }}</option>
              </select>
              <small v-if="errors.study_currency" class="c-neg">{{ errors.study_currency }}</small>
            </label>
            <label class="fld">
              <span class="fld-label">{{ tx('Study Start Date') }} <span class="c-neg">*</span></span>
              <input type="month" v-model="form.start_date" min="2000-01" max="2100-12" @change="recalcEndDate" class="inp" :class="inputClass(errors.start_date)" />
              <small v-if="errors.start_date || startDateProblem" class="c-neg">{{ errors.start_date || startDateProblem }}</small>
            </label>
            <div class="fld">
              <span class="fld-label">{{ tx('Duration (Years)') }} <span class="c-neg">*</span></span>
              <!-- Annual plan: locked to 1 year -->
              <span v-if="isAnnual" class="locked-box">{{ tx('🔒 1 year') }} <span class="small">{{ tx('(Annual Plan)') }}</span></span>
              <!-- Multi-year plan: full dropdown 2–20 -->
              <select v-else v-model="form.duration_years" @change="recalcEndDate" class="sel" :class="inputClass(errors.duration_years)" :aria-label="tx('Duration (Years)')">
                <option value="">{{ tx('Select') }}</option>
                <option v-for="v in 19" :key="v+1" :value="v+1">{{ tx('{v} years', { v: v+1 }) }}</option>
              </select>
              <small v-if="errors.duration_years" class="c-neg">{{ errors.duration_years }}</small>
            </div>
            <!-- Operation Start (phase 6, as Vero): optional, inside the study -->
            <label class="fld">
              <span class="fld-label">{{ tx('Operation Start') }} <span class="unit">{{ tx('(optional — empty = study start)') }}</span></span>
              <input type="month" v-model="form.operation_start_date" data-test="operation-start"
                :min="form.start_date || undefined" max="2100-12" class="inp" :class="inputClass(errors.operation_start_date)" />
              <small class="mute">{{ tx('Before it there is no minimum cash to hold, and assets bought before it depreciate from it.') }}</small>
              <small v-if="errors.operation_start_date" class="c-neg">{{ errors.operation_start_date }}</small>
            </label>
            <label class="fld">
              <span class="fld-label">{{ tx('Study End Date') }} <span class="unit">{{ tx('(auto-calculated)') }}</span></span>
              <input type="text" :value="computedEndDate || '—'" readonly class="inp" />
            </label>
          </div>
        </section>

        <!-- ══ SECTION 2 — TAX & PAYROLL RATES ══ -->
        <section class="card">
          <p class="eyebrow">{{ tx('Tax & Payroll Rates') }}</p>
          <p class="mute small">{{ tx('These rates apply globally across all projections in this study.') }}</p>
          <div class="cr-grid">
            <label class="fld">
                <span class="fld-label">{{ tx('Corporate Tax Rate %') }} <span class="c-neg">*</span></span>
                <span class="cin">
                  <input type="number" step="0.01" min="0" max="100" v-model="form.corporate_tax_rate" placeholder="22.5"
                    class="inp" :class="inputClass(errors.corporate_tax_rate)" />
                  <span class="cin-suffix">%</span>
                </span>
                <small v-if="errors.corporate_tax_rate" class="c-neg">{{ errors.corporate_tax_rate }}</small>
                <small class="mute">{{ tx('Egypt standard: 22.5%') }}</small>
              </label>
            <label class="fld">
                <span class="fld-label">{{ tx('Salary Tax Rate %') }} <span class="c-neg">*</span></span>
                <span class="cin">
                  <input type="number" step="0.01" min="0" max="100" v-model="form.salary_tax_rate" placeholder="10"
                    class="inp" :class="inputClass(errors.salary_tax_rate)" />
                  <span class="cin-suffix">%</span>
                </span>
                <small v-if="errors.salary_tax_rate" class="c-neg">{{ errors.salary_tax_rate }}</small>
                <small class="mute">{{ tx('Avg effective payroll tax') }}</small>
              </label>
            <label class="fld">
                <span class="fld-label">{{ tx('Social Insurance Rate %') }} <span class="c-neg">*</span></span>
                <span class="cin">
                  <input type="number" step="0.01" min="0" max="100" v-model="form.social_insurance_rate" placeholder="26"
                    class="inp" :class="inputClass(errors.social_insurance_rate)" />
                  <span class="cin-suffix">%</span>
                </span>
                <small v-if="errors.social_insurance_rate" class="c-neg">{{ errors.social_insurance_rate }}</small>
                <small class="mute">{{ tx('Employer contribution (Egypt ~26%)') }}</small>
              </label>
          </div>
        </section>

        <!-- ══ SECTION 3 — VALUATION MULTIPLIERS (only when duration > 2 years) ══ -->
        <section v-if="form.duration_years > 2" class="card">
          <div class="section-head">
            <div>
              <p class="eyebrow mb0">{{ tx('Valuation Multipliers & Discount Rate') }}</p>
              <p class="mute small mb0">{{ tx('Used to calculate terminal value and weighted valuation. Weights must sum to 100%.') }}</p>
            </div>
            <!-- Weight sum indicator -->
            <span class="badge weights" :class="weightsValid ? 'b-green' : 'b-amber'">
              {{ tx('Weights: {v}% / 100% · DCF auto: {dcfWeight}%', { v: totalWeight + dcfWeight, dcfWeight: dcfWeight }) }}
            </span>
          </div>

          <!-- Three multiplier rows -->
          <div v-for="m in multipliers" :key="m.key" class="mult-row">
            <div class="row gap2 span-all">
              <strong>{{ tx(m.label) }}</strong>
              <span class="badge" :class="m.badgeTone">{{ tx(m.badge) }}</span>
            </div>
            <label class="fld">
                <span class="fld-label">{{ m.multiplierLabel }} <span class="c-neg">*</span></span>
                <span class="cin">
                  <input type="number" step="0.1" min="0" v-model="form[m.key]" :placeholder="tx(m.placeholder)"
                    class="inp" :class="inputClass(errors[m.key])" />
                  <span class="cin-suffix">{{ tx('x') }}</span>
                </span>
                <small v-if="errors[m.key]" class="c-neg">{{ errors[m.key] }}</small>
              </label>
            <label class="fld">
                <span class="fld-label">{{ tx('Weight %') }} <span class="c-neg">*</span></span>
                <span class="cin">
                  <input type="number" step="1" min="0" max="100" v-model="form[m.weightKey]" placeholder="33"
                    class="inp" :class="inputClass(errors[m.weightKey])" />
                  <span class="cin-suffix">%</span>
                </span>
                <small v-if="errors[m.weightKey]" class="c-neg">{{ errors[m.weightKey] }}</small>
              </label>
            <p class="small mute mb0">{{ tx(m.hint) }}</p>
          </div>

          <!-- Weights > 100 warning -->
          <div v-if="!weightsValid && totalWeight > 0" class="note">
            {{ tx('⚠️ Multiplier weights exceed 100%. Reduce them so DCF gets at least 0%.') }}
          </div>

          <!-- Discount rate row -->
          <div class="cr-grid">
            <label class="fld">
                <span class="fld-label">{{ tx('Cost of Equity %') }} <span class="c-neg">*</span></span>
                <span class="cin">
                  <input type="number" step="0.1" min="0" max="100" v-model="form.cost_of_equity_pct" :placeholder="tx('e.g. 20')"
                    class="inp" :class="inputClass(errors.cost_of_equity_pct)" />
                  <span class="cin-suffix">%</span>
                </span>
                <small v-if="errors.cost_of_equity_pct" class="c-neg">{{ errors.cost_of_equity_pct }}</small>
                <small class="mute">{{ tx('Required return on equity (CAPM or investor hurdle rate)') }}</small>
              </label>
            <!-- DCF Weight — auto-calculated -->
            <div class="fld">
              <span class="fld-label">{{ tx('DCF Weight %') }} <span class="badge">{{ tx('auto') }}</span></span>
              <span class="dcf-box" :class="{ 'is-zero': dcfWeight === 0 }">
                <b class="num">{{ dcfWeight }}%</b>
                <span class="small">= 100 − {{ totalWeight }}</span>
              </span>
              <small class="mute">{{ tx('Remainder after multiplier weights — used in Valuation Dashboard') }}</small>
            </div>
            <label class="fld">
                <span class="fld-label">{{ tx('Perpetual Growth Rate %') }} <span class="c-neg">*</span></span>
                <span class="cin">
                  <input type="number" step="0.1" min="0" max="15" v-model="form.perpetual_growth_rate_pct" :placeholder="tx('e.g. 4')"
                    class="inp" :class="inputClass(errors.perpetual_growth_rate_pct)" />
                  <span class="cin-suffix">%</span>
                </span>
                <small v-if="errors.perpetual_growth_rate_pct" class="c-neg">{{ errors.perpetual_growth_rate_pct }}</small>
                <small class="mute">{{ tx('Recommended 2.5% – 5% (terminal growth assumption)') }}</small>
              </label>
          </div>
        </section>

        <!-- Info note when duration ≤ 2 years -->
        <div v-if="form.duration_years && form.duration_years <= 2" class="note">
          ℹ️ <strong>{{ tx('Valuation Multipliers & Discount Rate') }}</strong> {{ tx('are not applicable for studies of 1–2 years. Terminal Value and Weighted Valuation will be hidden in Results.') }}
        </div>

        <!-- ══ SECTION 4 — REVENUE STREAMS ══ -->
        <section class="card">
          <p class="eyebrow">{{ tx('Revenue Streams') }} <span class="c-neg">*</span></p>
          <p class="mute small">{{ tx('Select all NBFS product types this study will project. At least one required.') }}</p>
          <p v-if="errors.revenue_streams" class="small c-neg">{{ errors.revenue_streams }}</p>

          <!-- Non-microfinance streams -->
          <div class="stream-grid">
            <label v-for="stream in nonMicroStreams" :key="stream.key" class="stream-card" :class="{ on: form.revenue_streams.includes(stream.key) }">
              <input type="checkbox" v-model="form.revenue_streams" :value="stream.key" />
              <span class="stream-icon" aria-hidden="true">{{ stream.icon }}</span>
              <span>
                <strong>{{ tx(stream.label) }}</strong>
                <span class="small mute stream-desc">{{ tx(stream.desc) }}</span>
              </span>
            </label>
          </div>

          <!-- Microfinance (special — full-width, expandable) -->
          <div class="micro-box" :class="{ on: form.revenue_streams.includes('micro_finance') }">
            <label class="stream-card micro-head">
              <input type="checkbox" v-model="form.revenue_streams" value="micro_finance" />
              <span class="stream-icon" aria-hidden="true">🏘️</span>
              <span>
                <strong>{{ tx('Microfinance') }}</strong>
                <span class="small mute stream-desc">{{ tx('Small loan products delivered through branch network') }}</span>
              </span>
              <span v-if="form.revenue_streams.includes('micro_finance')" class="badge b-violet micro-selected">{{ tx('Selected') }}</span>
            </label>

            <!-- Microfinance options — show only when selected -->
            <div v-if="form.revenue_streams.includes('micro_finance')" class="micro-body">
              <p class="eyebrow">{{ tx('How to project Microfinance revenue?') }}</p>

              <!-- Mode selection cards -->
              <div class="mode-grid">
                <label v-for="mode in microModes" :key="mode.value" class="mode-card" :class="{ on: form.micro_mode === mode.value }">
                  <input type="radio" v-model="form.micro_mode" :value="mode.value" class="sr-only" />
                  <strong>{{ mode.icon }} {{ tx(mode.label) }}</strong>
                  <span class="small mute">{{ tx(mode.desc) }}</span>
                </label>
              </div>

              <!-- By Branches — branch selector -->
              <div v-if="form.micro_mode === 'by_branch'">
                <div class="section-head">
                  <p class="eyebrow mb0">{{ tx('Select Branches for this Study') }}</p>
                  <div class="row gap2">
                    <button type="button" class="btn btn-line sm" @click="selectAllBranches">{{ tx('All') }}</button>
                    <button type="button" class="btn btn-line sm" @click="form.micro_branches = []">{{ tx('None') }}</button>
                  </div>
                </div>

                <!-- No branches available message -->
                <div v-if="eligibleBranches.length === 0" class="note">
                  {{ tx('⚠️ No branches found that opened before the study start date') }}
                  <strong>({{ form.start_date || tx('not set yet') }})</strong>{{ tx('. Please add branches in Company Settings → Microfinance Branches first, with a start date before the study period begins.') }}
                </div>

                <!-- Branch checkboxes -->
                <div v-else class="stream-grid">
                  <label v-for="branch in eligibleBranches" :key="branch.id" class="stream-card branch-card" :class="{ on: form.micro_branches.includes(branch.id) }">
                    <input type="checkbox" v-model="form.micro_branches" :value="branch.id" />
                    <span>
                      <strong>{{ branch.name }}</strong>
                      <span class="small mute stream-desc">{{ tx('Opened: {formatBranchDate}', { formatBranchDate: formatBranchDate(branch.start_date) }) }}</span>
                    </span>
                  </label>
                </div>

                <p v-if="errors.micro_branches" class="small c-neg mt2 mb0">{{ errors.micro_branches }}</p>
              </div>

              <!-- By Category info note -->
              <div v-if="form.micro_mode === 'by_category'" class="note info">
                {{ tx('ℹ️ Revenue will be projected by') }} <strong>{{ tx('microfinance product category') }}</strong>
                {{ tx('(e.g. Nano, Micro, Small). Categories are pulled from your company\'s Microfinance Products settings. You\'ll configure amounts in the next step.') }}
              </div>

              <!-- All Branches info note -->
              <div v-if="form.micro_mode === 'all_branches'" class="note info">
                {{ tx('ℹ️ Revenue will be projected as a') }} <strong>{{ tx('single consolidated portfolio') }}</strong> {{ tx('across {v} open before the study start date. No branch-level breakdown in results.', { v: eligibleBranches.length === 1 ? 'the 1 branch that was' : (eligibleBranches.length > 1 ? eligibleBranches.length + ' branches that were' : 'branches that were') }) }}
              </div>
            </div>
          </div>
        </section>

        <!-- ══ SECTION 5 — INTRODUCTION (collapsible) ══ -->
        <section class="card">
          <button type="button" class="intro-head" :aria-expanded="showIntro" @click="showIntro = !showIntro">
            <span>
              <span class="eyebrow">{{ tx('Study Introduction') }} <span class="unit">{{ tx('(optional)') }}</span></span>
              <span v-if="!showIntro" class="small mute intro-hint">{{ tx('Add a background paragraph about this study — appears on the cover page of the report.') }}</span>
            </span>
            <span class="intro-caret" :class="{ open: showIntro }" aria-hidden="true">▾</span>
          </button>
          <div v-show="showIntro" class="mt3">
            <div ref="introEditorEl" contenteditable="true"
              @input="form.intro_paragraph = $event.target.innerHTML"
              v-html="introInitialHtml"
              class="inp intro-editor"
              data-placeholder="Write a brief introduction about this study, the company's background, the purpose of the plan, and key assumptions...">
            </div>
          </div>
        </section>

        <!-- ── BOTTOM ACTION BAR ── -->
        <div class="toolbar">
          <p v-if="hasErrors" class="small c-neg mb0 toolbar-note">⚠ {{ errors._general || tx('Please fix the errors highlighted above.') }}</p>
          <p v-else class="small mute mb0 toolbar-note">{{ tx('All fields marked') }} <span class="c-neg">*</span> {{ tx('are required') }}</p>
          <button type="button" class="btn btn-line" :disabled="processing" @click="submitForm('save')">{{ tx('Save & Exit') }}</button>
          <button type="button" class="btn" :disabled="processing" @click="submitForm('next')">{{ processing ? tx('Saving…') : tx('Save & Next →') }}</button>
        </div>

    </form>
  </ZaveroLayout>
</template>

<script setup>
import cleanHtml from '@/Utils/safeHtml.js'
import { studyEndLabel } from '@/Utils/studyCalendar.js'
import { ref, computed, watch } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { tx } from '@/i18n/tx'

// ── Props ──────────────────────────────────────────────
const props = defineProps({
  company:         { type: Object, required: true },
  study:           { type: Object, default: null },
  study_type:      { type: String, default: 'annual' },
  branches:        { type: Array,  default: () => [] },
  currencies:      { type: Object, default: () => ({}) },
  sectionStatuses: { type: Object, default: () => ({}) },
  revenueStreams:   { type: Array,  default: () => [] },
})

// ── Is Annual Plan? ──────────────────────────────────────
const isAnnual = computed(() => (props.study?.study_type ?? props.study_type ?? 'annual') === 'annual')

// ── NBFS Revenue streams ────────────────────────────────
const nonMicroStreams = [
  {
    key:  'leasing',
    icon: '🏗️',
    label: tx('Leasing'),
    desc:  tx('Equipment & asset finance via lease contracts'),
  },
  {
    key:  'direct_factoring',
    icon: '📄',
    label: tx('Direct Factoring'),
    desc:  tx('Purchase of receivables from the seller'),
  },
  {
    key:  'reverse_factoring',
    icon: '🔄',
    label: tx('Reverse Factoring'),
    desc:  tx('Supplier finance initiated by the buyer'),
  },
  {
    key:  'ijara_mortgage',
    icon: '🕌',
    label: tx('Ijara Mortgage'),
    desc:  tx('Sharia-compliant lease-to-own real estate'),
  },
  {
    key:  'portfolio_mortgage',
    icon: '🏠',
    label: tx('Portfolio Mortgage'),
    desc:  tx('Conventional mortgage loan portfolio'),
  },
  {
    key:  'consumer_finance',
    icon: '💳',
    label: tx('Consumer Finance'),
    desc:  tx('Retail loans for durable goods & personal use'),
  },
  {
    key:  'sukuk',
    icon: '📜',
    label: tx('Sukuk'),
    desc:  tx('Islamic bonds / Sharia-compliant securities'),
  },
  {
    key:  'securitization',
    icon: '📦',
    label: tx('Securitization'),
    desc:  tx('Asset-backed securities from receivables pool'),
  },
]

// Microfinance projection modes
const microModes = [
  {
    value: 'all_branches',
    icon:  '🏢',
    label: tx('All Branches'),
    desc:  tx('Consolidated projection — all branches treated as one portfolio'),
  },
  {
    value: 'by_branch',
    icon:  '📍',
    label: tx('By Branch'),
    desc:  tx('Each branch gets its own projection (select which branches below)'),
  },
  {
    value: 'by_category',
    icon:  '🗂️',
    label: tx('By Category'),
    desc:  tx('Projection by product category regardless of branch'),
  },
]

// Multiplier definitions
const multipliers = [
  {
    key:             'revenues_multiplier',
    weightKey:       'revenues_multiplier_weight',
    label:           tx('Revenue Multiplier'),
    badge:           tx('EV / Revenue'),
    badgeTone:       'b-green',
    multiplierLabel: tx('Revenue Multiple (x)'),
    placeholder:     '3.0',
    hint:            tx('Typical NBFS range: 2x – 5x annual revenues'),
  },
  {
    key:             'ebitda_multiplier',
    weightKey:       'ebitda_multiplier_weight',
    label:           tx('EBITDA Multiplier'),
    badge:           tx('EV / EBITDA'),
    badgeTone:       '',
    multiplierLabel: tx('EBITDA Multiple (x)'),
    placeholder:     '7.0',
    hint:            tx('Typical NBFS range: 5x – 10x EBITDA'),
  },
  {
    key:             'equity_multiplier',
    weightKey:       'equity_multiplier_weight',
    label:           tx('Shareholders Equity Multiplier'),
    badge:           tx('P / BV'),
    badgeTone:       'b-violet',
    multiplierLabel: tx('P/BV Multiple (x)'),
    placeholder:     '1.5',
    hint:            tx('Price-to-Book Value — common for financial institutions'),
  },
]

// ── Restore saved data for edit mode ──────────────────
const savedAssumptions = (() => {
  try { return JSON.parse(props.study?.general_assumptions ?? '{}') }
  catch { return {} }
})()

const savedStreams = (() => {
  try {
    const p = JSON.parse(props.study?.products ?? '[]')
    return Array.isArray(p) ? p : []
  } catch { return [] }
})()

// ── Form ───────────────────────────────────────────────
const form = useForm({
  // Study type — passed from Index modal choice, stored in DB
  study_type:        props.study?.study_type ?? props.study_type ?? 'annual',

  // Study info
  name:              props.study?.name               ?? '',
  study_currency:    props.study?.study_currency     ?? 'EGP',
  start_date:        props.study?.study_start_date
                       ? props.study.study_start_date.slice(0, 7)
                       : '',
  duration_years:    props.study?.duration_years     ?? '',
  operation_start_date: props.study?.operation_start_date
                       ? props.study.operation_start_date.slice(0, 7)
                       : '',

  // Tax & payroll
  corporate_tax_rate:    props.study?.corporate_tax_rate    ?? 22.5,
  salary_tax_rate:       savedAssumptions.salary_tax_rate   ?? 10,
  social_insurance_rate: savedAssumptions.social_insurance_rate ?? 26,

  // Valuation multipliers
  revenues_multiplier:        savedAssumptions.revenues_multiplier         ?? 3,
  revenues_multiplier_weight: savedAssumptions.revenues_multiplier_weight  ?? 33,
  ebitda_multiplier:          savedAssumptions.ebitda_multiplier           ?? 7,
  ebitda_multiplier_weight:   savedAssumptions.ebitda_multiplier_weight    ?? 34,
  equity_multiplier:          savedAssumptions.equity_multiplier           ?? 1.5,
  equity_multiplier_weight:   savedAssumptions.equity_multiplier_weight    ?? 33,

  // Discount rates
  cost_of_equity_pct:      savedAssumptions.cost_of_equity_pct       ?? 20,
  perpetual_growth_rate_pct: props.study?.perpetual_growth_rate_pct  ?? 4,
  dcf_weight:              savedAssumptions.dcf_weight                ?? null, // auto-computed on save

  // Revenue streams
  revenue_streams: savedStreams.length ? savedStreams : [],

  // Microfinance options
  micro_mode:     savedAssumptions.micro_mode     ?? 'all_branches',
  micro_branches: savedAssumptions.micro_branches ?? [],

  // Intro paragraph
  intro_paragraph: savedAssumptions.intro_paragraph ?? '',

  // Submit control
  submit_button: 'save',
})

// ── UI state ───────────────────────────────────────────
// The editor is filled ONCE with the saved text (cleaned of anything that could run);
// typing then changes form.intro_paragraph without re-filling the box.
const introInitialHtml = cleanHtml(savedAssumptions.intro_paragraph ?? '')
const showIntro       = ref(false)
const processing      = ref(false)
const errors          = ref({})
const computedEndDate = ref('')

const hasErrors = computed(() => Object.keys(errors.value).length > 0)

// ── Weights computed ───────────────────────────────────
const totalWeight = computed(() =>
  (Number(form.revenues_multiplier_weight) || 0) +
  (Number(form.ebitda_multiplier_weight)   || 0) +
  (Number(form.equity_multiplier_weight)   || 0)
)
// DCF weight is auto-calculated as the remainder so all 4 methods always sum to 100%
const dcfWeight = computed(() => Math.max(0, 100 - totalWeight.value))
const weightsValid = computed(() => totalWeight.value <= 100)

// ── Eligible branches (opened before study start date) ─
const eligibleBranches = computed(() => {
  if (!form.start_date) return props.branches
  const studyStart = new Date(form.start_date + '-01')
  return props.branches.filter(b => {
    if (!b.start_date) return true          // no start_date — always include
    return new Date(b.start_date) < studyStart
  })
})

function selectAllBranches() {
  form.micro_branches = eligibleBranches.value.map(b => b.id)
}

function formatBranchDate(dateStr) {
  if (!dateStr) return 'N/A'
  const d = new Date(dateStr)
  return d.toLocaleDateString('en-US', { year: 'numeric', month: 'short' })
}

// ── End date calculator ────────────────────────────────
// Round 3 (the user's decision, as Vero): a study ends in December of its last year, e.g. "December 2027" for July 2026
// and 1 year (it showed "June 2027"); App\Support\StudyPeriod saves the same end.
function recalcEndDate() {
  if (!form.start_date || !form.duration_years) { computedEndDate.value = ''; return }
  computedEndDate.value = studyEndLabel(form.start_date, parseInt(form.duration_years))
}
watch(() => [form.start_date, form.duration_years], recalcEndDate, { immediate: true })

// ── Annual auto-sets duration = 1 ──────────────────────
watch(isAnnual, (annual) => {
  if (annual) {
    form.duration_years = 1
    recalcEndDate()
  }
}, { immediate: true })

// Clear discount-rate fields when duration drops to ≤ 2
watch(() => form.duration_years, val => {
  if (val && val <= 2) {
    form.cost_of_equity_pct       = ''
    form.perpetual_growth_rate_pct = ''
  }
})

// Auto-select all eligible branches when mode switches to by_branch
watch(() => form.micro_mode, val => {
  if (val === 'by_branch' && form.micro_branches.length === 0) {
    selectAllBranches()
  }
})

// Re-filter selected branches when start_date changes
watch(() => form.start_date, () => {
  if (form.micro_mode === 'by_branch') {
    const eligibleIds = eligibleBranches.value.map(b => b.id)
    form.micro_branches = form.micro_branches.filter(id => eligibleIds.includes(id))
  }
})

// ── Input class helper ─────────────────────────────────
// a field with an error gets the ZAVERO red border (the field itself is .inp or .sel in the template)
function inputClass(hasError) {
  return hasError ? 'is-bad' : ''
}

// the older name of the same rule
function ic(hasError) {
  return inputClass(hasError)
}

// ── Form submission ────────────────────────────────────
// The browser's month box lets a year like 12027 through: catch it before it reaches the server.
const startDateProblem = computed(() => {
  const v = form.start_date
  if (!v) return ''
  const m = /^(\d{4,6})-(\d{2})$/.exec(v)
  if (!m) return tx('Enter a valid month and year.')
  const y = parseInt(m[1], 10)
  return y < 2000 || y > 2100 ? tx('The year must be between 2000 and 2100.') : ''
})

function submitForm(button) {
  if (startDateProblem.value) { errors.value = { start_date: startDateProblem.value }; return }
  form.submit_button = button
  form.dcf_weight    = dcfWeight.value   // always sync auto-computed value
  processing.value   = true
  errors.value       = {}

  const isEdit = !!props.study?.id
  const url    = isEdit
    ? `/companies/${props.company.id}/financial-studies/${props.study.id}`
    : `/companies/${props.company.id}/financial-studies`
  const method = isEdit ? 'put' : 'post'

  form[method](url, {
    preserveScroll: true,
    onError:  (errs) => { errors.value = errs; processing.value = false },
    onSuccess: ()   => { processing.value = false },
    onFinish:  ()   => { processing.value = false },
  })
}

// ── Currencies ─────────────────────────────────────────
const currencies = {
  EGP: tx('EGP — Egyptian Pound'),
  USD: tx('USD — US Dollar'),
  EUR: tx('EUR — Euro'),
  GBP: tx('GBP — British Pound'),
  SAR: tx('SAR — Saudi Riyal'),
  AED: tx('AED — UAE Dirham'),
}
</script>

<style scoped>
.cr-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.cr-page > .card,
.cr-page > .note,
.cr-page > .toolbar {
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
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--s3);
  margin-bottom: var(--s3);
}

.cr-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: var(--s4);
}

.cr-grid .span2 {
  grid-column: span 2;
}

@media (max-width: 600px) {
  .cr-grid .span2 {
    grid-column: auto;
  }
}

.fld-label {
  font-size: 12px;
  font-weight: 600;
  color: var(--ink);
}

.unit {
  margin-inline-start: 4px;
  color: var(--mute);
  font-weight: 500;
  letter-spacing: 0;
  text-transform: none;
}

.cr-page .fld .inp,
.cr-page .fld .sel,
.cr-page .fld .cin {
  width: 100%;
}

input.inp.is-bad,
select.sel.is-bad {
  border-color: var(--red);
}

.locked-box,
.dcf-box {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--s2);
  height: 34px;
  padding: 0 10px;
  border: 1.5px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--surface-2);
  color: var(--mute);
}

.dcf-box {
  border-color: color-mix(in srgb, var(--sec) 55%, var(--line));
  color: var(--sec-ink);
}

.dcf-box.is-zero {
  border-color: var(--red);
  color: var(--red-ink);
}

.mult-row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: var(--s3);
  align-items: end;
  margin-bottom: var(--s3);
  padding: var(--s3);
  border: 1px solid var(--line);
  border-radius: var(--r-md);
}

.mult-row .span-all {
  grid-column: 1 / -1;
}

.badge.b-violet {
  background: color-mix(in srgb, var(--k4) 15%, var(--card));
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
}

/* the revenue streams: a card each, the chosen ones in the section colour */
.stream-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: var(--s2);
  margin-bottom: var(--s3);
}

.stream-card {
  display: flex;
  align-items: center;
  gap: var(--s3);
  padding: var(--s3);
  border: 1.5px solid var(--line);
  border-radius: var(--r-md);
  background: var(--card);
  cursor: pointer;
}

.stream-card.on {
  border-color: var(--sec);
  background: var(--sec-soft);
}

.stream-card input {
  accent-color: var(--sec);
}

.stream-icon {
  font-size: 20px;
}

.stream-desc {
  display: block;
}

.micro-box {
  border: 1.5px solid var(--line);
  border-radius: var(--r-md);
  background: var(--surface-2);
}

.micro-box.on {
  border-color: color-mix(in srgb, var(--k4) 60%, var(--line));
  background: color-mix(in srgb, var(--k4) 6%, var(--card));
}

.micro-head {
  border: 0;
  background: transparent;
}

.micro-box.on .micro-head {
  background: transparent;
}

.micro-selected {
  margin-inline-start: auto;
}

.micro-body {
  padding: 0 var(--s3) var(--s3);
  border-top: 1px solid var(--line);
  padding-top: var(--s3);
}

.mode-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: var(--s2);
  margin-bottom: var(--s3);
}

.mode-card {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: var(--s3);
  border: 1.5px solid var(--line);
  border-radius: var(--r-md);
  background: var(--card);
  cursor: pointer;
}

.mode-card.on {
  border-color: var(--k4);
  background: color-mix(in srgb, var(--k4) 12%, var(--card));
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
}

.intro-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--s3);
  width: 100%;
  padding: 0;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.intro-hint {
  display: block;
}

.intro-caret {
  color: var(--mute);
  transition: transform .15s;
}

.intro-caret.open {
  transform: rotate(180deg);
}

.intro-editor {
  width: 100%;
  height: auto;
  min-height: 140px;
  padding: 12px 16px;
  line-height: 1.7;
  text-align: start;
}

[contenteditable]:empty:before {
  content: attr(data-placeholder);
  color: var(--faint);
  pointer-events: none;
}

.toolbar-note {
  margin-inline-end: auto;
}

.c-neg { color: var(--red-ink); }
</style>
