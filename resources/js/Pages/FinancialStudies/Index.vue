<template>
  <Head :title="tx('Financial Studies — {name}', { name: company.name })" />
  <ZaveroLayout accent="green">

    <div class="pagehead">
      <div>
        <Link :href="route('companies.show', company.id)" class="backlink">{{ tx('← Back to {name}', { name: company.name }) }}</Link>
        <div class="row gap3 mt2">
          <span class="st-avatar" aria-hidden="true">{{ company.name.charAt(0).toUpperCase() }}</span>
          <div>
            <p class="eyebrow mb0">{{ company.name }}</p>
            <h2 class="mb0">{{ tx('Financial Studies') }}</h2>
          </div>
        </div>
      </div>
      <button type="button" class="btn" :disabled="!canStartStudy" :title="!canStartStudy ? tx('Complete the required setup first') : ''" @click="openCreateModal()">
        {{ tx('+ New Study') }}
      </button>
    </div>

    <div class="st-page">

        <!-- the message the server sends -->
        <div v-if="$page.props.flash?.success" class="note ok">{{ $page.props.flash.success }}</div>

        <!-- ══ READINESS ══ -->
        <div v-if="canStartStudy" class="note ok">{{ tx('✓ Company setup complete — ready to create studies') }}</div>

        <div v-else class="note readiness">
          <button type="button" class="readiness-head" :aria-expanded="readinessExpanded" @click="readinessExpanded = !readinessExpanded">
            <span>
              <strong>{{ tx('Setup incomplete') }}</strong>
              <span class="small">
                {{ tx('· {n} item{v} still needed before you can create a study', { n: missingWarnings.length, v: missingWarnings.length !== 1 ? 's' : '' }) }}
              </span>
            </span>
            <span v-if="!readinessExpanded" class="row gap1">
              <span v-for="w in missingWarnings" :key="w.label" class="badge b-red">{{ tx(w.label) }}</span>
            </span>
            <span class="st-caret" :class="{ closed: !readinessExpanded }" aria-hidden="true">▾</span>
          </button>
          <ul v-if="readinessExpanded" class="readiness-list">
            <li v-for="(w, i) in missingWarnings" :key="i">
              <span class="badge b-red">✕</span>
              <strong>{{ tx(w.label) }}</strong>
              <span class="small">{{ tx(w.description) }}</span>
            </li>
          </ul>
          <Link :href="route('company.settings.index', company.id)" class="btn btn-line sm mt2">{{ tx('Settings') }}</Link>
        </div>

        <!-- TABS -->
        <div class="subtabs" role="tablist" :aria-label="tx('Study types')">
          <button type="button" role="tab" :class="{ on: activeTab === 'annual' }" :aria-selected="activeTab === 'annual'" @click="activeTab = 'annual'">
            {{ tx('Annual Financial Plan') }}
            <span class="tab-count">{{ annualStudies.length }}</span>
          </button>
          <button type="button" role="tab" :class="{ on: activeTab === 'multiyear' }" :aria-selected="activeTab === 'multiyear'" @click="activeTab = 'multiyear'">
            {{ tx('Multi-Year Plan') }}
            <span class="tab-count">{{ multiYearStudies.length }}</span>
          </button>
        </div>

        <!-- ══ ANNUAL FINANCIAL PLAN TAB ══ -->
        <template v-if="activeTab === 'annual'">
          <div class="note info">
            <strong>{{ tx('Annual Financial Plan') }}</strong><br>
            {{ tx('Single-year plan with monthly projections. After the year ends, insert actual results to get a') }} <strong>{{ tx('Plan vs. Actual variance analysis') }}</strong>.
          </div>

          <div v-if="annualStudies.length === 0" class="empty st-empty">
            <h3 class="mb0">{{ tx('No Annual Plans Yet') }}</h3>
            <p class="mute small mb0">{{ tx('Create your first annual financial plan for {name}.', { name: company.name }) }}</p>
            <button v-if="canStartStudy" type="button" class="btn" @click="openCreateModal('annual')">{{ tx('Create Annual Plan') }}</button>
            <p v-else class="small c-warn mb0">{{ tx('⚠ Complete the required setup above first.') }}</p>
          </div>

          <!-- ── YEAR-GROUPED COLLAPSIBLE TABLES ── -->
          <section v-for="group in annualGroupedByYear" v-else :key="group.year" class="card st-year">
            <!-- ▸ Collapsible year header row -->
            <button type="button" class="st-year-head" :aria-expanded="isYearOpen('annual', group.year)" @click="toggleYear('annual', group.year)">
              <span class="st-caret" :class="{ closed: !isYearOpen('annual', group.year) }" aria-hidden="true">▾</span>
              <span class="badge">{{ group.year }}</span>
              <span class="small mute">{{ group.studies.length }} {{ group.studies.length === 1 ? tx('study') : tx('studies') }}</span>
              <span class="st-year-sum">
                <span v-if="countByStage(group.studies, 'complete') > 0" class="badge b-green">{{ tx('{countByStage} Complete', { countByStage: countByStage(group.studies, 'complete') }) }}</span>
                <span v-if="countByStage(group.studies, 'inprogress') > 0" class="badge b-amber">{{ tx('{countByStage} In Progress', { countByStage: countByStage(group.studies, 'inprogress') }) }}</span>
              </span>
            </button>

            <div v-if="isYearOpen('annual', group.year)" class="tw nomax">
              <table class="st-table">
                <thead>
                  <tr>
                    <th class="tc dash-col" :title="tx('Set as active dashboard study')">{{ tx('Dashboard') }}</th>
                    <th>{{ tx('Study Name') }}</th>
                    <th>{{ tx('Period') }}</th>
                    <th>{{ tx('Progress') }}</th>
                    <th>{{ tx('Created / Modified') }}</th>
                    <th class="num">{{ tx('Actions') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="study in group.studies" :key="study.id" :class="{ 'is-dash': study.is_dashboard_study }">
                    <!-- Dashboard radio -->
                    <td class="tc dash-col">
                      <button type="button" class="dash-radio" :class="{ on: study.is_dashboard_study, busy: activating === study.id }"
                        :disabled="activating === study.id"
                        :title="study.is_dashboard_study ? tx('Active dashboard study') : tx('Set as active dashboard study')"
                        :aria-label="study.is_dashboard_study ? tx('Active dashboard study') : tx('Set as active dashboard study')"
                        @click="setActiveDashboard(study)"></button>
                    </td>

                    <!-- Name + streams -->
                    <td class="st-name">
                      <div class="row gap2 mb1">
                        <strong>{{ study.name }}</strong>
                        <span v-if="study.is_dashboard_study" class="badge b-cyan">{{ tx('Dashboard') }}</span>
                      </div>
                      <div class="row gap1">
                        <span v-for="stream in study.revenue_streams.slice(0, 4)" :key="stream" class="chip st-chip">{{ formatStream(stream) }}</span>
                        <span v-if="study.revenue_streams.length > 4" class="chip st-chip st-more">+{{ study.revenue_streams.length - 4 }}</span>
                      </div>
                    </td>

                    <!-- Period -->
                    <td class="small">
                      <div><strong>{{ formatDate(study.study_start_date) }}</strong></div>
                      <div class="mute">→ {{ formatDate(study.study_end_date) }}</div>
                    </td>

                    <!-- Progress dashes + stage badge -->
                    <td class="st-progress">
                      <div class="st-steps">
                        <i v-for="(step, si) in wizardSteps(study)" :key="si" :title="tx(step.label)"
                          :class="{ done: step.done, current: step.current, wide: step.wide }"></i>
                      </div>
                      <div class="row gap2">
                        <span class="badge stage" :class="stageLabel(study).cls">{{ tx(stageLabel(study).text) }}</span>
                        <span class="small mute">{{ stageLabel(study).detail }}</span>
                      </div>
                    </td>

                    <!-- Created / Modified — with user names -->
                    <td class="small">
                      <div>
                        <span class="mute">＋ {{ formatRelative(study.created_at) }}</span>
                        <span v-if="study.created_by_name" class="st-who" :title="study.created_by_name"> · {{ study.created_by_name }}</span>
                      </div>
                      <!-- Last modified by (only show if different from created_at) -->
                      <div v-if="study.updated_by_name && study.updated_at !== study.created_at">
                        <span class="mute">✎ {{ formatRelative(study.updated_at) }}</span>
                        <span class="st-who" :title="study.updated_by_name"> · {{ study.updated_by_name }}</span>
                      </div>
                    </td>

                    <!-- Actions -->
                    <td class="num">
                      <div class="st-actions">
                        <!-- Continue / Edit study -->
                        <Link :href="studyEntryUrl(study)" :title="tx('Continue building this study')" :aria-label="tx('Continue building this study')" class="btn btn-line sm">✎</Link>
                        <!-- Results — once there are results -->
                        <Link v-if="study.has_results" :href="route('company.financial-studies.results', { company: company.id, study: study.id })"
                          :title="tx('View Financial Results')" class="btn btn-line sm">{{ tx('Results') }}</Link>
                      <!-- Actuals and Variance — annual only, once there are results -->
                      <Link v-if="study.has_results" :href="route('company.financial-studies.actuals', { company: company.id, study: study.id })"
                        :title="tx('Enter Actual Results')" class="btn btn-line sm">{{ tx('Actuals') }}</Link>
                      <Link v-if="study.has_results" :href="route('company.financial-studies.variance', { company: company.id, study: study.id })"
                        :title="tx('Plan vs Actual Variance')" class="btn btn-line sm">{{ tx('Variance') }}</Link>
                        <!-- Copy / Duplicate -->
                        <button type="button" class="btn btn-line sm" :title="tx('Duplicate this study as a new scenario')" :aria-label="tx('Duplicate this study')" @click="openCopyModal(study)">⧉</button>
                        <!-- Delete -->
                        <button type="button" class="xbtn" :title="tx('Delete study')" :aria-label="tx('Delete study')" @click="confirmDelete(study)">✕</button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>
        </template>

        <!-- ══ MULTI-YEAR PLAN TAB ══ -->
        <template v-if="activeTab === 'multiyear'">
          <div class="note info">
            <strong>{{ tx('Multi-Year Plan') }}</strong><br>
            {{ tx('2–10 year projection used for') }} <strong>{{ tx('valuation and feasibility studies') }}</strong> {{ tx('(IRR, NPV, Payback Period). Actual results are not applied here.') }}
          </div>

          <div v-if="multiYearStudies.length === 0" class="empty st-empty">
            <h3 class="mb0">{{ tx('No Multi-Year Plans Yet') }}</h3>
            <p class="mute small mb0">{{ tx('Create a multi-year plan for valuation or feasibility purposes.') }}</p>
            <button v-if="canStartStudy" type="button" class="btn" @click="openCreateModal('multiyear')">{{ tx('Create Multi-Year Plan') }}</button>
            <p v-else class="small c-warn mb0">{{ tx('⚠ Complete the required setup above first.') }}</p>
          </div>

          <!-- ── YEAR-GROUPED COLLAPSIBLE TABLES ── -->
          <section v-for="group in multiYearGroupedByYear" v-else :key="group.year" class="card st-year">
            <!-- ▸ Collapsible year header row -->
            <button type="button" class="st-year-head" :aria-expanded="isYearOpen('multiyear', group.year)" @click="toggleYear('multiyear', group.year)">
              <span class="st-caret" :class="{ closed: !isYearOpen('multiyear', group.year) }" aria-hidden="true">▾</span>
              <span class="badge">{{ group.year }}</span>
              <span class="small mute">{{ group.studies.length }} {{ group.studies.length === 1 ? tx('study') : tx('studies') }}</span>
              <span class="st-year-sum">
                <span v-if="countByStage(group.studies, 'complete') > 0" class="badge b-green">{{ tx('{countByStage} Complete', { countByStage: countByStage(group.studies, 'complete') }) }}</span>
                <span v-if="countByStage(group.studies, 'inprogress') > 0" class="badge b-amber">{{ tx('{countByStage} In Progress', { countByStage: countByStage(group.studies, 'inprogress') }) }}</span>
              </span>
            </button>

            <div v-if="isYearOpen('multiyear', group.year)" class="tw nomax">
              <table class="st-table">
                <thead>
                  <tr>
                    <th class="tc dash-col" :title="tx('Set as active dashboard study')">{{ tx('Dashboard') }}</th>
                    <th>{{ tx('Study Name') }}</th>
                    <th>{{ tx('Period') }}</th>
                    <th>{{ tx('Progress') }}</th>
                    <th>{{ tx('Created / Modified') }}</th>
                    <th class="num">{{ tx('Actions') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="study in group.studies" :key="study.id" :class="{ 'is-dash': study.is_dashboard_study }">
                    <!-- Dashboard radio -->
                    <td class="tc dash-col">
                      <button type="button" class="dash-radio" :class="{ on: study.is_dashboard_study, busy: activating === study.id }"
                        :disabled="activating === study.id"
                        :title="study.is_dashboard_study ? tx('Active dashboard study') : tx('Set as active dashboard study')"
                        :aria-label="study.is_dashboard_study ? tx('Active dashboard study') : tx('Set as active dashboard study')"
                        @click="setActiveDashboard(study)"></button>
                    </td>

                    <!-- Name + streams -->
                    <td class="st-name">
                      <div class="row gap2 mb1">
                        <strong>{{ study.name }}</strong>
                        <span v-if="study.is_dashboard_study" class="badge b-cyan">{{ tx('Dashboard') }}</span>
                      </div>
                    <div class="row gap1 mb1"><span class="badge b-violet">{{ tx('{duration_years}yr plan', { duration_years: study.duration_years }) }}</span></div>
                      <div class="row gap1">
                        <span v-for="stream in study.revenue_streams.slice(0, 4)" :key="stream" class="chip st-chip">{{ formatStream(stream) }}</span>
                        <span v-if="study.revenue_streams.length > 4" class="chip st-chip st-more">+{{ study.revenue_streams.length - 4 }}</span>
                      </div>
                    </td>

                    <!-- Period -->
                    <td class="small">
                      <div><strong>{{ formatDate(study.study_start_date) }}</strong></div>
                      <div class="mute">→ {{ formatDate(study.study_end_date) }}</div>
                    </td>

                    <!-- Progress dashes + stage badge -->
                    <td class="st-progress">
                      <div class="st-steps">
                        <i v-for="(step, si) in wizardSteps(study)" :key="si" :title="tx(step.label)"
                          :class="{ done: step.done, current: step.current, wide: step.wide }"></i>
                      </div>
                      <div class="row gap2">
                        <span class="badge stage" :class="stageLabel(study).cls">{{ tx(stageLabel(study).text) }}</span>
                        <span class="small mute">{{ stageLabel(study).detail }}</span>
                      </div>
                    </td>

                    <!-- Created / Modified — with user names -->
                    <td class="small">
                      <div>
                        <span class="mute">＋ {{ formatRelative(study.created_at) }}</span>
                        <span v-if="study.created_by_name" class="st-who" :title="study.created_by_name"> · {{ study.created_by_name }}</span>
                      </div>
                      <!-- Last modified by (only show if different from created_at) -->
                      <div v-if="study.updated_by_name && study.updated_at !== study.created_at">
                        <span class="mute">✎ {{ formatRelative(study.updated_at) }}</span>
                        <span class="st-who" :title="study.updated_by_name"> · {{ study.updated_by_name }}</span>
                      </div>
                    </td>

                    <!-- Actions -->
                    <td class="num">
                      <div class="st-actions">
                        <!-- Continue / Edit study -->
                        <Link :href="studyEntryUrl(study)" :title="tx('Continue building this study')" :aria-label="tx('Continue building this study')" class="btn btn-line sm">✎</Link>
                        <!-- Results — once there are results -->
                        <Link v-if="study.has_results" :href="route('company.financial-studies.results', { company: company.id, study: study.id })"
                          :title="tx('View Financial Results')" class="btn btn-line sm">{{ tx('Results') }}</Link>
                        <!-- Copy / Duplicate -->
                        <button type="button" class="btn btn-line sm" :title="tx('Duplicate this study as a new scenario')" :aria-label="tx('Duplicate this study')" @click="openCopyModal(study)">⧉</button>
                        <!-- Delete -->
                        <button type="button" class="xbtn" :title="tx('Delete study')" :aria-label="tx('Delete study')" @click="confirmDelete(study)">✕</button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>
        </template>

    </div>

    <!-- ══ CREATE DIALOG ══ -->
    <ZvModal :open="createModal.show" :title="tx('Create New Study')" :subtitle="tx('Choose the type of financial study you want to create.')" @close="createModal.show = false">
      <div class="choices">
        <button type="button" class="choice" :class="{ on: createModal.selected === 'annual' }" @click="goCreate('annual')">
          <strong>{{ tx('Annual Financial Plan') }}</strong>
          <span class="small mute">{{ tx('1-year monthly plan. Supports Plan vs. Actual variance after year-end.') }}</span>
        </button>
        <button type="button" class="choice" :class="{ on: createModal.selected === 'multiyear' }" @click="goCreate('multiyear')">
          <strong>{{ tx('Multi-Year Plan') }}</strong>
          <span class="small mute">{{ tx('2–10 year projection for valuation, IRR, NPV & feasibility studies.') }}</span>
        </button>
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="createModal.show = false">{{ tx('Cancel') }}</button>
      </template>
    </ZvModal>

    <!-- ══ COPY DIALOG ══ -->
    <ZvModal :open="copyModal.show" :title="tx('Duplicate Study')" dismiss="backdrop" @close="copyModal.show = false">
      <p class="small mute">
        {{ tx('All inputs, assumptions, and projections will be copied.') }}<br>
        {{ tx('Calculated results will') }} <strong>{{ tx('not') }}</strong> {{ tx('be copied — you\'ll need to re-run calculations on the new copy.') }}
      </p>
      <p class="small">{{ tx('Copying:') }} <strong>{{ copyModal.study?.name }}</strong></p>
      <label class="fld">
        <span class="fld-label">{{ tx('New study name') }} <span class="c-neg">*</span></span>
        <input v-model="copyModal.newName" type="text" :placeholder="tx('e.g. FY 2025 Plan — Optimistic Scenario')"
          class="inp" :class="{ 'is-bad': copyModal.nameError }" @keyup.enter="executeCopy" />
      </label>
      <p v-if="copyModal.nameError" class="small c-neg mt2 mb0">{{ copyModal.nameError }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="copyModal.show = false; copyModal.newName = ''; copyModal.nameError = ''">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="!copyModal.newName.trim() || copyModal.loading" @click="executeCopy">
          {{ copyModal.loading ? tx('Duplicating…') : tx('Duplicate Study') }}
        </button>
      </template>
    </ZvModal>

    <!-- ══ DELETE DIALOG ══ -->
    <ZvModal :open="deleteModal.show" :title="tx('Delete Study')" dismiss="backdrop" @close="deleteModal.show = false">
      <p class="small mute mb1">{{ tx('You are about to permanently delete') }}</p>
      <p class="c-neg"><strong>{{ deleteModal.study?.name }}</strong></p>
      <label class="fld">
        <span class="fld-label">{{ tx('Type') }} <code>{{ tx('DELETE') }}</code> {{ tx('to confirm') }}</span>
        <input v-model="deleteModal.confirmation" type="text" :placeholder="tx('Type DELETE here...')" class="inp" />
      </label>
      <template #footer>
        <button type="button" class="btn btn-line" @click="deleteModal.show = false; deleteModal.confirmation = ''">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-red" :disabled="deleteModal.confirmation !== 'DELETE' || deleteModal.loading" @click="executeDelete">
          {{ deleteModal.loading ? tx('Deleting…') : tx('Yes, Delete') }}
        </button>
      </template>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:   { type: Object, required: true },
  studies:   { type: Array,  default: () => [] },
  readiness: { type: Object, required: true },
})

// ── Tabs ──────────────────────────────────────────────────────────────────────
const activeTab = ref('annual')

// ── Active dashboard study ────────────────────────────────────────────────────
const activating = ref(null)   // holds the study.id being set, for spinner feedback

// Optimistically flip is_dashboard_study flags in the local studies list,
// then POST to the backend. On error, Inertia will reload props and reset.
function setActiveDashboard(study) {
  if (study.is_dashboard_study || activating.value !== null) return
  activating.value = study.id

  // Optimistic update — flip flags in-place so the UI reacts instantly
  props.studies.forEach(s => { s.is_dashboard_study = (s.id === study.id) })

  router.post(
    route('company.financial-studies.set-active', { company: props.company.id, study: study.id }),
    {},
    {
      preserveScroll: true,
      preserveState:  false,   // let Inertia reload props from server to confirm
      onFinish: () => { activating.value = null },
    }
  )
}

// ── Split by type ─────────────────────────────────────────────────────────────
const annualStudies    = computed(() => props.studies.filter(s => s.study_type === 'annual'))
const multiYearStudies = computed(() => props.studies.filter(s => s.study_type === 'multiyear'))

// ── Group by start year, newest first ────────────────────────────────────────
function groupByYear(studies) {
  const map = {}
  studies.forEach(s => {
    const yr = s.study_start_date
      ? new Date(s.study_start_date).getFullYear()
      : new Date(s.created_at).getFullYear()
    if (!map[yr]) map[yr] = []
    map[yr].push(s)
  })
  return Object.keys(map)
    .map(Number)
    .sort((a, b) => b - a)           // newest year at top
    .map(year => ({ year, studies: map[year] }))
}

const annualGroupedByYear    = computed(() => groupByYear(annualStudies.value))
const multiYearGroupedByYear = computed(() => groupByYear(multiYearStudies.value))

// ── Collapsible year groups — all open by default ────────────────────────────
// Key: `${type}-${year}` → true = open
const collapsedYears = reactive({})

function toggleYear(type, year) {
  const key = `${type}-${year}`
  collapsedYears[key] = !collapsedYears[key]
}

function isYearOpen(type, year) {
  const key = `${type}-${year}`
  // Default: open (undefined = open)
  return collapsedYears[key] !== true
}

// ── Progress helpers ──────────────────────────────────────────────────────────
// 8 wizard steps: Setup → GenAssumptions → Sales → Manpower → Expenses → FixedAssets → OpeningBalance → Results
function wizardSteps(study) {
  const steps = [
    { label: tx('Setup'),               done: true,                              wide: false },
    { label: tx('General Assumptions'), done: !!study.has_general_assumptions,   wide: false },
    { label: tx('Sales Projections'),   done: !!study.has_projection,            wide: true  },
    { label: tx('Manpower'),            done: !!study.has_manpower,              wide: false },
    { label: tx('Expenses'),            done: !!study.has_expenses,              wide: false },
    { label: tx('Fixed Assets'),        done: !!study.has_fixed_assets,         wide: false },
    { label: tx('Opening Balance'),     done: !!study.has_opening_balance,      wide: false },
    { label: tx('Results'),             done: !!study.has_results,              wide: false },
  ]
  return steps.map((step, i, arr) => ({
    ...step,
    current: !step.done && (i === 0 || arr[i - 1].done),
  }))
}

function stageLabel(study) {
  // cls: the ZAVERO badge colour of the stage (complete green, in progress blue, not started grey)
  if (study.has_results)         return { text: tx('Complete'),        detail: tx('All steps done'),               cls: 'b-green' }
  if (study.has_opening_balance) return { text: tx('Opening Balance'), detail: tx('Ready to calculate results'),   cls: '' }
  if (study.has_fixed_assets)    return { text: tx('Fixed Assets'),    detail: tx('Opening balance next'),         cls: '' }
  if (study.has_expenses)        return { text: tx('Expenses'),        detail: tx('Fixed assets next'),            cls: '' }
  if (study.has_manpower)        return { text: tx('Manpower'),        detail: tx('Expenses next'),                cls: '' }
  if (study.has_projection)      return { text: tx('Projections'),     detail: tx('Manpower next'),                cls: '' }
  return                                { text: tx('Setup'),           detail: tx('Projections pending'),          cls: 'b-na' }
}

// Summary pill counts for year header
function countByStage(studies, stage) {
  if (stage === 'complete')   return studies.filter(s => s.has_results).length
  if (stage === 'inprogress') return studies.filter(s => !s.has_results).length
  return 0
}

// ── URL helpers ───────────────────────────────────────────────────────────────
function studyEntryUrl(study) {
  return route('company.financial-studies.general-assumptions', { company: props.company.id, study: study.id })
}

// ── Formatters ────────────────────────────────────────────────────────────────
function formatDate(d) {
  if (!d) return '—'
  return new Date(d).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' })
}

function formatRelative(ts) {
  if (!ts) return '—'
  const diff  = Date.now() - new Date(ts).getTime()
  const mins  = Math.floor(diff / 60000)
  const hours = Math.floor(diff / 3600000)
  const days  = Math.floor(diff / 86400000)
  if (mins  < 1)  return tx('Just now')
  if (mins  < 60) return `${mins}m ago`
  if (hours < 24) return `${hours}h ago`
  if (days  < 30) return `${days}d ago`
  return new Date(ts).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
}

const STREAM_LABELS = {
  leasing:            'Leasing',
  ijara_mortgage:     'Ijara',
  direct_factoring:   'D.Factoring',
  reverse_factoring:  'R.Factoring',
  portfolio_mortgage: 'Port.Mortgage',
  micro_finance:      'Microfinance',
  consumer_finance:   'Consumer',
  sukuk:              'Sukuk',
  securitization:     'Securitiz.',
}
function formatStream(s) {
  return STREAM_LABELS[s] ?? s.replace(/_/g, ' ')
}

// ── Readiness ─────────────────────────────────────────────────────────────────
const warnings = computed(() => {
  const r = props.readiness
  const list = [
    { label: tx('Manpower Structure'), description: tx('At least one department must be created in Company Settings.'), done: r.has_manpower },
    { label: tx('Expense Categories'), description: tx('At least one expense category must be defined.'),               done: r.has_expenses },
    { label: tx('Fixed Assets'),       description: tx('At least one fixed asset type must be defined.'),               done: r.has_fixed_assets },
  ]
  if (r.has_microfinance) {
    list.push({ label: tx('Microfinance Products'), description: tx('At least one Microfinance product must be defined.'),       done: r.has_micro_products })
    list.push({ label: tx('Microfinance Branches'), description: tx('At least one branch with a start date must be created.'),  done: r.has_micro_branches })
  }
  if (r.has_consumer_finance) {
    list.push({ label: tx('Consumer Finance Products'), description: tx('At least one Consumer Finance product must be defined.'), done: r.has_consumer_products })
  }
  return list
})
const canStartStudy   = computed(() => warnings.value.every(w => w.done))
const missingWarnings = computed(() => warnings.value.filter(w => !w.done))
const readinessExpanded = ref(false)

// ── Create Modal ──────────────────────────────────────────────────────────────
const createModal = reactive({ show: false, selected: null })
function openCreateModal(preselect = null) {
  if (!canStartStudy.value) return
  createModal.selected = preselect
  createModal.show = true
}
function goCreate(type) {
  createModal.selected = type
  setTimeout(() => {
    createModal.show = false
    router.visit(route('company.financial-studies.create', { company: props.company.id, type }))
  }, 150)
}

// ── Copy Modal ────────────────────────────────────────────────────────────────
const copyModal = reactive({ show: false, study: null, newName: '', nameError: '', loading: false })

function openCopyModal(study) {
  copyModal.study     = study
  copyModal.newName   = `${study.name} — Copy`
  copyModal.nameError = ''
  copyModal.loading   = false
  copyModal.show      = true
}

function executeCopy() {
  if (!copyModal.newName.trim() || copyModal.loading) return
  copyModal.nameError = ''
  copyModal.loading   = true
  router.post(
    route('company.financial-studies.copy', { company: props.company.id, study: copyModal.study.id }),
    { name: copyModal.newName.trim() },
    {
      onSuccess: () => { copyModal.show = false; copyModal.loading = false },
      onError: (errors) => {
        copyModal.loading   = false
        copyModal.nameError = errors.name ?? tx('Something went wrong. Please try again.')
      },
    }
  )
}

// ── Delete Modal ──────────────────────────────────────────────────────────────
const deleteModal = reactive({ show: false, study: null, confirmation: '', loading: false })

function confirmDelete(study) {
  deleteModal.study        = study
  deleteModal.confirmation = ''
  deleteModal.loading      = false
  deleteModal.show         = true
}

function executeDelete() {
  if (deleteModal.confirmation !== 'DELETE' || deleteModal.loading) return
  deleteModal.loading = true
  router.delete(
    route('company.financial-studies.destroy', { company: props.company.id, study: deleteModal.study.id }),
    {
      onSuccess: () => { deleteModal.show = false; deleteModal.loading = false },
      onError:   () => { deleteModal.loading = false },
    }
  )
}
</script>

<style scoped>
.st-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.st-page > .card,
.st-page > .note,
.st-page > .empty,
.st-page > .subtabs {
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

.st-avatar {
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  border-radius: 12px;
  background: var(--sec-soft);
  color: var(--sec-ink);
  font-size: 18px;
  font-weight: 700;
}

.tab-count {
  display: inline-block;
  min-width: 20px;
  margin-inline-start: 6px;
  padding: 0 6px;
  border-radius: 999px;
  background: var(--surface-3);
  color: var(--ink);
  font-size: 11.5px;
  font-weight: 700;
  text-align: center;
}

.subtabs button.on .tab-count {
  background: var(--card);
  color: var(--sec-ink);
}

/* the setup is not complete: what is missing, in an amber note that opens */
.readiness-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--s2);
  width: 100%;
  padding: 0;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.readiness-head .st-caret {
  margin-inline-start: auto;
}

.readiness-list {
  display: grid;
  gap: 6px;
  margin: var(--s2) 0 0;
  padding: 0;
  list-style: none;
}

.readiness-list li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--s2);
}

.st-caret {
  display: inline-block;
  transition: transform .15s;
}

.st-caret.closed {
  transform: rotate(-90deg);
}

.st-empty {
  max-width: none;
  align-items: center;
  text-align: center;
}

/* a year: its head opens and closes the table */
.st-year-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--s2);
  width: 100%;
  margin-bottom: var(--s2);
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--ink);
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.st-year-sum {
  display: flex;
  gap: var(--s2);
  margin-inline-start: auto;
}

.st-table {
  min-width: 100%;
}

.dash-col {
  width: 72px;
}

.st-table tr.is-dash {
  --row-bg: color-mix(in srgb, var(--k6) 8%, var(--card));
}

/* the dashboard study: a radio drawn with the ZAVERO colours */
.dash-radio {
  width: 20px;
  height: 20px;
  padding: 0;
  border: 2px solid var(--line-2);
  border-radius: 50%;
  background: transparent;
  cursor: pointer;
}

.dash-radio:hover {
  border-color: var(--k6);
}

.dash-radio.on {
  border-color: var(--k6);
  background: radial-gradient(circle, var(--k6) 0 4px, transparent 5px);
  cursor: default;
}

.dash-radio.busy {
  border-style: dashed;
}

.badge.b-cyan {
  background: color-mix(in srgb, var(--k6) 15%, var(--card));
  color: color-mix(in srgb, var(--k6) 72%, var(--ink));
}

.badge.b-violet {
  background: color-mix(in srgb, var(--k4) 15%, var(--card));
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
}

.badge.b-na {
  background: var(--surface-3);
  color: var(--mute);
}

.st-name {
  min-width: 220px;
  white-space: normal;
}

.st-chip {
  margin: 0;
  padding-inline: 7px;
  font-size: 11px;
}

.st-more {
  background: var(--surface-3);
  color: var(--mute);
}

.st-who {
  font-weight: 600;
}

/* progress: one dash a step; done ones filled, the next one half */
.st-progress {
  min-width: 220px;
}

.st-steps {
  display: flex;
  gap: 4px;
  margin-bottom: 6px;
}

.st-steps i {
  flex: 1;
  height: 6px;
  border-radius: 999px;
  background: var(--surface-3);
}

.st-steps i.wide {
  flex: 2;
}

.st-steps i.done {
  background: var(--sec);
}

.st-steps i.current {
  background: color-mix(in srgb, var(--sec) 40%, var(--surface-3));
}

.st-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 6px;
}

/* the new study choice */
.choices {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: var(--s3);
}

.choice {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: var(--s3);
  border: 2px solid var(--line);
  border-radius: var(--r-md);
  background: var(--card);
  color: var(--ink);
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.choice:hover,
.choice.on {
  border-color: var(--sec);
  background: var(--sec-soft);
}

.fld-label {
  font-size: 12px;
  font-weight: 600;
  color: var(--ink);
}

input.inp.is-bad {
  border-color: var(--red);
}

.c-neg { color: var(--red-ink); }
.c-warn { color: var(--amber-ink); }
</style>
