<template>
  <Head :title="tx('Financial Statements — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <p class="eyebrow">{{ tx('Financial Statements') }}</p>
        <h2>{{ tx('📄 Financial Statements') }}</h2>
        <p class="lead mb0">{{ company.name }}</p>
      </div>
      <div class="actions">
        <Link v-if="statements.length >= 2" :href="`/companies/${company.id}/financial-statements/compare?mode=monthly`" class="btn btn-line">{{ tx('📊 Multi-Period View') }}</Link>
        <button v-if="selected.length >= 2" type="button" class="btn" @click="goCompare">{{ tx('Compare {n} Selected', { n: selected.length }) }}</button>
        <Link :href="`/companies/${company.id}/financial-statements/create`" class="btn">{{ tx('New Statement') }}</Link>
        <Link :href="`/companies/${company.id}/financial-statements/upload`" class="btn btn-line">{{ tx('Upload Excel') }}</Link>
      </div>
    </div>

    <p v-if="$page.props.flash?.success" class="note ok">{{ $page.props.flash.success }}</p>

    <p v-if="statements.length >= 2 && selected.length < 2" class="note info">
      {{ tx('Tip: Tick the checkboxes on 2 or more statements to enable the multi-period comparison view.') }}
    </p>

    <!-- nothing yet -->
    <div v-if="statements.length === 0" class="empty">
      <strong>{{ tx('No financial statements yet') }}</strong>
      <p class="mute small mb0">{{ tx('Add the first income statement, balance sheet and cash flow for {name}', { name: company.name }) }}</p>
      <Link :href="`/companies/${company.id}/financial-statements/create`" class="btn">{{ tx('+ New Statement') }}</Link>
    </div>

    <!-- one card per year -->
    <template v-else>
      <section v-for="[year, group] in statementsByYear" :key="year" class="card st-year">
        <button type="button" class="st-year-head" :aria-expanded="String(expandedYears[year] !== false)" @click="toggleYear(year)">
          <span class="st-chev" :class="{ 'st-open': expandedYears[year] !== false }" aria-hidden="true">›</span>
          <span class="badge">{{ year }}</span>
          <span class="mute small">{{ tx('{n} statement{v}', { n: group.length, v: group.length !== 1 ? 's' : '' }) }}</span>
          <span class="st-counts">
            <span v-if="group.filter(s => s.status === 'final').length > 0" class="badge b-green">{{ tx('{n} Final', { n: group.filter(s => s.status === 'final').length }) }}</span>
            <span v-if="group.filter(s => s.status === 'draft').length > 0" class="badge b-amber">{{ tx('{n} Draft', { n: group.filter(s => s.status === 'draft').length }) }}</span>
          </span>
        </button>

        <div v-show="expandedYears[year] !== false" class="tw nomax mt3">
          <table>
            <thead>
              <tr>
                <th class="tc">{{ tx('Cmp') }}</th>
                <th>{{ tx('Period') }}</th>
                <th>{{ tx('Currency') }}</th>
                <th>{{ tx('Status') }}</th>
                <th>{{ tx('Created') }}</th>
                <th class="tc">{{ tx('Actions') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="stmt in group" :key="stmt.id">
                <td class="tc">
                  <input v-model="selected" type="checkbox" :value="stmt.id" :aria-label="tx('Compare {formatDate} to {formatDate2}', { formatDate: formatDate(stmt.period_from), formatDate2: formatDate(stmt.period_to) })" />
                </td>
                <td>
                  <strong class="st-from">{{ formatDate(stmt.period_from) }}</strong>
                  <span class="mute small st-to">{{ tx('to {formatDate}', { formatDate: formatDate(stmt.period_to) }) }}</span>
                </td>
                <td>{{ stmt.currency }}</td>
                <td><span class="badge" :class="stmt.status === 'final' ? 'b-green' : 'b-amber'">{{ stmt.status === 'final' ? tx('✓ Final') : tx('✏ Draft') }}</span></td>
                <td class="mute small">{{ stmt.created_at }}</td>
                <td>
                  <div class="st-acts">
                    <Link :href="`/companies/${company.id}/financial-statements/${stmt.id}`" class="st-ic" :title="tx('View & Analysis')" :aria-label="tx('View & Analysis')">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                      </svg>
                    </Link>
                    <a :href="`/companies/${company.id}/financial-statements/${stmt.id}/export`" class="st-ic" :title="tx('Export to Excel')" :aria-label="tx('Export to Excel')">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    </a>
                    <button type="button" class="st-ic" :title="tx('Copy Statement')" :aria-label="tx('Copy Statement')" @click="confirmCopy(stmt)">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                    </button>
                    <Link :href="`/companies/${company.id}/financial-statements/${stmt.id}/edit`" class="st-ic" :title="tx('Edit')" :aria-label="tx('Edit')">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </Link>
                    <button type="button" class="st-ic dng" :title="tx('Delete')" :aria-label="tx('Delete')" @click="confirmDelete(stmt)">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>

    <!-- the delete question -->
    <ZvModal :open="!!deleteTarget" :title="tx('Delete Statement?')" @close="deleteTarget = null">
      <p v-if="deleteTarget" class="mb0">
        {{ tx('This will permanently delete the statement for') }}
        <strong>{{ formatDate(deleteTarget.period_from) }} — {{ formatDate(deleteTarget.period_to) }}</strong>
        {{ tx('including all line items and calculated ratios. This cannot be undone.') }}
      </p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="deleteTarget = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-red" @click="doDelete">{{ tx('Yes, Delete') }}</button>
      </template>
    </ZvModal>

    <!-- the copy question -->
    <ZvModal :open="!!copyTarget" :title="tx('Copy Statement')" dismiss="none" @close="copyTarget = null; copyError = null">
      <template v-if="copyTarget">
        <p>
          {{ tx('A copy of') }}
          <strong>{{ formatDate(copyTarget.period_from) }} — {{ formatDate(copyTarget.period_to) }}</strong>
          {{ tx('will be created as a') }} <span class="badge b-amber">{{ tx('Draft') }}</span> {{ tx('with all the same line items and structure. You can then edit the dates and amounts.') }}
        </p>
        <div class="st-copy-dates">
          <div class="fld">
            <label class="fld-label" for="copy-from">{{ tx('New Period From') }}</label>
            <input id="copy-from" v-model="copyForm.period_from" type="date" class="inp" />
          </div>
          <div class="fld">
            <label class="fld-label" for="copy-to">{{ tx('New Period To') }}</label>
            <input id="copy-to" v-model="copyForm.period_to" type="date" class="inp" />
          </div>
        </div>
        <label class="row gap2 st-copy-amounts" for="copyAmounts">
          <input id="copyAmounts" v-model="copyForm.copy_amounts" type="checkbox" />
          <span>{{ tx('Also copy the amounts') }} <span class="mute small">{{ tx('(uncheck to copy structure only, with all amounts set to 0)') }}</span></span>
        </label>
        <p v-if="copyError" class="note bad mt3 mb0">{{ copyError }}</p>
      </template>
      <template #footer>
        <button type="button" class="btn btn-line" @click="copyTarget = null; copyError = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-amber" :disabled="copyLoading" @click="doCopy">{{ copyLoading ? tx('Copying…') : tx('📋 Create Copy') }}</button>
      </template>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:    Object,
  statements: Array,
})

const selected     = ref([])
const deleteTarget = ref(null)
const copyTarget   = ref(null)
const copyError    = ref(null)
const copyLoading  = ref(false)

const copyForm = reactive({
  period_from:  '',
  period_to:    '',
  copy_amounts: true,
})

// ── Group statements by the YEAR of period_to ──────────────────────────────
const statementsByYear = computed(() => {
  const groups = {}
  ;[...props.statements]
    .sort((a, b) => new Date(b.period_to) - new Date(a.period_to))
    .forEach(stmt => {
      const year = new Date(stmt.period_to).getFullYear()
      if (!groups[year]) groups[year] = []
      groups[year].push(stmt)
    })
  // Sort years descending. This must be a LIST of [year, statements]: a plain object always
  // lists whole-number keys (years) in ascending order, which would undo the sort.
  return Object.entries(groups).sort(([a], [b]) => Number(b) - Number(a))
})

// ── Expand/collapse years — all expanded by default ────────────────────────
const expandedYears = reactive({})

function toggleYear(year) {
  // If undefined → was expanded (default), now collapse
  expandedYears[year] = expandedYears[year] === false ? true : false
}

// ── Date helpers ───────────────────────────────────────────────────────────
function formatDate(d) {
  if (!d) return '—'
  // timeZone UTC: a date like 2026-01-31 is a calendar day, so it must not move by a day for people west of UTC
  return new Date(d).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' })
}

// ── Delete ─────────────────────────────────────────────────────────────────
function confirmDelete(stmt) {
  deleteTarget.value = stmt
}

function doDelete() {
  router.delete(
    `/companies/${props.company.id}/financial-statements/${deleteTarget.value.id}`,
    { onFinish: () => { deleteTarget.value = null } }
  )
}

// ── Copy ───────────────────────────────────────────────────────────────────
function confirmCopy(stmt) {
  copyTarget.value = stmt
  copyError.value  = null
  copyForm.copy_amounts = true

  // Pre-fill dates: suggest next month after the source statement's period_to
  // All in UTC, so the suggestion is the same in every timezone and never skips or repeats a day.
  const srcTo    = new Date(stmt.period_to)
  const nextFrom = new Date(Date.UTC(srcTo.getUTCFullYear(), srcTo.getUTCMonth(), srcTo.getUTCDate() + 1))
  const y = nextFrom.getUTCFullYear(), m = nextFrom.getUTCMonth(), d = nextFrom.getUTCDate()
  const lastDayNextMonth = new Date(Date.UTC(y, m + 2, 0)).getUTCDate()
  const nextTo = new Date(Date.UTC(y, m + 1, Math.min(d, lastDayNextMonth)) - 86400000)

  copyForm.period_from = nextFrom.toISOString().slice(0, 10)
  copyForm.period_to   = nextTo.toISOString().slice(0, 10)
}

function doCopy() {
  if (!copyForm.period_from || !copyForm.period_to) {
    copyError.value = tx('Please enter both period dates.')
    return
  }
  if (copyForm.period_from >= copyForm.period_to) {
    copyError.value = tx('Period To must be after Period From.')
    return
  }

  copyLoading.value = true
  copyError.value   = null

  router.post(
    `/companies/${props.company.id}/financial-statements/${copyTarget.value.id}/copy`,
    {
      period_from:  copyForm.period_from,
      period_to:    copyForm.period_to,
      copy_amounts: copyForm.copy_amounts,
    },
    {
      onSuccess: () => {
        copyTarget.value  = null
        copyLoading.value = false
      },
      onError: (errors) => {
        copyError.value   = errors.period_from || errors.period_to || tx('An error occurred.')
        copyLoading.value = false
      },
      onFinish: () => {
        copyLoading.value = false
      },
    }
  )
}

function goCompare() {
  const ids = selected.value.map(id => `ids[]=${id}`).join('&')
  router.visit(`/companies/${props.company.id}/financial-statements/compare?mode=custom&${ids}`)
}
</script>

<style scoped>
/* a year: its head folds the table */
.st-year-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--s2) var(--s3);
  width: 100%;
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--ink);
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.st-chev {
  display: inline-block;
  width: 14px;
  color: var(--mute);
  font-size: 18px;
  line-height: 1;
  transition: transform .15s;
}

.st-chev.st-open {
  transform: rotate(90deg);
}

.st-counts {
  display: flex;
  gap: var(--s2);
  margin-inline-start: auto;
}

.st-from,
.st-to {
  display: block;
}

.st-acts {
  display: flex;
  justify-content: center;
  gap: 6px;
}

/* a small square action of a row */
.st-ic {
  display: inline-grid;
  place-items: center;
  width: 32px;
  height: 32px;
  padding: 0;
  border: 1.5px solid var(--line-2);
  border-radius: 8px;
  background: var(--card);
  color: var(--mute);
  cursor: pointer;
}

.st-ic svg {
  width: 16px;
  height: 16px;
}

.st-ic:hover,
.st-ic:focus-visible {
  border-color: var(--sec);
  color: var(--sec-ink);
}

.st-ic.dng {
  color: var(--red-ink);
}

.st-ic.dng:hover,
.st-ic.dng:focus-visible {
  border-color: var(--red);
  background: var(--red-soft);
}

/* the copy question */
.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.st-copy-dates {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s3);
}

.st-copy-amounts {
  align-items: flex-start;
  margin-top: var(--s3);
  cursor: pointer;
}
</style>
